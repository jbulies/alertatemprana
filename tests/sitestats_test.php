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
use local_alertatemprana\local\sitereport;
use local_alertatemprana\local\sitestats;
use local_alertatemprana\local\views;

/**
 * Panorama del sitio: resumen diario por año, relleno de días anteriores, lectura y documentos; volver a la lista.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\sitestats
 * @covers     \local_alertatemprana\local\sitereport
 * @covers     \local_alertatemprana\local\views
 */
#[\PHPUnit\Framework\Attributes\CoversClass(sitestats::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sitereport::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(views::class)]
final class sitestats_test extends \advanced_testcase {
    /**
     * Guarda una instantánea.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $day
     * @param int $level
     */
    private function snap(int $courseid, int $userid, int $day, int $level): void {
        global $DB;
        $DB->insert_record('local_alertatemprana_snap', (object) ['courseid' => $courseid, 'userid' => $userid,
            'snapdate' => $day, 'score' => 50, 'level' => $level, 'components' => '{}', 'timecreated' => $day]);
    }

    /**
     * Un año con dos brigadas y un curso con instantáneas de 10 días: devuelve [categoría, curso, estudiantes, hoy].
     *
     * Estudiantes: 0 alto desde hace 10 días sin seguimiento; 1 alto 10 días con seguimiento reciente; 2 medio;
     * 3 alto pero con la alerta descartada; 4 sin curso analizado; 5 fuera de cualquier año (solo en el sitio).
     *
     * @return array
     */
    private function setup_year(): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $gen = $this->getDataGenerator();
        $year = $gen->create_category(['name' => 'Primer año']);
        $ctx = \context_coursecat::instance($year->id)->id;
        $b1 = (int) $gen->create_cohort(['contextid' => $ctx, 'name' => 'Brigada 1'])->id;
        $b2 = (int) $gen->create_cohort(['contextid' => $ctx, 'name' => 'Brigada 2'])->id;
        $course = (int) $gen->create_course()->id;
        $today = usergetmidnight(time());
        $levels = [calculator::LEVEL_HIGH, calculator::LEVEL_HIGH, calculator::LEVEL_MEDIUM, calculator::LEVEL_HIGH, null,
            calculator::LEVEL_HIGH];
        $users = [];
        foreach ($levels as $i => $level) {
            $users[$i] = (int) $gen->create_user()->id;
            if ($i < 5) {
                cohort_add_member($i % 2 ? $b2 : $b1, $users[$i]);
            }
            if ($level !== null) {
                for ($d = 10; $d >= 0; $d--) {
                    $this->snap($course, $users[$i], $today - $d * DAYSECS, $level);
                }
            }
        }
        $DB->insert_record('local_alertatemprana_fup', (object) ['courseid' => $course, 'userid' => $users[1],
            'authorid' => 2, 'status' => 'contacted', 'note' => '', 'timecreated' => $today - DAYSECS]);
        $DB->insert_record('local_alertatemprana_dis', (object) ['courseid' => $course, 'userid' => $users[3],
            'reason' => 'medical', 'note' => '', 'active' => 1, 'timeuntil' => 0, 'authorid' => 2, 'timecreated' => $today]);
        return [(int) $year->id, $course, $users, $today];
    }

    /**
     * El resumen del día cuenta por año (todos los estudiantes de sus cohortes) y en el sitio, con las alertas
     * descartadas como riesgo bajo y «sin seguimiento» con la regla de Mi año.
     */
    public function test_store_day_counts_by_year_and_site(): void {
        global $DB;
        $this->resetAfterTest();
        [$catid, , , $today] = $this->setup_year();
        $this->assertTrue(sitestats::store_day($today));
        $rows = $DB->get_records('local_alertatemprana_daystat', ['snapdate' => $today], '', 'categoryid, students, high,
            medium, unattended');
        $this->assertEquals(
            ['students' => 5, 'high' => 2, 'medium' => 1, 'unattended' => 1],
            array_diff_key((array) $rows[$catid], ['categoryid' => 1])
        );
        // El sitio: los 5 estudiantes con instantáneas (también el que no está en ningún año).
        $this->assertEquals(
            ['students' => 5, 'high' => 3, 'medium' => 1, 'unattended' => 2],
            array_diff_key((array) $rows[0], ['categoryid' => 1])
        );
        // Recalcular el mismo día no duplica.
        sitestats::store_day($today);
        $this->assertSame(2, $DB->count_records('local_alertatemprana_daystat', ['snapdate' => $today]));
    }

    /**
     * La tarea rellena los días anteriores (sin «sin seguimiento») y la evolución sale del resumen, una fecha por semana.
     */
    public function test_run_backfills_and_evolution_reads_summary(): void {
        global $DB;
        $this->resetAfterTest();
        [$catid, , , $today] = $this->setup_year();
        $this->assertSame(11, sitestats::run());
        $this->assertSame(22, $DB->count_records('local_alertatemprana_daystat'));
        $this->assertSame(-1, (int) $DB->get_field(
            'local_alertatemprana_daystat',
            'unattended',
            ['snapdate' => $today - 3 * DAYSECS, 'categoryid' => 0]
        ));
        // Una segunda pasada no repite días ya calculados (solo el último, que se recalcula).
        $this->assertSame(1, sitestats::run());
        $points = sitestats::evolution();
        $this->assertSame([$today - 7 * DAYSECS, $today], array_column($points, 'date'));
        $this->assertSame(3, $points[1]['high']);
        $this->assertSame(1, $points[1]['other']);
        $this->assertSame([$today - 7 * DAYSECS, $today], array_column(sitestats::evolution($catid), 'date'));
    }

    /**
     * Lo desaprobado de la instantánea: por año y en el sitio (con y sin 2 o más asignaturas), «sin dato» en los días de
     * antes, la lista global filtrada y los estudiantes con 2 o más asignaturas desaprobadas en el panorama y sus documentos.
     */
    public function test_failed_by_year_site_and_list(): void {
        global $DB;
        $this->resetAfterTest();
        // La configuración de los cursos queda en memoria por id, y los ids se repiten entre pruebas.
        (new \ReflectionProperty(\local_alertatemprana\local\config::class, 'loaded'))->setValue(null, []);
        $this->setAdminUser();
        [$catid, $course, $users, $today] = $this->setup_year();
        // Otra asignatura del estudiante 0, también con el total desaprobado: tiene 2.
        $course2 = (int) $this->getDataGenerator()->create_course()->id;
        $this->snap($course2, $users[0], $today, calculator::LEVEL_LOW);
        $set = function (int $cid, int $uid, ?int $evals, ?int $failing) use ($DB, $today): void {
            $id = $DB->get_field('local_alertatemprana_snap', 'id', ['courseid' => $cid, 'userid' => $uid, 'snapdate' => $today]);
            $DB->update_record('local_alertatemprana_snap', (object) ['id' => $id, 'failedevals' => $evals,
                'totalfailing' => $failing]);
        };
        $set($course, $users[0], 3, 1);
        $set($course2, $users[0], 1, 1);
        $set($course, $users[1], 1, 0);
        $set($course, $users[2], 0, null);
        $set($course, $users[5], 2, 1);
        $this->assertSame(11, sitestats::run());
        $fields = 'categoryid, failing, failing2, failed';
        $rows = $DB->get_records('local_alertatemprana_daystat', ['snapdate' => $today], '', $fields);
        $nocat = ['categoryid' => 1];
        $this->assertEquals(['failing' => 1, 'failing2' => 1, 'failed' => 2], array_diff_key((array) $rows[$catid], $nocat));
        $this->assertEquals(['failing' => 2, 'failing2' => 1, 'failed' => 3], array_diff_key((array) $rows[0], $nocat));
        // Los días anteriores no tienen el dato.
        $before = ['snapdate' => $today - DAYSECS, 'categoryid' => 0];
        $this->assertSame(-1, (int) $DB->get_field('local_alertatemprana_daystat', 'failing', $before));

        $snaps = views::latest_snapshots();
        $ids = fn(array $list) => array_map(fn($i) => (int) $i['u']->id, $list);
        $this->assertSame([$users[0], $users[5]], $ids(views::global_data('', 'failing', null, $snaps)));
        $this->assertSame([$users[0]], $ids(views::global_data('', 'failing2', null, $snaps)));

        $p = sitestats::panorama($snaps);
        $this->assertSame(1, $p['years'][0]['failing']);
        $this->assertCount(1, $p['failstudents']);
        $this->assertSame($users[0], $p['failstudents'][0]['userid']);
        $this->assertSame('Primer año', $p['failstudents'][0]['year']);
        $this->assertSame(2, $p['failstudents'][0]['n']);
        // Menos de 10 estudiantes por asignatura: ninguna entra en «con más desaprobados».
        $this->assertSame([], $p['failsubjects']);
        $this->assertStringStartsWith('%PDF', sitereport::pdf($p));
        $x = new \local_alertatemprana\local\xlsx('t');
        sitereport::xlsx_sheets($x, $p);
        $this->assertStringStartsWith('PK', $x->content());
        $view = views::global_list('', 'failing2', 0);
        $this->assertSame(1, $view['total']);
        $this->assertTrue($view['panorama']['showfailed']);
        $this->assertTrue($view['rows'][0]['hasfailing']);
    }

    /**
     * Panorama: años con su jefe y brigadas sin guía, asignaturas con al menos 10 estudiantes; PDF y Excel se generan.
     */
    public function test_panorama_and_documents(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$catid, , , $today] = $this->setup_year();
        $empty = sitestats::panorama([]);
        $this->assertSame(0, $empty['date']);
        sitestats::run();
        $p = sitestats::panorama(views::latest_snapshots());
        $this->assertSame($today, $p['date']);
        $this->assertCount(1, $p['years']);
        $this->assertSame($catid, $p['years'][0]['id']);
        $this->assertSame('', $p['years'][0]['coordinator']);
        $this->assertSame(2, $p['years'][0]['noguide']);
        // El curso tiene 5 estudiantes, menos de los 10 mínimos: no entra en «con más riesgo».
        $this->assertSame([], $p['subjects']);
        $this->assertStringStartsWith('%PDF', sitereport::pdf($p));
        $this->assertStringStartsWith('%PDF', sitereport::pdf($empty));
    }

    /**
     * El año de una asignatura es la categoría de año que la contiene (aunque esté en una subcategoría); fuera de un año,
     * su propia categoría. El año con mayor porcentaje en riesgo se destaca solo si hay al menos dos para comparar.
     */
    public function test_course_year_and_riskiest_year(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $year = $gen->create_category(['name' => 'Primer Año']);
        $semester = $gen->create_category(['name' => 'Semestre 1', 'parent' => $year->id]);
        $other = $gen->create_category(['name' => 'Posgrado']);
        $gen->create_cohort(['contextid' => \context_coursecat::instance($year->id)->id, 'name' => 'Brigada 1']);
        $years = \local_alertatemprana\local\guides::cohort_categories();
        $this->assertSame('Primer Año', sitestats::course_year((int) $semester->id, $years));
        $this->assertSame('Primer Año', sitestats::course_year((int) $year->id, $years));
        $this->assertSame('Posgrado', sitestats::course_year((int) $other->id, $years));
        $this->assertSame('', sitestats::course_year(0, $years));

        $rows = [
            ['id' => 7, 'students' => 30, 'high' => 3, 'medium' => 3],
            ['id' => 8, 'students' => 10, 'high' => 2, 'medium' => 2],
            ['id' => 9, 'students' => 0, 'high' => 0, 'medium' => 0],
        ];
        $this->assertSame(8, sitestats::riskiest_year($rows));
        $this->assertSame(0, sitestats::riskiest_year([$rows[0], $rows[2]]));
        $this->assertSame(0, sitestats::riskiest_year([
            ['id' => 7, 'students' => 5, 'high' => 0, 'medium' => 0],
            ['id' => 8, 'students' => 5, 'high' => 0, 'medium' => 0],
        ]));
    }

    /**
     * Cada estudiante de la lista global lleva la dirección exacta de la lista (filtros y página) para volver a ella.
     */
    public function test_global_list_rows_carry_return_url(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$catid, , $users] = $this->setup_year();
        $base = new \moodle_url('/local/alertatemprana/mybrigades.php', ['tab' => 'all']);
        $ctx = views::global_list('', 'high', 0, $base, 'y' . $catid);
        $this->assertNotEmpty($ctx['rows']);
        $url = new \moodle_url($ctx['rows'][0]['url']);
        $back = new \moodle_url($url->get_param('returnurl'));
        $this->assertStringEndsWith('/local/alertatemprana/mybrigades.php', $back->get_path(false));
        $this->assertSame(['tab' => 'all', 'filter' => 'high', 'brigade' => 'y' . $catid], $back->params());
        $this->assertNotContains((string) $users[5], array_map(
            fn($r) => (new \moodle_url($r['url']))->get_param('userid'),
            $ctx['rows']
        ));
    }
}
