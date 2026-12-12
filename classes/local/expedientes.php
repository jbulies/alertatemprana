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
 * Risk file of each student: data the plugin does not obtain by itself (attendance, face-to-face
 * assessments, measures and their assessment) and measures plan.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class expedientes {
    /** @var string[] Measure types. */
    public const TYPES = ['consult', 'retest', 'extra', 'other'];

    /** @var string[] Result of a measure. */
    public const OUTCOMES = ['pending', 'passed', 'failed'];

    /** @var string[] Assessment of the evolution. */
    public const PROGRESS = ['', 'advance', 'same', 'setback'];

    /** @var string[] Numeric fields of attendance (hours) and assessment (counts). */
    public const HOURS = ['abs_total', 'abs_unjust', 'abs_conf', 'abs_taller', 'abs_practice', 'abs_seminar', 'abs_et'];

    /** @var string[] */
    public const COUNTS = ['eval_total', 'eval_fail', 'freq_total', 'freq_fail', 'part_total', 'part_fail'];

    /** @var string[] Fields of the official Cuban template: only shown and edited with the Cuban profile. */
    public const CUBAN_FIELDS = ['number', 'abs_conf', 'abs_taller', 'abs_practice', 'abs_seminar', 'abs_et', 'freq_total',
        'freq_fail', 'part_total', 'part_fail'];

    /**
     * Risk file of a student (null if it does not exist yet).
     *
     * @param int $courseid
     * @param int $userid
     * @return \stdClass|null
     */
    public static function get(int $courseid, int $userid): ?\stdClass {
        global $DB;
        return $DB->get_record('local_alertatemprana_exp', ['courseid' => $courseid, 'userid' => $userid]) ?: null;
    }

    /**
     * Saves (creates or updates) the general data of the risk file.
     *
     * @param int $courseid
     * @param int $userid
     * @param array $values Table fields.
     * @return int Id of the risk file.
     */
    public static function save(int $courseid, int $userid, array $values): int {
        global $DB, $USER;
        cycle::recorded($courseid);
        $now = time();
        $record = self::get($courseid, $userid);
        $row = [
            'number' => isset($values['number']) ? \core_text::substr(trim((string) $values['number']), 0, 20) : null,
            'datemade' => (int) ($values['datemade'] ?? 0) ?: ($record->datemade ?? $now),
            'notes' => isset($values['notes']) ? trim((string) $values['notes']) : null,
            'usermodified' => (int) $USER->id,
            'timemodified' => $now,
        ];
        foreach (self::HOURS as $field) {
            $row[$field] = self::number($values[$field] ?? null, true);
        }
        foreach (self::COUNTS as $field) {
            $row[$field] = self::number($values[$field] ?? null, false);
        }
        if ($record) {
            $row['id'] = $record->id;
            $DB->update_record('local_alertatemprana_exp', (object) $row);
            return (int) $record->id;
        }
        // The group and the class tutor are stored when the risk file is opened: the document does not change if the
        // cohort is renamed later or another tutor is appointed.
        $row += ['courseid' => $courseid, 'userid' => $userid, 'seq' => self::next_seq($courseid), 'timecreated' => $now,
            'brigade' => \core_text::substr(brigades::label($courseid, $userid), 0, 255),
            'guide' => \core_text::substr(guides::guides_in_course($courseid, [$userid])[$userid] ?? '', 0, 255)];
        return (int) $DB->insert_record('local_alertatemprana_exp', (object) $row);
    }

    /**
     * Next consecutive risk file number of the course. A number is never reused, even if its risk file is
     * deleted: the counter is stored apart and only reset when a new edition of the course starts.
     *
     * @param int $courseid
     * @return int
     */
    public static function next_seq(int $courseid): int {
        global $DB;
        $stored = (int) get_config('local_alertatemprana', 'expseq_' . $courseid);
        $max = (int) $DB->get_field_sql('SELECT MAX(seq) FROM {local_alertatemprana_exp} WHERE courseid = ?', [$courseid]);
        $next = max($stored, $max) + 1;
        set_config('expseq_' . $courseid, $next, 'local_alertatemprana');
        return $next;
    }

    /**
     * Resets the risk file counter of the course (new edition or deleted course).
     *
     * @param int $courseid
     */
    public static function reset_seq(int $courseid): void {
        unset_config('expseq_' . $courseid, 'local_alertatemprana');
    }

    /**
     * Visible code of the risk file: course id, hyphen and three-digit sequence number (for example, 245-007).
     *
     * @param int $courseid
     * @param int $seq
     * @return string Empty if the risk file has no number yet.
     */
    public static function code(int $courseid, int $seq): string {
        return $seq > 0 ? $courseid . '-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT) : '';
    }

    /**
     * Numeric value or null if empty.
     *
     * @param mixed $value
     * @param bool $decimal
     * @return float|int|null
     */
    private static function number($value, bool $decimal) {
        if ($value === null || $value === '' || !is_numeric(str_replace(',', '.', (string) $value))) {
            return null;
        }
        $number = max(0.0, (float) str_replace(',', '.', (string) $value));
        return $decimal ? round($number, 1) : (int) round($number);
    }

    /**
     * Plan measures of a student, from the oldest to the most recent.
     *
     * @param int $courseid
     * @param int $userid
     * @return \stdClass[]
     */
    public static function measures(int $courseid, int $userid): array {
        global $DB;
        return $DB->get_records('local_alertatemprana_med', ['courseid' => $courseid, 'userid' => $userid], 'duedate ASC, id ASC');
    }

    /**
     * A measure (checking that it belongs to the student and the course).
     *
     * @param int $id
     * @param int $courseid
     * @param int $userid
     * @return \stdClass|null
     */
    public static function measure(int $id, int $courseid, int $userid): ?\stdClass {
        global $DB;
        return $DB->get_record('local_alertatemprana_med', ['id' => $id, 'courseid' => $courseid, 'userid' => $userid]) ?: null;
    }

    /**
     * Saves a measure (creates or updates).
     *
     * @param int $courseid
     * @param int $userid
     * @param array $values
     * @param int $id 0 to create.
     * @return int
     */
    public static function save_measure(int $courseid, int $userid, array $values, int $id = 0): int {
        global $DB, $USER;
        cycle::recorded($courseid);
        $now = time();
        $row = (object) [
            'mtype' => in_array($values['mtype'] ?? '', self::TYPES, true) ? $values['mtype'] : 'other',
            'measure' => trim((string) ($values['measure'] ?? '')),
            'duedate' => (int) ($values['duedate'] ?? 0),
            'result' => \core_text::substr(trim((string) ($values['result'] ?? '')), 0, 100),
            'outcome' => in_array($values['outcome'] ?? '', self::OUTCOMES, true) ? $values['outcome'] : 'pending',
            'progress' => in_array((string) ($values['progress'] ?? ''), self::PROGRESS, true) ? (string) ($values['progress'] ??
                '') : '',
            'assessment' => trim((string) ($values['assessment'] ?? '')),
            'usermodified' => (int) $USER->id,
            'timemodified' => $now,
        ];
        // The due date is notified once; if it is already overdue when saved, whoever saves it already knows.
        $row->notified = ($row->duedate > 0 && $row->duedate < usergetmidnight($now)) ? 1 : 0;
        if ($id && self::measure($id, $courseid, $userid)) {
            $row->id = $id;
            $DB->update_record('local_alertatemprana_med', $row);
            return $id;
        }
        $row->courseid = $courseid;
        $row->userid = $userid;
        $row->timecreated = $now;
        return (int) $DB->insert_record('local_alertatemprana_med', $row);
    }

    /**
     * Deletes a measure.
     *
     * @param int $id
     * @param int $courseid
     * @param int $userid
     */
    public static function delete_measure(int $id, int $courseid, int $userid): void {
        global $DB;
        $DB->delete_records('local_alertatemprana_med', ['id' => $id, 'courseid' => $courseid, 'userid' => $userid]);
    }

    /**
     * Summary of the risk files of the course (for the list).
     *
     * @param int $courseid
     * @return array userid => ['exp' => record|null, 'measures' => n, 'pending' => n, 'last' => timestamp, 'retests' => n]
     */
    public static function overview(int $courseid): array {
        global $DB;
        $out = [];
        foreach ($DB->get_records('local_alertatemprana_exp', ['courseid' => $courseid]) as $exp) {
            $out[(int) $exp->userid] = ['exp' => $exp, 'measures' => 0, 'pending' => 0, 'last' => (int) $exp->timemodified,
                'retests' => 0];
        }
        foreach ($DB->get_records('local_alertatemprana_med', ['courseid' => $courseid]) as $m) {
            $uid = (int) $m->userid;
            $out[$uid] = $out[$uid] ?? ['exp' => null, 'measures' => 0, 'pending' => 0, 'last' => 0, 'retests' => 0];
            $out[$uid]['measures']++;
            if ($m->outcome === 'pending') {
                $out[$uid]['pending']++;
            }
            if ($m->mtype === 'retest') {
                $out[$uid]['retests']++;
            }
            $out[$uid]['last'] = max($out[$uid]['last'], (int) $m->timemodified);
        }
        return $out;
    }

    /**
     * Assessment data suggested from the gradebook: total assessments of the student, how many of them failed,
     * and the same breakdown into frequent and partial ones (according to the items marked as partial in the settings).
     *
     * @param \stdClass $course
     * @param array $cfg
     * @param int $userid
     * @return array
     */
    public static function suggest(\stdClass $course, array $cfg, int $userid): array {
        global $DB;
        $cid = (int) $course->id;
        $out = array_fill_keys(self::COUNTS, 0);
        $excluded = array_map('intval', $cfg['excludedgi']);
        $partial = array_map('intval', $cfg['partialgi']);
        $items = [];
        foreach (validation::counted_items($cid) as $item) {
            if (in_array($item->itemtype, ['manual', 'mod'], true) && !in_array((int) $item->id, $excluded, true)) {
                $items[(int) $item->id] = $item;
            }
        }
        if (!$items) {
            return $out;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($items), SQL_PARAMS_NAMED, 'ex');
        $sql = "SELECT id, itemid, finalgrade FROM {grade_grades}
                 WHERE itemid $insql AND userid = :u AND finalgrade IS NOT NULL AND excluded = 0 AND timemodified >= :since";
        foreach (helper::fetch($sql, $params + ['u' => $userid, 'since' => config::minstart($cid)]) as $g) {
            $item = $items[(int) $g->itemid];
            $pct = validation::item_pct($item, (float) $g->finalgrade, (float) $cfg['passpercent']);
            $failed = $pct < validation::item_passpct($item, (float) $cfg['passpercent']) - 1e-6;
            $kind = in_array((int) $item->id, $partial, true) ? 'part' : 'freq';
            $out['eval_total']++;
            $out[$kind . '_total']++;
            if ($failed) {
                $out['eval_fail']++;
                $out[$kind . '_fail']++;
            }
        }
        return $out;
    }

    /**
     * Default academic year from the course start date (e.g. 2026-2027).
     *
     * @param \stdClass $course
     * @return string
     */
    public static function default_academic_year(\stdClass $course): string {
        $start = (int) $course->startdate ?: time();
        $year = (int) userdate($start, '%Y', 99, false);
        $month = (int) userdate($start, '%m', 99, false);
        return $month >= 8 ? $year . '-' . ($year + 1) : ($year - 1) . '-' . $year;
    }

    /**
     * Complete risk file data ready to show and export.
     *
     * @param \stdClass $course
     * @param \stdClass $student
     * @param array $cfg
     * @return array
     */
    public static function document(\stdClass $course, \stdClass $student, array $cfg): array {
        $cid = (int) $course->id;
        $uid = (int) $student->id;
        $exp = self::get($cid, $uid);
        $groups = helper::user_groups($cid)[$uid] ?? [];
        $hours = (float) $cfg['exp_hours'];
        $num = fn($v) => $v === null || $v === '' ? '' : rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.');
        $measures = [];
        foreach (self::measures($cid, $uid) as $m) {
            $measures[] = [
                'id' => (int) $m->id,
                'type' => get_string('mtype_' . $m->mtype, 'local_alertatemprana'),
                'typecode' => $m->mtype,
                'measure' => $m->measure,
                'duedate' => (int) $m->duedate,
                'duedatetext' => $m->duedate ? userdate($m->duedate, get_string('strftimedateshort', 'langconfig')) : '',
                'result' => (string) $m->result,
                'outcome' => $m->outcome,
                'outcometext' => $m->outcome === 'pending' ? '' : get_string('moutcome_' . $m->outcome, 'local_alertatemprana'),
                'progress' => (string) $m->progress,
                'progresstext' => (string) $m->progress === '' ? '' : get_string(
                    'mprogress_' . $m->progress,
                    'local_alertatemprana'
                ),
                'assessment' => (string) $m->assessment,
            ];
        }
        return [
            'faculty' => get_config('local_alertatemprana', 'facultyname') ?: (profile::is_cuba()
                ? get_string('exp_faculty_default', 'local_alertatemprana') : format_string(get_site()->fullname)),
            'cuba' => profile::is_cuba(),
            'colectivo' => $cfg['exp_colectivo'] !== '' ? $cfg['exp_colectivo'] : format_string($course->fullname),
            'curso' => $cfg['exp_curso'] !== '' ? $cfg['exp_curso'] : self::default_academic_year($course),
            'student' => fullname($student),
            'brigade' => $exp && (string) $exp->brigade !== '' ? (string) $exp->brigade : implode(', ', $groups),
            'guide' => $exp && (string) ($exp->guide ?? '') !== '' ? (string) $exp->guide
                : (guides::guides_in_course($cid, [$uid])[$uid] ?? ''),
            'number' => $exp ? (string) $exp->number : '',
            'seq' => $exp ? self::code((int) $course->id, (int) $exp->seq) : '',
            'datemade' => $exp ? (int) $exp->datemade : 0,
            'datemadetext' => $exp && $exp->datemade ? userdate($exp->datemade, get_string('strftimedaydate', 'langconfig')) : '',
            'hours_total' => $hours > 0 ? $num($hours) : '',
            'hours_20' => $hours > 0 ? $num($hours * 0.2) : '',
            'abs_total' => $exp ? $num($exp->abs_total) : '',
            'abs_unjust' => $exp ? $num($exp->abs_unjust) : '',
            'fod' => [
                'conf' => $exp ? $num($exp->abs_conf) : '',
                'taller' => $exp ? $num($exp->abs_taller) : '',
                'practice' => $exp ? $num($exp->abs_practice) : '',
                'seminar' => $exp ? $num($exp->abs_seminar) : '',
                'et' => $exp ? $num($exp->abs_et) : '',
            ],
            'over20' => $exp && $hours > 0 && $exp->abs_total !== null && (float) $exp->abs_total > $hours * 0.2,
            'eval_total' => $exp ? (string) ($exp->eval_total ?? '') : '',
            'eval_fail' => $exp ? (string) ($exp->eval_fail ?? '') : '',
            'freq_total' => $exp ? (string) ($exp->freq_total ?? '') : '',
            'freq_fail' => $exp ? (string) ($exp->freq_fail ?? '') : '',
            'part_total' => $exp ? (string) ($exp->part_total ?? '') : '',
            'part_fail' => $exp ? (string) ($exp->part_fail ?? '') : '',
            'notes' => $exp ? (string) $exp->notes : '',
            'measures' => $measures,
            'exists' => (bool) $exp,
            'updated' => $exp ? (int) $exp->timemodified : 0,
        ];
    }
}
