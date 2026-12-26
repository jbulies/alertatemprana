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
 * Daily risk snapshots and notifications to teachers and students.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class snapshots {
    /**
     * Calculates the risk of the course and stores today's snapshot.
     *
     * @param \stdClass $course
     * @param bool $alerts Send notifications of new red cases.
     * @return int Number of students recorded.
     */
    public static function take(\stdClass $course, bool $alerts = false): int {
        global $DB;
        $cfg = config::get($course->id);
        cycle::recorded((int) $course->id);
        cycle::remember_end((int) $course->id);
        // Hidden course: the students cannot enter it, so there is no risk to store nor to notify about.
        if (empty($course->visible)) {
            return 0;
        }
        $hash = calculator::cache_hash($course, $cfg);
        $result = calculator::compute($course, $cfg);
        $timeline = $result['meta']['timeline'];
        // Before the course starts, or long after it ended, there is nothing meaningful to store.
        if ($timeline['phase'] === 'notstarted' || ($timeline['phase'] === 'ended' && time() > $timeline['end'] + 14 * DAYSECS)) {
            return 0;
        }
        // The management list of courses without assessments is renewed every night (also with the nightly task).
        calculator::remember_noevals(
            (int) $course->id,
            !empty($result['meta']['noevals']) && !empty($result['students'])
                && in_array($timeline['phase'], ['initial', 'running'], true)
        );
        // Course without assessments in Moodle: it is not stored (nor counted in the management overview); if today's had
        // already been stored, it is removed.
        if (!empty($result['meta']['noevals'])) {
            $DB->delete_records('local_alertatemprana_snap', ['courseid' => $course->id, 'snapdate' => usergetmidnight(time())]);
            return 0;
        }
        $day = usergetmidnight(time());
        // In a recess nobody is notified; on the first night with classes, the comparison is made with the last snapshot
        // before it, so that whoever reached high risk meanwhile (a grade, for example) is notified then.
        $periods = recess::periods((int) $course->category);
        $previousdate = self::previous_date((int) $course->id, $day, $periods);
        $previous = $previousdate ? self::levels_on((int) $course->id, $previousdate) : [];
        // Nobody was notified during the preliminary weeks: on the first night after them, all the red cases are new.
        $phasemark = 'silentphase_' . $course->id;
        $aftersilence = $timeline['phase'] === 'running' && get_config('local_alertatemprana', $phasemark);
        // Nor about whoever had the alert dismissed: if it has expired and they are still in red, it is a new case.
        $expired = $alerts && $previousdate ? dismissals::expired_since(
            (int) $course->id,
            (int) $DB->get_field(
                'local_alertatemprana_snap',
                'MAX(timecreated)',
                ['courseid' => $course->id, 'snapdate' => $previousdate]
            )
        ) : [];
        $existing = $DB->get_records(
            'local_alertatemprana_snap',
            ['courseid' => $course->id, 'snapdate' => $day],
            '',
            'userid, id, level'
        );
        $now = time();
        $newreds = [];
        // Red cases that a snapshot by hand (or an update) found between two nights: nobody was notified about them.
        $unnotifiedkey = 'unnotified_' . $course->id;
        $unnotified = array_flip(array_filter(explode(',', (string) get_config('local_alertatemprana', $unnotifiedkey))));
        $found = [];
        // What each student failed (for the management overview), with the rules of My year.
        $failed = coursetotals::failed_summary(
            (int) $course->id,
            $result,
            array_keys($result['users']),
            (float) $cfg['passpercent']
        );
        foreach ($result['users'] as $uid => $r) {
            $points = [];
            foreach ($r['components'] as $key => $comp) {
                $points[$key] = $comp['points'];
            }
            $row = (object) [
                'courseid' => $course->id,
                'userid' => $uid,
                'snapdate' => $day,
                'score' => $r['score'],
                'level' => $r['level'],
                'components' => json_encode($points),
                'failedevals' => $failed[$uid]['failedevals'] ?? null,
                'totalfailing' => $failed[$uid]['totalfailing'] ?? null,
                'timecreated' => $now,
            ];
            $lastlevel = $existing[$uid]->level ?? $previous[$uid] ?? null;
            if ($lastlevel !== null && $r['level'] == calculator::LEVEL_HIGH && (int) $lastlevel !== calculator::LEVEL_HIGH) {
                $found[$uid] = true;
            }
            if (isset($existing[$uid])) {
                $row->id = $existing[$uid]->id;
                $DB->update_record('local_alertatemprana_snap', $row);
            } else {
                $DB->insert_record('local_alertatemprana_snap', $row);
            }
            if (
                $previous && $r['level'] == calculator::LEVEL_HIGH
                && ($aftersilence || isset($expired[$uid]) || isset($unnotified[$uid])
                    || ($previous[$uid] ?? null) !== calculator::LEVEL_HIGH)
            ) {
                $newreds[$uid] = $r;
            }
        }
        // The calculation just made is cached so the screen does not repeat it.
        $result['computed'] = $now;
        \cache::make('local_alertatemprana', 'results')->set(
            'course' . $course->id,
            ['hash' => $hash, 'data' => $result]
        );
        // Notifications are only sent with the course running (not in the initial phase nor once it has ended).
        // Students whose alert the teacher dismissed are not notified about.
        $newreds = array_diff_key($newreds, dismissals::active((int) $course->id));
        if ($alerts && $newreds && $timeline['phase'] === 'running' && !$timeline['recess']) {
            self::notify($course, $cfg, $newreds, $result['students']);
            if (get_config('local_alertatemprana', 'guideriskalert')) {
                self::notify_guides($course, $cfg, $newreds, $result['students']);
            }
        }
        if (!$alerts && $found) {
            set_config($unnotifiedkey, implode(',', array_keys($unnotified + $found)), 'local_alertatemprana');
        } else if ($alerts && $unnotified && !$timeline['recess']) {
            unset_config($unnotifiedkey, 'local_alertatemprana');
        }
        if ($alerts && !$timeline['recess']) {
            if ($timeline['phase'] === 'initial') {
                set_config($phasemark, 1, 'local_alertatemprana');
            } else if (get_config('local_alertatemprana', $phasemark)) {
                unset_config($phasemark, 'local_alertatemprana');
            }
        }
        return count($result['users']);
    }

    /**
     * Levels of the last snapshot before the given date.
     *
     * @param int $courseid
     * @param int $before
     * @param array[] $periods Recesses of the course (recess::periods()): their snapshots are skipped.
     * @return int[] userid => level
     */
    public static function previous_levels(int $courseid, int $before, array $periods = []): array {
        $date = self::previous_date($courseid, $before, $periods);
        return $date ? self::levels_on($courseid, $date) : [];
    }

    /**
     * Date of the last snapshot before the given date, outside the recesses.
     *
     * @param int $courseid
     * @param int $before
     * @param array[] $periods Recesses of the course (recess::periods()).
     * @return int 0 if there is none.
     */
    private static function previous_date(int $courseid, int $before, array $periods): int {
        global $DB;
        $date = (int) $DB->get_field_select('local_alertatemprana_snap', 'MAX(snapdate)', 'courseid = :c AND snapdate < :d', ['c' =>
            $courseid, 'd' => $before]);
        $recess = $date ? recess::since($periods, $date) : 0;
        return $recess ? self::previous_date($courseid, $recess, $periods) : $date;
    }

    /**
     * Levels stored on a date.
     *
     * @param int $courseid
     * @param int $date
     * @return int[] userid => level
     */
    private static function levels_on(int $courseid, int $date): array {
        global $DB;
        $levels = [];
        foreach (
            $DB->get_records(
                'local_alertatemprana_snap',
                ['courseid' => $courseid, 'snapdate' => $date],
                '',
                'userid, level'
            ) as $row
        ) {
            $levels[(int) $row->userid] = (int) $row->level;
        }
        return $levels;
    }

    /**
     * Evolution of the number of students per level.
     *
     * @param int $courseid
     * @param int[]|null $userids Limit to these students.
     * @param int $limit Maximum dates (the most recent).
     * @return array snapdate => [level => count]
     */
    public static function series(int $courseid, ?array $userids = null, int $limit = 16): array {
        global $DB;
        $sql = "SELECT snapdate, level, COUNT(1) AS n
                  FROM {local_alertatemprana_snap}
                 WHERE courseid = :courseid AND snapdate >= :minstart";
        $params = ['courseid' => $courseid, 'minstart' => usergetmidnight(config::minstart($courseid))];
        if ($userids !== null) {
            if (!$userids) {
                return [];
            }
            [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'su');
            $sql .= " AND userid $insql";
            $params += $inparams;
        }
        $sql .= " GROUP BY snapdate, level ORDER BY snapdate";
        $series = [];
        foreach (helper::fetch($sql, $params) as $row) {
            $series[(int) $row->snapdate][(int) $row->level] = (int) $row->n;
        }
        return array_slice($series, -$limit, null, true);
    }

    /**
     * Deletes snapshots older than the retention period.
     */
    public static function purge_old(): void {
        global $DB;
        $days = (int) (get_config('local_alertatemprana', 'retentiondays') ?: 400);
        $DB->delete_records_select('local_alertatemprana_snap', 'snapdate < :t', ['t' => time() - $days * DAYSECS]);
    }

    /**
     * Optional daily notification to the class tutor: students of their group who moved to high risk in the course. It is
     * not sent to whoever already receives the notification as a teacher of that course.
     *
     * @param \stdClass $course
     * @param array $cfg
     * @param array $newreds userid => result
     * @param \stdClass[] $students
     * @return int Messages sent.
     */
    public static function notify_guides(\stdClass $course, array $cfg, array $newreds, array $students): int {
        $cohorts = guides::course_cohorts((int) $course->id, array_keys($newreds));
        $byguide = [];
        $users = [];
        foreach (guides::cohort_guide_users(array_values($cohorts)) as $cid => $guideusers) {
            foreach ($guideusers as $gid => $user) {
                $users[$gid] = $user;
                foreach ($cohorts as $uid => $ucid) {
                    if ($ucid === $cid) {
                        $byguide[$gid][$uid] = $newreds[$uid];
                    }
                }
            }
        }
        $context = \context_course::instance($course->id);
        $sent = 0;
        foreach ($byguide as $gid => $list) {
            $guide = $users[$gid];
            if (!empty($guide->suspended)) {
                continue;
            }
            if (!empty($cfg['notify_teachers']) && is_enrolled($context, $guide, 'local/alertatemprana:receivealerts', true)) {
                // As a teacher they are already notified about the students they see in the course (separate groups).
                $allowed = helper::allowed_userids($course, $context, (int) $gid);
                $list = $allowed === null ? [] : array_diff_key($list, array_flip($allowed));
                if (!$list) {
                    continue;
                }
            }
            $lang = !empty($guide->lang) && get_string_manager()->translation_exists($guide->lang)
                ? $guide->lang : current_language();
            $previous = force_current_language($lang);
            $lines = [];
            foreach ($list as $uid => $r) {
                $factors = helper::factors($r, 1);
                $lines[] = '- ' . fullname($students[$uid]) . ' (' . $r['score'] . ')' . ($factors ? ': ' . $factors[0] : '');
            }
            $a = (object) ['n' => count($list), 'course' => format_string($course->fullname)];
            $subject = get_string('guiderisk_subject', 'local_alertatemprana', $a);
            $body = get_string('guiderisk_body', 'local_alertatemprana', $a) . "\n\n" . implode("\n", $lines);
            $linkname = get_string('pluginname', 'local_alertatemprana');
            force_current_language($previous);

            $message = new \core\message\message();
            $message->component = 'local_alertatemprana';
            $message->name = 'guiderisk';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $guide;
            $message->courseid = $course->id;
            $message->subject = $subject;
            $message->fullmessage = $body;
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = text_to_html(s($body), false, false, true);
            $message->smallmessage = $subject;
            $message->notification = 1;
            $message->contexturl = (new \moodle_url('/local/alertatemprana/mybrigades.php'))->out(false);
            $message->contexturlname = $linkname;
            message_send($message);
            $sent++;
        }
        return $sent;
    }

    /**
     * Notifies the teachers (summary) and, if the course allows it, each student who moved to red.
     *
     * @param \stdClass $course
     * @param array $cfg
     * @param array $newreds userid => result
     * @param \stdClass[] $students
     */
    private static function notify(\stdClass $course, array $cfg, array $newreds, array $students): void {
        $context = \context_course::instance($course->id);
        if (!empty($cfg['notify_teachers'])) {
            $recipients = get_enrolled_users($context, 'local/alertatemprana:receivealerts', 0, 'u.*', null, 0, 0, true);
            foreach ($recipients as $teacher) {
                // With separate groups, only the students that the teacher sees on the screen.
                $allowed = helper::allowed_userids($course, $context, (int) $teacher->id);
                $list = $allowed === null ? $newreds : array_intersect_key($newreds, array_flip($allowed));
                if (!$list) {
                    continue;
                }
                $lang = !empty($teacher->lang) && get_string_manager()->translation_exists($teacher->lang)
                    ? $teacher->lang : current_language();
                // The sentences of the factors are generated in the language of whoever receives the notification.
                $previous = force_current_language($lang);
                $lines = [];
                foreach ($list as $uid => $r) {
                    $factors = helper::factors($r, 1);
                    $lines[] = '- ' . fullname($students[$uid]) . ' (' . $r['score'] . ')' . ($factors ? ': ' . $factors[0] : '');
                }
                $sm = get_string_manager();
                $a = (object) ['n' => count($list), 'course' => format_string($course->shortname)];
                $body = $sm->get_string('alert_body', 'local_alertatemprana', $a, $lang) . "\n\n" . implode("\n", $lines);
                $subject = $sm->get_string('alert_subject', 'local_alertatemprana', $a, $lang);
                $linkname = $sm->get_string('view_students', 'local_alertatemprana', null, $lang);
                force_current_language($previous);

                $message = new \core\message\message();
                $message->component = 'local_alertatemprana';
                $message->name = 'riskalert';
                $message->userfrom = \core_user::get_noreply_user();
                $message->userto = $teacher;
                $message->courseid = $course->id;
                $message->subject = $subject;
                $message->fullmessage = $body;
                $message->fullmessageformat = FORMAT_PLAIN;
                $message->fullmessagehtml = text_to_html(s($body), false, false, true);
                $message->smallmessage = $subject;
                $message->notification = 1;
                $message->contexturl = helper::url((int) $course->id, 'students', ['level' => calculator::LEVEL_HIGH])->out(false);
                $message->contexturlname = $linkname;
                message_send($message);
            }
        }
        if (!empty($cfg['notify_students'])) {
            $from = \core_user::get_noreply_user();
            foreach ($newreds as $uid => $r) {
                followups::send_student_message($course, $students[$uid], $from, followups::message_text(
                    $course,
                    $students[$uid],
                    $cfg
                ));
            }
        }
    }
}
