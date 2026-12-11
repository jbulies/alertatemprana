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

namespace local_alertatemprana\local;

/**
 * Motor de cálculo del riesgo académico.
 *
 * Cada estudiante recibe un puntaje de 0 a 100 que es la media ponderada de ocho indicadores
 * explicables (cada uno entre 0 = sin riesgo y 1 = riesgo máximo). Los indicadores sin datos
 * suficientes se omiten y los pesos restantes se renormalizan. Todo se puede calcular "como si"
 * fuera una fecha pasada ($asof), lo que permite validar el modelo contra resultados ya conocidos.
 *
 * Las evaluaciones tienen en cuenta TODO el libro de calificaciones del curso: cuestionarios (por intentos),
 * tareas, exámenes y evaluaciones manuales (por ejemplo, las de clases presenciales) y otras actividades calificadas.
 * El cálculo también usa las fechas de inicio y fin del curso (semana actual, fase inicial, curso terminado).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calculator {
    /** @var string[] Indicadores académicos (notas y entregas); los demás miden la actividad. */
    public const ACADEMIC = ['gradeperf', 'gradefail', 'missed', 'assign'];

    /** @var string Ajuste del plugin con las asignaturas en marcha sin evaluaciones en Moodle (JSON courseid => fecha). */
    public const NOEVALS = 'noevalcourses';

    /** @var int Días antes del fin a partir de los que el fin real de la actividad mueve el cálculo de un curso terminado. */
    public const ACTIVITYGAP = 7;

    /** @var int Estudiantes que entraron al curso, como mínimo, para calcular el fin real de la actividad. */
    public const ACTIVITYMIN = 5;

    /** @var int Sin datos suficientes. */
    public const LEVEL_NONE = 0;
    /** @var int Riesgo bajo (verde). */
    public const LEVEL_LOW = 1;
    /** @var int Riesgo medio (amarillo). */
    public const LEVEL_MEDIUM = 2;
    /** @var int Riesgo alto (rojo). */
    public const LEVEL_HIGH = 3;

    /**
     * Resultado calculado y guardado en caché. Se recalcula en cuanto cambian los datos del curso (calificaciones,
     * entregas, intentos, matrículas, actividades o ajustes), al pulsar Actualizar o, para la actividad, cada 30 minutos.
     *
     * @param \stdClass $course
     * @param bool $refresh Forzar recálculo.
     * @return array ['users', 'meta', 'students', 'computed']
     */
    public static function get_course_result(\stdClass $course, bool $refresh = false): array {
        $cfg = config::get($course->id);
        $cache = self::results_cache($course, $cfg);
        $key = 'course' . $course->id;
        // La huella se toma antes de calcular: si los datos cambian durante el cálculo, el resultado no se reutiliza.
        $hash = self::cache_hash($course, $cfg);
        if (!$refresh) {
            $cached = $cache->get($key);
            if (is_array($cached) && ($cached['hash'] ?? '') === $hash) {
                return $cached['data'];
            }
        }
        $data = self::compute($course, $cfg);
        $data['computed'] = time();
        $cache->set($key, ['hash' => $hash, 'data' => $data]);
        $phase = $data['meta']['timeline']['phase'] ?? '';
        self::remember_noevals(
            (int) $course->id,
            !empty($data['meta']['noevals']) && !empty($data['students']) && in_array($phase, ['initial', 'running'], true)
        );
        return $data;
    }

    /**
     * Asignaturas en marcha sin evaluaciones en Moodle, según su último cálculo (la lista de la dirección).
     *
     * @return int[] courseid => fecha en que se detectó
     */
    public static function noevals_courses(): array {
        $list = json_decode((string) get_config('local_alertatemprana', self::NOEVALS), true);
        return is_array($list) ? array_map('intval', $list) : [];
    }

    /**
     * Recuerda (u olvida) que una asignatura no tiene evaluaciones en Moodle. Solo escribe si cambia.
     *
     * @param int $courseid
     * @param bool $noevals
     */
    public static function remember_noevals(int $courseid, bool $noevals): void {
        $list = self::noevals_courses();
        if ($noevals === isset($list[$courseid])) {
            return;
        }
        if ($noevals) {
            $list[$courseid] = time();
        } else {
            unset($list[$courseid]);
        }
        set_config(self::NOEVALS, $list ? json_encode($list) : null, 'local_alertatemprana');
    }

    /**
     * Resultado de un solo estudiante: el del curso si ya está calculado y vigente; si no, se calcula solo a él
     * (con el resto de la clase como referencia, igual que en el cálculo del curso completo).
     *
     * @param \stdClass $course
     * @param int $userid
     * @return array Misma estructura que get_course_result().
     */
    public static function get_user_result(\stdClass $course, int $userid): array {
        $cfg = config::get($course->id);
        $cached = self::results_cache($course, $cfg)->get('course' . $course->id);
        if (is_array($cached) && ($cached['hash'] ?? '') === self::cache_hash($course, $cfg)) {
            return $cached['data'];
        }
        $data = self::compute($course, $cfg, null, [$userid]);
        $data['computed'] = time();
        return $data;
    }

    /**
     * Caché donde se guarda el resultado del curso. Un curso terminado (con las fechas del curso, desde hace más de un día)
     * se calcula a su fecha de fin: la actividad posterior no cuenta y sus datos casi no cambian, así que su resultado se
     * conserva una semana (cualquier cambio de notas o matrículas lo invalida igual al instante). Los cursos en marcha,
     * media hora, para que la actividad reciente se refleje.
     *
     * @param \stdClass $course
     * @param array $cfg
     * @return \cache
     */
    public static function results_cache(\stdClass $course, array $cfg): \cache {
        $closed = !empty($cfg['usecoursedates']) && (int) $course->enddate > (int) $course->startdate
            && (int) $course->enddate < time() - DAYSECS;
        return \cache::make('local_alertatemprana', $closed ? 'pastresults' : 'results');
    }

    /**
     * Huella de lo que determina el resultado de un curso: ajustes, fechas y versión de sus datos.
     *
     * @param \stdClass $course
     * @param array $cfg
     * @return string
     */
    public static function cache_hash(\stdClass $course, array $cfg): string {
        return md5(json_encode($cfg) . '|' . (int) $course->startdate . '|' . (int) $course->enddate . '|' .
            self::data_version((int) $course->id));
    }

    /**
     * Versión actual de los datos de un curso.
     *
     * @param int $courseid
     * @return string
     */
    public static function data_version(int $courseid): string {
        $cache = \cache::make('local_alertatemprana', 'versions');
        $version = $cache->get('v' . $courseid);
        if ($version === false) {
            // Si la versión se perdió (caché purgada), se crea una nueva: nunca se reutiliza un resultado anterior.
            $version = self::bump_version($courseid);
        }
        return (string) $version;
    }

    /**
     * Marca que los datos de un curso cambiaron: todo lo calculado antes deja de usarse al instante.
     *
     * @param int $courseid
     * @return string Nueva versión.
     */
    public static function bump_version(int $courseid): string {
        $version = random_string(12);
        \cache::make('local_alertatemprana', 'versions')->set('v' . $courseid, $version);
        return $version;
    }

    /**
     * Puntaje de un estudiante al final de un día pasado (gráfica de evolución).
     *
     * Se calcula con los datos que existían ese día y se guarda mientras no cambien los datos del curso ni sus ajustes.
     *
     * @param \stdClass $course
     * @param array $cfg
     * @param int $userid
     * @param int $asof Instante pasado (fin de un día).
     * @return float|null
     */
    public static function past_score(\stdClass $course, array $cfg, int $userid, int $asof): ?float {
        $cache = \cache::make('local_alertatemprana', 'history');
        $key = 'h' . $course->id . '_' . $userid . '_' . $asof;
        $hash = self::cache_hash($course, $cfg);
        $cached = $cache->get($key);
        if (is_array($cached) && ($cached['hash'] ?? '') === $hash) {
            return $cached['score'];
        }
        $past = self::compute($course, $cfg, $asof, [$userid]);
        $score = isset($past['users'][$userid]['score']) ? (float) $past['users'][$userid]['score'] : null;
        $cache->set($key, ['hash' => $hash, 'score' => $score]);
        return $score;
    }

    /**
     * Situación del curso en una fecha: semana, avance, y fase.
     *
     * Fases: 'notstarted' (aún no comienza), 'initial' (primeras semanas, resultados preliminares),
     * 'running' (en curso) y 'ended' (terminado: el cálculo se congela en la fecha final).
     *
     * @param \stdClass $course
     * @param array $cfg
     * @param int $asof
     * @return array
     */
    public static function timeline(\stdClass $course, array $cfg, int $asof): array {
        $start = (int) $course->startdate;
        $end = (int) $course->enddate;
        $use = !empty($cfg['usecoursedates']) && $start > 0;
        $ended = false;
        if ($use && $end > $start && $asof > $end) {
            $asof = $end;
            $ended = true;
        }
        $week = 0;
        $weeks = null;
        $progress = null;
        $remaining = null;
        if ($use) {
            $week = $asof >= $start ? (int) floor(($asof - $start) / WEEKSECS) + 1 : 0;
            if ($end > $start) {
                $weeks = (int) ceil(($end - $start) / WEEKSECS);
                $week = min($week, $weeks);
                $progress = (int) max(0, min(100, round(100 * ($asof - $start) / ($end - $start))));
                $remaining = (int) max(0, ceil(($end - $asof) / WEEKSECS));
            }
        }
        // Las semanas preliminares se acortan en los cursos cortos: como máximo una por cada cinco semanas de duración
        // (una rotación de 3 o 4 semanas no tiene período preliminar).
        $grace = (int) $cfg['grace_weeks'];
        if ($weeks !== null) {
            $grace = min($grace, (int) floor($weeks / 5));
        }
        $phase = 'running';
        if ($use) {
            if ($asof < $start) {
                $phase = 'notstarted';
            } else if ($ended) {
                $phase = 'ended';
            } else if ($grace > 0 && $week <= $grace) {
                $phase = 'initial';
            }
        }
        return [
            'use' => $use,
            'start' => $start,
            'end' => $end > $start ? $end : 0,
            'asof' => $asof,
            'week' => $week,
            'weeks' => $weeks,
            'progress' => $progress,
            'remaining' => $remaining,
            'phase' => $phase,
            'grace' => $grace,
            'ended' => $ended,
        ];
    }

    /**
     * Fin real de la actividad de un curso terminado: el día en que la mitad de los estudiantes (de los que entraron
     * alguna vez) ya había entrado por última vez. Solo cuenta si queda al menos ACTIVITYGAP días antes de la fecha de
     * fin y si entraron al menos ACTIVITYMIN estudiantes; si no, el curso se calcula en su fecha de fin, como siempre.
     *
     * Un curso con clases hasta el final da una fecha muy cercana al fin y no cambia. Uno cuyas clases terminaron semanas
     * antes (por ejemplo, con una presentación final presencial) se calcula entonces: quien dejó de entrar antes que sus
     * compañeros sigue marcado; quien dejó de entrar al acabar las clases, no.
     *
     * @param \stdClass $course
     * @param array $timeline De timeline(), de un curso terminado.
     * @param int[] $userids Estudiantes.
     * @return int|null Fecha (o null si no hay que moverla).
     */
    public static function activity_end(\stdClass $course, array $timeline, array $userids): ?int {
        global $DB;
        $start = (int) $timeline['start'];
        $end = (int) $timeline['end'];
        if (!$userids || $end <= $start) {
            return null;
        }
        [$uin, $params] = $DB->get_in_or_equal(array_map('intval', $userids), SQL_PARAMS_NAMED, 'ae');
        $params += ['courseid' => (int) $course->id, 'start' => $start, 'end' => $end];
        $lasts = [];
        if ($DB->get_manager()->table_exists('logstore_standard_log')) {
            $lasts = $DB->get_fieldset_sql(
                "SELECT MAX(timecreated)
                   FROM {logstore_standard_log}
                  WHERE courseid = :courseid AND anonymous = 0 AND timecreated >= :start AND timecreated <= :end
                        AND userid $uin
               GROUP BY userid",
                $params
            );
        }
        if (count($lasts) < self::ACTIVITYMIN) {
            // Sin registros: el último acceso de Moodle (solo vale si fue antes del fin).
            $lasts = $DB->get_fieldset_select(
                'user_lastaccess',
                'timeaccess',
                "courseid = :courseid AND timeaccess >= :start AND timeaccess <= :end AND userid $uin",
                $params
            );
        }
        if (count($lasts) < self::ACTIVITYMIN) {
            return null;
        }
        $lasts = array_map('intval', $lasts);
        sort($lasts);
        $median = $lasts[intdiv(count($lasts) - 1, 2)];
        // Hasta el final de ese día: lo que se hizo ese día cuenta.
        $activityend = min($end, usergetmidnight($median) + DAYSECS - 1);
        return $end - $activityend >= self::ACTIVITYGAP * DAYSECS && $activityend > $start ? $activityend : null;
    }

    /**
     * Calcula el riesgo de los estudiantes de un curso.
     *
     * @param \stdClass $course
     * @param array $cfg Configuración del curso.
     * @param int|null $asof Instante de corte (por defecto, ahora).
     * @param int[]|null $userids Limitar a estos estudiantes.
     * @return array ['users' => [userid => resultado], 'meta' => [...], 'students' => [userid => usuario]]
     */
    public static function compute(\stdClass $course, array $cfg, ?int $asof = null, ?array $userids = null): array {
        global $DB;

        $timeline = self::timeline($course, $cfg, $asof ?? time());
        $asof = $timeline['asof'];
        $usedates = $timeline['use'];
        $coursestart = $timeline['start'];
        $context = \context_course::instance($course->id);
        $students = helper::get_students($context, 0, $userids);
        $meta = [
            'asof' => $asof,
            'timeline' => $timeline,
            'quizzes' => [],
            'assigns' => [],
            'items' => [],
            'hasforum' => false,
            'haslogs' => false,
            'lastaccessfallback' => false,
        ];
        if (!$students) {
            return ['users' => [], 'meta' => $meta, 'students' => []];
        }
        // Curso terminado: el cálculo se hace cuando terminó de verdad la actividad, no en la fecha de fin formal (si las
        // clases acabaron semanas antes, esas semanas sin entrar no son abandono).
        if ($timeline['ended']) {
            $activityend = self::activity_end($course, $timeline, array_keys($students));
            if ($activityend) {
                $timeline['asof'] = $activityend;
                $timeline['activityend'] = $activityend;
                $asof = $activityend;
                $meta['asof'] = $asof;
                $meta['timeline'] = $timeline;
            }
        }

        $ids = array_keys($students);
        $classids = $userids === null ? $ids : array_keys(helper::get_students($context));
        [$uinsql, $uparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'usr');
        $window = (int) $cfg['window'];
        $cfgwindow = $window;
        // En un curso corto la ventana de actividad se acorta para que la tendencia pueda calcularse a tiempo.
        if ($usedates && $timeline['end'] > $coursestart) {
            $span = ($timeline['end'] - $coursestart) / DAYSECS;
            if ($span < 3 * $window) {
                $window = max(7, (int) ceil($span / 3));
            }
        }
        $w1 = $asof - $window * DAYSECS;
        $w2 = $asof - 2 * $window * DAYSECS;
        $offset = self::tz_offset($asof);
        $courseid = (int) $course->id;
        $pass = max(1, (int) $cfg['passpercent']);
        // Con las fechas del curso, nada anterior al inicio se lee (ni accesos, ni notas, ni entregas, ni mensajes).
        $minlog = $usedates ? $coursestart : 0;

        // Fecha desde la que cada estudiante está matriculado.
        $enrolsince = [];
        $sql = "SELECT ue.userid, MIN(CASE WHEN ue.timestart > 0 THEN ue.timestart ELSE ue.timecreated END) AS since
                  FROM {user_enrolments} ue
                  JOIN {enrol} e ON e.id = ue.enrolid
                 WHERE e.courseid = :courseid AND ue.userid $uinsql
              GROUP BY ue.userid";
        foreach ($DB->get_records_sql($sql, ['courseid' => $courseid] + $uparams) as $row) {
            $enrolsince[(int) $row->userid] = (int) $row->since;
        }

        // Registros de actividad: último acceso y días activos por ventana.
        $last = [];
        $stats = [];
        if ($DB->get_manager()->table_exists('logstore_standard_log')) {
            // El último acceso se busca solo en un período acotado para no recorrer todo el historial del curso.
            $lookback = $asof - max(120, 2 * (int) $cfg['inactive_red']) * DAYSECS;
            $sql = "SELECT userid, MAX(timecreated) AS lastaccess
                      FROM {logstore_standard_log}
                     WHERE courseid = :courseid AND anonymous = 0 AND timecreated > :lookback AND timecreated <= :asof
                           AND timecreated >= :minlog AND userid $uinsql
                  GROUP BY userid";
            foreach (
                $DB->get_records_sql($sql, ['courseid' => $courseid, 'lookback' => $lookback, 'asof' => $asof, 'minlog' =>
                $minlog] + $uparams) as $row
            ) {
                $last[(int) $row->userid] = (int) $row->lastaccess;
            }
            $dayexpr = "FLOOR((timecreated + $offset) / 86400.0)";
            $sql = "SELECT userid,
                           COUNT(DISTINCT CASE WHEN timecreated > :w1a THEN $dayexpr END) AS adrecent,
                           COUNT(DISTINCT CASE WHEN timecreated <= :w1b THEN $dayexpr END) AS adprev
                      FROM {logstore_standard_log}
                     WHERE courseid = :courseid AND anonymous = 0 AND timecreated > :w2 AND timecreated <= :asof
                           AND timecreated >= :minlog AND userid $uinsql
                  GROUP BY userid";
            $params = ['w1a' => $w1, 'w1b' => $w1, 'courseid' => $courseid, 'w2' => $w2, 'asof' => $asof, 'minlog' =>
                $minlog] + $uparams;
            foreach ($DB->get_records_sql($sql, $params) as $row) {
                $stats[(int) $row->userid] = [(int) $row->adrecent, (int) $row->adprev];
            }
        }
        $meta['haslogs'] = !empty($last);
        if ($asof >= time() - DAYSECS) {
            // Para el momento actual, Moodle guarda el último acceso de cada estudiante (una fila por curso y usuario).
            foreach (
                $DB->get_records_select(
                    'user_lastaccess',
                    'courseid = :c',
                    ['c' => $courseid],
                    '',
                    'userid, timeaccess'
                ) as $row
            ) {
                $uid = (int) $row->userid;
                $taccess = (int) $row->timeaccess;
                if (
                    isset($students[$uid]) && $taccess <= $asof && $taccess >= $minlog && (!isset($last[$uid]) ||
                    $taccess > $last[$uid])
                ) {
                    $last[$uid] = (int) $row->timeaccess;
                    if (!$meta['haslogs']) {
                        $meta['lastaccessfallback'] = true;
                    }
                }
            }
        }

        $modinfo = get_fast_modinfo($course, -1);
        $excluded = array_map('intval', $cfg['excluded']);
        $excludedgi = array_map('intval', $cfg['excludedgi']);
        $usable = function (string $modname) use ($modinfo, $excluded): array {
            $found = [];
            foreach ($modinfo->get_instances_of($modname) as $cm) {
                if (!$cm->visible || $cm->deletioninprogress || in_array((int) $cm->id, $excluded, true)) {
                    continue;
                }
                $found[(int) $cm->instance] = $cm;
            }
            return $found;
        };

        // Cuestionarios (se evalúan por intentos: mejor intento de cada estudiante).
        $quizbest = [];
        $quizzes = $usable('quiz');
        if ($quizzes) {
            [$qin, $qparams] = $DB->get_in_or_equal(array_keys($quizzes), SQL_PARAMS_NAMED, 'qz');
            $quizrows = $DB->get_records_select('quiz', "id $qin", $qparams, '', 'id, name, sumgrades, timeopen, timeclose');
            // Nota de aprobar de cada cuestionario (su «Calificación para aprobar» del libro de calificaciones), en % de su escala.
            $quizpass = [];
            $gisql = "courseid = :c AND itemtype = 'mod' AND itemmodule = 'quiz' AND itemnumber = 0 AND iteminstance $qin";
            foreach (
                $DB->get_records_select(
                    'grade_items',
                    $gisql,
                    $qparams + ['c' => $courseid],
                    '',
                    'id, iteminstance, grademin, grademax, gradepass'
                ) as $gi
            ) {
                $range = (float) $gi->grademax - (float) $gi->grademin;
                if ((float) $gi->gradepass > 0 && $range > 0) {
                    $quizpass[(int) $gi->iteminstance] = 100 * ((float) $gi->gradepass - (float) $gi->grademin) / $range;
                }
            }
            foreach ($quizrows as $q) {
                if ((float) $q->sumgrades <= 0) {
                    continue; // Cuestionario sin preguntas con puntaje.
                }
                if ($usedates && $q->timeclose > 0 && $q->timeclose < $coursestart) {
                    continue; // Pertenece a un ciclo anterior.
                }
                $meta['quizzes'][(int) $q->id] = [
                    'id' => (int) $q->id,
                    'cmid' => (int) $quizzes[$q->id]->id,
                    'name' => format_string($q->name),
                    'sumgrades' => (float) $q->sumgrades,
                    'passpct' => $quizpass[(int) $q->id] ?? (float) $pass,
                    'timeclose' => (int) $q->timeclose,
                    'due' => $q->timeclose > 0 && $q->timeclose <= $asof,
                    'taken' => 0,
                    'avg' => null,
                ];
            }
            if ($meta['quizzes']) {
                [$qin, $qparams] = $DB->get_in_or_equal(array_keys($meta['quizzes']), SQL_PARAMS_NAMED, 'qa');
                $sql = "SELECT id, quiz, userid, sumgrades
                          FROM {quiz_attempts}
                         WHERE quiz $qin AND userid $uinsql AND state = :state AND preview = 0
                               AND timefinish > 0 AND timefinish <= :asof AND timefinish >= :minlog";
                $params = $qparams + $uparams + ['state' => 'finished', 'asof' => $asof, 'minlog' => $minlog];
                foreach (helper::fetch($sql, $params) as $a) {
                    $pct = 100 * (float) $a->sumgrades / $meta['quizzes'][(int) $a->quiz]['sumgrades'];
                    $pct = max(0, min(100, $pct));
                    $q = (int) $a->quiz;
                    $u = (int) $a->userid;
                    if (!isset($quizbest[$u][$q]) || $pct > $quizbest[$u][$q]) {
                        $quizbest[$u][$q] = $pct;
                    }
                }
                foreach ($meta['quizzes'] as $qid => &$info) {
                    $values = [];
                    foreach ($quizbest as $perquiz) {
                        if (isset($perquiz[$qid])) {
                            $values[] = $perquiz[$qid];
                        }
                    }
                    $info['taken'] = count($values);
                    $info['avg'] = $values ? array_sum($values) / count($values) : null;
                }
                unset($info);
            }
        }

        // Tareas con entrega en línea (entregas a tiempo, tardías o pendientes).
        $submissions = [];
        $extensions = [];
        $assigns = $usable('assign');
        if ($assigns) {
            [$ain, $aparams] = $DB->get_in_or_equal(array_keys($assigns), SQL_PARAMS_NAMED, 'as');
            $assignrows = $DB->get_records_select(
                'assign',
                "id $ain AND nosubmissions = 0 AND teamsubmission = 0 AND duedate > 0 AND duedate >= :minlog",
                $aparams + ['minlog' => $minlog],
                'duedate',
                'id, name, duedate'
            );
            foreach ($assignrows as $as) {
                $meta['assigns'][(int) $as->id] = [
                    'id' => (int) $as->id,
                    'cmid' => (int) $assigns[$as->id]->id,
                    'name' => format_string($as->name),
                    'duedate' => (int) $as->duedate,
                ];
            }
            if ($meta['assigns']) {
                [$ain, $aparams] = $DB->get_in_or_equal(array_keys($meta['assigns']), SQL_PARAMS_NAMED, 'sb');
                $sql = "SELECT id, assignment, userid, timemodified
                          FROM {assign_submission}
                         WHERE assignment $ain AND userid $uinsql AND status = :status AND latest = 1
                               AND timemodified <= :asof AND timemodified >= :minlog";
                foreach (
                    helper::fetch($sql, $aparams + $uparams + ['status' => 'submitted', 'asof' => $asof, 'minlog' =>
                    $minlog]) as $s
                ) {
                    $submissions[(int) $s->assignment][(int) $s->userid] = (int) $s->timemodified;
                }
                [$ain, $aparams] = $DB->get_in_or_equal(array_keys($meta['assigns']), SQL_PARAMS_NAMED, 'ex');
                $sql = "SELECT id, assignment, userid, extensionduedate
                          FROM {assign_user_flags}
                         WHERE assignment $ain AND userid $uinsql AND extensionduedate > 0";
                foreach (helper::fetch($sql, $aparams + $uparams) as $f) {
                    $extensions[(int) $f->assignment][(int) $f->userid] = (int) $f->extensionduedate;
                }
            }
        }

        // Resto del libro de calificaciones: evaluaciones manuales (clases presenciales, exámenes...) y otras actividades.
        $gradepct = [];
        $gradeval = [];
        $exempt = [];
        $ubrig = [];
        $gitems = $DB->get_records_select(
            'grade_items',
            "courseid = :c AND itemtype IN ('mod', 'manual') AND gradetype = 1 AND grademax > grademin",
            ['c' => $courseid],
            'sortorder',
            'id, itemname, itemtype, itemmodule, iteminstance, grademax, grademin, gradepass'
        );
        foreach ($gitems as $gi) {
            if ($gi->itemmodule === 'quiz' || in_array((int) $gi->id, $excludedgi, true)) {
                continue; // Los cuestionarios se evalúan por intentos.
            }
            $cm = null;
            if ($gi->itemtype === 'mod') {
                $cm = $modinfo->get_instances_of($gi->itemmodule)[(int) $gi->iteminstance] ?? null;
                if (!$cm || !$cm->visible || $cm->deletioninprogress || in_array((int) $cm->id, $excluded, true)) {
                    continue;
                }
            }
            $range = (float) $gi->grademax - (float) $gi->grademin;
            $tracked = $gi->itemmodule === 'assign' && isset($meta['assigns'][(int) $gi->iteminstance]);
            $meta['items'][(int) $gi->id] = [
                'id' => (int) $gi->id,
                'name' => $cm ? format_string($cm->name) : format_string($gi->itemname ?? ''),
                'kind' => $gi->itemtype === 'manual' ? 'manual' : ($gi->itemmodule === 'assign' ? 'assign' : 'other'),
                'cmid' => $cm ? (int) $cm->id : 0,
                'modname' => (string) $gi->itemmodule,
                'min' => (float) $gi->grademin,
                'max' => (float) $gi->grademax,
                'passpct' => (float) $gi->gradepass > 0
                    ? 100 * ((float) $gi->gradepass - (float) $gi->grademin) / $range
                    : (float) $pass,
                'tracked' => $tracked,
                'n' => 0,
                'avg' => null,
                'first' => null,
                'applied' => false,
            ];
        }
        if ($meta['items'] && $classids) {
            [$iin, $iparams] = $DB->get_in_or_equal(array_keys($meta['items']), SQL_PARAMS_NAMED, 'gi');
            [$cin, $cparams] = $DB->get_in_or_equal($classids, SQL_PARAMS_NAMED, 'cl');
            $sql = "SELECT id, itemid, userid, finalgrade, timemodified
                      FROM {grade_grades}
                     WHERE itemid $iin AND userid $cin AND finalgrade IS NOT NULL AND excluded = 0
                           AND timemodified <= :asof AND timemodified >= :minlog";
            $sums = [];
            $idset = array_flip($ids);
            // Brigada de cada estudiante de la clase: una evaluación se aplica a menudo brigada por brigada.
            $byuser = brigades::resolve($courseid)['byuser'];
            $ubrig = [];
            foreach ($classids as $cuid) {
                $bids = (array) ($byuser[(int) $cuid] ?? []);
                if ($bids) {
                    $ubrig[(int) $cuid] = (int) reset($bids);
                }
            }
            $nbybrigade = [];
            foreach (helper::fetch($sql, $iparams + $cparams + ['asof' => $asof, 'minlog' => $minlog]) as $g) {
                $iid = (int) $g->itemid;
                if (isset($ubrig[(int) $g->userid])) {
                    $bid = $ubrig[(int) $g->userid];
                    $nbybrigade[$iid][$bid] = ($nbybrigade[$iid][$bid] ?? 0) + 1;
                }
                $item = &$meta['items'][$iid];
                $range = $item['max'] - $item['min'];
                $pct = max(0.0, min(100.0, 100 * ((float) $g->finalgrade - $item['min']) / $range));
                $item['n']++;
                $sums[$iid] = ($sums[$iid] ?? 0) + $pct;
                if ($item['first'] === null || (int) $g->timemodified < $item['first']) {
                    $item['first'] = (int) $g->timemodified;
                }
                if (isset($idset[(int) $g->userid])) {
                    $gradepct[(int) $g->userid][$iid] = $pct;
                    $gradeval[(int) $g->userid][$iid] = (float) $g->finalgrade;
                }
                unset($item);
            }
            // Notas exentas en el libro de calificaciones: no cuentan como nota ni como «sin resultado».
            $exsql = "SELECT id, itemid, userid FROM {grade_grades} WHERE itemid $iin AND userid $cin AND excluded > 0";
            foreach (helper::fetch($exsql, $iparams + $cparams) as $g) {
                $exempt[(int) $g->userid][(int) $g->itemid] = true;
            }
            $classsize = count($classids);
            $need = max(1, (int) ceil($cfg['appliedpct'] / 100 * $classsize));
            $bsizes = array_count_values($ubrig);
            foreach ($meta['items'] as $iid => &$item) {
                if ($item['n'] > 0) {
                    $item['avg'] = $sums[$iid] / $item['n'];
                }
                // Una evaluación se considera ya aplicada cuando una parte suficiente del grupo tiene nota: en cada brigada,
                // la de esa brigada (así calificar primero una brigada no deja «sin resultado» a las demás); para quien
                // no tiene brigada, la de todo el curso.
                $item['appliedcourse'] = $item['n'] >= $need && ($item['n'] >= 2 || $classsize < 3);
                $item['appliedby'] = [];
                foreach ($bsizes as $bid => $size) {
                    $nb = (int) ($nbybrigade[$iid][$bid] ?? 0);
                    $needb = max(1, (int) ceil($cfg['appliedpct'] / 100 * $size));
                    $item['appliedby'][$bid] = $nb >= $needb && ($nb >= 2 || $size < 3);
                }
                $item['applied'] = $item['appliedcourse'] || in_array(true, $item['appliedby'], true);
            }
            unset($item);
        }

        // Peso de cada evaluación en la nota final del curso (libro de calificaciones).
        $useweights = !empty($cfg['useweights']);
        $known = [];
        $quizw = $useweights ? gradeweights::by_instance($courseid, 'quiz') : [];
        $itemw = $useweights ? gradeweights::fractions($courseid) : [];
        foreach ($meta['quizzes'] as $qid => $qi) {
            $known['q' . $qid] = $useweights ? ($quizw[$qid] ?? null) : 1.0;
        }
        foreach ($meta['items'] as $iid => $it) {
            $known['g' . $iid] = $useweights ? ($itemw[$iid] ?? null) : 1.0;
        }
        $evalw = gradeweights::complete($known);
        $wtotal = array_sum($evalw);
        foreach ($meta['quizzes'] as $qid => &$qi) {
            $qi['weight'] = $wtotal > 0 ? $evalw['q' . $qid] / $wtotal : 0.0;
        }
        unset($qi);
        foreach ($meta['items'] as $iid => &$it) {
            $it['weight'] = $wtotal > 0 ? $evalw['g' . $iid] / $wtotal : 0.0;
        }
        unset($it);
        $appliedn = count(array_filter($meta['quizzes'], fn($q) => $q['due'] ||
            $q['taken'] > 0)) + count(array_filter($meta['items'], fn($i) => $i['applied']));
        $meta['evalstats'] = ['total' => count($meta['quizzes']) + count($meta['items']), 'applied' => $appliedn, 'weighted' =>
            $useweights && $itemw];
        // Asignatura sin ninguna evaluación en Moodle (libro vacío y sin tareas con fecha límite): solo quedaría la
        // actividad, y donde la asignatura no usa Moodle no entrar no es señal de riesgo. El riesgo no se calcula.
        $noevals = !$meta['quizzes'] && !$meta['assigns'] && !$meta['items'];
        $meta['noevals'] = $noevals;
        $meta['timeline']['noevals'] = $noevals;

        // Foros.
        $forumposts = [];
        $forumtotal = 0;
        $forums = [];
        foreach ($usable('forum') as $instance => $cm) {
            $forums[$instance] = $instance;
        }
        if ($forums) {
            [$fin, $fparams] = $DB->get_in_or_equal(array_keys($forums), SQL_PARAMS_NAMED, 'fo');
            $nonews = $DB->get_fieldset_select('forum', 'id', "id $fin AND type <> :news", $fparams + ['news' => 'news']);
            if ($nonews) {
                [$fin, $fparams] = $DB->get_in_or_equal($nonews, SQL_PARAMS_NAMED, 'fp');
                $base = "FROM {forum_posts} p
                         JOIN {forum_discussions} d ON d.id = p.discussion
                        WHERE d.forum $fin AND p.deleted = 0 AND p.created > :w1 AND p.created <= :asof AND p.created >= :minlog";
                $bp = $fparams + ['w1' => $w1, 'asof' => $asof, 'minlog' => $minlog];
                $forumtotal = $DB->count_records_sql("SELECT COUNT(1) $base", $bp);
                if ($forumtotal > 0) {
                    $sql = "SELECT p.userid, COUNT(1) AS posts $base AND p.userid $uinsql GROUP BY p.userid";
                    foreach ($DB->get_records_sql($sql, $bp + $uparams) as $row) {
                        $forumposts[(int) $row->userid] = (int) $row->posts;
                    }
                }
            }
        }
        $meta['hasforum'] = $forumtotal > 0;

        // Cálculo por estudiante.
        $weights = config::weights($cfg);
        $users = [];
        foreach ($students as $uid => $user) {
            $uid = (int) $uid;
            $since = $enrolsince[$uid] ?? null;
            if ($since !== null && $since > $asof) {
                continue; // Todavía no estaba matriculado en esa fecha.
            }
            // Con las fechas del curso, nada cuenta antes de que el curso empiece.
            $esince = $usedates ? max($since ?? $coursestart, $coursestart) : $since;
            $enroldays = $esince !== null ? ($asof - $esince) / DAYSECS : 999;
            $comp = [];

            // 1. Inactividad.
            $lastts = $last[$uid] ?? null;
            $never = $lastts === null || ($esince !== null && $lastts < $esince);
            $reference = $never ? ($esince ?? $asof) : $lastts;
            $days = (int) floor(max(0, $asof - $reference) / DAYSECS);
            $comp['inactivity'] = [
                'risk' => $days <= 1 ? 0.0 : min(1.0, ($days - 1) / max(1, $cfg['inactive_red'] - 1)),
                'data' => ['days' => $days, 'never' => $never],
            ];

            // 2. Frecuencia y 3. tendencia.
            [$adr, $adp] = $stats[$uid] ?? [0, 0];
            $effwindow = min($window, $enroldays);
            if ($effwindow >= 3) {
                $expected = max(1.0, $cfg['activedays'] * $effwindow / $cfgwindow);
                $comp['frequency'] = [
                    'risk' => 1 - min(1.0, $adr / $expected),
                    'data' => ['days' => $adr, 'window' => $window, 'expected' => round($expected, 1)],
                ];
            } else {
                $comp['frequency'] = ['risk' => null, 'data' => []];
            }
            $comp['trend'] = ($adp > 0 && $enroldays > $window) ? [
                'risk' => max(0.0, min(1.0, ($adp - $adr) / $adp)),
                'data' => ['recent' => $adr, 'prev' => $adp],
            ] : ['risk' => null, 'data' => []];

            // Evaluaciones del estudiante: cuestionarios (por intentos) y resto del libro de calificaciones.
            $bests = $quizbest[$uid] ?? [];
            $states = [];
            $pcts = [];
            $failed = 0;
            $due = 0;
            $missed = 0;
            $wres = 0.0;
            $wpsum = 0.0;
            $wfail = 0.0;
            $wdue = 0.0;
            $wmiss = 0.0;
            foreach ($meta['quizzes'] as $qid => $qi) {
                $w = $qi['weight'];
                $counts = $qi['due'] && !($esince !== null && $qi['timeclose'] < $esince);
                if (isset($bests[$qid])) {
                    $pcts[] = $bests[$qid];
                    // Cada cuestionario con su propia nota de aprobar (como el resto de evaluaciones).
                    $isfail = $bests[$qid] < $qi['passpct'] - 1e-6;
                    $failed += $isfail ? 1 : 0;
                    $wres += $w;
                    $wpsum += $w * $bests[$qid];
                    $wfail += $isfail ? $w : 0.0;
                    $states['q' . $qid] = ['pct' => $bests[$qid], 'grade' => null, 'state' => $isfail ? 'failed' : 'passed'];
                } else if ($counts) {
                    $states['q' . $qid] = ['pct' => null, 'grade' => null, 'state' => 'missing'];
                } else {
                    $states['q' . $qid] = ['pct' => null, 'grade' => null, 'state' => 'pending'];
                }
                if ($counts) {
                    $due++;
                    $wdue += $w;
                    $missed += isset($bests[$qid]) ? 0 : 1;
                    $wmiss += isset($bests[$qid]) ? 0.0 : $w;
                }
            }
            foreach ($meta['items'] as $iid => $item) {
                $w = $item['weight'];
                if (isset($gradepct[$uid][$iid])) {
                    $p = $gradepct[$uid][$iid];
                    $pcts[] = $p;
                    $isfail = $p < $item['passpct'] - 1e-6;
                    $failed += $isfail ? 1 : 0;
                    $wres += $w;
                    $wpsum += $w * $p;
                    $wfail += $isfail ? $w : 0.0;
                    $states['g' . $iid] = ['pct' => $p, 'grade' => $gradeval[$uid][$iid], 'state' => $isfail ? 'failed' : 'passed'];
                    // Con nota, se aplicó: cuenta en el total de «sin resultado» (si no, una sola sin nota sería el 100 %).
                    $due++;
                    $wdue += $w;
                    continue;
                }
                $applied = isset($ubrig[$uid]) && isset($item['appliedby'][$ubrig[$uid]])
                    ? $item['appliedby'][$ubrig[$uid]] : ($item['appliedcourse'] ?? $item['applied']);
                $counts = $applied && !$item['tracked'] && empty($exempt[$uid][$iid])
                    && !($esince !== null && $item['first'] !== null && $item['first'] < $esince);
                $states['g' . $iid] = ['pct' => null, 'grade' => null, 'state' => $counts ? 'missing' : 'pending'];
                if ($counts) {
                    $due++;
                    $missed++;
                    $wdue += $w;
                    $wmiss += $w;
                }
            }
            $gradecount = count($pcts);
            $plainavg = $gradecount ? array_sum($pcts) / $gradecount : null;
            // Promedio y proporción de desaprobadas ponderados por el peso de cada evaluación.
            $avg = $wres > 0 ? $wpsum / $wres : $plainavg;
            $failshare = $gradecount ? ($wres > 0 ? $wfail / $wres : $failed / $gradecount) : null;

            // 4. Rendimiento, 5. evaluaciones desaprobadas y 6. evaluaciones sin resultado.
            $comp['gradeperf'] = $avg !== null ? [
                'risk' => max(0.0, min(1.0, 1 - $avg / $pass)),
                'data' => ['avg' => round($avg), 'pass' => $pass, 'n' => $gradecount],
            ] : ['risk' => null, 'data' => []];
            // El riesgo por desaprobadas llega al máximo cuando la parte desaprobada alcanza el umbral rojo de la regla.
            $failcut = max(0.01, $cfg['fail_red'] / 100);
            $comp['gradefail'] = $gradecount > 0 ? [
                'risk' => min(1.0, $failshare / $failcut),
                'data' => ['failed' => $failed, 'total' => $gradecount, 'share' => (int) round(100 * $failshare),
                    'applied' => $meta['evalstats']['applied'], 'all' => $meta['evalstats']['total']],
            ] : ['risk' => null, 'data' => []];
            $comp['missed'] = $due > 0 ? [
                'risk' => $wdue > 0 ? min(1.0, $wmiss / $wdue) : $missed / $due,
                'data' => ['missed' => $missed, 'total' => $due, 'share' =>
                    $wdue > 0 ? (int) round(100 * $wmiss / $wdue) : (int) round(100 * $missed / $due)],
            ] : ['risk' => null, 'data' => []];

            // 7. Tareas con entrega en línea.
            $assigndue = 0;
            $missing = 0;
            $late = 0;
            $astate = [];
            foreach ($meta['assigns'] as $aid => $ai) {
                $duedate = max($ai['duedate'], $extensions[$aid][$uid] ?? 0);
                $subtime = $submissions[$aid][$uid] ?? null;
                if ($duedate > $asof || ($esince !== null && $duedate < $esince)) {
                    $astate[$aid] = $subtime !== null ? 'submitted' : 'notdue';
                    continue;
                }
                $assigndue++;
                if ($subtime === null) {
                    $missing++;
                    $astate[$aid] = 'missing';
                } else if ($subtime > $duedate + 60) {
                    $late++;
                    $astate[$aid] = 'late';
                } else {
                    $astate[$aid] = 'submitted';
                }
            }
            $comp['assign'] = $assigndue > 0 ? [
                'risk' => min(1.0, ($missing + 0.5 * $late) / $assigndue),
                'data' => ['missing' => $missing, 'late' => $late, 'total' => $assigndue],
            ] : ['risk' => null, 'data' => []];

            // 8. Participación en foros.
            if ($meta['hasforum'] && $effwindow >= 3) {
                $posts = $forumposts[$uid] ?? 0;
                $comp['forum'] = [
                    'risk' => 1 - min(1.0, $posts / max(1, $cfg['forumposts'])),
                    'data' => ['posts' => $posts, 'window' => $window],
                ];
            } else {
                $comp['forum'] = ['risk' => null, 'data' => []];
            }

            // Puntaje: media ponderada de los indicadores con datos.
            $sumw = 0;
            $acc = 0.0;
            foreach (config::COMPONENTS as $key) {
                $comp[$key]['weight'] = $weights[$key];
                if ($comp[$key]['risk'] !== null && $weights[$key] > 0) {
                    $sumw += $weights[$key];
                    $acc += $weights[$key] * $comp[$key]['risk'];
                }
            }
            foreach (config::COMPONENTS as $key) {
                $usedcomp = $comp[$key]['risk'] !== null && $weights[$key] > 0 && $sumw > 0;
                $comp[$key]['points'] = $usedcomp ? round(100 * $weights[$key] * $comp[$key]['risk'] / $sumw, 1) : null;
            }
            $score = $sumw > 0 ? round(100 * $acc / $sumw, 1) : null;

            $rawscore = $score;
            $reasons = [];
            $forced = null;
            if ($noevals) {
                $score = null;
                $rawscore = null;
                foreach (config::COMPONENTS as $key) {
                    $comp[$key]['points'] = null;
                }
            } else {
                [$score, $forced] = self::apply_rules(
                    $score,
                    $days,
                    $avg,
                    $gradecount,
                    $cfg,
                    $timeline['phase'],
                    $failshare,
                    $failed
                );
                $triggered = self::triggered_rules($days, $avg, $gradecount, $cfg, $timeline['phase'], $failshare, $failed);
                foreach ($triggered as $why => $floorvalue) {
                    $reasons[$why] = $floorvalue >= (int) $cfg['red'] ? self::LEVEL_HIGH : self::LEVEL_MEDIUM;
                }
                [$score, $forced] = self::cap_activity_only($score, $forced, $comp, $triggered, $cfg);
            }
            $users[$uid] = [
                'userid' => $uid,
                'score' => $score,
                'rawscore' => $rawscore,
                'level' => self::level_for($score, $cfg),
                'forced' => $forced,
                'noevals' => $noevals,
                'reasons' => $reasons,
                'components' => $comp,
                'lastaccess' => $never ? null : $lastts,
                'daysinactive' => $days,
                'neverseen' => $never,
                'gradeavg' => $avg,
                'gradeavgplain' => $plainavg,
                'gradecount' => $gradecount,
                'failed' => $failed,
                'failshare' => $failshare,
                'items' => $states,
                'assignstate' => $astate,
                'enrolsince' => $since,
            ];
        }

        return ['users' => $users, 'meta' => $meta, 'students' => $students];
    }

    /**
     * Sin notas ni tareas vencidas en la asignatura, el puntaje solo mide la actividad: como la regla de inactividad (con
     * «La inactividad sola llega como máximo a riesgo medio»), no pasa de riesgo medio, salvo que la propia regla de
     * inactividad lo suba a alto (el doble de los días de riesgo alto sin entrar).
     *
     * @param float|null $score Puntaje tras las reglas.
     * @param string|null $forced Motivo de las reglas.
     * @param array $comp Indicadores del estudiante.
     * @param int[] $triggered Reglas cumplidas (triggered_rules).
     * @param array $cfg
     * @return array [puntaje, motivo ('activityonly' si se limitó)]
     */
    public static function cap_activity_only(?float $score, ?string $forced, array $comp, array $triggered, array $cfg): array {
        $red = (int) $cfg['red'];
        if (empty($cfg['inactivecap']) || $score === null || $score < $red || ($triggered['inactivity'] ?? 0) >= $red) {
            return [$score, $forced];
        }
        foreach (self::ACADEMIC as $key) {
            if (($comp[$key]['risk'] ?? null) !== null) {
                return [$score, $forced];
            }
        }
        return [(float) ($red - 1), 'activityonly'];
    }

    /**
     * Aplica las reglas de inactividad, de rendimiento y de evaluaciones desaprobadas: si se cumplen, el puntaje sube al
     * umbral del nivel correspondiente. Antes de que el curso empiece no se aplica ninguna; durante las semanas
     * preliminares solo se aplican las reglas académicas (con nota), no la de inactividad.
     *
     * @param float|null $score Puntaje base (media ponderada).
     * @param int $days Días sin acceso.
     * @param float|null $gradeavg Promedio ponderado de las evaluaciones (%).
     * @param int $gradecount Evaluaciones con resultado.
     * @param array $cfg
     * @param string $phase Fase del curso.
     * @param float|null $failshare Parte (0 a 1) de las evaluaciones con resultado que desaprobó, ponderada por su peso.
     * @param int $failed Evaluaciones desaprobadas.
     * @return array [puntaje final, motivo ('inactivity' | 'performance' | 'failures' | 'combined' | null)]
     */
    public static function apply_rules(
        ?float $score,
        int $days,
        ?float $gradeavg,
        int $gradecount,
        array $cfg,
        string $phase = 'running',
        ?float $failshare = null,
        int $failed = 0
    ): array {
        $triggered = self::triggered_rules($days, $gradeavg, $gradecount, $cfg, $phase, $failshare, $failed);
        $floor = 0;
        $reason = null;
        foreach ($triggered as $why => $value) {
            if ($value > $floor) {
                $floor = $value;
                $reason = $why;
            }
        }
        // Las señales se suman: quien a la vez lleva días sin entrar y tiene un resultado académico bajo sube a alto. El
        // promedio bajo y las desaprobadas son la misma señal (las notas): juntas no suman.
        $academic = isset($triggered['performance']) || isset($triggered['failures']);
        if (isset($triggered['inactivity']) && $academic && $floor < (int) $cfg['red']) {
            $floor = (int) $cfg['red'];
            $reason = 'combined';
        }
        if ($reason !== null && ($score === null || $score < $floor)) {
            return [(float) $floor, $reason];
        }
        return [$score, null];
    }

    /**
     * Reglas que se cumplen para un estudiante, cada una con el puntaje mínimo al que obliga (el umbral del nivel). Se evalúan
     * todas de forma independiente: un estudiante puede estar en riesgo a la vez por inactividad, por rendimiento y por
     * evaluaciones desaprobadas, aunque su puntaje ya supere esos umbrales.
     *
     * @param int $days Días sin acceso.
     * @param float|null $gradeavg Promedio ponderado de las evaluaciones (%).
     * @param int $gradecount Evaluaciones con resultado.
     * @param array $cfg
     * @param string $phase Fase del curso.
     * @param float|null $failshare Parte (0 a 1) de lo calificado que desaprobó, ponderada por el peso.
     * @param int $failed Evaluaciones desaprobadas.
     * @return int[] Motivo ('inactivity' | 'performance' | 'failures') => puntaje mínimo (umbral amarillo o rojo).
     */
    public static function triggered_rules(
        int $days,
        ?float $gradeavg,
        int $gradecount,
        array $cfg,
        string $phase = 'running',
        ?float $failshare = null,
        int $failed = 0
    ): array {
        $out = [];
        if ($phase === 'notstarted') {
            return $out;
        }
        if (!empty($cfg['forcelevels']) && $phase !== 'initial') {
            if ($days >= $cfg['inactive_red']) {
                // Sola, la inactividad llega a riesgo alto únicamente si es muy prolongada (el doble de los días de riesgo
                // alto): donde Moodle acompaña a las clases presenciales, no entrar no es abandono si las notas van bien.
                // Con una señal académica a la vez, la regla combinada la sube a alto (apply_rules).
                $alone = !empty($cfg['inactivecap']) && $days < 2 * (int) $cfg['inactive_red'];
                $out['inactivity'] = (int) ($alone ? $cfg['amber'] : $cfg['red']);
            } else if ($days >= $cfg['inactive_amber']) {
                $out['inactivity'] = (int) $cfg['amber'];
            }
        }
        if (!empty($cfg['forceperf']) && $gradecount >= 2 && $gradeavg !== null) {
            if ($gradeavg < $cfg['perf_red']) {
                $out['performance'] = (int) $cfg['red'];
            } else if ($gradeavg < $cfg['passpercent']) {
                $out['performance'] = (int) $cfg['amber'];
            }
        }
        if (!empty($cfg['forcefail']) && $failshare !== null && $failed >= 1 && $gradecount >= (int) $cfg['fail_min']) {
            if ($failshare * 100 >= $cfg['fail_red'] - 1e-6 && $failed >= 2) {
                $out['failures'] = (int) $cfg['red'];
            } else if ($failshare * 100 >= $cfg['fail_amber'] - 1e-6) {
                $out['failures'] = (int) $cfg['amber'];
            }
        }
        return $out;
    }

    /**
     * Nivel (verde / amarillo / rojo) a partir del puntaje final.
     *
     * @param float|null $score
     * @param array $cfg
     * @return int
     */
    public static function level_for(?float $score, array $cfg): int {
        if ($score === null) {
            return self::LEVEL_NONE;
        }
        if ($score >= $cfg['red']) {
            return self::LEVEL_HIGH;
        }
        return $score >= $cfg['amber'] ? self::LEVEL_MEDIUM : self::LEVEL_LOW;
    }

    /**
     * Desfase horario (segundos) del usuario actual respecto de UTC.
     *
     * @param int $time
     * @return int
     */
    public static function tz_offset(int $time): int {
        $tz = \core_date::get_user_timezone_object();
        return (int) $tz->getOffset(new \DateTime('@' . $time));
    }
}
