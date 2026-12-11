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
use local_alertatemprana\local\config;
use local_alertatemprana\local\helper;
use local_alertatemprana\local\snapshots;

/**
 * Pruebas del cálculo del riesgo y de su caché.
 *
 * @package    local_alertatemprana
 * @category   test
 * @covers     \local_alertatemprana\local\calculator
 * @covers     \local_alertatemprana\observer
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(calculator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
final class calculator_test extends \advanced_testcase {
    /** @var \stdClass Curso de prueba. */
    private \stdClass $course;

    /** @var \stdClass Estudiante activo y con buenas notas. */
    private \stdClass $good;

    /** @var \stdClass Estudiante que no entra y desaprueba. */
    private \stdClass $bad;

    /** @var \grade_item[] Evaluaciones manuales del curso. */
    private array $items = [];

    /**
     * Curso en marcha (semana 9 de 17) con dos estudiantes opuestos y cuatro evaluaciones calificadas.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        self::reset_config_cache();
        $now = time();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['startdate' => $now - 60 * DAYSECS, 'enddate' => $now + 60 * DAYSECS]);
        $this->good = $gen->create_user();
        $this->bad = $gen->create_user();
        foreach ([$this->good, $this->bad] as $user) {
            $gen->enrol_user($user->id, $this->course->id, 'student', 'manual', $now - 60 * DAYSECS);
        }
        for ($i = 1; $i <= 4; $i++) {
            $gi = $gen->create_grade_item(['courseid' => $this->course->id, 'itemtype' => 'manual',
                'itemname' => 'Evaluación ' . $i, 'grademax' => 100, 'gradepass' => 60]);
            $item = \grade_item::fetch(['id' => $gi->id]);
            $item->update_final_grade($this->good->id, 90, 'test');
            $item->update_final_grade($this->bad->id, 20, 'test');
            $this->items[] = $item;
        }
        // El bueno entra todos los días de los últimos 40; el malo, por última vez hace 30 días.
        for ($d = 0; $d < 40; $d++) {
            $this->log_access($this->good->id, $now - $d * DAYSECS - 600);
        }
        $this->log_access($this->bad->id, $now - 30 * DAYSECS);
        $this->set_lastaccess($this->good->id, $now - 600);
        $this->set_lastaccess($this->bad->id, $now - 30 * DAYSECS);
    }

    /**
     * Vacía la configuración guardada en memoria entre pruebas.
     */
    private static function reset_config_cache(): void {
        $prop = new \ReflectionProperty(config::class, 'loaded');
        $prop->setValue(null, []);
        // Brigadas y pesos guardados en memoria: otras pruebas reutilizan los mismos ids de curso.
        foreach ([local\brigades::class, local\gradeweights::class] as $class) {
            (new \ReflectionProperty($class, 'cache'))->setValue(null, []);
        }
    }

    /**
     * Registra un acceso del estudiante al curso en el registro estándar.
     *
     * @param int $userid
     * @param int $time
     */
    private function log_access(int $userid, int $time): void {
        global $DB;
        $context = \context_course::instance($this->course->id);
        $DB->insert_record('logstore_standard_log', (object) [
            'eventname' => '\\core\\event\\course_viewed', 'component' => 'core', 'action' => 'viewed', 'target' => 'course',
            'objecttable' => null, 'objectid' => null, 'crud' => 'r', 'edulevel' => 2, 'contextid' => $context->id,
            'contextlevel' => CONTEXT_COURSE, 'contextinstanceid' => $this->course->id, 'userid' => $userid,
            'courseid' => $this->course->id, 'relateduserid' => null, 'anonymous' => 0, 'other' => 'N;',
            'timecreated' => $time, 'origin' => 'web', 'ip' => '127.0.0.1', 'realuserid' => null,
        ]);
    }

    /**
     * Fija el último acceso del estudiante al curso.
     *
     * @param int $userid
     * @param int $time
     */
    private function set_lastaccess(int $userid, int $time): void {
        global $DB;
        $row = ['userid' => $userid, 'courseid' => $this->course->id, 'timeaccess' => $time];
        $DB->insert_record('user_lastaccess', (object) $row);
    }

    /**
     * El estudiante activo con buenas notas sale en riesgo bajo; el inactivo que desaprueba, en riesgo alto y con sus motivos.
     */
    public function test_levels_and_reasons(): void {
        $result = calculator::compute($this->course, config::get($this->course->id));
        $good = $result['users'][$this->good->id];
        $bad = $result['users'][$this->bad->id];

        $this->assertSame(calculator::LEVEL_LOW, (int) $good['level']);
        $this->assertSame(calculator::LEVEL_HIGH, (int) $bad['level']);
        $this->assertGreaterThan($good['score'], $bad['score']);
        $this->assertEqualsWithDelta(90, $good['gradeavg'], 0.01);
        $this->assertEqualsWithDelta(20, $bad['gradeavg'], 0.01);
        $this->assertArrayHasKey('inactivity', $bad['reasons']);
        $this->assertArrayHasKey('failures', $bad['reasons']);
        $this->assertArrayHasKey('performance', $bad['reasons']);
        $this->assertEmpty($good['reasons']);
    }

    /**
     * «Sin resultado» se cuenta sobre todas las evaluaciones aplicadas, también las que tienen nota: una sin nota entre
     * cinco es el 20 %, no el 100 %.
     */
    public function test_missed_counts_graded_items(): void {
        $gen = $this->getDataGenerator();
        $gi = $gen->create_grade_item(['courseid' => $this->course->id, 'itemtype' => 'manual',
            'itemname' => 'Evaluación 5', 'grademax' => 100, 'gradepass' => 60]);
        \grade_item::fetch(['id' => $gi->id])->update_final_grade($this->bad->id, 20, 'test');
        $result = calculator::compute($this->course, config::get($this->course->id));
        $missed = $result['users'][$this->good->id]['components']['missed'];
        $this->assertSame(1, $missed['data']['missed']);
        $this->assertSame(5, $missed['data']['total']);
        $this->assertLessThan(0.5, $missed['risk']);
    }

    /**
     * Las señales se suman: inactividad y una regla académica a la vez suben a alto; las dos académicas juntas, no.
     */
    public function test_combined_rules(): void {
        $cfg = config::get($this->course->id);
        $amberdays = (int) $cfg['inactive_amber'];
        // Solo desaprobadas (30 %): medio.
        [$score, $why] = calculator::apply_rules(10.0, 0, 70.0, 10, $cfg, 'running', 0.30, 3);
        $this->assertSame((float) $cfg['amber'], $score);
        $this->assertSame('failures', $why);
        // Desaprobadas y días sin entrar (en medio): alto, por varias señales.
        [$score, $why] = calculator::apply_rules(10.0, $amberdays, 70.0, 10, $cfg, 'running', 0.30, 3);
        $this->assertSame((float) $cfg['red'], $score);
        $this->assertSame('combined', $why);
        // Promedio bajo y desaprobadas (misma señal): sigue en medio.
        [$score, $why] = calculator::apply_rules(10.0, 0, 50.0, 10, $cfg, 'running', 0.30, 3);
        $this->assertSame((float) $cfg['amber'], $score);
        // Solo días sin entrar (en medio): medio.
        [$score, $why] = calculator::apply_rules(10.0, $amberdays, 90.0, 10, $cfg, 'running', 0.0, 0);
        $this->assertSame((float) $cfg['amber'], $score);
        $this->assertSame('inactivity', $why);
        // Con un puntaje propio ya alto no se toca.
        [$score, $why] = calculator::apply_rules(80.0, $amberdays, 70.0, 10, $cfg, 'running', 0.30, 3);
        $this->assertSame(80.0, $score);
        $this->assertNull($why);
    }

    /**
     * Calcular a un solo estudiante da lo mismo que su resultado dentro del cálculo del curso completo.
     */
    public function test_single_user_matches_course(): void {
        $cfg = config::get($this->course->id);
        $full = calculator::compute($this->course, $cfg);
        foreach ([$this->good->id, $this->bad->id] as $uid) {
            $one = calculator::compute($this->course, $cfg, null, [$uid]);
            $this->assertSame($full['users'][$uid]['score'], $one['users'][$uid]['score']);
            $this->assertSame($full['users'][$uid]['level'], $one['users'][$uid]['level']);
            $this->assertSame(json_encode($full['users'][$uid]['components']), json_encode($one['users'][$uid]['components']));
        }
    }

    /**
     * Un cambio de nota en el libro se refleja al momento, sin esperar a que caduque la caché.
     */
    public function test_grade_change_invalidates_cache(): void {
        // En PostgreSQL cada prueba va dentro de una transacción y los observadores externos esperarían a su fin.
        $this->preventResetByRollback();
        $before = calculator::get_course_result($this->course);
        $this->assertEqualsWithDelta(20, $before['users'][$this->bad->id]['gradeavg'], 0.01);

        $version = calculator::data_version((int) $this->course->id);

        $this->items[0]->update_final_grade($this->bad->id, 100, 'test');

        $fresh = calculator::compute($this->course, config::get($this->course->id));
        $this->assertEqualsWithDelta(40, $fresh['users'][$this->bad->id]['gradeavg'], 0.01, 'Cálculo directo');
        $this->assertNotSame($version, calculator::data_version((int) $this->course->id), 'La nota no cambió la versión');
        $after = calculator::get_course_result($this->course);
        $this->assertEqualsWithDelta(40, $after['users'][$this->bad->id]['gradeavg'], 0.01, 'Resultado guardado');
        $this->assertSame($fresh['users'][$this->bad->id]['score'], $after['users'][$this->bad->id]['score']);
    }

    /**
     * Sin cambios de datos, la segunda consulta reutiliza el cálculo guardado.
     */
    public function test_result_is_reused_while_data_does_not_change(): void {
        $first = calculator::get_course_result($this->course);
        $second = calculator::get_course_result($this->course);
        $this->assertSame($first['computed'], $second['computed']);
        $this->assertSame(json_encode($first['users']), json_encode($second['users']));
    }

    /**
     * En un curso con el plugin desactivado, un cambio de nota no hace ningún trabajo del plugin.
     */
    public function test_disabled_course_is_left_alone(): void {
        $this->setAdminUser();
        config::set_enabled((int) $this->course->id, false);
        self::reset_config_cache();
        $version = calculator::data_version((int) $this->course->id);

        $this->items[1]->update_final_grade($this->bad->id, 55, 'test');

        $this->assertSame($version, calculator::data_version((int) $this->course->id));
    }

    /**
     * El puntaje de una fecha pasada coincide con el recálculo directo y se reutiliza.
     */
    public function test_past_score_matches_direct_computation(): void {
        $cfg = config::get($this->course->id);
        $asof = usergetmidnight(time() - 14 * DAYSECS) + DAYSECS - 1;
        $direct = calculator::compute($this->course, $cfg, $asof, [$this->bad->id])['users'][$this->bad->id]['score'];
        $this->assertSame($direct, calculator::past_score($this->course, $cfg, $this->bad->id, $asof));
        $this->assertSame($direct, calculator::past_score($this->course, $cfg, $this->bad->id, $asof));
    }

    /**
     * Curso terminado cuyas clases acabaron un mes antes de la fecha de fin: se calcula cuando terminó la actividad (la
     * mediana del último acceso), así que quien dejó de entrar con el fin de las clases no sale en rojo por inactividad;
     * quien dejó de entrar mucho antes que sus compañeros, sí. Con poca diferencia o pocos estudiantes, no se mueve.
     */
    public function test_activity_end_of_ended_course(): void {
        $now = time();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['startdate' => $now - 150 * DAYSECS, 'enddate' => $now - 10 * DAYSECS]);
        $context = \context_course::instance($course->id);
        $classesend = $now - 40 * DAYSECS;
        $users = [];
        for ($i = 0; $i < 6; $i++) {
            $u = $gen->create_user();
            $gen->enrol_user($u->id, $course->id, 'student', 'manual', $now - 150 * DAYSECS);
            $users[] = $u;
            // Todos entran casi a diario hasta el fin de las clases, salvo el último, que lo deja 30 días antes.
            $last = $i === 5 ? $classesend - 30 * DAYSECS : $classesend;
            for ($d = 0; $d < 60; $d++) {
                $this->log_course_access((int) $course->id, $context->id, (int) $u->id, $last - $d * DAYSECS);
            }
        }
        $cfg = config::get($course->id);
        $ids = array_column($users, 'id');
        $timeline = calculator::timeline($course, $cfg, $now);
        $end = calculator::activity_end(get_course($course->id), $timeline, $ids);
        $this->assertSame(usergetmidnight($classesend) + DAYSECS - 1, $end);

        $result = calculator::compute(get_course($course->id), $cfg);
        $this->assertSame($end, $result['meta']['timeline']['activityend']);
        $this->assertSame($end, $result['meta']['asof']);
        $this->assertSame(0, $result['users'][$users[0]->id]['components']['inactivity']['data']['days']);
        $this->assertSame(30, $result['users'][$users[5]->id]['components']['inactivity']['data']['days']);

        // Pocos estudiantes con acceso: no se mueve.
        $this->assertNull(calculator::activity_end(get_course($course->id), $timeline, [$users[0]->id, $users[1]->id]));
        // Las clases llegan casi hasta el fin (menos de 7 días): no se mueve.
        $near = clone $course;
        $near->enddate = $classesend + 3 * DAYSECS;
        $this->assertNull(calculator::activity_end($near, calculator::timeline($near, $cfg, $now), $ids));
    }

    /**
     * Registra un acceso a otro curso.
     *
     * @param int $courseid
     * @param int $contextid
     * @param int $userid
     * @param int $time
     */
    private function log_course_access(int $courseid, int $contextid, int $userid, int $time): void {
        global $DB;
        $DB->insert_record('logstore_standard_log', (object) [
            'eventname' => '\core\event\course_viewed', 'component' => 'core', 'action' => 'viewed', 'target' => 'course',
            'objecttable' => null, 'objectid' => null, 'crud' => 'r', 'edulevel' => 2, 'contextid' => $contextid,
            'contextlevel' => CONTEXT_COURSE, 'contextinstanceid' => $courseid, 'userid' => $userid,
            'courseid' => $courseid, 'relateduserid' => null, 'anonymous' => 0, 'other' => 'N;',
            'timecreated' => $time, 'origin' => 'web', 'ip' => '127.0.0.1', 'realuserid' => null,
        ]);
    }

    /**
     * La inactividad sola llega como máximo a riesgo medio (con el ajuste por defecto): al riesgo alto llega con una señal
     * académica a la vez (regla combinada) o con el doble de días; sin el ajuste, con los días de riesgo alto.
     */
    public function test_inactivity_alone_caps_at_medium(): void {
        $cfg = config::get($this->course->id);
        $this->assertTrue((bool) $cfg['inactivecap']);
        $red = (int) $cfg['inactive_red'];
        // Va bien en las notas: los días sin entrar dan medio; el doble, alto.
        $this->assertSame(['inactivity' => (int) $cfg['amber']], calculator::triggered_rules($red + 1, 90.0, 4, $cfg));
        $this->assertSame(['inactivity' => (int) $cfg['red']], calculator::triggered_rules(2 * $red, 90.0, 4, $cfg));
        [$score, $why] = calculator::apply_rules(10.0, $red + 1, 90.0, 4, $cfg);
        $this->assertSame((float) $cfg['amber'], $score);
        $this->assertSame('inactivity', $why);
        // Con notas por debajo del aprobado, la combinada lo sube a alto.
        [$score, $why] = calculator::apply_rules(10.0, $red + 1, 40.0, 4, $cfg);
        $this->assertSame((float) $cfg['red'], $score);
        $this->assertSame('combined', $why);
        // Sin el ajuste (cursos en línea), los días de riesgo alto bastan.
        $cfg['inactivecap'] = false;
        $this->assertSame(['inactivity' => (int) $cfg['red']], calculator::triggered_rules($red + 1, 90.0, 4, $cfg));
    }

    /**
     * Sin notas ni tareas vencidas en la asignatura, el puntaje (que solo mide la actividad) no pasa de riesgo medio, salvo
     * que la regla de inactividad lo suba a alto (el doble de días). Con alguna señal académica, o sin el ajuste, no cambia.
     */
    public function test_activity_only_caps_score(): void {
        $cfg = config::get($this->course->id);
        $red = (int) $cfg['red'];
        $none = ['risk' => null, 'data' => []];
        $activity = ['inactivity' => ['risk' => 1.0], 'gradeperf' => $none, 'gradefail' => $none, 'missed' => $none,
            'assign' => $none];
        $amber = ['inactivity' => (int) $cfg['amber']];
        $this->assertSame([(float) ($red - 1), 'activityonly'], calculator::cap_activity_only(
            100.0,
            'inactivity',
            $activity,
            $amber,
            $cfg
        ));
        // Ya en riesgo medio o bajo: no cambia.
        $this->assertSame([40.0, null], calculator::cap_activity_only(40.0, null, $activity, [], $cfg));
        // El doble de días sin entrar: la regla lo sube a alto.
        $this->assertSame([(float) $red, 'inactivity'], calculator::cap_activity_only(
            (float) $red,
            'inactivity',
            $activity,
            ['inactivity' => $red],
            $cfg
        ));
        // Con una nota: el puntaje mide algo más que la actividad.
        $graded = ['gradeperf' => ['risk' => 0.2]] + $activity;
        $this->assertSame([100.0, null], calculator::cap_activity_only(100.0, null, $graded, [], $cfg));
        // Sin el ajuste (cursos en línea): no se limita.
        $cfg['inactivecap'] = false;
        $this->assertSame([100.0, null], calculator::cap_activity_only(100.0, null, $activity, [], $cfg));
    }

    /**
     * Asignatura sin evaluaciones en Moodle (libro vacío, sin tareas con fecha): no se calcula el riesgo, aunque nadie
     * entre, y queda en la lista de la dirección; en cuanto tiene una evaluación, se calcula y sale de la lista.
     */
    public function test_course_without_assessments_is_not_scored(): void {
        $now = time();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['startdate' => $now - 90 * DAYSECS, 'enddate' => $now + 60 * DAYSECS]);
        $users = [];
        for ($i = 0; $i < 3; $i++) {
            $u = $gen->create_user();
            $gen->enrol_user($u->id, $course->id, 'student', 'manual', $now - 90 * DAYSECS);
            $users[] = $u;
        }
        $course = get_course($course->id);
        $result = calculator::get_course_result($course, true);
        $this->assertTrue($result['meta']['noevals']);
        $this->assertTrue($result['meta']['timeline']['noevals']);
        foreach ($users as $u) {
            $r = $result['users'][$u->id];
            $this->assertNull($r['score']);
            $this->assertSame(calculator::LEVEL_NONE, $r['level']);
            $this->assertSame([], $r['reasons']);
            $this->assertNotEmpty(helper::level_note($r));
        }
        $this->assertArrayHasKey((int) $course->id, calculator::noevals_courses());
        // Tampoco se guarda en la instantánea del día (no cuenta en el panorama de la dirección).
        $this->assertSame(0, snapshots::take($course));

        // Con una evaluación (aún sin notas) se calcula: quien lleva 20 días sin entrar (más que los de riesgo alto, menos
        // que el doble) queda en riesgo medio, por la actividad sola.
        $this->log_course_access(
            (int) $course->id,
            \context_course::instance($course->id)->id,
            (int) $users[0]->id,
            $now - 20 * DAYSECS
        );
        $gen->create_grade_item(['courseid' => $course->id, 'itemtype' => 'manual', 'itemname' => 'Seminario 1',
            'grademax' => 5, 'grademin' => 0]);
        $result = calculator::get_course_result($course, true);
        $this->assertFalse($result['meta']['noevals']);
        $r = $result['users'][$users[0]->id];
        $this->assertSame(calculator::LEVEL_MEDIUM, $r['level']);
        $this->assertSame('activityonly', $r['forced']);
        $this->assertArrayNotHasKey((int) $course->id, calculator::noevals_courses());
    }
}
