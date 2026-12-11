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

use local_alertatemprana\local\expedientes;
use local_alertatemprana\local\history;

/**
 * Historial del estudiante: se guarda al terminar el curso y antes de reiniciarlo o borrarlo, y sobrevive a ambos.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\history
 */
#[\PHPUnit\Framework\Attributes\CoversClass(history::class)]
final class history_test extends \advanced_testcase {
    /**
     * Curso terminado hace 10 días, con dos evaluaciones de 10 puntos: A con 4 en ambas (desaprobada) y expediente; B con 9
     * y 8 (aprobada).
     *
     * @return array [course, a, b]
     */
    private function setup_course(): array {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        // La configuración de los cursos queda en memoria por id, y los ids se repiten entre pruebas.
        (new \ReflectionProperty(\local_alertatemprana\local\config::class, 'loaded'))->setValue(null, []);
        $gen = $this->getDataGenerator();
        $now = time();
        $course = $gen->create_course(['startdate' => $now - 120 * DAYSECS, 'enddate' => $now - 10 * DAYSECS,
            'shortname' => 'BIO-H', 'fullname' => 'Bioestadística (historial)']);
        // Matriculados desde el inicio del curso (en un curso terminado no cuentan las matrículas posteriores a su fin).
        $a = $gen->create_user();
        $b = $gen->create_user();
        foreach ([$a, $b] as $u) {
            $gen->enrol_user($u->id, $course->id, 'student', 'manual', $now - 120 * DAYSECS);
        }
        $i1 = new \grade_item($gen->create_grade_item(['courseid' => $course->id, 'grademax' => 10]), false);
        $i2 = new \grade_item($gen->create_grade_item(['courseid' => $course->id, 'grademax' => 10]), false);
        $i1->update_final_grade($a->id, 4, 'test');
        $i2->update_final_grade($a->id, 4, 'test');
        $i1->update_final_grade($b->id, 9, 'test');
        $i2->update_final_grade($b->id, 8, 'test');
        grade_regrade_final_grades($course->id);
        // Las notas se ponen hoy, después del fin del curso (como un examen final calificado tarde): el historial las cuenta.
        expedientes::save((int) $course->id, (int) $a->id, ['notes' => 'Plan de recuperación']);
        return [get_course($course->id), $a, $b];
    }

    /**
     * La noche después del fin del curso se guarda el cierre de cada estudiante, con su expediente archivado.
     */
    public function test_nightly_captures_ended_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $a, $b] = $this->setup_course();
        $this->assertSame(2, history::nightly($course));
        $ha = history::for_user((int) $a->id)[0];
        $this->assertSame('BIO-H', $ha->shortname);
        $this->assertSame(0, (int) $ha->passed);
        $this->assertSame(2, (int) $ha->evalsfailed);
        $this->assertSame(2, (int) $ha->evalstotal);
        $this->assertNotNull($ha->expcode);
        $doc = history::archived_document((int) $ha->id, (int) $a->id);
        $this->assertSame('Plan de recuperación', $doc['notes']);
        // Solo el dueño de la fila.
        $this->assertNull(history::archived_document((int) $ha->id, (int) $b->id));
        $this->assertStringStartsWith('%PDF', \local_alertatemprana\local\expediente_export::pdf($doc));
        $hb = history::for_user((int) $b->id)[0];
        $this->assertSame(1, (int) $hb->passed);
        $this->assertNull($hb->expcode);
        // Antecedentes: A tiene una asignatura desaprobada y un expediente; B, ninguno.
        $ante = history::antecedents([(int) $a->id, (int) $b->id]);
        $this->assertSame(['failed' => 1, 'exp' => 1], $ante[(int) $a->id]);
        $this->assertArrayNotHasKey((int) $b->id, $ante);
        // Quien no ve notas: solo cuenta el expediente.
        $this->assertSame(['failed' => 0, 'exp' => 1], history::antecedents([(int) $a->id], false)[(int) $a->id]);
        // Una segunda noche actualiza, no duplica.
        history::nightly($course);
        $this->assertCount(1, history::for_user((int) $a->id));
    }

    /**
     * Un curso que aún no termina no se guarda; uno terminado hace mucho y ya guardado no se vuelve a calcular.
     */
    public function test_nightly_only_when_it_applies(): void {
        global $DB;
        $this->resetAfterTest();
        [$course] = $this->setup_course();
        $running = clone $course;
        $running->enddate = time() + 30 * DAYSECS;
        $this->assertSame(0, history::nightly($running));
        $this->assertSame(2, history::nightly($course));
        $old = clone $course;
        $old->enddate = time() - (history::REFRESH_DAYS + 5) * DAYSECS;
        $DB->update_record('course', (object) ['id' => $course->id, 'enddate' => $old->enddate]);
        $this->assertSame(0, history::nightly($old));
    }

    /**
     * Al reiniciar el curso (con borrado de calificaciones) el cierre queda guardado antes de que Moodle borre las notas, y
     * ya no cambia aunque la tarea vuelva a pasar.
     */
    public function test_reset_keeps_history(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $a] = $this->setup_course();
        reset_course_userdata((object) ['id' => $course->id, 'reset_gradebook_grades' => 1, 'reset_start_date' => 0]);
        $ha = history::for_user((int) $a->id);
        $this->assertCount(1, $ha);
        $this->assertSame(1, (int) $ha[0]->closed);
        $this->assertSame(2, (int) $ha[0]->evalsfailed);
        // El expediente del curso se borró con el nuevo ciclo, pero sigue archivado en el historial.
        $this->assertFalse($DB->record_exists('local_alertatemprana_exp', ['courseid' => $course->id]));
        $this->assertNotNull(history::archived_document((int) $ha[0]->id, (int) $a->id));
        // La noche siguiente no lo pisa con las notas ya borradas.
        history::nightly(get_course($course->id));
        $this->assertSame(2, (int) history::for_user((int) $a->id)[0]->evalsfailed);
    }

    /**
     * Al borrar el curso, el historial de sus estudiantes se conserva; al borrar al usuario, se borra el suyo.
     */
    public function test_course_and_user_deletion(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $a, $b] = $this->setup_course();
        delete_course($course, false);
        $this->assertCount(1, history::for_user((int) $a->id));
        $this->assertSame('Bioestadística (historial)', history::for_user((int) $a->id)[0]->fullname);
        delete_user($a);
        $this->assertCount(0, history::for_user((int) $a->id));
        $this->assertCount(1, history::for_user((int) $b->id));
    }

    /**
     * El plazo de «Conservar historial» borra lo más antiguo; 0 lo conserva todo.
     */
    public function test_purge_old(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $a] = $this->setup_course();
        history::nightly($course);
        $DB->set_field('local_alertatemprana_hist', 'cycleend', time() - 3 * 365 * DAYSECS, ['userid' => $a->id]);
        history::purge_old();
        $this->assertCount(1, history::for_user((int) $a->id));
        set_config('historyyears', 2, 'local_alertatemprana');
        history::purge_old();
        $this->assertCount(0, history::for_user((int) $a->id));
    }

    /**
     * Correr la fecha de inicio un mes o más en los ajustes del curso empieza un ciclo nuevo: antes de borrar los datos del
     * plugin, el ciclo que termina pasa al historial con su propia fecha de inicio y su expediente.
     */
    public function test_new_cycle_by_start_date_keeps_history(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $a] = $this->setup_course();
        $oldstart = (int) $course->startdate;
        \local_alertatemprana\local\cycle::recorded((int) $course->id);
        $data = (object) ['id' => $course->id, 'startdate' => time() + 30 * DAYSECS, 'enddate' => time() + 150 * DAYSECS];
        update_course($data);
        $this->assertFalse($DB->record_exists('local_alertatemprana_exp', ['courseid' => $course->id]));
        $ha = history::for_user((int) $a->id);
        $this->assertCount(1, $ha);
        $this->assertSame($oldstart, (int) $ha[0]->cyclestart);
        $this->assertSame(1, (int) $ha[0]->closed);
        $this->assertSame(0, (int) $ha[0]->passed);
        $this->assertNotNull(history::archived_document((int) $ha[0]->id, (int) $a->id));
    }

    /**
     * El botón «Nuevo ciclo» (cuando el reinicio automático está apagado) también guarda el cierre antes de borrar.
     */
    public function test_new_cycle_button_keeps_history(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $a, $b] = $this->setup_course();
        \local_alertatemprana\local\cycle::recorded((int) $course->id);
        $DB->update_record('course', (object) ['id' => $course->id, 'startdate' => time() + 30 * DAYSECS,
            'enddate' => time() + 150 * DAYSECS]);
        \local_alertatemprana\local\cycle::purge((int) $course->id);
        $this->assertCount(1, history::for_user((int) $a->id));
        $this->assertSame(1, (int) history::for_user((int) $b->id)[0]->passed);
    }

    /**
     * «Repite la asignatura»: quien la desaprobó en un ciclo anterior del mismo curso reutilizado, de un curso con el mismo
     * número ID o con el mismo nombre en el mismo año; no quien la aprobó, ni por un ciclo actual.
     */
    public function test_repeats(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $a, $b] = $this->setup_course();
        update_course((object) ['id' => $course->id, 'idnumber' => 'MED-BIO']);
        history::nightly(get_course($course->id));
        // El ciclo actual no cuenta como repetir.
        $this->assertSame([], history::repeats(get_course($course->id), [(int) $a->id]));
        // Mismo curso, ciclo nuevo.
        \local_alertatemprana\local\cycle::recorded((int) $course->id);
        update_course((object) ['id' => $course->id, 'startdate' => time() + 30 * DAYSECS, 'enddate' => time() + 150 * DAYSECS]);
        $reused = get_course($course->id);
        $r = history::repeats($reused, [(int) $a->id, (int) $b->id]);
        $this->assertArrayHasKey((int) $a->id, $r);
        $this->assertArrayNotHasKey((int) $b->id, $r);
        $this->assertStringContainsString(history::for_user((int) $a->id)[0]->period, $r[(int) $a->id]);
        // El curso viejo se retira y se crea uno nuevo con el mismo número ID (Moodle no admite dos a la vez) y otro nombre.
        delete_course($course, false);
        $gen = $this->getDataGenerator();
        $next = $gen->create_course(['idnumber' => 'MED-BIO-2', 'shortname' => 'BIO-H2', 'fullname' => 'Otra',
            'startdate' => time() + 200 * DAYSECS]);
        $this->assertSame([], history::repeats(get_course($next->id), [(int) $a->id]));
        update_course((object) ['id' => $next->id, 'idnumber' => 'MED-BIO']);
        $this->assertArrayHasKey((int) $a->id, history::repeats(get_course($next->id), [(int) $a->id]));
        // Sin número ID: mismo nombre completo (en el mismo año).
        $byname = $gen->create_course(['shortname' => 'BIO-H3', 'fullname' => 'Bioestadística (historial)',
            'startdate' => time() + 200 * DAYSECS]);
        $this->assertArrayHasKey((int) $a->id, history::repeats(get_course($byname->id), [(int) $a->id]));
    }
}
