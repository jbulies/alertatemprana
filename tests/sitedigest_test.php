<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_alertatemprana;

use local_alertatemprana\local\digest;
use local_alertatemprana\local\sitedigest;

/**
 * Pruebas del resumen semanal del sitio y del «sin novedades» del resumen de guías.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(sitedigest::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(digest::class)]
final class sitedigest_test extends \advanced_testcase {
    /**
     * Guarda un resumen diario.
     *
     * @param int $day
     * @param int $categoryid
     * @param int $students
     * @param int $high
     * @param int $unattended
     */
    private function daystat(int $day, int $categoryid, int $students, int $high, int $unattended): void {
        global $DB;
        $DB->insert_record('local_alertatemprana_daystat', (object) ['snapdate' => $day, 'categoryid' => $categoryid,
            'students' => $students, 'high' => $high, 'medium' => 0, 'unattended' => $unattended, 'timecreated' => $day]);
    }

    /**
     * Un año con una brigada (cohorte) sin guía y resúmenes diarios de hoy y de hace una semana.
     *
     * @param int $today
     * @return int Categoría del año.
     */
    private function year(int $today): int {
        $cat = $this->getDataGenerator()->create_category(['name' => 'Primer Año']);
        $this->getDataGenerator()->create_cohort(['contextid' => \context_coursecat::instance($cat->id)->id,
            'name' => 'Brigada 1.1']);
        $this->daystat($today, 0, 100, 20, 4);
        $this->daystat($today, $cat->id, 50, 12, 4);
        $this->daystat($today - 7 * DAYSECS, 0, 100, 12, 0);
        $this->daystat($today - 7 * DAYSECS, $cat->id, 50, 6, 0);
        return (int) $cat->id;
    }

    /**
     * Umbrales: hace falta superar el de estudiantes y el de puntos a la vez.
     */
    public function test_trend(): void {
        // Sin semana anterior, no hay cambio.
        $this->assertSame(0, sitedigest::trend(10, 50, null, 0, 3, 2.0));
        // Grupo pequeño: 3 estudiantes son 15 puntos.
        $this->assertSame(1, sitedigest::trend(8, 20, 5, 20, 3, 2.0));
        $this->assertSame(-1, sitedigest::trend(5, 20, 8, 20, 3, 2.0));
        // Dos estudiantes no bastan aunque sean muchos puntos.
        $this->assertSame(0, sitedigest::trend(7, 20, 5, 20, 3, 2.0));
        // Grupo grande: 4 estudiantes de 400 es 1 punto, no basta.
        $this->assertSame(0, sitedigest::trend(44, 400, 40, 400, 3, 2.0));
        $this->assertSame(1, sitedigest::trend(50, 400, 40, 400, 3, 2.0));
    }

    /**
     * Datos y mensaje: estado, lo que requiere atención y la tabla por año.
     */
    public function test_data_and_compose(): void {
        $this->resetAfterTest();
        $now = time();
        $today = usergetmidnight($now);
        $this->year($today);

        $data = sitedigest::data($now);
        $this->assertNotNull($data);
        $this->assertSame(1, $data['trend']);
        $this->assertSame(['Brigada 1.1'], $data['noguide']);
        $this->assertCount(1, $data['years']);
        $year = $data['years'][0];
        $this->assertSame(1, $year['trend']);
        $this->assertSame(6, $year['change']);
        $this->assertNull($data['usage']);

        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ana']);
        $message = sitedigest::compose($user, $data);
        $this->assertSame('sitedigest', $message->name);
        $this->assertStringContainsString('(+8)', $message->subject);
        $this->assertStringContainsString(get_string('sitedigest_status_worse', 'local_alertatemprana', (object) [
            'high' => 20, 'prev' => 12, 'unattended' => 4, 'pct' => 20, 'students' => 100]), $message->fullmessage);
        $this->assertStringContainsString(get_string('sitedigest_att_worse', 'local_alertatemprana', (object) [
            'name' => 'Primer Año', 'from' => 6, 'to' => 12]), $message->fullmessage);
        $this->assertStringContainsString('Brigada 1.1', $message->fullmessage);
        $this->assertStringContainsString('Primer Año 4', $message->fullmessage);
        $this->assertStringNotContainsString(get_string('sitedigest_att_none', 'local_alertatemprana'), $message->fullmessage);
    }

    /**
     * Sin resumen diario reciente (vacaciones) no hay nada que enviar.
     */
    public function test_no_recent_data(): void {
        $this->resetAfterTest();
        $now = time();
        $this->assertNull(sitedigest::data($now));
        $this->daystat(usergetmidnight($now) - 10 * DAYSECS, 0, 100, 20, 4);
        $this->assertNull(sitedigest::data($now));
    }

    /**
     * Lo recibe quien tiene el papel de gestor en el sitio; no un usuario cualquiera; no si está desactivado.
     */
    public function test_run_recipients(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $now = time();
        $this->year(usergetmidnight($now));
        $manager = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($roleid, $manager->id, \context_system::instance()->id);

        $sink = $this->redirectMessages();
        $this->assertSame(1, sitedigest::run($now));
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertEquals($manager->id, $messages[0]->useridto);
        $this->assertNotEquals($other->id, $messages[0]->useridto);
        $sink->close();

        set_config('sitedigest', 0, 'local_alertatemprana');
        $this->assertFalse(sitedigest::enabled());
    }

    /**
     * Resumen del guía: una asignación sin nada que contar es «sin novedades», y va después de las que tienen novedades.
     */
    public function test_guide_digest_quiet(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Ana']);
        $quiet = ['label' => 'Brigada 1.1', 'name' => 'Brigada 1.1', 'url' => 'https://example.com/a', 'coordinator' => false,
            'quiet' => true, 'data' => [], 'high' => 0, 'before' => 2, 'new' => [], 'left' => 2, 'unattended' => [],
            'overdue' => 0, 'notices' => 0, 'brigades' => []];
        $message = digest::compose($user, [$quiet]);
        $this->assertStringContainsString(get_string('digest_sum_quiet', 'local_alertatemprana'), $message->subject);
        $this->assertStringContainsString(get_string('digest_quiet_brigade', 'local_alertatemprana'), $message->fullmessage);
        $this->assertStringContainsString(get_string('digest_left', 'local_alertatemprana', 2), $message->fullmessage);

        $busy = ['label' => 'Primer Año', 'name' => 'Primer Año', 'coordinator' => true, 'quiet' => false, 'high' => 3,
            'before' => null, 'left' => null, 'notices' => 1] + $quiet;
        $message = digest::compose($user, [$quiet, $busy]);
        $this->assertStringNotContainsString(get_string('digest_sum_quiet', 'local_alertatemprana'), $message->subject);
        $this->assertLessThan(
            strpos($message->fullmessage, 'Brigada 1.1'),
            strpos($message->fullmessage, 'Primer Año')
        );
    }
}
