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
 * Assessments of a student for someone who is not a teacher of the course (class tutor, year coordinator).
 *
 * Only those the student can already see in their own gradebook are shown: a hidden assessment or grade (or one
 * with a future release date) does not appear, so that nobody knows a grade before the student.
 *
 * They are read in bulk (two queries per course, whatever the number of students): the screens of the tutor and of the
 * year coordinator show dozens of students in several courses.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradeview {
    /**
     * Graded assessments of the student, visible to them.
     *
     * @param int $courseid
     * @param array $data Result of the calculator that includes the student.
     * @param int $userid
     * @param bool $onlyfailed Only the failed ones.
     * @return array[] name, category, result, pass, date, failed (sorted from the most recent to the oldest)
     */
    public static function evaluations(int $courseid, array $data, int $userid, bool $onlyfailed): array {
        return self::evaluations_bulk($courseid, $data, [$userid], $onlyfailed)[$userid] ?? [];
    }

    /**
     * Graded and visible assessments of several students of a course.
     *
     * @param int $courseid
     * @param array $data Result of the course calculator.
     * @param int[] $userids
     * @param bool $onlyfailed Only the failed ones.
     * @return array[] userid => assessments (as evaluations())
     */
    public static function evaluations_bulk(int $courseid, array $data, array $userids, bool $onlyfailed): array {
        global $DB;
        $userids = array_values(array_filter(array_map('intval', $userids), fn($u) => isset($data['users'][$u])));
        if (!$userids) {
            return [];
        }
        $now = time();
        $hidden = fn($v) => (int) $v === 1 || (int) $v > $now;
        // Gradebook items with their category and the visibility of the item and of its category (one query).
        $sql = "SELECT gi.id, gi.itemtype, gi.itemmodule, gi.iteminstance, gi.hidden, gc.fullname AS catname, gc.depth,
                       ci.hidden AS cathidden
                  FROM {grade_items} gi
             LEFT JOIN {grade_categories} gc ON gc.id = gi.categoryid
             LEFT JOIN {grade_items} ci ON ci.itemtype = 'category' AND ci.iteminstance = gi.categoryid
                 WHERE gi.courseid = :courseid";
        $items = [];
        $byquiz = [];
        foreach (helper::fetch($sql, ['courseid' => $courseid]) as $gi) {
            $items[(int) $gi->id] = $gi;
            if ($gi->itemtype === 'mod' && $gi->itemmodule === 'quiz') {
                $byquiz[(int) $gi->iteminstance] = (int) $gi->id;
            }
        }
        if (!$items) {
            return [];
        }
        // Visibility and date of each student's grade (one query for all).
        [$iin, $iparams] = $DB->get_in_or_equal(array_keys($items), SQL_PARAMS_NAMED, 'gi');
        [$uin, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'us');
        $grades = [];
        $gsql = "SELECT id, itemid, userid, hidden, timemodified FROM {grade_grades} WHERE itemid $iin AND userid $uin";
        foreach (helper::fetch($gsql, $iparams + $uparams) as $g) {
            $grades[(int) $g->userid][(int) $g->itemid] = $g;
        }
        $visible = function (?\stdClass $gi, ?\stdClass $gg) use ($hidden): bool {
            return $gi !== null && !$hidden($gi->hidden) && !$hidden($gi->cathidden ?? 0) && !$hidden($gg->hidden ?? 0);
        };
        // The category only tells something if the teacher organised the gradebook in categories (the course root does not count).
        $category = fn(?\stdClass $gi) => $gi && (int) $gi->depth > 1 ? format_string($gi->catname) : '';
        $meta = $data['meta'];
        $fmt = get_string('strftimedatefullshort', 'langconfig');
        $strfailed = get_string('evalstate_failed', 'local_alertatemprana');
        $strpassed = get_string('evalstate_passed', 'local_alertatemprana');
        $result = [];
        foreach ($userids as $userid) {
            $r = $data['users'][$userid];
            $mine = $grades[$userid] ?? [];
            $out = [];
            foreach ($meta['quizzes'] as $qid => $qi) {
                $st = $r['items']['q' . $qid] ?? null;
                $iid = $byquiz[(int) $qid] ?? 0;
                $gi = $items[$iid] ?? null;
                $gg = $mine[$iid] ?? null;
                if (!$st || $st['pct'] === null || !$visible($gi, $gg) || ($onlyfailed && $st['state'] !== 'failed')) {
                    continue;
                }
                $out[] = [
                    'name' => $qi['name'],
                    'category' => $category($gi),
                    'result' => round($st['pct']) . ' %',
                    'pass' => round($qi['passpct']) . ' %',
                    'time' => (int) ($gg->timemodified ?? 0),
                    'failed' => $st['state'] === 'failed',
                ];
            }
            foreach ($meta['items'] as $iid => $item) {
                $st = $r['items']['g' . $iid] ?? null;
                $gi = $items[(int) $iid] ?? null;
                $gg = $mine[(int) $iid] ?? null;
                if (!$st || $st['pct'] === null || !$visible($gi, $gg) || ($onlyfailed && $st['state'] !== 'failed')) {
                    continue;
                }
                $out[] = [
                    'name' => $item['name'],
                    'category' => $category($gi),
                    'result' => scales::result($item, (float) $st['grade'], (float) $st['pct']),
                    'pass' => round($item['passpct']) . ' %',
                    'time' => (int) ($gg->timemodified ?? 0),
                    'failed' => $st['state'] === 'failed',
                ];
            }
            usort($out, fn($a, $b) => $b['time'] <=> $a['time']);
            foreach ($out as &$e) {
                $e['date'] = $e['time'] ? userdate($e['time'], $fmt) : '';
                $e['hascategory'] = $e['category'] !== '';
                $e['stateclass'] = $e['failed'] ? 'lat-lv3' : 'lat-lv1';
                $e['state'] = $e['failed'] ? $strfailed : $strpassed;
            }
            unset($e);
            $result[$userid] = $out;
        }
        return $result;
    }
}
