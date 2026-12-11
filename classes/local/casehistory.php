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
 * Historia del caso de cada estudiante: seguimientos, expediente de riesgo, medidas del plan y alertas descartadas,
 * leídos de sus propias tablas y ordenados en una sola línea de tiempo (sin copiar datos entre tablas).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class casehistory {
    /**
     * Último estado del caso de cada estudiante: su último seguimiento o, si tiene expediente abierto y ningún
     * seguimiento propio, «en seguimiento» por el expediente.
     *
     * @param int $courseid
     * @return \stdClass[] userid => registro con la forma de un seguimiento (fromexp = true si sale del expediente).
     */
    public static function latest(int $courseid): array {
        global $DB;
        $map = followups::latest($courseid);
        $exps = $DB->get_records(
            'local_alertatemprana_exp',
            ['courseid' => $courseid],
            '',
            'id, userid, seq, timecreated, usermodified'
        );
        foreach ($exps as $exp) {
            $uid = (int) $exp->userid;
            if (isset($map[$uid])) {
                continue;
            }
            $map[$uid] = (object) [
                'id' => 0,
                'courseid' => $courseid,
                'userid' => $uid,
                'authorid' => (int) $exp->usermodified,
                'status' => 'monitoring',
                'note' => get_string('case_exp_opened_text', 'local_alertatemprana', expedientes::code($courseid, (int) $exp->seq)),
                'messagesent' => 0,
                'score' => null,
                'level' => null,
                'timecreated' => (int) $exp->timecreated,
                'nextreview' => 0,
                'reviewnotified' => 0,
                'fromexp' => true,
            ];
        }
        return $map;
    }

    /**
     * Estudiantes cuyo plan de medidas está completo (ninguna pendiente) y cuya última medida valorada fue un avance.
     *
     * @param int $courseid
     * @return bool[] userid => true
     */
    public static function plan_completed(int $courseid): array {
        global $DB;
        $byuser = [];
        $sql = "SELECT m.id, m.userid, m.outcome, m.progress, m.duedate, m.timecreated
                  FROM {local_alertatemprana_med} m
                  JOIN {local_alertatemprana_exp} e ON e.courseid = m.courseid AND e.userid = m.userid
                 WHERE m.courseid = :c";
        foreach (helper::fetch($sql, ['c' => $courseid]) as $m) {
            $byuser[(int) $m->userid][] = $m;
        }
        $out = [];
        foreach ($byuser as $uid => $measures) {
            if (array_filter($measures, fn($m) => $m->outcome === 'pending')) {
                continue;
            }
            $rated = array_values(array_filter($measures, fn($m) => (string) $m->progress !== '' && $m->progress !== 'none'));
            usort($rated, fn($a, $b) => self::measure_time($a) <=> self::measure_time($b) ?: (int) $a->id <=> (int) $b->id);
            if ($rated && end($rated)->progress === 'advance') {
                $out[$uid] = true;
            }
        }
        return $out;
    }

    /**
     * Medidas del expediente todavía pendientes de un estudiante.
     *
     * @param int $courseid
     * @param int $userid
     * @return int
     */
    public static function pending_measures(int $courseid, int $userid): int {
        global $DB;
        return $DB->count_records('local_alertatemprana_med', ['courseid' => $courseid, 'userid' => $userid, 'outcome' =>
            'pending']);
    }

    /**
     * Fecha de una medida en la línea de tiempo: la fecha prevista o, si no la tiene, la de registro.
     *
     * @param \stdClass $m
     * @return int
     */
    private static function measure_time(\stdClass $m): int {
        return (int) $m->duedate ?: (int) $m->timecreated;
    }

    /**
     * Todas las actuaciones sobre los estudiantes indicados, de la más reciente a la más antigua.
     *
     * @param int $courseid
     * @param int[]|null $userids Estudiantes (null = todos los del curso).
     * @return array[] Cada actuación: type, time, userid, courseid, status, label, text, authorid, messagesent, review,
     *                 score, level, overdue.
     */
    public static function events(int $courseid, ?array $userids = null): array {
        global $DB;
        if ($userids !== null && !$userids) {
            return [];
        }
        $where = 'courseid = :c';
        $params = ['c' => $courseid];
        if ($userids !== null) {
            [$in, $inparams] = $DB->get_in_or_equal(array_map('intval', $userids), SQL_PARAMS_NAMED, 'ch');
            $where .= " AND userid $in";
            $params += $inparams;
        }
        $today = usergetmidnight(time());
        $events = [];
        $base = ['courseid' => $courseid, 'messagesent' => false, 'review' => 0, 'score' => null, 'level' => null,
            'overdue' => false];

        foreach ($DB->get_records_select('local_alertatemprana_fup', $where, $params) as $f) {
            $events[] = [
                'type' => 'followup',
                'id' => (int) $f->id,
                'time' => (int) $f->timecreated,
                'userid' => (int) $f->userid,
                'status' => $f->status,
                'label' => helper::status_name($f->status),
                'text' => (string) $f->note,
                'authorid' => (int) $f->authorid,
                'messagesent' => (bool) $f->messagesent,
                'review' => (int) $f->nextreview,
                'score' => $f->score,
                'level' => $f->level,
            ] + $base;
        }
        $codes = [];
        foreach ($DB->get_records_select('local_alertatemprana_exp', $where, $params) as $e) {
            $code = expedientes::code($courseid, (int) $e->seq);
            $codes[(int) $e->userid] = $code;
            $events[] = [
                'type' => 'expediente',
                'id' => (int) $e->id,
                'time' => (int) $e->timecreated,
                'userid' => (int) $e->userid,
                'status' => 'exp',
                'label' => get_string('case_exp_opened', 'local_alertatemprana'),
                'text' => get_string('case_exp_opened_text', 'local_alertatemprana', $code),
                'authorid' => (int) $e->usermodified,
            ] + $base;
        }
        foreach ($DB->get_records_select('local_alertatemprana_med', $where, $params) as $m) {
            $parts = [(string) $m->measure];
            if ($m->outcome !== 'pending') {
                $result = get_string('moutcome_' . $m->outcome, 'local_alertatemprana');
                if (trim((string) $m->result) !== '') {
                    $result .= ' · ' . trim((string) $m->result);
                }
                $parts[] = get_string('case_measure_result', 'local_alertatemprana', $result);
            }
            if ((string) $m->progress !== '' && $m->progress !== 'none') {
                $assessment = get_string('mprogress_' . $m->progress, 'local_alertatemprana');
                if (trim((string) $m->assessment) !== '') {
                    $assessment .= ': ' . trim((string) $m->assessment);
                }
                $parts[] = get_string('case_measure_progress', 'local_alertatemprana', $assessment);
            }
            $events[] = [
                'type' => 'measure',
                'id' => (int) $m->id,
                'time' => self::measure_time($m),
                'userid' => (int) $m->userid,
                'status' => $m->outcome === 'pending' ? 'measure-pending' : 'measure',
                'label' => get_string('mtype_' . $m->mtype, 'local_alertatemprana'),
                'text' => implode(' — ', array_filter($parts, fn($p) => trim($p) !== '')),
                'authorid' => (int) $m->usermodified,
                'overdue' => $m->outcome === 'pending' && (int) $m->duedate > 0 && (int) $m->duedate < $today,
            ] + $base;
        }
        foreach ($DB->get_records_select('local_alertatemprana_dis', $where, $params) as $d) {
            $events[] = [
                'type' => 'dismissal',
                'id' => (int) $d->id,
                'time' => (int) $d->timecreated,
                'userid' => (int) $d->userid,
                'status' => 'dismissed',
                'label' => get_string('case_dismissed', 'local_alertatemprana'),
                'text' => dismissals::reason_name($d->reason) . (trim((string) $d->note) !== '' ? ': ' .
                    trim((string) $d->note) : ''),
                'authorid' => (int) $d->authorid,
            ] + $base;
            if (!(int) $d->active && (int) $d->timerevoked > 0) {
                $events[] = [
                    'type' => 'reactivated',
                    'id' => (int) $d->id,
                    'time' => (int) $d->timerevoked,
                    'userid' => (int) $d->userid,
                    'status' => 'reactivated',
                    'label' => get_string('case_reactivated', 'local_alertatemprana'),
                    'text' => '',
                    'authorid' => (int) $d->revokedby,
                ] + $base;
            }
        }
        $order = ['reactivated' => 5, 'dismissal' => 4, 'followup' => 3, 'measure' => 2, 'expediente' => 1];
        usort($events, fn($a, $b) => ($b['time'] <=> $a['time']) ?: ($order[$b['type']] <=> $order[$a['type']])
            ?: ($b['id'] <=> $a['id']));
        return $events;
    }

    /**
     * Actuaciones con la forma de un registro de seguimiento (para las exportaciones).
     *
     * @param int $courseid
     * @param int[]|null $userids
     * @return \stdClass[] Con label (texto del tipo o estado) además de los campos de un seguimiento.
     */
    public static function records(int $courseid, ?array $userids = null): array {
        return array_map(fn($e) => (object) [
            'userid' => $e['userid'],
            'timecreated' => $e['time'],
            'status' => $e['status'],
            'label' => $e['label'],
            'note' => $e['text'],
            'authorid' => $e['authorid'],
            'score' => $e['score'],
            'level' => $e['level'],
            'messagesent' => $e['messagesent'] ? 1 : 0,
            'nextreview' => $e['review'],
            'type' => $e['type'],
        ], self::events($courseid, $userids));
    }

    /**
     * Filas para las plantillas (misma forma que el historial de seguimientos).
     *
     * @param int $courseid
     * @param array[] $events Resultado de events().
     * @param \stdClass[]|null $students userid => usuario, para mostrar el nombre del estudiante.
     * @return array[]
     */
    public static function rows(int $courseid, array $events, ?array $students = null): array {
        global $DB;
        $authorids = array_unique(array_filter(array_map(fn($e) => (int) $e['authorid'], $events)));
        $authors = $authorids ? $DB->get_records_list('user', 'id', $authorids) : [];
        $fmt = get_string('strftimedatefullshort', 'langconfig');
        $rows = [];
        foreach ($events as $e) {
            $student = $students[$e['userid']] ?? null;
            $rows[] = [
                'type' => $e['type'],
                'date' => $e['type'] === 'measure' ? userdate($e['time'], $fmt) : helper::date($e['time']),
                'student' => $student ? fullname($student) : '',
                'hasstudent' => (bool) $student,
                'studenturl' => $student ? helper::url($courseid, 'student', ['userid' => $e['userid']])->out(false) : '',
                'status' => $e['label'],
                'statusclass' => 'lat-st-' . $e['status'],
                'note' => s($e['text']),
                'hasnote' => trim($e['text']) !== '',
                'author' => isset($authors[$e['authorid']]) ? fullname($authors[$e['authorid']]) : '',
                'messagesent' => $e['messagesent'],
                'hasreview' => !empty($e['review']),
                'review' => !empty($e['review']) ? userdate((int) $e['review'], $fmt) : '',
                'reviewdue' => false,
                'reviewts' => (int) $e['review'],
                'overdue' => $e['overdue'],
                'score' => $e['score'] !== null ? round((float) $e['score']) : '',
                'hasscore' => $e['score'] !== null,
                'levelclass' => $e['level'] !== null ? helper::level_class((int) $e['level']) : '',
            ];
        }
        return $rows;
    }
}
