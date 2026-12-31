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
 * What was done with a student, by course, for whoever tutors them: follow-ups, risk file, measures, dismissed alerts,
 * notices from the teachers and notes of the tutor.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class casefile {
    /**
     * Data of the panel. The courses in progress go first (those at risk or with an open case, unfolded); the ended ones and
     * those the student left, apart; the private notes, on their own.
     *
     * @param int $userid
     * @param array[] $courses Courses the student has now: courseid => [name, shortname, past, active, hasdata, levelclass,
     *                         levelname], from views::global_student().
     * @param \moodle_url $page Page of the student.
     * @param bool $canwrite Whether the viewer can write notes.
     * @return array groups, closed and private notes, for the template.
     */
    public static function build(int $userid, array $courses, \moodle_url $page, bool $canwrite): array {
        $items = [];
        $live = [];
        foreach ($courses as $cid => $c) {
            $events = $c['hasdata'] ? casehistory::events($cid, [$userid], false) : [];
            foreach ($events as $e) {
                $live[$e['type'] . $e['id']] = true;
            }
            $items['c' . $cid] = self::rows($cid, $events);
        }

        // Closed cycles: what the history kept and is no longer in the course.
        $closed = [];
        $names = [];
        foreach (array_reverse(history::for_user($userid)) as $h) {
            $cid = (int) $h->courseid;
            $names[$cid] = (string) $h->fullname;
            $events = array_filter(
                casehistory::archived_events($cid, $userid, $h->actions),
                fn($e) => !isset($live[$e['type'] . $e['id']])
            );
            $items['h' . $h->id] = self::rows($cid, array_values($events));
            if ((int) $h->closed) {
                $closed[$cid][] = $h;
            }
        }

        // Each notice and note, in the cycle of its course.
        $private = [];
        foreach (guidenotes::timeline($userid) as $note) {
            $cid = $note['courseid'];
            if (!$cid) {
                $private[] = $note;
                continue;
            }
            $key = 'c' . $cid;
            if (!isset($courses[$cid]) || $note['time'] <= cycle::purged($cid)) {
                $key = 'o' . $cid;
                foreach ($closed[$cid] ?? [] as $h) {
                    if ((int) $h->timemodified >= $note['time']) {
                        $key = 'h' . $h->id;
                        break;
                    }
                }
            } else if ($canwrite && $note['notice'] && !$courses[$cid]['past']) {
                $note['replyurl'] = (new \moodle_url($page, ['notecourse' => $cid], 'lat-notes'))->out(false);
            }
            $items[$key][] = $note;
        }

        $groups = [];
        $ended = [];
        foreach ($courses as $cid => $c) {
            if ($c['past']) {
                $ended[] = ['course' => $c['name'], 'detail' => $c['shortname'], 'key' => 'c' . $cid];
            } else {
                $groups[] = ['course' => $c['name'], 'detail' => $c['shortname'], 'key' => 'c' . $cid, 'open' => $c['active'],
                    'levelclass' => $c['levelclass'], 'levelname' => $c['levelname']];
            }
        }
        foreach (history::for_user($userid) as $h) {
            $ended[] = ['course' => (string) $h->fullname, 'detail' => trim($h->shortname . ' · ' . $h->period, ' ·'),
                'key' => 'h' . $h->id];
        }
        foreach (array_keys($items) as $key) {
            if ($key[0] === 'o') {
                $cid = (int) substr($key, 1);
                $course = self::course_name($cid) ?: ($names[$cid] ?? get_string('gnote_nocourse', 'local_alertatemprana'));
                $ended[] = ['course' => $course, 'detail' => '', 'key' => $key];
            }
        }
        $fill = function (array $list) use ($items): array {
            $out = [];
            foreach ($list as $g) {
                $rows = $items[$g['key']] ?? [];
                if ($rows) {
                    usort($rows, fn($a, $b) => $b['time'] <=> $a['time']);
                    $out[] = $g + ['items' => $rows, 'n' => count($rows)];
                }
            }
            return $out;
        };
        $groups = $fill($groups);
        $ended = $fill($ended);
        return [
            'casegroups' => $groups,
            'endedcases' => $ended,
            'hasendedcases' => !empty($ended),
            'nendedcases' => count($ended),
            'privatenotes' => $private,
            'hasprivatenotes' => !empty($private),
            'nocases' => !$groups && !$ended && !$private,
        ];
    }

    /**
     * Courses a note can be about, with who will receive it. Those at risk or with an open case go first.
     *
     * @param int $userid
     * @param array[] $courses As in build().
     * @param string $selected Chosen course ('0' = private note, '' = none yet).
     * @return array[] value, text, selected.
     */
    public static function options(int $userid, array $courses, string $selected): array {
        global $USER;
        $running = array_filter($courses, fn($c) => !$c['past']);
        uasort($running, fn($a, $b) => (int) $b['active'] <=> (int) $a['active']);
        $out = [];
        foreach ($running as $cid => $c) {
            $to = guidenotes::teachers(get_course($cid), $userid, (int) $USER->id);
            $out[] = [
                'value' => $cid,
                'text' => $c['name'] . ' (' . ($to ? guidenotes::names($to)
                    : get_string('gnote_nobody', 'local_alertatemprana')) . ')',
                'selected' => $selected === (string) $cid,
            ];
        }
        $out[] = ['value' => 0, 'text' => get_string('gnote_private', 'local_alertatemprana'), 'selected' => $selected === '0'];
        return $out;
    }

    /**
     * Rows for the template, with their time.
     *
     * @param int $courseid
     * @param array[] $events
     * @return array[]
     */
    private static function rows(int $courseid, array $events): array {
        $rows = casehistory::rows($courseid, $events);
        foreach ($rows as $i => $row) {
            $rows[$i]['time'] = $events[$i]['time'];
        }
        return $rows;
    }

    /**
     * Name of a course ('' if it no longer exists).
     *
     * @param int $courseid
     * @return string
     */
    private static function course_name(int $courseid): string {
        global $DB;
        return format_string((string) $DB->get_field('course', 'fullname', ['id' => $courseid]));
    }
}
