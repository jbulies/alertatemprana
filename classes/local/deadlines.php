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
 * Deadline of each student in the quizzes or assignments of a course: user and group overrides and, in the assignments,
 * the extensions granted. With the rules of Moodle (quiz_update_effective_access and assign::override_exists), but for the
 * whole list at once.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class deadlines {
    /** @var int[][] Date of the overrides, by activity and student (0 = no deadline). */
    private array $dates = [];

    /** @var int[][] Extensions of the assignments, by activity and student. */
    private array $extensions = [];

    /** @var int[][] Dates of all the overrides of each activity, whoever they are for. */
    private array $all = [];

    /**
     * Constructor.
     *
     * @param string $modname quiz or assign.
     * @param int[] $ids Instances.
     * @param int[] $userids Students.
     */
    public function __construct(string $modname, array $ids, array $userids) {
        global $DB;
        if (!$ids) {
            return;
        }
        $isquiz = $modname === 'quiz';
        [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'dl');
        $rows = $isquiz
            ? $DB->get_records_select(
                'quiz_overrides',
                "quiz $in AND timeclose IS NOT NULL",
                $params,
                'id',
                'id, quiz AS instance, userid, groupid, timeclose AS deadline'
            )
            : $DB->get_records_select(
                'assign_overrides',
                "assignid $in",
                $params,
                'sortorder, id',
                'id, assignid AS instance, userid, groupid, duedate AS deadline'
            );
        $students = array_fill_keys(array_map('intval', $userids), true);
        $this->resolve($rows, $students, $isquiz);
        if (!$isquiz) {
            $flags = $DB->get_records_select(
                'assign_user_flags',
                "assignment $in AND extensionduedate > 0",
                $params,
                '',
                'id, assignment, userid, extensionduedate'
            );
            foreach ($flags as $f) {
                if (isset($students[(int) $f->userid])) {
                    $this->extensions[(int) $f->assignment][(int) $f->userid] = (int) $f->extensionduedate;
                }
            }
        }
    }

    /**
     * Date of the overrides that applies to each student.
     *
     * @param \stdClass[] $rows Overrides (instance, userid, groupid, deadline), the assignment ones in their order.
     * @param bool[] $students userid => true
     * @param bool $isquiz
     */
    private function resolve(array $rows, array $students, bool $isquiz): void {
        global $DB;
        $members = [];
        $groupids = array_filter(array_unique(array_map(fn($r) => (int) $r->groupid, $rows)));
        if ($groupids) {
            [$in, $params] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, 'dg');
            foreach ($DB->get_records_select('groups_members', "groupid $in", $params, '', 'id, groupid, userid') as $m) {
                if (isset($students[(int) $m->userid])) {
                    $members[(int) $m->groupid][] = (int) $m->userid;
                }
            }
        }
        $bygroup = [];
        $byuser = [];
        foreach ($rows as $r) {
            $id = (int) $r->instance;
            $date = $r->deadline === null ? null : (int) $r->deadline;
            if ($date) {
                $this->all[$id][] = $date;
            }
            if ($r->userid) {
                if (isset($students[(int) $r->userid])) {
                    $byuser[$id][(int) $r->userid] = $date;
                }
                continue;
            }
            foreach ($members[(int) $r->groupid] ?? [] as $uid) {
                if (!isset($bygroup[$id]) || !array_key_exists($uid, $bygroup[$id])) {
                    $bygroup[$id][$uid] = $date;
                } else if ($isquiz) {
                    // Several groups: the latest date, or none if one of them has no deadline. In an assignment, the
                    // first override in the order set by the teacher.
                    $bygroup[$id][$uid] = $date && $bygroup[$id][$uid] ? max($date, $bygroup[$id][$uid]) : 0;
                }
            }
        }
        // The user override prevails over the group ones. One without a date goes back to the general one.
        foreach ([$bygroup, $byuser] as $list) {
            foreach ($list as $id => $dates) {
                $this->dates[$id] = $dates + ($this->dates[$id] ?? []);
            }
        }
    }

    /**
     * Deadline of a student.
     *
     * @param int $id Instance.
     * @param int $userid
     * @param int $general Date of the activity (0 = none).
     * @return int 0 = without a deadline.
     */
    public function date(int $id, int $userid, int $general): int {
        $date = $this->dates[$id][$userid] ?? $general;
        return $date ? max($date, $this->extensions[$id][$userid] ?? 0) : 0;
    }

    /**
     * Latest date of the overrides of an activity, whoever they are for.
     *
     * @param int $id Instance.
     * @return int 0 = none.
     */
    public function latest(int $id): int {
        return max([0, ...($this->all[$id] ?? [])]);
    }

    /**
     * Whether the date of some override of the activity has passed.
     *
     * @param int $id Instance.
     * @param int $asof
     * @return bool
     */
    public function reached(int $id, int $asof): bool {
        return !empty($this->all[$id]) && min($this->all[$id]) <= $asof;
    }

    /**
     * What the deadline of a student has of its own compared with the general one.
     *
     * @param int $own
     * @param int $general
     * @return string Empty if it is the same.
     */
    public static function label(int $own, int $general): string {
        if ($own === $general) {
            return '';
        }
        $key = !$own ? 'deadline_none' : ($general && $own > $general ? 'deadline_extended' : 'deadline_own');
        return get_string($key, 'local_alertatemprana');
    }
}
