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
 * Case history of each student: follow-ups, risk file, plan measures and dismissed alerts, read from
 * their own tables and sorted on a single timeline (without copying data between tables).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class casehistory {
    /** @var string[] Fields that say who recorded an action. */
    private const AUTHORS = ['authorid', 'usermodified', 'revokedby'];

    /** @var string[][] Fields of each table kept when the course closes. No field of AUTHORS goes last (see forget_author()). */
    private const ARCHIVED = [
        'fup' => ['id', 'authorid', 'status', 'note', 'messagesent', 'nextreview', 'score', 'level', 'timecreated'],
        'exp' => ['id', 'usermodified', 'seq', 'timecreated'],
        'med' => ['id', 'usermodified', 'mtype', 'measure', 'duedate', 'result', 'outcome', 'progress', 'assessment',
            'timecreated', 'timemodified'],
        'dis' => ['id', 'authorid', 'revokedby', 'reason', 'note', 'active', 'timecreated', 'timerevoked'],
    ];

    /**
     * Latest case status of each student: their last follow-up or, if they have an open risk file and no follow-up
     * of their own, "in follow-up" because of the risk file.
     *
     * @param int $courseid
     * @return \stdClass[] userid => record shaped like a follow-up (fromexp = true if it comes from the risk file), with
     *                     acted = when someone last acted on the student (follow-up other than "pending" or risk file;
     *                     0 = never).
     */
    public static function latest(int $courseid): array {
        global $DB;
        $map = followups::latest($courseid);
        // When someone last acted on each student: a follow-up ("pending" says nothing was done yet) or a risk file.
        $acted = $DB->get_records_sql_menu(
            "SELECT userid, MAX(timecreated)
               FROM {local_alertatemprana_fup}
              WHERE courseid = :c AND status <> :pending
           GROUP BY userid",
            ['c' => $courseid, 'pending' => 'pending']
        );
        $exps = $DB->get_records(
            'local_alertatemprana_exp',
            ['courseid' => $courseid],
            '',
            'id, userid, seq, timecreated, usermodified'
        );
        foreach ($exps as $exp) {
            $acted[$exp->userid] = max((int) ($acted[$exp->userid] ?? 0), (int) $exp->timecreated);
        }
        foreach ($map as $uid => $rec) {
            $rec->acted = (int) ($acted[$uid] ?? 0);
        }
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
                'acted' => (int) $acted[$uid],
            ];
        }
        return $map;
    }

    /**
     * Students whose measures plan is complete (none pending) and whose last assessed measure was a progress.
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
     * Risk file measures of a student still pending.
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
     * Date of a measure on the timeline: the planned date or, if it has none, the recording date.
     *
     * @param \stdClass $m
     * @return int
     */
    private static function measure_time(\stdClass $m): int {
        return (int) $m->duedate ?: (int) $m->timecreated;
    }

    /**
     * All actions on the given students, from the most recent to the oldest.
     *
     * @param int $courseid
     * @param int[]|null $userids Students (null = all of the course).
     * @param bool $notes With the notices to the class tutor and the notes the tutor wrote about this course.
     * @return array[] Each action: type, time, created, userid, courseid, status, label, text, to, authorid, messagesent,
     *                 review, score, level, overdue.
     */
    public static function events(int $courseid, ?array $userids = null, bool $notes = true): array {
        if ($userids !== null && !$userids) {
            return [];
        }
        $events = self::build($courseid, self::raw($courseid, $userids));
        if ($notes) {
            $events = self::sort(array_merge($events, guidenotes::course_events($courseid, $userids)));
        }
        return $events;
    }

    /**
     * Records of the cases of a course, as they are stored.
     *
     * @param int $courseid
     * @param int[]|null $userids Students (null = all of the course).
     * @return \stdClass[][] fup, exp, med and dis => records.
     */
    private static function raw(int $courseid, ?array $userids): array {
        global $DB;
        $where = 'courseid = :c';
        $params = ['c' => $courseid];
        if ($userids !== null) {
            [$in, $inparams] = $DB->get_in_or_equal(array_map('intval', $userids), SQL_PARAMS_NAMED, 'ch');
            $where .= " AND userid $in";
            $params += $inparams;
        }
        $raw = [];
        foreach (array_keys(self::ARCHIVED) as $table) {
            $raw[$table] = $DB->get_records_select('local_alertatemprana_' . $table, $where, $params);
        }
        return $raw;
    }

    /**
     * Records of the cases of each student, to keep them in the history when the course closes.
     *
     * @param int $courseid
     * @param int[] $userids
     * @return string[] userid => JSON (only the students with something recorded).
     */
    public static function archive(int $courseid, array $userids): array {
        $byuser = [];
        foreach ($userids ? self::raw($courseid, $userids) : [] as $table => $records) {
            foreach ($records as $r) {
                $row = [];
                foreach (self::ARCHIVED[$table] as $field) {
                    $value = $r->$field;
                    $row[$field] = in_array($field, self::AUTHORS, true) || $field === 'id' ? (int) $value : $value;
                }
                $byuser[(int) $r->userid][$table][] = $row;
            }
        }
        return array_map(fn($data) => json_encode($data, JSON_UNESCAPED_UNICODE), $byuser);
    }

    /**
     * Actions kept in the history of a student (a closed course).
     *
     * @param int $courseid
     * @param int $userid
     * @param string|null $json From archive().
     * @return array[] Same shape as events().
     */
    public static function archived_events(int $courseid, int $userid, ?string $json): array {
        $data = $json ? json_decode($json, true) : null;
        if (!is_array($data)) {
            return [];
        }
        $raw = [];
        foreach (array_keys(self::ARCHIVED) as $table) {
            $raw[$table] = array_map(fn($r) => (object) ($r + ['userid' => $userid]), $data[$table] ?? []);
        }
        // Nothing is overdue in a closed course.
        return array_map(fn($e) => ['overdue' => false, 'review' => 0] + $e, self::build($courseid, $raw));
    }

    /**
     * Unlinks a person from the archived actions they recorded.
     *
     * @param int $userid
     */
    public static function forget_author(int $userid): void {
        global $DB;
        $table = history::TABLE;
        foreach (self::AUTHORS as $i => $field) {
            $like = $DB->sql_like('actions', ':a' . $i);
            $params = ['a' . $i => '%"' . $field . '":' . $userid . ',%'];
            $rows = $DB->get_records_select($table, $like, $params, '', 'id, actions');
            foreach ($rows as $row) {
                $DB->set_field($table, 'actions', str_replace(
                    '"' . $field . '":' . $userid . ',',
                    '"' . $field . '":0,',
                    $row->actions
                ), ['id' => $row->id]);
            }
        }
    }

    /**
     * Actions of the given records, from the most recent to the oldest.
     *
     * @param int $courseid
     * @param \stdClass[][] $raw From raw().
     * @return array[]
     */
    private static function build(int $courseid, array $raw): array {
        $today = usergetmidnight(time());
        $events = [];
        $base = ['courseid' => $courseid, 'messagesent' => false, 'review' => 0, 'score' => null, 'level' => null,
            'overdue' => false, 'to' => ''];

        foreach ($raw['fup'] as $f) {
            $events[] = [
                'type' => 'followup',
                'id' => (int) $f->id,
                'time' => (int) $f->timecreated,
                'created' => (int) $f->timecreated,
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
        foreach ($raw['exp'] as $e) {
            $code = expedientes::code($courseid, (int) $e->seq);
            $events[] = [
                'type' => 'expediente',
                'id' => (int) $e->id,
                'time' => (int) $e->timecreated,
                'created' => (int) $e->timecreated,
                'userid' => (int) $e->userid,
                'status' => 'exp',
                'label' => get_string('case_exp_opened', 'local_alertatemprana'),
                'text' => get_string('case_exp_opened_text', 'local_alertatemprana', $code),
                'authorid' => (int) $e->usermodified,
            ] + $base;
        }
        foreach ($raw['med'] as $m) {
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
                'created' => max((int) $m->timecreated, (int) $m->timemodified),
                'userid' => (int) $m->userid,
                'status' => $m->outcome === 'pending' ? 'measure-pending' : 'measure',
                'label' => get_string('mtype_' . $m->mtype, 'local_alertatemprana'),
                'text' => implode(' — ', array_filter($parts, fn($p) => trim($p) !== '')),
                'authorid' => (int) $m->usermodified,
                'overdue' => $m->outcome === 'pending' && (int) $m->duedate > 0 && (int) $m->duedate < $today,
            ] + $base;
        }
        foreach ($raw['dis'] as $d) {
            $events[] = [
                'type' => 'dismissal',
                'id' => (int) $d->id,
                'time' => (int) $d->timecreated,
                'created' => (int) $d->timecreated,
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
                    'created' => (int) $d->timerevoked,
                    'userid' => (int) $d->userid,
                    'status' => 'reactivated',
                    'label' => get_string('case_reactivated', 'local_alertatemprana'),
                    'text' => '',
                    'authorid' => (int) $d->revokedby,
                ] + $base;
            }
        }
        return self::sort($events);
    }

    /**
     * Sorts actions from the most recent to the oldest.
     *
     * @param array[] $events
     * @return array[]
     */
    public static function sort(array $events): array {
        $order = ['tutornote' => 7, 'notice' => 6, 'reactivated' => 5, 'dismissal' => 4,
            'followup' => 3, 'measure' => 2, 'expediente' => 1];
        usort($events, fn($a, $b) => ($b['time'] <=> $a['time']) ?: ($order[$b['type']] <=> $order[$a['type']])
            ?: ($b['id'] <=> $a['id']));
        return $events;
    }

    /**
     * Actions shaped like a follow-up record (for the exports).
     *
     * @param int $courseid
     * @param int[]|null $userids
     * @return \stdClass[] With label (text of the type or status) besides the fields of a follow-up.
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
     * Rows for the templates (same shape as the follow-up history).
     *
     * @param int $courseid
     * @param array[] $events Result of events().
     * @param \stdClass[]|null $students userid => user, to show the student's name.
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
                'to' => $e['to'],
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
