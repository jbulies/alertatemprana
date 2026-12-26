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
 * Overdue follow-up reviews and risk file measures: lists and notifications to the teacher.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reviews {
    /**
     * Pending measures whose due date has passed.
     *
     * @param int $courseid
     * @return \stdClass[]
     */
    public static function overdue_measures(int $courseid): array {
        global $DB;
        return $DB->get_records_select(
            'local_alertatemprana_med',
            "courseid = :c AND outcome = 'pending' AND duedate > 0 AND duedate < :now",
            ['c' => $courseid, 'now' => usergetmidnight(time())],
            'duedate ASC'
        );
    }

    /**
     * Notifies each teacher of the reviews and measures that became overdue (only once for each).
     *
     * The notification goes to whoever recorded the follow-up or the measure; if that person can no longer follow up in
     * the course, it goes to the teachers who receive the course notifications.
     *
     * @param \stdClass $course
     * @param array $cfg
     * @return int Notifications sent.
     */
    public static function notify_due(\stdClass $course, array $cfg): int {
        global $DB;
        if (empty($cfg['notify_reviews'])) {
            return 0;
        }
        $cid = (int) $course->id;
        $context = \context_course::instance($cid);
        $now = time();
        // In a recess they wait: they are sent on the first night with classes.
        if (recess::since(recess::periods((int) $course->category), $now)) {
            return 0;
        }
        $students = helper::get_students($context);
        $dismissed = dismissals::active($cid);

        $items = [];
        foreach (followups::reviews($cid, $now) as $uid => $rec) {
            if ((int) $rec->reviewnotified || !isset($students[$uid]) || isset($dismissed[$uid])) {
                continue;
            }
            $items[] = ['type' => 'review', 'id' => (int) $rec->id, 'userid' => (int) $uid, 'author' => (int) $rec->authorid,
                'date' => (int) $rec->nextreview, 'text' => ''];
        }
        foreach (self::overdue_measures($cid) as $m) {
            if ((int) $m->notified || !isset($students[(int) $m->userid])) {
                continue;
            }
            $items[] = ['type' => 'measure', 'id' => (int) $m->id, 'userid' => (int) $m->userid, 'author' => (int) $m->usermodified,
                'date' => (int) $m->duedate, 'text' => shorten_text((string) $m->measure, 80)];
        }
        if (!$items) {
            return 0;
        }

        // Recipients: the author if they can still follow up; otherwise, the teachers who receive notifications.
        $fallback = null;
        $byrecipient = [];
        $assigned = [];
        // With separate groups, nobody is notified about a student they do not see in the course.
        $allowed = [];
        $sees = function (int $uid, int $studentid) use ($course, $context, &$allowed): bool {
            if (!array_key_exists($uid, $allowed)) {
                $ids = helper::allowed_userids($course, $context, $uid);
                $allowed[$uid] = $ids === null ? null : array_flip($ids);
            }
            return $allowed[$uid] === null || isset($allowed[$uid][$studentid]);
        };
        foreach ($items as $item) {
            $to = [];
            if (
                $item['author'] && is_enrolled($context, $item['author'], 'local/alertatemprana:followup', true)
                && $sees($item['author'], $item['userid'])
            ) {
                $to = [$item['author']];
            } else {
                if ($fallback === null) {
                    $fallback = array_keys(get_enrolled_users(
                        $context,
                        'local/alertatemprana:receivealerts',
                        0,
                        'u.id',
                        null,
                        0,
                        0,
                        true
                    ));
                }
                $to = array_filter($fallback, fn($uid) => $sees((int) $uid, $item['userid']));
            }
            if ($to) {
                $assigned[] = $item;
            }
            foreach ($to as $uid) {
                $byrecipient[(int) $uid][] = $item;
            }
        }

        $sent = 0;
        $recipients = $byrecipient ? $DB->get_records_list('user', 'id', array_keys($byrecipient)) : [];
        foreach ($byrecipient as $uid => $list) {
            if (!isset($recipients[$uid])) {
                continue;
            }
            $teacher = $recipients[$uid];
            $lang = !empty($teacher->lang) &&
                get_string_manager()->translation_exists($teacher->lang) ? $teacher->lang : current_language();
            $previous = force_current_language($lang);
            $lines = [];
            foreach ($list as $item) {
                $name = fullname($students[$item['userid']]);
                $date = userdate($item['date'], get_string('strftimedatefullshort', 'langconfig'));
                $lines[] = '- ' . ($item['type'] === 'review'
                    ? get_string('review_line_followup', 'local_alertatemprana', (object) ['name' => $name, 'date' => $date])
                    : get_string('review_line_measure', 'local_alertatemprana', (object) ['name' => $name, 'date' => $date,
                        'measure' => $item['text']]));
            }
            $a = (object) ['n' => count($list), 'course' => format_string($course->shortname)];
            $subject = get_string('review_subject', 'local_alertatemprana', $a);
            $body = get_string('review_body', 'local_alertatemprana', $a) . "\n\n" . implode("\n", $lines);
            $linkname = get_string('view_followup', 'local_alertatemprana');
            force_current_language($previous);

            $message = new \core\message\message();
            $message->component = 'local_alertatemprana';
            $message->name = 'reviewdue';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $teacher;
            $message->courseid = $cid;
            $message->subject = $subject;
            $message->fullmessage = $body;
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = text_to_html(s($body), false, false, true);
            $message->smallmessage = $subject;
            $message->notification = 1;
            $message->contexturl = helper::url($cid, 'followup')->out(false);
            $message->contexturlname = $linkname;
            message_send($message);
            $sent++;
        }

        // Each overdue item is notified only once; the ones without anybody to notify wait for a recipient.
        foreach ($assigned as $item) {
            if ($item['type'] === 'review') {
                $DB->set_field('local_alertatemprana_fup', 'reviewnotified', 1, ['id' => $item['id']]);
            } else {
                $DB->set_field('local_alertatemprana_med', 'notified', 1, ['id' => $item['id']]);
            }
        }
        return $sent;
    }
}
