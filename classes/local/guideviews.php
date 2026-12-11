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
 * Pantallas del profesor guía y del jefe de año: «Mis brigadas» y la gestión de asignaciones.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guideviews {
    /** @var int Días seguidos en riesgo alto a partir de los cuales cuenta «sin seguimiento». */
    public const HIGHDAYS = 7;

    /** @var int Días de instantáneas que se miran para saber desde cuándo dura el riesgo alto. */
    private const WINDOWDAYS = 60;

    /**
     * Situación de los estudiantes de una asignación en todos sus cursos con Alerta temprana activada.
     *
     * Usa los resultados guardados de cada curso (los mismos que ven sus profesores), sin recalcular.
     *
     * @param \stdClass $a Asignación.
     * @return array[] userid => user, cohortid, courses (lista, con sus evaluaciones desaprobadas y el total del curso),
     *                   maxlevel, failed, failing (asignaturas con el total por debajo del aprobado), exp, overdue, pending,
     *                   status
     */
    public static function brigade_data(\stdClass $a): array {
        global $DB;
        $members = guides::students($a);
        if (!$members) {
            return [];
        }
        $uids = array_keys($members);
        $users = [];
        foreach (array_chunk($uids, 1000) as $chunk) {
            $users += $DB->get_records_list('user', 'id', $chunk);
        }
        $mode = guides::grades_mode_for_user();
        $now = time();
        $today = usergetmidnight($now);
        $out = [];
        foreach ($members as $uid => $cohortid) {
            if (!isset($users[$uid]) || !empty($users[$uid]->deleted)) {
                continue;
            }
            $out[$uid] = ['user' => $users[$uid], 'cohortid' => $cohortid, 'courses' => [], 'maxlevel' => -1,
                'maxscore' => null, 'failed' => 0, 'failing' => 0, 'exp' => 0, 'overdue' => 0, 'pending' => 0, 'unattended' => [],
                'dismissed' => [], 'status' => null, 'statustime' => 0];
        }
        // Cursos en marcha, con el plugin activado, donde está matriculado algún estudiante de la brigada.
        [$in, $params] = $DB->get_in_or_equal(array_keys($out) ?: [0], SQL_PARAMS_NAMED, 'u');
        $sql = "SELECT DISTINCT e.courseid, ue.userid
                  FROM {user_enrolments} ue
                  JOIN {enrol} e ON e.id = ue.enrolid AND e.status = 0
                 WHERE ue.status = 0 AND ue.userid $in";
        $bycourse = [];
        foreach (helper::fetch($sql, $params) as $row) {
            $bycourse[(int) $row->courseid][] = (int) $row->userid;
        }
        unset($bycourse[SITEID]);
        // Todos los cursos de una vez; primero se descartan los que no están en marcha (sin leer su configuración).
        $courses = $bycourse ? $DB->get_records_list('course', 'id', array_keys($bycourse)) : [];
        $candidates = [];
        foreach ($bycourse as $cid => $cuids) {
            $course = $courses[$cid] ?? null;
            if (!$course) {
                continue;
            }
            $ended = (int) $course->enddate > (int) $course->startdate && (int) $course->enddate < $now;
            if ((int) $course->startdate > $now || $ended || !config::is_enabled($cid)) {
                continue;
            }
            $data = calculator::get_course_result($course);
            // Asignatura sin evaluaciones en Moodle: su riesgo no se calcula y no se lista (ni en el panorama ni en las
            // asignaturas del estudiante).
            if (!empty($data['meta']['noevals'])) {
                continue;
            }
            // Evaluaciones calificadas de todos los estudiantes del curso en dos consultas, y su total del curso en una.
            $allevals = $mode === 'levels' ? [] : gradeview::evaluations_bulk($cid, $data, $cuids, false);
            $info = ['pending' => '', 'hidden' => 0];
            $passpct = (float) config::get($cid)['passpercent'];
            $totals = $mode === 'levels' ? [] : coursetotals::bulk($cid, $cuids, $passpct, $info);
            $latest = casehistory::latest($cid);
            // Alertas descartadas por el profesor (baja médica, rotación, falsa alarma...): esa asignatura no cuenta como
            // riesgo ni como «sin atender», igual que en las listas del curso.
            $dismissed = dismissals::active($cid);
            $canview = has_capability('local/alertatemprana:view', \context_course::instance($cid));
            foreach ($cuids as $uid) {
                $r = $data['users'][$uid] ?? null;
                if (!$r || !isset($out[$uid])) {
                    continue;
                }
                $evals = array_values(array_filter($allevals[$uid] ?? [], fn($e) => $e['failed']));
                $failed = count($evals);
                // El total cuenta con al menos dos evaluaciones calificadas: con una, es esa misma evaluación.
                $total = count($allevals[$uid] ?? []) >= coursetotals::MIN_EVALS ? ($totals[$uid] ?? null) : null;
                $isdis = isset($dismissed[$uid]);
                $out[$uid]['courses'][] = [
                    'id' => $cid,
                    'shortname' => format_string($course->shortname),
                    'fullname' => format_string($course->fullname),
                    'level' => (int) $r['level'],
                    'score' => $r['score'] !== null ? round($r['score']) : '-',
                    'class' => helper::level_class((int) $r['level']),
                    'url' => $canview ? helper::url($cid, 'student', ['userid' => $uid])->out(false) : '',
                    'failed' => $failed,
                    'evals' => $evals,
                    'total' => $total,
                    'totalpending' => $info['pending'],
                    'totalhidden' => $info['hidden'],
                    'dismissed' => $isdis ? dismissals::reason_name($dismissed[$uid]->reason) : '',
                ];
                $out[$uid]['failed'] += $failed;
                $out[$uid]['failing'] += $total && $total['failing'] ? 1 : 0;
                $level = $isdis ? min((int) $r['level'], calculator::LEVEL_LOW) : (int) $r['level'];
                if ($level > $out[$uid]['maxlevel']) {
                    $out[$uid]['maxlevel'] = $level;
                }
                if ($r['score'] !== null && !$isdis) {
                    $out[$uid]['maxscore'] = max((float) $out[$uid]['maxscore'], (float) $r['score']);
                }
                if ($isdis) {
                    $out[$uid]['dismissed'][] = format_string($course->shortname) . ' (' .
                        \core_text::strtolower(dismissals::reason_name($dismissed[$uid]->reason)) . ')';
                }
                $fup = $latest[$uid] ?? null;
                // Candidato a «sin seguimiento»: riesgo alto ahora y alerta no descartada. Se decide después, con la fecha
                // en que empezó su riesgo alto (una sola consulta para todos los cursos).
                if ((int) $r['level'] === calculator::LEVEL_HIGH && !$isdis) {
                    $candidates[$cid][$uid] = ['short' => format_string($course->shortname),
                        'fup' => $fup ? (int) $fup->timecreated : 0, 'snapshots' => !empty(config::get($cid)['snapshots'])];
                }
                if ($fup && (int) $fup->timecreated > $out[$uid]['statustime']) {
                    $out[$uid]['status'] = $fup->status;
                    $out[$uid]['statustime'] = (int) $fup->timecreated;
                    $out[$uid]['statuscourse'] = format_string($course->shortname);
                }
            }
        }
        foreach (self::without_followup($candidates, $today, true) as $uid => $items) {
            $out[$uid]['unattended'] = array_column($items, 'text');
            $out[$uid]['unattendedcourses'] = array_column($items, 'course');
            $out[$uid]['unattendedcids'] = array_column($items, 'cid');
        }
        // Expedientes y medidas en cualquier curso (también terminados: el expediente sigue siendo historia del caso).
        $exps = $DB->get_records_select('local_alertatemprana_exp', "userid $in", $params, '', 'id, userid');
        foreach ($exps as $e) {
            $out[(int) $e->userid]['exp']++;
        }
        $meds = $DB->get_records_select(
            'local_alertatemprana_med',
            "userid $in AND outcome = :pending",
            $params + ['pending' => 'pending'],
            '',
            'id, userid, duedate'
        );
        foreach ($meds as $m) {
            $out[(int) $m->userid]['pending']++;
            if ((int) $m->duedate > 0 && (int) $m->duedate < $today) {
                $out[(int) $m->userid]['overdue']++;
            }
        }
        foreach ($out as &$row) {
            usort($row['courses'], fn($x, $y) => ($y['level'] <=> $x['level']) ?: ((int) $y['score'] <=> (int) $x['score']));
        }
        unset($row);
        uasort($out, fn($x, $y) => ($y['maxlevel'] <=> $x['maxlevel']) ?: ((float) $y['maxscore'] <=> (float) $x['maxscore'])
            ?: strcmp(fullname($x['user']), fullname($y['user'])));
        return $out;
    }

    /**
     * «Sin seguimiento»: en riesgo alto desde hace al menos HIGHDAYS días en una asignatura, sin ningún seguimiento (ni
     * expediente) registrado por su profesor desde que empezó ese riesgo alto. El riesgo medio («conviene vigilarlo») no
     * cuenta, y un estudiante que acaba de entrar en riesgo alto tampoco: su profesor aún no ha tenido tiempo.
     * Si el curso no guarda instantáneas no se sabe desde cuándo: cuenta el riesgo alto sin ningún seguimiento.
     *
     * @param array $candidates courseid => userid => [short, fup (fecha del último seguimiento o 0), snapshots (bool)]
     * @param int $today Inicio del día de hoy.
     * @param bool $detail Cada asignatura como [cid, course => nombre corto, text => «MET-2026 (12 días)»].
     * @return array userid => string[] («MET-2026 (12 días)») o, con $detail, los pares de arriba
     */
    public static function without_followup(array $candidates, int $today, bool $detail = false): array {
        global $DB;
        $out = [];
        if (!$candidates) {
            return $out;
        }
        // Inicio del episodio de riesgo alto de cada estudiante en cada curso: el día siguiente a su última instantánea
        // con un nivel menor o, si en la ventana todas son de riesgo alto, la primera. Una sola consulta.
        $uids = [];
        foreach ($candidates as $list) {
            $uids += $list;
        }
        $since = $today - self::WINDOWDAYS * DAYSECS;
        [$cin, $cparams] = $DB->get_in_or_equal(array_keys($candidates), SQL_PARAMS_NAMED, 'wc');
        [$uin, $uparams] = $DB->get_in_or_equal(array_keys($uids), SQL_PARAMS_NAMED, 'wu');
        $sql = "SELECT courseid, userid, MIN(snapdate) AS firstsnap,
                       MAX(CASE WHEN level < :high THEN snapdate ELSE 0 END) AS lastlow
                  FROM {local_alertatemprana_snap}
                 WHERE courseid $cin AND userid $uin AND snapdate >= :since
              GROUP BY courseid, userid";
        $starts = [];
        foreach (helper::fetch($sql, $cparams + $uparams + ['high' => calculator::LEVEL_HIGH, 'since' => $since]) as $row) {
            $starts[(int) $row->courseid][(int) $row->userid] = (int) $row->lastlow > 0
                ? (int) $row->lastlow + DAYSECS : (int) $row->firstsnap;
        }
        foreach ($candidates as $cid => $list) {
            foreach ($list as $uid => $c) {
                if (!$c['snapshots']) {
                    if (!$c['fup']) {
                        $out[$uid][] = $detail ? ['cid' => $cid, 'course' => $c['short'], 'text' => $c['short']] : $c['short'];
                    }
                    continue;
                }
                // Sin instantáneas aún del estudiante: el riesgo alto acaba de empezar.
                $start = $starts[$cid][$uid] ?? $today;
                $days = (int) floor(($today - $start) / DAYSECS);
                if ($days >= self::HIGHDAYS && $c['fup'] < $start) {
                    $text = get_string(
                        'guide_unattended_item',
                        'local_alertatemprana',
                        (object) ['course' => $c['short'], 'days' => $days]
                    );
                    $out[$uid][] = $detail ? ['cid' => $cid, 'course' => $c['short'], 'text' => $text] : $text;
                }
            }
        }
        return $out;
    }

    /**
     * Nivel del estudiante en una asignatura, como lo cuenta la lista: una alerta descartada cuenta como riesgo bajo.
     *
     * @param array $c Asignatura del estudiante (de collect()).
     * @return int
     */
    private static function course_level(array $c): int {
        return $c['dismissed'] !== '' ? min((int) $c['level'], calculator::LEVEL_LOW) : (int) $c['level'];
    }

    /**
     * Lo que muestra la columna «Riesgo» con una asignatura elegida en el filtro: el nivel en esa asignatura, si falta
     * su seguimiento y, si el estudiante está peor en otra, en cuál («Riesgo alto en PC»).
     *
     * @param array $d Estudiante (de collect()).
     * @return array[] Una entrada por asignatura.
     */
    private static function subject_view(array $d): array {
        $levels = [];
        foreach ($d['courses'] as $c) {
            $levels[(int) $c['id']] = self::course_level($c);
        }
        $max = $levels ? max($levels) : 0;
        $unattended = array_combine($d['unattendedcids'] ?? [], $d['unattendedcourses'] ?? []) ?: [];
        $out = [];
        foreach ($d['courses'] as $c) {
            $cid = (int) $c['id'];
            $worse = array_column(array_filter($d['courses'], fn($o) => $levels[(int) $o['id']] === $max), 'shortname');
            $out[] = [
                'cid' => $cid,
                'class' => helper::level_class($levels[$cid]),
                'name' => helper::level_name($levels[$cid]),
                'other' => $max > $levels[$cid] && $max >= calculator::LEVEL_MEDIUM ? get_string(
                    'guide_risk_other',
                    'local_alertatemprana',
                    (object) ['level' => helper::level_name($max), 'courses' => implode(', ', array_map(
                        fn($s) => '<span class="lat-nowrap">' . $s . '</span>',
                        $worse
                    ))]
                ) : '',
                'unattended' => isset($unattended[$cid]) ? get_string('guide_unattended', 'local_alertatemprana', (object) [
                    'days' => self::HIGHDAYS,
                    'courses' => '<span class="lat-nowrap">' . $unattended[$cid] . '</span>',
                ]) : '',
            ];
        }
        return $out;
    }

    /**
     * Texto de una asignación: «Profesor guía · Brigada 1.1» o «Jefe de año · Primer Año».
     *
     * @param \stdClass $a
     * @return string
     */
    public static function assignment_label(\stdClass $a): string {
        global $DB;
        if ($a->role === guides::ROLE_GUIDE) {
            $name = $DB->get_field('cohort', 'name', ['id' => $a->cohortid]);
        } else {
            $name = $DB->get_field('course_categories', 'name', ['id' => $a->categoryid]);
        }
        if (!$a->id) {
            // Vista de un año abierta por la dirección: no es «su» año.
            return get_string('guide_yearview_title', 'local_alertatemprana', format_string($name ?: ''));
        }
        return get_string('guide_role_' . $a->role, 'local_alertatemprana') . ' · ' . format_string($name ?: $a->name);
    }

    /**
     * Texto de la pestaña de una asignación: «Mi año · Primer Año» o «Mi brigada · Brigada 1.1».
     *
     * @param \stdClass $a
     * @return string
     */
    public static function tab_label(\stdClass $a): string {
        global $DB;
        if ($a->role === guides::ROLE_GUIDE) {
            $name = $DB->get_field('cohort', 'name', ['id' => $a->cohortid]);
            return get_string('tab_mybrigade', 'local_alertatemprana', format_string($name ?: $a->name));
        }
        $name = $DB->get_field('course_categories', 'name', ['id' => $a->categoryid]);
        return get_string($a->id ? 'tab_myyear' : 'tab_yearview', 'local_alertatemprana', format_string($name ?: $a->name));
    }

    /**
     * Pestaña de una asignación («Mi año» o «Mi brigada»).
     *
     * @param \stdClass $current La asignación que se muestra.
     * @return array
     */
    public static function mybrigades(\stdClass $current): array {
        global $DB, $OUTPUT;
        $data = self::brigade_data($current);
        $mode = guides::grades_mode_for_user();
        $cohortnames = [];
        if ($current->role === guides::ROLE_COORDINATOR) {
            $cohortnames = $DB->get_records_menu('cohort', null, '', 'id, name');
        }
        $showfailed = $mode !== 'levels';
        $kpi = ['high' => 0, 'medium' => 0, 'failing' => 0, 'failed' => 0, 'unattended' => 0, 'exp' => 0, 'overdue' => 0];
        // Asignaturas de la lista, para el filtro por asignatura.
        $subjects = [];
        // Avisos de los profesores en las dos últimas semanas.
        $notices = guidenotes::recent_notices(array_keys($data), time() - 14 * DAYSECS);
        // Antecedentes en el historial (asignaturas desaprobadas o expedientes en ciclos ya cerrados). Una consulta.
        $antecedents = history::antecedents(array_keys($data), $showfailed);
        $rows = [];
        $brigadeoptions = [];
        // Al abrir a un estudiante, «volver» regresa a esta pestaña (sus filtros los recuerda el navegador).
        $here = self::page_url($current)->out_as_local_url(false);
        foreach ($data as $uid => $d) {
            $kpi['high'] += $d['maxlevel'] === 3 ? 1 : 0;
            $kpi['medium'] += $d['maxlevel'] === 2 ? 1 : 0;
            $kpi['exp'] += $d['exp'] > 0 ? 1 : 0;
            $kpi['overdue'] += $d['overdue'] > 0 ? 1 : 0;
            $kpi['unattended'] += $d['unattended'] ? 1 : 0;
            $kpi['failed'] += $d['failed'] > 0 ? 1 : 0;
            $kpi['failing'] += $d['failing'] > 0 ? 1 : 0;
            $risk = array_values(array_filter(
                $d['courses'],
                fn($c) => $c['level'] >= calculator::LEVEL_MEDIUM && $c['dismissed'] === ''
            ));
            $level = max(0, $d['maxlevel']);
            // Situaciones por las que se puede filtrar la lista en el navegador (las mismas que cuentan las cifras).
            $flags = array_keys(array_filter([
                'high' => $d['maxlevel'] === calculator::LEVEL_HIGH,
                'medium' => $d['maxlevel'] === calculator::LEVEL_MEDIUM,
                'unattended' => !empty($d['unattended']),
                'exp' => $d['exp'] > 0,
                'overdue' => $d['overdue'] > 0,
                'failing' => $d['failing'] > 0,
                'failed' => $d['failed'] > 0,
                'failed3' => $d['failed'] >= 3,
                'history' => isset($antecedents[$uid]),
            ]));
            // Lo desaprobado, por asignatura: evaluaciones desaprobadas y total del curso por debajo del aprobado.
            $detail = [];
            $courseids = [];
            foreach ($d['courses'] as $c) {
                $courseids[] = $c['id'];
                $subjects[$c['id']] = $c['shortname'];
                $failing = !empty($c['total']['failing']);
                if (!$c['failed'] && !$failing) {
                    continue;
                }
                $detail[] = [
                    'cid' => $c['id'],
                    'short' => $c['shortname'],
                    'fullname' => $c['fullname'],
                    'url' => $c['url'],
                    'failed' => $c['failed'],
                    'hasfailed' => $c['failed'] > 0,
                    'failing' => $failing,
                    // En pantalla, solo la cifra («3,0 de 5»): la cabecera dice «evaluaciones · total». Para imprimir y
                    // para los lectores de pantalla, el texto completo («Total 3,0 de 5», «Nota final 3 de 5»).
                    'total' => $failing ? $c['total']['text'] : '',
                    'totallabel' => $failing ? get_string(
                        $c['total']['final'] ? 'guide_total_final' : 'guide_total',
                        'local_alertatemprana',
                        $c['total']['text']
                    ) : '',
                    'final' => $failing && !empty($c['total']['final']),
                    'passtext' => $failing ? ($c['total']['passtext'] ?? '') : '',
                    'evals' => implode(', ', array_column($c['evals'], 'name')),
                ];
            }
            usort($detail, fn($x, $y) => ($y['failed'] <=> $x['failed']) ?: ((int) $y['failing'] <=> (int) $x['failing']));
            if (isset($cohortnames[$d['cohortid']])) {
                $brigadeoptions[(int) $d['cohortid']] = format_string($cohortnames[$d['cohortid']]);
            }
            $rows[] = [
                'picture' => $OUTPUT->user_picture($d['user'], ['size' => 36, 'link' => false, 'class' => 'lat-avatar']),
                'name' => fullname($d['user']),
                'searchtext' => trim(fullname($d['user']) . ' ' . $d['user']->idnumber),
                'cohortid' => (int) $d['cohortid'],
                'flags' => implode(' ', $flags),
                'url' => (new \moodle_url('/local/alertatemprana/global.php', ['userid' => $uid, 'returnurl' => $here]))
                    ->out(false),
                'brigade' => format_string($cohortnames[$d['cohortid']] ?? ''),
                'levelclass' => $d['maxlevel'] >= 0 ? helper::level_class($level) : 'lat-lv0',
                'levelname' => $d['maxlevel'] >= 0 ? helper::level_name($level)
                    : get_string('guide_nocourses', 'local_alertatemprana'),
                'riskcourses' => $risk,
                // Con una asignatura elegida en el filtro, la fila es la de esa asignatura (ver subject_view()).
                'subjects' => self::subject_view($d),
                'levelsjson' => json_encode(array_map(
                    fn($c) => [self::course_level($c), $c['score'] === '-' ? -1 : $c['score']],
                    array_column($d['courses'], null, 'id')
                )),
                'unattcids' => implode(' ', $d['unattendedcids'] ?? []),
                'hasriskcourses' => !empty($risk),
                'ncourses' => get_string(
                    count($d['courses']) === 1 ? 'guide_ncourses_one' : 'guide_ncourses',
                    'local_alertatemprana',
                    count($d['courses'])
                ),
                'failed' => $d['failed'],
                'hasfailed' => $d['failed'] > 0,
                'failing' => $d['failing'],
                'detail' => $detail,
                'hasdetail' => !empty($detail),
                'hasevals' => $d['failed'] > 0,
                'courseids' => implode(' ', $courseids),
                // Para filtrar por asignatura en el navegador: [curso, desaprobadas, total desaprobado (0/1)].
                'detailjson' => json_encode(array_map(fn($x) => [$x['cid'], $x['failed'], $x['failing'] ? 1 : 0], $detail)),
                'exp' => $d['exp'],
                'hasexp' => $d['exp'] > 0,
                'pending' => $d['pending'],
                'overdue' => $d['overdue'],
                'hasoverdue' => $d['overdue'] > 0,
                'haspending' => $d['pending'] > 0,
                'hasstatus' => $d['status'] !== null,
                'status' => $d['status'] !== null ? helper::status_name($d['status']) : '',
                'statusclass' => $d['status'] !== null ? 'lat-st-' . $d['status'] : '',
                // De qué asignatura es el estado (el último seguimiento): «Sin seguimiento» puede faltar en otra.
                'statuscourse' => $d['statuscourse'] ?? '',
                'unattended' => implode(', ', $d['unattended']),
                // Una sola línea con las asignaturas; los días en riesgo alto de cada una, en el título.
                'hasunattended' => !empty($d['unattended']),
                // Cada nombre corto sin partir («MET-2026» no se corta por el guion); ya viene de format_string().
                'unattendedhtml' => get_string('guide_unattended', 'local_alertatemprana', (object) [
                    'days' => self::HIGHDAYS,
                    'courses' => implode(', ', array_map(
                        fn($c) => '<span class="lat-nowrap">' . $c . '</span>',
                        $d['unattendedcourses'] ?? []
                    )),
                ]),
                // En riesgo y sin ningún seguimiento: el estado se ve en «Caso» aunque aún no lleve 7 días.
                'nofollowup' => $d['status'] === null && $d['maxlevel'] >= calculator::LEVEL_MEDIUM,
                'unattendedtitle' => get_string(
                    'guide_unattended_title',
                    'local_alertatemprana',
                    implode(', ', $d['unattended'])
                ),
                'dismissed' => $d['dismissed']
                    ? get_string('guide_dismissed', 'local_alertatemprana', implode(', ', $d['dismissed'])) : '',
                'hashistory' => isset($antecedents[$uid]),
                'historytext' => isset($antecedents[$uid]) ? history::antecedents_text($antecedents[$uid]) : '',
                'hasnotices' => !empty($notices[$uid]),
                'noticestext' => !empty($notices[$uid]) ? get_string(
                    $notices[$uid] === 1 ? 'gnote_recent_one' : 'gnote_recent',
                    'local_alertatemprana',
                    $notices[$uid]
                ) : '',
            ];
        }
        // Cada cifra filtra la lista por esa situación al pulsarla.
        $kpis = [];
        $classes = ['high' => 'lat-lv3', 'medium' => 'lat-lv2', 'failing' => 'lat-lv3', 'failed' => 'lat-lv2',
            'unattended' => 'lat-lv2', 'exp' => 'lat-kpi-total', 'overdue' => 'lat-lv3'];
        foreach ($classes as $key => $class) {
            if (!$showfailed && in_array($key, ['failing', 'failed'], true)) {
                continue;
            }
            // Con color solo cuando hay algo: un 0 en rojo alarma sin motivo.
            $kpis[] = ['label' => get_string('guide_kpi_' . $key, 'local_alertatemprana'), 'value' => $kpi[$key],
                'class' => helper::kpi_class((int) $kpi[$key], $class), 'flag' => $key];
        }
        $statuses = $showfailed ? ['high', 'medium', 'failing', 'failed', 'failed3', 'unattended', 'exp', 'overdue', 'history']
            : ['high', 'medium', 'unattended', 'exp', 'overdue', 'history'];
        // Abierta por la dirección sin estar nombrada: sin período.
        $period = (int) $current->timestart
            ? userdate((int) $current->timestart, get_string('strftimedatefullshort', 'langconfig')) : '';
        if ($period !== '' && (int) $current->timeend) {
            $period .= ' – ' . userdate((int) $current->timeend, get_string('strftimedatefullshort', 'langconfig'));
        }
        return [
            'title' => self::assignment_label($current),
            'period' => $period,
            'ended' => (int) $current->timeend > 0 && (int) $current->timeend < time(),
            'report' => self::report_links($current->id ? ['a' => (int) $current->id]
                : ['categoryid' => (int) $current->categoryid]),
            'help' => helper::helps(['guide_kpis', 'guide_panorama', 'guide_students', 'guide_report']),
            'reportlabel' => get_string(
                $current->role === guides::ROLE_COORDINATOR ? 'rep_year' : 'rep_brigade',
                'local_alertatemprana'
            ),

            'kpis' => $kpis,
            'panorama' => self::panorama($current, $data, $notices, $showfailed),
            'highdays' => self::HIGHDAYS,
            'rows' => $rows,
            'hasrows' => !empty($rows),
            'total' => count($rows),
            'showbrigade' => $current->role === guides::ROLE_COORDINATOR,
            'showfailed' => $showfailed,
            'subjectoptions' => self::options($subjects),
            'hassubjects' => count($subjects) > 1,
            // Filtros de la lista: búsqueda para todos; brigada y situación para el jefe de año.
            'brigadeoptions' => self::options($brigadeoptions),
            'statusoptions' => array_map(fn($k) => ['value' => $k, 'label' => get_string(
                'guide_filter_' . $k,
                'local_alertatemprana',
                self::HIGHDAYS
            )], $statuses),
            // Los filtros se recuerdan por pestaña; la vista de un año abierta por la dirección no tiene asignación.
            'filterkey' => $current->id ? (int) $current->id : 'y' . (int) $current->categoryid,
            'printtitle' => self::assignment_label($current) . ' · ' . userdate(time(), get_string(
                'strftimedatefullshort',
                'langconfig'
            )),
            'filtercount' => get_string('guide_filter_count', 'local_alertatemprana', (object) ['shown' => '{shown}',
                'total' => count($rows)]),
        ];
    }

    /**
     * Opciones de un desplegable, ordenadas por nombre con los números en su orden natural (Brigada 2 antes que 10).
     *
     * @param string[] $names id => nombre
     * @return array[] Lista de [value, label]
     */
    private static function options(array $names): array {
        natcasesort($names);
        return array_map(fn($id, $name) => ['value' => $id, 'label' => $name], array_keys($names), array_values($names));
    }

    /**
     * Bloque «Panorama»: riesgo por asignatura, por brigada (jefe de año) y evolución semanal.
     *
     * @param \stdClass $current Asignación.
     * @param array $data De brigade_data().
     * @param int[] $notices userid => avisos recientes.
     * @param bool $showfailed Se ven las notas (no solo los niveles).
     * @return array|null Null si no hay estudiantes.
     */
    private static function panorama(\stdClass $current, array $data, array $notices, bool $showfailed): ?array {
        if (!$data) {
            return null;
        }
        $total = count($data);
        $min = panorama::min_students($total);
        // Una tabla por asignatura: el riesgo (barra en la fila) y, si se ven las notas, lo desaprobado.
        $risk = [];
        $hidden = 0;
        foreach (panorama::subjects($data) as $s) {
            $few = $s['students'] < $min;
            $hidden += $few ? 1 : 0;
            $risk[$s['id']] = ['id' => $s['id'], 'short' => $s['short'], 'fullname' => $s['name'],
                'students' => $s['students'], 'nobar' => $few] + ($few ? [] : helper::risk_bar(
                    $s['high'],
                    $s['medium'],
                    $s['students']
                ));
        }
        $failrows = $showfailed ? self::failed_by_subject($data) : [];
        $subjectrows = [];
        if ($failrows) {
            // En el orden de lo desaprobado; el riesgo de cada asignatura en su fila.
            foreach ($failrows as $f) {
                $subjectrows[] = $f + ($risk[$f['id']] ?? ['nobar' => true]);
            }
        } else {
            $subjectrows = array_values($risk);
        }

        $brigaderows = [];
        if ($current->role === guides::ROLE_COORDINATOR) {
            $cohorts = guides::brigade_cohorts((int) $current->categoryid);
            $names = array_map(fn($c) => format_string($c->name), $cohorts);
            $guidenames = guidereports::cohort_guides(array_keys($cohorts));
            foreach (panorama::brigades($data, $names, $guidenames, $notices) as $bid => $b) {
                if (!$b['students']) {
                    continue;
                }
                $brigaderows[] = [
                    'id' => (int) $bid,
                    'name' => $b['name'],
                    'showtitle' => get_string('pan_brigade_show', 'local_alertatemprana', $b['name']),
                    'guide' => $b['guide'],
                    'noguide' => $b['guide'] === '',
                    'students' => $b['students'],
                    'unattended' => $b['unattended'],
                    'exp' => $b['exp'],
                ] + helper::risk_bar($b['high'], $b['medium'], $b['students']);
            }
        }
        $hasbrigades = count($brigaderows) > 1;
        $evolution = panorama::evolution_chart(panorama::evolution(array_keys($data)));
        return [
            'subjectrows' => $subjectrows,
            'hassubjectrows' => !empty($subjectrows),
            'failcols' => !empty($failrows),
            'hastotalpending' => (bool) array_filter($failrows, fn($f) => $f['pending'] && !$f['pendingerror']),
            'hastotalerror' => (bool) array_filter(array_column($failrows, 'pendingerror')),
            'hasnototal' => (bool) array_filter(array_column($failrows, 'nototal')),
            'hidden' => $hidden ? get_string('pan_hidden', 'local_alertatemprana', $min) : '',
            'nobartitle' => get_string('pan_hidden', 'local_alertatemprana', $min),
            'brigaderows' => $brigaderows,
            'hasbrigaderows' => $hasbrigades,
            'evolution' => $evolution,
            'noevolution' => $evolution === '',
        ];
    }

    /**
     * Lo desaprobado por asignatura: cuántos estudiantes tienen alguna evaluación desaprobada, tres o más, el total del
     * curso por debajo del aprobado, y la evaluación que más desaprueba.
     *
     * @param array $data De brigade_data().
     * @return array[] Filas, de más a menos estudiantes con evaluaciones desaprobadas (en porcentaje).
     */
    public static function failed_by_subject(array $data): array {
        $by = [];
        foreach ($data as $d) {
            foreach ($d['courses'] as $c) {
                $id = $c['id'];
                $by[$id] = $by[$id] ?? ['id' => $id, 'short' => $c['shortname'], 'fullname' => $c['fullname'],
                    'students' => 0, 'withfailed' => 0, 'failed3' => 0, 'failing' => 0, 'evals' => [],
                    'pending' => (string) ($c['totalpending'] ?? ''), 'nototal' => (int) ($c['totalhidden'] ?? 0)];
                $by[$id]['students']++;
                $by[$id]['withfailed'] += $c['failed'] > 0 ? 1 : 0;
                $by[$id]['failed3'] += $c['failed'] >= 3 ? 1 : 0;
                $by[$id]['failing'] += !empty($c['total']['failing']) ? 1 : 0;
                foreach ($c['evals'] as $e) {
                    $by[$id]['evals'][$e['name']] = ($by[$id]['evals'][$e['name']] ?? 0) + 1;
                }
            }
        }
        $rows = [];
        foreach ($by as $s) {
            $top = '';
            if ($s['evals']) {
                arsort($s['evals']);
                $name = (string) array_key_first($s['evals']);
                $top = get_string('pan_fail_top', 'local_alertatemprana', (object) ['name' => $name,
                    'n' => $s['evals'][$name], 'total' => $s['students']]);
            }
            $rows[] = [
                'id' => $s['id'],
                'short' => $s['short'],
                'fullname' => $s['fullname'],
                'students' => $s['students'],
                'withfailed' => $s['withfailed'],
                'withfailedpct' => (int) round(100 * $s['withfailed'] / $s['students']),
                'failed3' => $s['failed3'],
                'failing' => $s['failing'],
                'pending' => $s['pending'] !== '',
                'pendingerror' => $s['pending'] === 'error',
                'nototal' => $s['nototal'],
                'top' => $top,
            ];
        }
        usort($rows, fn($x, $y) => ($y['withfailed'] / $y['students'] <=> $x['withfailed'] / $x['students'])
            ?: ($y['failing'] <=> $x['failing']) ?: strcmp($x['short'], $y['short']));
        return $rows;
    }

    /**
     * Dirección de la pestaña de una asignación (o de la vista de un año abierta por la dirección).
     *
     * @param \stdClass $a
     * @return \moodle_url
     */
    public static function page_url(\stdClass $a): \moodle_url {
        return new \moodle_url('/local/alertatemprana/mybrigades.php', $a->id ? ['a' => $a->id]
            : ['year' => $a->categoryid]);
    }

    /**
     * Enlaces de descarga de un informe (Excel y PDF).
     *
     * @param array $params a, cohortid o categoryid.
     * @return array
     */
    public static function report_links(array $params): array {
        $url = fn($format) => (new \moodle_url('/local/alertatemprana/report.php', $params + ['format' => $format]))->out(false);
        return ['xlsxurl' => $url('xlsx'), 'pdfurl' => $url('pdf')];
    }

    /**
     * Pantalla de gestión de una categoría: jefes de año y guías de cada cohorte, con su historia.
     *
     * @param \core_course_category $category
     * @param array $keep Parámetros que se conservan en los enlaces (página de origen).
     * @return array
     */
    public static function manage_category(\core_course_category $category, array $keep = []): array {
        global $DB;
        $catid = (int) $category->id;
        $all = guides::for_category($catid);
        $userids = array_unique(array_map(fn($a) => (int) $a->userid, $all));
        $users = $userids ? $DB->get_records_list('user', 'id', $userids) : [];
        $fmt = get_string('strftimedatefullshort', 'langconfig');
        $row = function (\stdClass $a) use ($users, $fmt, $catid, $keep) {
            $live = guides::is_live($a, false);
            // Nombramiento vigente sin fecha de fin desde hace más de 10 meses: al empezar otro curso académico, si la cohorte
            // se reutiliza con estudiantes nuevos, ese guía los vería sin que nadie lo haya decidido.
            $old = $live && (int) $a->timeend === 0 && (int) $a->timestart < time() - guides::OLDDAYS * DAYSECS;
            return [
                'old' => $old,
                'id' => (int) $a->id,
                'name' => isset($users[$a->userid]) ? fullname($users[$a->userid]) : '-',
                'target' => format_string((string) $a->name),
                'from' => userdate((int) $a->timestart, $fmt),
                'to' => (int) $a->timeend ? userdate((int) $a->timeend, $fmt) : '',
                'hasto' => (int) $a->timeend > 0,
                'live' => $live,
                'finishurl' => (new \moodle_url('/local/alertatemprana/guides.php', ['categoryid' => $catid,
                    'action' => 'finish', 'a' => $a->id, 'sesskey' => sesskey()] + $keep))->out(false),
            ];
        };
        $coordinators = [];
        $history = [];
        $byco = [];
        foreach ($all as $a) {
            if (!guides::is_live($a, false)) {
                if ((int) $a->timestart <= time()) {
                    $history[] = $row($a) + ['role' => get_string('guide_role_' . $a->role, 'local_alertatemprana')];
                    continue;
                }
            }
            if ($a->role === guides::ROLE_COORDINATOR) {
                $coordinators[] = $row($a);
            } else {
                $byco[(int) $a->cohortid][] = $row($a);
            }
        }
        $cohorts = [];
        foreach (guides::brigade_cohorts($catid) as $c) {
            $cohorts[] = [
                'name' => format_string($c->name),
                'size' => $DB->count_records('cohort_members', ['cohortid' => $c->id]),
                'guides' => $byco[(int) $c->id] ?? [],
                'hasguides' => !empty($byco[(int) $c->id]),
                'assignurl' => (new \moodle_url('/local/alertatemprana/guides.php', ['categoryid' => $catid,
                    'action' => 'assign', 'cohortid' => $c->id] + $keep))->out(false),
                'report' => self::report_links(['cohortid' => (int) $c->id]),
            ];
        }
        $canall = guides::can_manage_all();
        return [
            'category' => format_string($category->get_nested_name(false)),
            'coordinators' => $coordinators,
            'hascoordinators' => !empty($coordinators),
            'canassigncoordinator' => $canall,
            'coordinatorurl' => (new \moodle_url('/local/alertatemprana/guides.php', ['categoryid' => $catid,
                'action' => 'assign', 'role' => guides::ROLE_COORDINATOR] + $keep))->out(false),
            'cohorts' => $cohorts,
            'hascohorts' => !empty($cohorts),
            'history' => $history,
            'hashistory' => !empty($history),
            'report' => $cohorts ? self::report_links(['categoryid' => $catid]) : null,
            'help' => helper::helps(['guides_coordinator', 'guides_cohorts', 'guides_history']),
            'cohortsurl' => has_capability('moodle/cohort:manage', \context_coursecat::instance($catid))
                ? (new \moodle_url('/cohort/index.php', ['contextid' => \context_coursecat::instance($catid)->id]))->out(false)
                : '',
        ];
    }

    /**
     * Lista de categorías con cohortes que el usuario puede gestionar.
     *
     * @param array $keep Parámetros que se conservan en los enlaces (página de origen).
     * @return array
     */
    public static function manage_index(array $keep = []): array {
        global $DB;
        $cats = [];
        foreach (guides::manageable_categories() as $cat) {
            $all = guides::for_category((int) $cat->id);
            $live = array_filter($all, fn($a) => guides::is_live($a, false));
            $coord = array_filter($live, fn($a) => $a->role === guides::ROLE_COORDINATOR);
            $users = $coord ? $DB->get_records_list('user', 'id', array_map(fn($a) => $a->userid, $coord)) : [];
            $brigades = guides::brigade_cohorts((int) $cat->id);
            $ncohorts = count($brigades);
            $guided = count(array_intersect_key(array_flip(array_map(
                fn($a) => (int) $a->cohortid,
                array_filter($live, fn($a) => $a->role === guides::ROLE_GUIDE)
            )), $brigades));
            $cats[] = [
                'name' => format_string($cat->get_nested_name(false)),
                'url' => (new \moodle_url('/local/alertatemprana/guides.php', ['categoryid' => $cat->id] + $keep))->out(false),
                'coordinators' => implode(', ', array_map(fn($u) => fullname($u), $users)),
                'hascoordinators' => !empty($users),
                'ncohorts' => $ncohorts,
                'guided' => $guided,
                'complete' => $guided >= $ncohorts,
                'report' => self::report_links(['categoryid' => (int) $cat->id]),
            ];
        }
        return ['categories' => $cats, 'hascategories' => !empty($cats), 'help' => helper::helps(['guides_index'])];
    }
}
