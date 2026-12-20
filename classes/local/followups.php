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
 * Follow-ups (interventions) of students at risk and support messages.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class followups {
    /** @var string[] Statuses a record can have, from the first to the last of the process. "pending" (not contacted
     * yet) is no longer offered: recording it said that nothing had been done, which the lists already show. Old
     * records keep it, and it does not count as a follow-up. */
    public const STATUSES = ['pending', 'noreply', 'contacted', 'monitoring', 'resolved'];

    /** @var string[] Statuses offered when recording a follow-up, in the order of the form. */
    public const CHOICES = ['contacted', 'noreply', 'monitoring', 'resolved'];

    /** @var int Days to the next review proposed by the form. */
    public const REVIEWDAYS = 14;

    /** @var int Days to the next review proposed when the teacher could not talk to the student. */
    public const NOREPLYDAYS = 7;

    /**
     * Next review the form proposes for a status (start of that day; 0 for a closed case).
     *
     * @param string $status
     * @param int|null $now
     * @return int
     */
    public static function proposed_review(string $status, ?int $now = null): int {
        if ($status === 'resolved') {
            return 0;
        }
        $days = $status === 'noreply' ? self::NOREPLYDAYS : self::REVIEWDAYS;
        return usergetmidnight(($now ?? time()) + $days * DAYSECS);
    }

    /**
     * Field "What happened?" of the follow-up forms (one student or several): each status is a sentence in the
     * teacher's words, with its name.
     *
     * @param \MoodleQuickForm $mform
     */
    public static function status_field(\MoodleQuickForm $mform): void {
        $radios = [];
        foreach (self::CHOICES as $status) {
            $radios[] = $mform->createElement('radio', 'status', '', \html_writer::span(
                get_string('fup_opt_' . $status, 'local_alertatemprana')
            ) . ' ' . \html_writer::span(helper::status_name($status), 'lat-status lat-st-' . $status), $status);
        }
        $mform->addGroup(
            $radios,
            'statusgroup',
            get_string('fup_question', 'local_alertatemprana'),
            '',
            false
        );
        $mform->setType('status', PARAM_ALPHA);
    }

    /**
     * Field "Review it again on" of the follow-up forms. The date is proposed (two weeks, one if the student could not
     * be reached) and the browser moves it when the status changes, while the teacher has not touched it.
     *
     * @param \MoodleQuickForm $mform
     */
    public static function review_field(\MoodleQuickForm $mform): void {
        global $PAGE;
        $mform->addElement('date_selector', 'nextreview', get_string('fup_nextreview', 'local_alertatemprana'), ['optional' =>
            true]);
        $mform->addHelpButton('nextreview', 'fup_nextreview', 'local_alertatemprana');
        $mform->hideIf('nextreview', 'status', 'eq', 'resolved');
        $PAGE->requires->js_call_amd('local_alertatemprana/followupform', 'init', [[
            'days' => self::REVIEWDAYS,
            'noreplydays' => self::NOREPLYDAYS,
        ]]);
    }

    /**
     * Records a follow-up.
     *
     * @param int $courseid
     * @param int $userid Student.
     * @param string $status
     * @param string $note
     * @param float|null $score Score at that moment.
     * @param int|null $level Level at that moment.
     * @param bool $messagesent Whether a message was sent to the student.
     * @param int $nextreview Date of the next review (0 = no date).
     * @return int Record id.
     */
    public static function add(
        int $courseid,
        int $userid,
        string $status,
        string $note,
        ?float $score,
        ?int $level,
        bool $messagesent = false,
        int $nextreview = 0
    ): int {
        global $DB, $USER;
        cycle::recorded($courseid);
        if (!in_array($status, self::STATUSES, true)) {
            $status = 'contacted';
        }
        // A resolved case needs no review.
        if ($status === 'resolved') {
            $nextreview = 0;
        }
        return $DB->insert_record('local_alertatemprana_fup', (object) [
            'nextreview' => max(0, $nextreview),
            'reviewnotified' => 0,
            'courseid' => $courseid,
            'userid' => $userid,
            'authorid' => $USER->id,
            'status' => $status,
            'note' => $note,
            'messagesent' => $messagesent ? 1 : 0,
            'score' => $score,
            'level' => $level,
            'timecreated' => time(),
        ]);
    }

    /**
     * Last follow-up of each student.
     *
     * @param int $courseid
     * @return \stdClass[] userid => record.
     */
    public static function latest(int $courseid): array {
        $sql = "SELECT f.*
                  FROM {local_alertatemprana_fup} f
                  JOIN (SELECT userid, MAX(id) AS maxid
                          FROM {local_alertatemprana_fup}
                         WHERE courseid = :c1
                      GROUP BY userid) m ON m.maxid = f.id
                 WHERE f.courseid = :c2";
        $map = [];
        foreach (helper::fetch($sql, ['c1' => $courseid, 'c2' => $courseid]) as $row) {
            $map[(int) $row->userid] = $row;
        }
        return $map;
    }

    /**
     * Scheduled reviews: the last follow-up of each student who has a next review.
     *
     * @param int $courseid
     * @param int $until Only those due until this date (0 = all).
     * @return \stdClass[] userid => record (sorted by review date).
     */
    public static function reviews(int $courseid, int $until = 0): array {
        $out = array_filter(self::latest($courseid), fn($r) => (int) $r->nextreview > 0 && ($until === 0 ||
            (int) $r->nextreview <= $until));
        uasort($out, fn($a, $b) => (int) $a->nextreview <=> (int) $b->nextreview);
        return $out;
    }

    /**
     * Follow-up history (most recent first).
     *
     * @param int $courseid
     * @param int $userid 0 = all.
     * @param int[]|null $allowed Limit to these students.
     * @return \stdClass[]
     */
    public static function history(int $courseid, int $userid = 0, ?array $allowed = null): array {
        global $DB;
        $where = 'courseid = :c';
        $params = ['c' => $courseid];
        if ($userid) {
            $where .= ' AND userid = :u';
            $params['u'] = $userid;
        }
        $rows = $DB->get_records_select('local_alertatemprana_fup', $where, $params, 'timecreated DESC, id DESC');
        if ($allowed !== null) {
            $flip = array_flip($allowed);
            $rows = array_filter($rows, fn($r) => isset($flip[$r->userid]));
        }
        return $rows;
    }

    /**
     * Text of the support message (course template or the default one), in the student's language.
     *
     * @param \stdClass $course
     * @param \stdClass $student
     * @param array $cfg
     * @return string
     */
    public static function message_text(\stdClass $course, \stdClass $student, array $cfg): string {
        $lang = !empty($student->lang) ? $student->lang : current_language();
        $text = trim($cfg['studentmessage'] ?? '');
        if ($text === '') {
            $text = get_string_manager()->get_string('studentmessage_default', 'local_alertatemprana', null, $lang);
        }
        return strtr($text, [
            '{name}' => $student->firstname,
            '{course}' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]),
        ]);
    }

    /**
     * Sends a support message to a student.
     *
     * @param \stdClass $course
     * @param \stdClass $student
     * @param \stdClass $from User who sends it.
     * @param string $text
     * @return bool
     */
    public static function send_student_message(\stdClass $course, \stdClass $student, \stdClass $from, string $text): bool {
        $lang = !empty($student->lang) ? $student->lang : current_language();
        $message = new \core\message\message();
        $message->component = 'local_alertatemprana';
        $message->name = 'studentnote';
        $message->userfrom = $from;
        $message->userto = $student;
        $message->courseid = $course->id;
        $message->subject = get_string_manager()->get_string(
            'studentmessage_subject',
            'local_alertatemprana',
            format_string($course->shortname),
            $lang
        );
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = text_to_html(s($text), false, false, true);
        $message->smallmessage = shorten_text($text, 120);
        $message->notification = 1;
        $message->contexturl = (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false);
        $message->contexturlname = format_string($course->shortname);
        global $DB;
        $start = time();
        if (message_send($message)) {
            return true;
        }
        // If a channel (e.g. email) fails, Moodle returns false even though the notification was stored.
        return $DB->record_exists_select(
            'notifications',
            'useridto = :u AND component = :c AND timecreated >= :t',
            ['u' => $student->id, 'c' => 'local_alertatemprana', 't' => $start]
        );
    }
}
