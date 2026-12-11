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

use local_alertatemprana\local\calculator;
use local_alertatemprana\local\usage;
use local_alertatemprana\local\usagereport;

/**
 * Uso del plugin: registro de visitas según el ajuste, borrado, informe por persona y asignatura, y efecto.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\usage
 * @covers     \local_alertatemprana\local\usagereport
 */
#[\PHPUnit\Framework\Attributes\CoversClass(usage::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(usagereport::class)]
final class usage_test extends \advanced_testcase {
    /**
     * Activa o desactiva la medición como lo hace la página de ajustes.
     *
     * @param bool $on
     */
    private function tracking(bool $on): void {
        set_config('usagetracking', $on ? 1 : 0, 'local_alertatemprana');
        usage::setting_changed();
    }

    /**
     * Sin la medición activada no se guarda nada; activada, una fila por página, curso y día que suma las visitas.
     * Al desactivarla se borra todo.
     */
    public function test_record_only_when_enabled(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        usage::record('overview', 5);
        $this->assertSame(0, $DB->count_records(usage::TABLE));

        $this->tracking(true);
        $this->assertNotEmpty(get_config('local_alertatemprana', 'usagesince'));
        usage::record('overview', 5);
        usage::record('overview', 5);
        usage::record('myyear');
        usage::record('nopage');
        $this->assertDebuggingCalled();
        $this->assertSame(2, $DB->count_records(usage::TABLE));
        $this->assertSame(2, (int) $DB->get_field(usage::TABLE, 'hits', ['courseid' => 5, 'page' => 'overview']));

        // Invitados: nada.
        $this->setGuestUser();
        usage::record('overview', 5);
        $this->assertSame(2, $DB->count_records(usage::TABLE));

        $this->tracking(false);
        $this->assertSame(0, $DB->count_records(usage::TABLE));
        $this->assertFalse(get_config('local_alertatemprana', 'usagesince'));
    }

    /**
     * La tarea nocturna borra lo más antiguo que el plazo de conservación.
     */
    public function test_purge_old(): void {
        global $DB;
        $this->resetAfterTest();
        $this->tracking(true);
        set_config('retentiondays', 30, 'local_alertatemprana');
        $this->setUser($this->getDataGenerator()->create_user());
        usage::record('overview', 5, time() - 40 * DAYSECS);
        usage::record('overview', 5);
        usage::purge_old();
        $this->assertSame(1, $DB->count_records(usage::TABLE));
    }

    /**
     * El informe: el profesor que no entró aparece sin uso y con sus casos; el que entró, con sus visitas y acciones.
     * Un caso de riesgo alto con seguimiento a los 2 días cuenta como atendido en 7 días; otro sin nada, no.
     */
    public function test_report_people_courses_and_effect(): void {
        global $DB;
        $this->resetAfterTest();
        $this->tracking(true);
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['startdate' => time() - 60 * DAYSECS]);
        $active = $gen->create_and_enrol($course, 'editingteacher', ['firstname' => 'Ana']);
        $idle = $gen->create_and_enrol($course, 'teacher', ['firstname' => 'Beto']);
        $s1 = $gen->create_and_enrol($course, 'student');
        $s2 = $gen->create_and_enrol($course, 'student');
        $today = usage::day(time());
        // Los dos pasan a riesgo alto hace 10 días.
        foreach ([$s1, $s2] as $s) {
            for ($d = 15; $d >= 0; $d--) {
                $DB->insert_record('local_alertatemprana_snap', (object) ['courseid' => $course->id, 'userid' => $s->id,
                    'snapdate' => $today - $d * DAYSECS, 'score' => 70,
                    'level' => $d > 10 ? calculator::LEVEL_LOW : calculator::LEVEL_HIGH, 'components' => '{}',
                    'timecreated' => $today - $d * DAYSECS]);
            }
        }
        // Seguimiento de Ana al primero, 2 días después de empezar.
        $DB->insert_record('local_alertatemprana_fup', (object) ['courseid' => $course->id, 'userid' => $s1->id,
            'authorid' => $active->id, 'status' => 'contacted', 'note' => 'Hablamos.', 'messagesent' => 1,
            'timecreated' => $today - 8 * DAYSECS]);
        $this->setUser($active);
        usage::record('overview', (int) $course->id);
        usage::record('students', (int) $course->id);

        $this->setAdminUser();
        $report = usage::report(30);
        $c = $report['courses'][(int) $course->id];
        $this->assertSame(2, $c['high']);
        $this->assertSame(1, $c['unattended']);
        $this->assertSame(2, $c['cases']);
        $this->assertSame(2, $c['due']);
        $this->assertSame(1, $c['ontime']);
        $this->assertEqualsWithDelta(2.0, usage::median($c['delays']), 0.01);
        $this->assertSame(2, $c['visits']);

        $a = $report['people'][(int) $active->id];
        $this->assertSame(['teacher'], $a['roles']);
        $this->assertSame(1, $a['days']);
        $this->assertSame(2, $a['hits']);
        $this->assertSame(1, $a['actions']['followups']);
        $this->assertSame(1, $a['actions']['messages']);
        $b = $report['people'][(int) $idle->id];
        $this->assertSame(0, $b['days']);
        $this->assertSame(1, $b['unattended']);

        // Filtro «solo quien no entró» y orden: primero quien tiene casos sin seguimiento y menos días.
        $ctx = usagereport::page(30, '', true);
        $names = array_column($ctx['people'], 'name');
        $this->assertContains(fullname($idle), $names);
        $this->assertNotContains(fullname($active), $names);
        $ctx = usagereport::page(30, 'teacher', false);
        $this->assertSame(fullname($idle), $ctx['people'][0]['name']);
        $ratio = get_string('usage_ratio', 'local_alertatemprana', (object) ['a' => 1, 'b' => 2]);
        $this->assertSame($ratio, $ctx['people'][0]['ontime']);
    }

    /**
     * Un profesor con el papel asignado en la categoría (heredado en el curso) también es profesor de la asignatura,
     * aunque el curso haya terminado; quien no está matriculado no cuenta, y una cuenta suspendida tampoco.
     */
    public function test_teachers_from_category_role(): void {
        global $DB;
        $this->resetAfterTest();
        $this->tracking(true);
        $gen = $this->getDataGenerator();
        $category = $gen->create_category();
        $course = $gen->create_course(['category' => $category->id, 'startdate' => time() - 120 * DAYSECS,
            'enddate' => time() - 4 * DAYSECS]);
        $editing = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $catctx = \context_coursecat::instance($category->id);
        // Matriculada sin papel en el curso; Profesor en la categoría.
        $inherited = $gen->create_user();
        $gen->enrol_user($inherited->id, $course->id, 0);
        role_assign($editing, $inherited->id, $catctx->id);
        // Profesor en la categoría pero sin matrícula en el curso: no es profesor de la asignatura.
        $notenrolled = $gen->create_user();
        role_assign($editing, $notenrolled->id, $catctx->id);
        // Cuenta suspendida.
        $suspended = $gen->create_and_enrol($course, 'editingteacher', ['suspended' => 1]);
        $student = $gen->create_and_enrol($course, 'student');
        $DB->insert_record('local_alertatemprana_snap', (object) ['courseid' => $course->id, 'userid' => $student->id,
            'snapdate' => usage::day(time()) - 5 * DAYSECS, 'score' => 70, 'level' => calculator::LEVEL_HIGH,
            'components' => '{}', 'timecreated' => time()]);

        $this->setAdminUser();
        $report = usage::report(30);
        $this->assertArrayHasKey((int) $course->id, $report['courses']);
        $this->assertSame([(int) $inherited->id], $report['courses'][(int) $course->id]['teachers']);
        $this->assertSame(['teacher'], $report['people'][(int) $inherited->id]['roles']);
        $this->assertArrayNotHasKey((int) $notenrolled->id, $report['people']);
        $this->assertArrayNotHasKey((int) $suspended->id, $report['people']);
    }

    /**
     * Con la medición desactivada la página solo invita a activarla.
     */
    public function test_page_disabled(): void {
        $this->resetAfterTest();
        $ctx = usagereport::page(30, '', false);
        $this->assertFalse($ctx['enabled']);
        $this->assertArrayNotHasKey('people', $ctx);
    }
}
