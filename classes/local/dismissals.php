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
 * Alerts dismissed by the teacher: false alarms and justified risks (medical leave, rotation, etc.).
 *
 * The risk is still calculated and shown; dismissing only removes the student from the lists of cases to attend
 * and from the notifications, and records the reason (which is also used in the validation).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dismissals {
    /** @var string[] Motivos posibles. */
    public const REASONS = ['falsealarm', 'medical', 'rotation', 'repeater', 'leave', 'other'];

    /** @var string Reason that says the alert was wrong (the others justify it). */
    public const FALSEALARM = 'falsealarm';

    /**
     * Dismisses a student's alert (replaces any current dismissal).
     *
     * @param int $courseid
     * @param int $userid
     * @param string $reason
     * @param string $note
     * @param int $until Valid until this date (0 = until reactivated).
     * @param float|null $score Score at that moment.
     * @param int|null $level Level at that moment.
     * @return int
     */
    public static function add(
        int $courseid,
        int $userid,
        string $reason,
        string $note,
        int $until,
        ?float $score,
        ?int $level
    ): int {
        global $DB, $USER;
        cycle::recorded($courseid);
        self::revoke_all($courseid, $userid);
        return (int) $DB->insert_record('local_alertatemprana_dis', (object) [
            'courseid' => $courseid,
            'userid' => $userid,
            'reason' => in_array($reason, self::REASONS, true) ? $reason : 'other',
            'note' => trim($note),
            'score' => $score,
            'level' => $level,
            'timeuntil' => max(0, $until),
            'active' => 1,
            'authorid' => (int) $USER->id,
            'revokedby' => 0,
            'timecreated' => time(),
            'timerevoked' => 0,
        ]);
    }

    /**
     * Reactivates the alert (cancels the current dismissal).
     *
     * @param int $courseid
     * @param int $userid
     */
    public static function revoke_all(int $courseid, int $userid): void {
        global $DB, $USER;
        $DB->execute(
            'UPDATE {local_alertatemprana_dis} SET active = 0, revokedby = :by, timerevoked = :t
              WHERE courseid = :c AND userid = :u AND active = 1',
            ['by' => (int) $USER->id, 't' => time(), 'c' => $courseid, 'u' => $userid]
        );
    }

    /**
     * Current dismissals of the course (expired ones stop counting by themselves).
     *
     * @param int $courseid
     * @return \stdClass[] userid => record
     */
    public static function active(int $courseid): array {
        global $DB;
        $now = time();
        $map = [];
        $rows = $DB->get_records_select(
            'local_alertatemprana_dis',
            'courseid = :c AND active = 1 AND (timeuntil = 0 OR timeuntil >= :now)',
            ['c' => $courseid, 'now' => $now],
            'timecreated ASC'
        );
        foreach ($rows as $row) {
            $map[(int) $row->userid] = $row;
        }
        return $map;
    }

    /**
     * Students whose dismissal expired by itself since a date.
     *
     * @param int $courseid
     * @param int $since
     * @return array userid => anything
     */
    public static function expired_since(int $courseid, int $since): array {
        global $DB;
        return array_flip($DB->get_fieldset_select(
            'local_alertatemprana_dis',
            'DISTINCT userid',
            'courseid = :c AND active = 1 AND timeuntil >= :since AND timeuntil < :now AND timeuntil > 0',
            ['c' => $courseid, 'since' => $since, 'now' => time()]
        ));
    }

    /**
     * Active dismissals of several courses at once.
     *
     * @param int[] $courseids
     * @return bool[] "courseid-userid" => true
     */
    public static function active_pairs(array $courseids): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal(array_values($courseids), SQL_PARAMS_NAMED, 'dc');
        $rows = $DB->get_recordset_select(
            'local_alertatemprana_dis',
            "courseid $in AND active = 1 AND (timeuntil = 0 OR timeuntil >= :now)",
            $params + ['now' => time()],
            '',
            'id, courseid, userid'
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->courseid . '-' . (int) $row->userid] = true;
        }
        $rows->close();
        return $map;
    }

    /**
     * Dismissal history of a student (most recent first).
     *
     * @param int $courseid
     * @param int $userid
     * @return \stdClass[]
     */
    public static function history(int $courseid, int $userid): array {
        global $DB;
        return $DB->get_records(
            'local_alertatemprana_dis',
            ['courseid' => $courseid, 'userid' => $userid],
            'timecreated DESC, id DESC'
        );
    }

    /**
     * Students with a justified risk (reason other than false alarm) current at some point of the period.
     * They are used to exclude them from the validation: their result does not depend on what the alert measures.
     *
     * @param int $courseid
     * @param int $from
     * @param int $to
     * @return int[] userid => userid
     */
    public static function justified_between(int $courseid, int $from, int $to): array {
        global $DB;
        $sql = "SELECT id, userid FROM {local_alertatemprana_dis}
                 WHERE courseid = :c AND reason <> :fa AND timecreated <= :to
                       AND (timeuntil = 0 OR timeuntil >= :from1)
                       AND (active = 1 OR timerevoked >= :from2)";
        $out = [];
        foreach (
            helper::fetch($sql, ['c' => $courseid, 'fa' => self::FALSEALARM, 'to' => $to, 'from1' => $from, 'from2' =>
            $from]) as $row
        ) {
            $out[(int) $row->userid] = (int) $row->userid;
        }
        return $out;
    }

    /**
     * Students whose alert the teacher marked as a false alarm (at any time of the cycle).
     *
     * @param int $courseid
     * @return int[] userid => userid
     */
    public static function false_alarms(int $courseid): array {
        global $DB;
        $out = [];
        foreach (
            $DB->get_records(
                'local_alertatemprana_dis',
                ['courseid' => $courseid, 'reason' => self::FALSEALARM],
                '',
                'id, userid'
            ) as $row
        ) {
            $out[(int) $row->userid] = (int) $row->userid;
        }
        return $out;
    }

    /**
     * Name of a reason.
     *
     * @param string $reason
     * @return string
     */
    public static function reason_name(string $reason): string {
        return get_string('dis_reason_' . (in_array($reason, self::REASONS, true) ? $reason : 'other'), 'local_alertatemprana');
    }

    /**
     * Options of the reason selector.
     *
     * @return string[]
     */
    public static function reason_options(): array {
        $out = [];
        foreach (self::REASONS as $reason) {
            $out[$reason] = self::reason_name($reason);
        }
        return $out;
    }

    /**
     * Data of a current dismissal for the templates.
     *
     * @param \stdClass|null $rec
     * @return array
     */
    public static function badge(?\stdClass $rec): array {
        if (!$rec) {
            return ['dismissed' => false];
        }
        return [
            'dismissed' => true,
            'disreason' => self::reason_name($rec->reason),
            'disfalse' => $rec->reason === self::FALSEALARM,
            'disuntil' => $rec->timeuntil ? userdate((int) $rec->timeuntil, get_string('strftimedatefullshort', 'langconfig')) : '',
        ];
    }
}
