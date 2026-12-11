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

use local_alertatemprana\local\coursetotals;

/**
 * Total del curso: leído como lo muestra el libro de calificaciones (sobre lo calificado hasta hoy).
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\coursetotals
 */
#[\PHPUnit\Framework\Attributes\CoversClass(coursetotals::class)]
final class coursetotals_test extends \advanced_testcase {
    /**
     * Curso con agregación «Natural» (la de por defecto) y dos evaluaciones de 10 puntos.
     *
     * @return array [course, a (solo calificada la primera, 4 de 10), b (9 y 8)]
     */
    private function setup_course(): array {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $a = $gen->create_and_enrol($course, 'student');
        $b = $gen->create_and_enrol($course, 'student');
        $i1 = new \grade_item($gen->create_grade_item(['courseid' => $course->id, 'grademax' => 10]), false);
        $i2 = new \grade_item($gen->create_grade_item(['courseid' => $course->id, 'grademax' => 10]), false);
        $i1->update_final_grade($a->id, 4, 'test');
        $i1->update_final_grade($b->id, 9, 'test');
        $i2->update_final_grade($b->id, 8, 'test');
        grade_regrade_final_grades($course->id);
        return [$course, $a, $b];
    }

    /**
     * El porcentaje es sobre lo calificado para cada estudiante, no sobre el máximo del curso.
     */
    public function test_natural_over_graded(): void {
        $this->resetAfterTest();
        [$course, $a, $b] = $this->setup_course();
        $t = coursetotals::bulk($course->id, [$a->id, $b->id], 60);
        // Sobre el máximo del curso (20) serían 20 %; sobre lo calificado (10), 40 %.
        $this->assertEqualsWithDelta(40, $t[$a->id]['pct'], 0.01);
        $this->assertTrue($t[$a->id]['failing']);
        $this->assertFalse($t[$a->id]['final']);
        $this->assertEqualsWithDelta(85, $t[$b->id]['pct'], 0.01);
        $this->assertFalse($t[$b->id]['failing']);
        $this->assertSame(get_string('total_pct', 'local_alertatemprana', 40), $t[$a->id]['text']);
    }

    /**
     * La «calificación para aprobar» del total manda sobre el porcentaje del plugin.
     */
    public function test_gradepass(): void {
        $this->resetAfterTest();
        [$course, $a] = $this->setup_course();
        $item = \grade_item::fetch_course_item($course->id);
        $item->gradepass = 7;
        $item->update();
        // 7 de 20 = 35 %: el 40 % del estudiante A ya aprueba, aunque el plugin pida un 60 %.
        $t = coursetotals::bulk($course->id, [$a->id], 60);
        $this->assertEqualsWithDelta(35, $t[$a->id]['passpct'], 0.01);
        $this->assertFalse($t[$a->id]['failing']);
    }

    /**
     * Un total oculto no se tiene en cuenta (el estudiante todavía no lo ve).
     */
    public function test_hidden_total(): void {
        $this->resetAfterTest();
        [$course, $a] = $this->setup_course();
        $item = \grade_item::fetch_course_item($course->id);
        $item->set_hidden(1);
        $this->assertSame([], coursetotals::bulk($course->id, [$a->id], 60));
    }

    /**
     * Un total pendiente de recalcular no se usa: el guardado puede ser viejo.
     */
    public function test_needsupdate(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $a] = $this->setup_course();
        $item = \grade_item::fetch_course_item($course->id);
        $DB->set_field('grade_items', 'needsupdate', 1, ['id' => $item->id]);
        $this->assertSame([], coursetotals::bulk($course->id, [$a->id], 60));
    }

    /**
     * Quien tiene una nota oculta no tiene total (no lo ve como está guardado), salvo la nota final del profesor.
     */
    public function test_hidden_grade(): void {
        $this->resetAfterTest();
        [$course, $a, $b] = $this->setup_course();
        $items = \grade_item::fetch_all(['courseid' => $course->id, 'itemtype' => 'manual']);
        $first = reset($items);
        $grade = \grade_grade::fetch(['itemid' => $first->id, 'userid' => $a->id]);
        $grade->set_hidden(1);
        $info = null;
        $t = coursetotals::bulk($course->id, [$a->id, $b->id], 60, $info);
        $this->assertArrayNotHasKey($a->id, $t);
        $this->assertArrayHasKey($b->id, $t);
        // Se dice cuántos quedaron sin total.
        $this->assertSame(['pending' => '', 'hidden' => 1, 'nopass' => false], $info);
        // Si el curso muestra el total real (con las notas ocultas), ese es el que ve el estudiante: cuenta.
        grade_set_setting($course->id, 'report_user_showtotalsifcontainhidden', GRADE_REPORT_SHOW_REAL_TOTAL_IF_CONTAINS_HIDDEN);
        $this->assertArrayHasKey($a->id, coursetotals::bulk($course->id, [$a->id], 60));
        grade_set_setting($course->id, 'report_user_showtotalsifcontainhidden', GRADE_REPORT_HIDE_TOTAL_IF_CONTAINS_HIDDEN);
        \grade_item::fetch_course_item($course->id)->update_final_grade($a->id, 5, 'test');
        $this->assertTrue(coursetotals::bulk($course->id, [$a->id], 60)[$a->id]['final']);
    }

    /**
     * Un libro que Moodle no puede recalcular (fórmula con un elemento que no existe): la tarea lo recuerda, la pantalla
     * dice «error» en vez de «pendiente», y se olvida cuando el libro vuelve a estar bien.
     */
    public function test_regrade_error(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $a] = $this->setup_course();
        $this->assertSame(['done' => false, 'errors' => []], coursetotals::regrade_if_needed($course->id));
        $calc = new \grade_item($this->getDataGenerator()->create_grade_item(['courseid' => $course->id]), false);
        $DB->set_field('grade_items', 'calculation', '=##gi999999##', ['id' => $calc->id]);
        $DB->set_field('grade_items', 'needsupdate', 1, ['courseid' => $course->id]);
        $r = coursetotals::regrade_if_needed($course->id);
        $this->assertTrue($r['done']);
        $this->assertNotEmpty($r['errors']);
        $this->assertTrue(coursetotals::regrade_failed($course->id));
        $info = null;
        $this->assertSame([], coursetotals::bulk($course->id, [$a->id], 60, $info));
        $this->assertSame('error', $info['pending']);
        // Corregido el libro, la siguiente noche lo recalcula y se olvida el error.
        $DB->set_field('grade_items', 'calculation', null, ['id' => $calc->id]);
        $DB->set_field('grade_items', 'needsupdate', 1, ['courseid' => $course->id]);
        $this->assertSame([], coursetotals::regrade_if_needed($course->id)['errors']);
        $this->assertFalse(coursetotals::regrade_failed($course->id));
    }

    /**
     * La nota final que el profesor pone a mano en el total se marca como final.
     */
    public function test_final_grade(): void {
        $this->resetAfterTest();
        [$course, , $b] = $this->setup_course();
        $item = \grade_item::fetch_course_item($course->id);
        $item->update_final_grade($b->id, 5, 'test');
        $t = coursetotals::bulk($course->id, [$b->id], 60);
        $this->assertTrue($t[$b->id]['final']);
        $this->assertTrue($t[$b->id]['failing']);
    }

    /**
     * Resumen para la instantánea: evaluaciones desaprobadas y total desaprobado (solo con 2 evaluaciones calificadas).
     */
    public function test_failed_summary(): void {
        $this->resetAfterTest();
        [$course, $a, $b] = $this->setup_course();
        $data = \local_alertatemprana\local\calculator::get_course_result(get_course($course->id), true);
        $s = coursetotals::failed_summary($course->id, $data, [$a->id, $b->id], 60);
        // La nota final entera se muestra sin decimales.
        $five = (object) ['grademin' => 0, 'grademax' => 5];
        $this->assertStringContainsString(format_float(3, 0) . ' ', coursetotals::text(60, $five, true));
        $this->assertStringContainsString(format_float(3, 1), coursetotals::text(60, $five));
        // A: una evaluación (4 de 10) desaprobada; con una sola, sin total.
        $this->assertSame(['failedevals' => 1, 'totalfailing' => null], $s[$a->id]);
        // B: 9 y 8, aprobado.
        $this->assertSame(['failedevals' => 0, 'totalfailing' => 0], $s[$b->id]);
    }

    /**
     * Con un total corto (como 0 a 5) se muestra en su escala; si no, en porcentaje.
     */
    public function test_text(): void {
        $this->resetAfterTest();
        $five = (object) ['grademin' => 0, 'grademax' => 5];
        $expected = get_string('total_scale', 'local_alertatemprana', (object) ['value' => format_float(2.6, 1),
            'max' => format_float(5, 0)]);
        $this->assertSame($expected, coursetotals::text(52, $five));
        $hundred = (object) ['grademin' => 0, 'grademax' => 100];
        $this->assertSame(get_string('total_pct', 'local_alertatemprana', 52), coursetotals::text(52, $hundred));
    }

    /**
     * Escala de 2 a 5 sin «Calificación para aprobar» en el total: se toma la de las evaluaciones (3), no el 60 % del
     * recorrido (3,8). Si las evaluaciones no coinciden, el total no se usa; si el total la tiene, manda la suya.
     */
    public function test_pass_on_two_to_five_scale(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $a = $gen->create_and_enrol($course, 'student');
        $b = $gen->create_and_enrol($course, 'student');
        $cat = \grade_category::fetch_course_category($course->id);
        $cat->aggregation = GRADE_AGGREGATE_MEAN;
        $cat->update();
        $items = [];
        foreach ([1, 2] as $n) {
            $items[] = new \grade_item($gen->create_grade_item(['courseid' => $course->id, 'itemname' => 'Seminario ' . $n,
                'grademin' => 2, 'grademax' => 5, 'gradepass' => 3]), false);
        }
        $total = \grade_item::fetch_course_item($course->id);
        $total->grademin = 2;
        $total->grademax = 5;
        $total->update();
        // A: 3 y 3 (aprueba con 3,0); B: 2 y 3 (2,5, desaprueba).
        $items[0]->update_final_grade($a->id, 3, 'test');
        $items[1]->update_final_grade($a->id, 3, 'test');
        $items[0]->update_final_grade($b->id, 2, 'test');
        $items[1]->update_final_grade($b->id, 3, 'test');
        grade_regrade_final_grades($course->id);

        $t = coursetotals::bulk($course->id, [$a->id, $b->id], 60, $info);
        $this->assertFalse($info['nopass']);
        $this->assertFalse($t[$a->id]['failing']);
        $this->assertTrue($t[$b->id]['failing']);
        $this->assertSame(format_float(3, 1), $t[$a->id]['passtext']);

        // Las evaluaciones no coinciden en el aprobado: no se sabe, y el total no se usa (ni aprobado ni desaprobado).
        $items[1]->gradepass = 4;
        $items[1]->update();
        grade_regrade_final_grades($course->id);
        $this->assertNull(coursetotals::deduced_pass($course->id, 2, 5));
        $this->assertSame([], coursetotals::bulk($course->id, [$a->id, $b->id], 60, $info));
        $this->assertTrue($info['nopass']);

        // Con «Calificación para aprobar» en el total, manda la suya.
        $total = \grade_item::fetch_course_item($course->id);
        $total->gradepass = 3;
        $total->update();
        $t = coursetotals::bulk($course->id, [$a->id, $b->id], 60, $info);
        $this->assertFalse($t[$a->id]['failing']);
        $this->assertTrue($t[$b->id]['failing']);
    }
}
