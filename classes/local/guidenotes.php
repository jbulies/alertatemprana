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
 * Notices from teachers to the class tutor and notes of the tutor about a student.
 *
 * Notices and notes make up the student's history for whoever tutors them: they are seen by the current tutor (also the
 * one who comes later), the year coordinator and whoever sees all courses. A note about a course is also seen by the
 * teachers of that course; a private note (without course) is not. The student sees none of them.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guidenotes {
    /** @var string Tabla. */
    public const TABLE = 'local_alertatemprana_gnote';
    /** @var string Notice from a teacher. */
    public const KIND_NOTICE = 'notice';
    /** @var string Note of the tutor (or of the year coordinator). */
    public const KIND_NOTE = 'note';
    /** @var int Maximum length of the text. */
    public const MAXLENGTH = 2000;
    /** @var int Time during which the author can correct or delete their note. */
    public const EDITWINDOW = DAYSECS;
    /** @var int Days during which a note of the tutor waits on the follow-up page of the teacher. */
    public const RECENTDAYS = 14;

    /** @var bool Whether a message of the last notice or note could not be sent (its warning is already on the page). */
    private static $sendfailed = false;

    /**
     * Whether the message of the last notice or note could not be sent to somebody: its warning already says that the text was
     * saved, so the page must not say as well that it was sent.
     *
     * @return bool
     */
    public static function send_failed(): bool {
        return self::$sendfailed;
    }

    /**
     * Who receives a notice about the student: their current class tutors or, if they have none, the year coordinator.
     * From a course, the tutor of the student's group in that course (the cohort of the course category): a student
     * who is also in a cohort of another year does not send the notice to the tutor of that other year.
     *
     * @param int $studentid
     * @param int $exclude User who must not receive it (the sender); 'self' tells whether they were the recipient.
     * @param int $courseid Course the notice is sent from (0: all the student's cohorts).
     * @return array ['role' => guide|coordinator|'', 'users' => userid => user, 'self' => bool, 'nobrigade' => bool]
     */
    public static function recipients(int $studentid, int $exclude = 0, int $courseid = 0): array {
        global $DB;
        if ($courseid && brigades::uses_cohorts($courseid)) {
            $cohortids = array_values(guides::course_cohorts($courseid, [$studentid]));
        } else {
            $cohortids = $DB->get_fieldset_select('cohort_members', 'cohortid', 'userid = :u', ['u' => $studentid]);
        }
        if (!$cohortids) {
            return ['role' => '', 'users' => [], 'self' => false, 'nobrigade' => true];
        }
        $now = time();
        $live = "timestart <= :now1 AND (timeend = 0 OR timeend >= :now2)";
        [$in, $params] = $DB->get_in_or_equal($cohortids, SQL_PARAMS_NAMED, 'co');
        $params += ['now1' => $now, 'now2' => $now, 'role' => guides::ROLE_GUIDE];
        $ids = $DB->get_fieldset_select(guides::TABLE, 'userid', "role = :role AND cohortid $in AND $live", $params);
        $role = guides::ROLE_GUIDE;
        if (!$ids) {
            $catids = array_unique(array_filter(array_map(fn($c) => guides::cohort_category((int) $c), $cohortids)));
            if ($catids) {
                [$cin, $cparams] = $DB->get_in_or_equal(array_values($catids), SQL_PARAMS_NAMED, 'ca');
                $ids = $DB->get_fieldset_select(
                    guides::TABLE,
                    'userid',
                    "role = :role AND categoryid $cin AND $live",
                    $cparams + ['now1' => $now, 'now2' => $now, 'role' => guides::ROLE_COORDINATOR]
                );
            }
            $role = guides::ROLE_COORDINATOR;
        }
        $users = [];
        if ($ids) {
            [$uin, $uparams] = $DB->get_in_or_equal(array_unique($ids), SQL_PARAMS_NAMED, 'us');
            $users = $DB->get_records_select('user', "deleted = 0 AND suspended = 0 AND id $uin", $uparams);
        }
        $self = $exclude && isset($users[$exclude]);
        unset($users[$exclude]);
        return ['role' => $users ? $role : '', 'users' => $users, 'self' => $self, 'nobrigade' => false];
    }

    /**
     * Text of the recipients: "Gustavo Pérez (class tutor)".
     *
     * @param array $recipients From recipients().
     * @return string
     */
    public static function recipients_text(array $recipients): string {
        if (!$recipients['users']) {
            return '';
        }
        $role = \core_text::strtolower(get_string('guide_role_' . $recipients['role'], 'local_alertatemprana'));
        return implode(', ', array_map(fn($u) => fullname($u), $recipients['users'])) . ' (' . $role . ')';
    }

    /**
     * Sends a notice from a course and stores it in the student's history.
     *
     * @param \stdClass $course
     * @param \stdClass $student
     * @param string $text
     * @return string Recipients (empty if there is nobody to notify).
     */
    public static function notify(\stdClass $course, \stdClass $student, string $text): string {
        global $DB, $USER;
        $recipients = self::recipients((int) $student->id, (int) $USER->id, (int) $course->id);
        if (!$recipients['users']) {
            return '';
        }
        $text = \core_text::substr(trim($text), 0, self::MAXLENGTH);
        $names = self::recipients_text($recipients);
        $id = $DB->insert_record(self::TABLE, (object) [
            'userid' => (int) $student->id,
            'authorid' => (int) $USER->id,
            'courseid' => (int) $course->id,
            'kind' => self::KIND_NOTICE,
            'message' => $text,
            'recipients' => \core_text::substr($names, 0, 255),
            'timecreated' => time(),
        ]);
        $url = new \moodle_url('/local/alertatemprana/global.php', ['userid' => $student->id]);
        self::send($recipients['users'], $course, $url, 'guidenotice', function () use ($course, $student): array {
            global $USER;
            $a = (object) ['teacher' => fullname($USER), 'student' => fullname($student),
                'course' => format_string($course->fullname), 'brigade' => brigades::label((int) $course->id, (int) $student->id)];
            return [
                get_string('notice_subject', 'local_alertatemprana', $a),
                get_string('notice_body', 'local_alertatemprana', $a),
                get_string('notice_link', 'local_alertatemprana'),
            ];
        }, $text, 'notice_sendfailed');
        \local_alertatemprana\event\guide_note_created::create([
            'context' => \context_course::instance((int) $course->id),
            'objectid' => $id,
            'relateduserid' => (int) $student->id,
            'other' => ['kind' => self::KIND_NOTICE],
        ])->trigger();
        return $names;
    }

    /**
     * Sends a notice or a note as a Moodle message, to each recipient in their language.
     *
     * @param \stdClass[] $users
     * @param \stdClass $course
     * @param \moodle_url $url
     * @param string $provider
     * @param callable $texts Returns [subject, introduction, name of the link] in the current language.
     * @param string $text What the person wrote.
     * @param string $failed String shown if the message cannot be sent.
     */
    private static function send(
        array $users,
        \stdClass $course,
        \moodle_url $url,
        string $provider,
        callable $texts,
        string $text,
        string $failed
    ): void {
        global $USER;
        self::$sendfailed = false;
        foreach ($users as $to) {
            $lang = !empty($to->lang) && get_string_manager()->translation_exists($to->lang) ? $to->lang : current_language();
            $previous = force_current_language($lang);
            [$subject, $intro, $linkname] = $texts();
            $body = $intro . "\n\n" . $text;
            force_current_language($previous);

            $message = new \core\message\message();
            $message->component = 'local_alertatemprana';
            $message->name = $provider;
            $message->userfrom = $USER;
            $message->userto = $to;
            $message->courseid = (int) $course->id;
            $message->subject = $subject;
            $message->fullmessage = $body;
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = text_to_html(s($body), false, false, true);
            $message->smallmessage = $subject;
            $message->notification = 1;
            $message->contexturl = $url->out(false);
            $message->contexturlname = $linkname;
            // The text is already stored in the history: if sending fails (for example, email), a warning is shown.
            try {
                message_send($message);
            } catch (\Throwable $e) {
                self::$sendfailed = true;
                \core\notification::warning(get_string($failed, 'local_alertatemprana', fullname($to)));
            }
        }
    }

    /**
     * Who receives a note about the student in a course: the teacher who carries the case (whoever recorded the last
     * follow-up, risk file, measure or notice) or, if nobody does or they no longer teach there, the teachers who receive
     * the alerts of the course. With separate groups, only those who see the student.
     *
     * @param \stdClass $course
     * @param int $studentid
     * @param int $exclude User who must not receive it (the sender).
     * @return \stdClass[] userid => user; empty if there is nobody to notify (for example, the sender carries the case).
     */
    public static function teachers(\stdClass $course, int $studentid, int $exclude = 0): array {
        global $DB;
        $cid = (int) $course->id;
        $context = \context_course::instance($cid);
        $last = [0, 0];
        $p = ['c' => $cid, 'u' => $studentid];
        foreach (
            [['fup', 'authorid', 'timecreated', ''], ['exp', 'usermodified', 'timemodified', ''],
                ['med', 'usermodified', 'timemodified', ''],
                ['gnote', 'authorid', 'timecreated', " AND kind = '" . self::KIND_NOTICE . "' AND timecreated > "
                    . cycle::purged($cid)]] as [$table, $author, $time, $and]
        ) {
            $sql = "SELECT $author AS author, $time AS t FROM {local_alertatemprana_$table}
                     WHERE courseid = :c AND userid = :u AND $author > 0$and
                  ORDER BY $time DESC, id DESC";
            foreach ($DB->get_records_sql($sql, $p, 0, 1) as $r) {
                $last = (int) $r->t > $last[1] ? [(int) $r->author, (int) $r->t] : $last;
            }
        }
        $sees = function (int $uid) use ($course, $context, $studentid): bool {
            $ids = helper::allowed_userids($course, $context, $uid);
            return $ids === null || in_array($studentid, $ids);
        };
        $users = [];
        if ($last[0] && is_enrolled($context, $last[0], 'local/alertatemprana:followup', true) && $sees($last[0])) {
            $users = $DB->get_records('user', ['id' => $last[0], 'deleted' => 0, 'suspended' => 0]);
        }
        // Also if the account of whoever carried the case is suspended: the note must reach somebody.
        if (!$users) {
            $users = array_filter(
                get_enrolled_users($context, 'local/alertatemprana:receivealerts', 0, 'u.*', null, 0, 0, true),
                fn($u) => !$u->suspended && $sees((int) $u->id)
            );
        }
        unset($users[$exclude]);
        return $users;
    }

    /**
     * Role with which each note was written: class tutor or year coordinator of the student ('' = another person).
     *
     * @param \stdClass[] $notes
     * @return string[] "author-student" => role
     */
    private static function author_roles(array $notes): array {
        global $DB;
        if (!$notes) {
            return [];
        }
        [$ain, $aparams] = $DB->get_in_or_equal(array_unique(array_column($notes, 'authorid')), SQL_PARAMS_NAMED, 'a');
        $appointments = [];
        foreach ($DB->get_records_select(guides::TABLE, "userid $ain", $aparams) as $a) {
            $appointments[(int) $a->userid][] = $a;
        }
        $cohorts = [];
        if ($appointments) {
            [$sin, $sparams] = $DB->get_in_or_equal(array_unique(array_column($notes, 'userid')), SQL_PARAMS_NAMED, 's');
            foreach (helper::fetch("SELECT userid, cohortid FROM {cohort_members} WHERE userid $sin", $sparams) as $m) {
                $cohorts[(int) $m->userid][(int) $m->cohortid] = guides::cohort_category((int) $m->cohortid);
            }
        }
        $out = [];
        foreach ($notes as $n) {
            $role = '';
            $mine = $cohorts[(int) $n->userid] ?? [];
            foreach ($appointments[(int) $n->authorid] ?? [] as $a) {
                if ($a->role === guides::ROLE_GUIDE && isset($mine[(int) $a->cohortid])) {
                    $role = guides::ROLE_GUIDE;
                    break;
                }
                if ($a->role === guides::ROLE_COORDINATOR && in_array((int) $a->categoryid, $mine)) {
                    $role = guides::ROLE_COORDINATOR;
                }
            }
            $out[$n->authorid . '-' . $n->userid] = $role;
        }
        return $out;
    }

    /**
     * Name of the type of a notice or note: "Notice to the tutor", "Note of the tutor"…
     *
     * @param \stdClass $note
     * @param string[] $roles From author_roles().
     * @return string
     */
    private static function kind_label(\stdClass $note, array $roles): string {
        if ($note->kind === self::KIND_NOTICE) {
            return get_string('gnote_kind_notice', 'local_alertatemprana');
        }
        $role = $roles[$note->authorid . '-' . $note->userid] ?? '';
        return get_string($role === '' ? 'gnote_kind_note' : 'gnote_kind_note_' . $role, 'local_alertatemprana');
    }

    /**
     * Notices and notes of the current cycle of a course, as actions of the case (for its teachers). The text of a notice is
     * only for whoever wrote it: the others see that it was sent.
     *
     * @param int $courseid
     * @param int[]|null $userids Students (null = all of the course).
     * @return array[] Same shape as casehistory::events().
     */
    public static function course_events(int $courseid, ?array $userids = null): array {
        global $DB, $USER;
        $where = 'courseid = :c AND timecreated > :since';
        $params = ['c' => $courseid, 'since' => cycle::purged($courseid)];
        $notes = $DB->get_records_select(self::TABLE, $where, $params);
        if ($userids !== null) {
            $flip = array_flip($userids);
            $notes = array_filter($notes, fn($n) => isset($flip[$n->userid]));
        }
        $roles = self::author_roles(array_filter($notes, fn($n) => $n->kind === self::KIND_NOTE));
        $out = [];
        foreach ($notes as $n) {
            $notice = $n->kind === self::KIND_NOTICE;
            $out[] = [
                'type' => $notice ? 'notice' : 'tutornote',
                'id' => (int) $n->id,
                'time' => (int) $n->timecreated,
                'created' => (int) $n->timecreated,
                'userid' => (int) $n->userid,
                'courseid' => $courseid,
                'status' => $notice ? 'notice' : 'tutornote',
                'label' => self::kind_label($n, $roles),
                'text' => !$notice || (int) $n->authorid === (int) $USER->id ? (string) $n->message : '',
                'to' => (string) $n->recipients,
                'authorid' => (int) $n->authorid,
                'messagesent' => false,
                'review' => 0,
                'score' => null,
                'level' => null,
                'overdue' => false,
            ];
        }
        return $out;
    }

    /**
     * Can see the student's notices and notes: whoever sees all courses, or their tutor or year coordinator (also during
     * the consultation days after finishing).
     *
     * @param int $studentid
     * @return bool
     */
    public static function can_view(int $studentid): bool {
        global $USER;
        return guides::can_view_all() || guides::can_view_student((int) $USER->id, $studentid);
    }

    /**
     * Can write notes: their current tutor or year coordinator, or whoever has the permission to write them for any
     * student (manager and administration). Seeing all courses is not enough: management reads them, but notes are the
     * record of whoever accompanies the student.
     *
     * @param int $studentid
     * @return bool
     */
    public static function can_write(int $studentid): bool {
        global $USER;
        return has_capability('local/alertatemprana:writenotes', \context_system::instance())
            || guides::can_view_student((int) $USER->id, $studentid, false);
    }

    /**
     * Saves a note of the tutor. About a course, it is sent to the teacher who carries the case and all the teachers of the
     * course read it; without a course, it is private.
     *
     * @param int $studentid
     * @param string $text
     * @param \stdClass|null $course
     * @return int
     */
    public static function add_note(int $studentid, string $text, ?\stdClass $course = null): int {
        global $DB, $USER;
        $text = \core_text::substr(trim($text), 0, self::MAXLENGTH);
        self::$sendfailed = false;
        $users = $course ? self::teachers($course, $studentid, (int) $USER->id) : [];
        $note = (object) [
            'userid' => $studentid,
            'authorid' => (int) $USER->id,
            'courseid' => $course ? (int) $course->id : 0,
            'kind' => self::KIND_NOTE,
            'message' => $text,
            'recipients' => $users ? \core_text::substr(self::names($users), 0, 255) : null,
            'timecreated' => time(),
        ];
        $id = (int) $DB->insert_record(self::TABLE, $note);
        if ($users) {
            $student = \core_user::get_user($studentid, '*', MUST_EXIST);
            $role = self::author_roles([$note])[$note->authorid . '-' . $studentid];
            $url = helper::url((int) $course->id, 'student', ['userid' => $studentid]);
            $url->set_anchor('lat-case');
            self::send($users, $course, $url, 'tutornote', function () use ($course, $student, $role): array {
                global $USER;
                $author = fullname($USER);
                if ($role !== '') {
                    $author .= ' (' . \core_text::strtolower(get_string('guide_role_' . $role, 'local_alertatemprana')) . ')';
                }
                $a = (object) ['author' => $author, 'student' => fullname($student), 'course' => format_string($course->fullname)];
                return [
                    get_string('tnote_subject', 'local_alertatemprana', $a),
                    get_string('tnote_body', 'local_alertatemprana', $a),
                    get_string('tnote_link', 'local_alertatemprana'),
                ];
            }, $text, 'gnote_sendfailed');
        }
        \local_alertatemprana\event\guide_note_created::create([
            'context' => \context_system::instance(),
            'objectid' => $id,
            'relateduserid' => $studentid,
            'other' => ['kind' => self::KIND_NOTE],
        ])->trigger();
        return $id;
    }

    /**
     * Names of several people, separated by commas.
     *
     * @param \stdClass[] $users
     * @return string
     */
    public static function names(array $users): string {
        return implode(', ', array_map(fn($u) => fullname($u), $users));
    }

    /**
     * The user can correct or delete the note: it is theirs, it is private (a notice or a note about a course was already
     * sent), 24 hours have not passed and they are still the student's tutor or year coordinator.
     *
     * @param \stdClass $note
     * @return bool
     */
    public static function can_edit(\stdClass $note): bool {
        global $USER;
        return $note->kind === self::KIND_NOTE && !(int) $note->courseid && (int) $note->authorid === (int) $USER->id
            && time() - (int) $note->timecreated < self::EDITWINDOW && self::can_write((int) $note->userid);
    }

    /**
     * Note the user can correct or delete (exception if they cannot).
     *
     * @param int $id
     * @return \stdClass
     */
    public static function editable(int $id): \stdClass {
        global $DB;
        $note = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        if (!self::can_edit($note)) {
            throw new \moodle_exception('gnote_noedit', 'local_alertatemprana');
        }
        return $note;
    }

    /**
     * Corrects an own note.
     *
     * @param int $id
     * @param string $text
     * @return void
     */
    public static function update_note(int $id, string $text): void {
        global $DB;
        $note = self::editable($id);
        $DB->update_record(self::TABLE, (object) ['id' => $note->id, 'timemodified' => time(),
            'message' => \core_text::substr(trim($text), 0, self::MAXLENGTH)]);
        \local_alertatemprana\event\guide_note_updated::create([
            'context' => \context_system::instance(),
            'objectid' => (int) $note->id,
            'relateduserid' => (int) $note->userid,
        ])->trigger();
    }

    /**
     * Deletes an own note.
     *
     * @param int $id
     * @return int Student of the note.
     */
    public static function delete_note(int $id): int {
        global $DB;
        $note = self::editable($id);
        $DB->delete_records(self::TABLE, ['id' => $note->id]);
        \local_alertatemprana\event\guide_note_deleted::create([
            'context' => \context_system::instance(),
            'objectid' => (int) $note->id,
            'relateduserid' => (int) $note->userid,
        ])->trigger();
        return (int) $note->userid;
    }

    /**
     * Notices and notes of the student, from the most recent to the oldest, ready to show.
     *
     * @param int $studentid
     * @return array[]
     */
    public static function timeline(int $studentid): array {
        global $DB;
        $records = $DB->get_records(self::TABLE, ['userid' => $studentid], 'timecreated DESC, id DESC');
        if (!$records) {
            return [];
        }
        $authors = $DB->get_records_list('user', 'id', array_unique(array_column($records, 'authorid')));
        $roles = self::author_roles(array_filter($records, fn($r) => $r->kind === self::KIND_NOTE));
        $out = [];
        $fmt = get_string('strftimedatetimeshort', 'langconfig');
        foreach ($records as $r) {
            $notice = $r->kind === self::KIND_NOTICE;
            $canedit = self::can_edit($r);
            $out[] = [
                'id' => (int) $r->id,
                'canedit' => $canedit,
                'raw' => $r->message,
                'until' => $canedit ? userdate((int) $r->timecreated + self::EDITWINDOW, $fmt) : '',
                'edited' => (int) ($r->timemodified ?? 0) > 0 ? userdate((int) $r->timemodified, $fmt) : '',
                'notice' => $notice,
                'status' => self::kind_label($r, $roles),
                'statusclass' => $notice ? 'lat-st-notice' : 'lat-st-tutornote',
                'author' => isset($authors[$r->authorid]) ? fullname($authors[$r->authorid]) : '-',
                'courseid' => (int) $r->courseid,
                'time' => (int) $r->timecreated,
                'date' => userdate((int) $r->timecreated, $fmt),
                'note' => s((string) $r->message),
                'hasnote' => true,
                'to' => (string) $r->recipients,
            ];
        }
        return $out;
    }

    /**
     * Notices received since a date, per student.
     *
     * @param int[] $studentids
     * @param int $since
     * @return int[] studentid => number of notices
     */
    public static function recent_notices(array $studentids, int $since): array {
        global $DB;
        if (!$studentids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($studentids, SQL_PARAMS_NAMED, 'u');
        return array_map('intval', $DB->get_records_sql_menu(
            "SELECT userid, COUNT(1) FROM {" . self::TABLE . "}
              WHERE kind = :kind AND timecreated >= :since AND userid $in
           GROUP BY userid",
            $params + ['kind' => self::KIND_NOTICE, 'since' => $since]
        ));
    }

    /**
     * Last notice sent from the course about the student (for the course sheet).
     *
     * @param int $courseid
     * @param int $studentid
     * @return \stdClass|null
     */
    public static function last_notice(int $courseid, int $studentid): ?\stdClass {
        global $DB;
        $records = $DB->get_records_select(
            self::TABLE,
            'courseid = :c AND userid = :u AND kind = :k AND timecreated > :since',
            ['c' => $courseid, 'u' => $studentid, 'k' => self::KIND_NOTICE, 'since' => cycle::purged($courseid)],
            'timecreated DESC, id DESC',
            '*',
            0,
            1
        );
        return $records ? reset($records) : null;
    }
}
