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

namespace local_alertatemprana;

use local_alertatemprana\local\config;
use local_alertatemprana\local\cycle;

/**
 * Data cleanup when Moodle deletes a course or a user.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Something that goes into the calculation changed (grade, submission, attempt, forum post, enrolment or activity):
     * what was calculated before for that course is no longer used and the next query takes the new data.
     *
     * It only acts in the courses with Early warning enabled; in the others it does nothing but read their setting.
     *
     * @param \core\event\base $event
     */
    public static function data_changed(\core\event\base $event): void {
        $courseid = (int) $event->courseid;
        if ($courseid <= 0 || $courseid == SITEID) {
            return;
        }
        try {
            if (config::is_enabled($courseid)) {
                \local_alertatemprana\local\calculator::bump_version($courseid);
            }
        } catch (\Throwable $e) {
            // The user's action (grading, submitting…) is never interrupted by a cache failure.
            debugging('local_alertatemprana: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * A course is deleted: everything Early warning stored about it is removed.
     *
     * @param \core\event\course_deleted $event
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        $courseid = (int) $event->objectid;
        $DB->delete_records('local_alertatemprana_snap', ['courseid' => $courseid]);
        $DB->delete_records('local_alertatemprana_fup', ['courseid' => $courseid]);
        $DB->delete_records('local_alertatemprana_exp', ['courseid' => $courseid]);
        $DB->delete_records('local_alertatemprana_med', ['courseid' => $courseid]);
        $DB->delete_records('local_alertatemprana_dis', ['courseid' => $courseid]);
        $DB->delete_records('local_alertatemprana_cfg', ['courseid' => $courseid]);
        \local_alertatemprana\local\qexam::delete_course($courseid);
        config::purge_results($courseid);
        \local_alertatemprana\local\expedientes::reset_seq($courseid);
        cycle::forget($courseid);
    }

    /**
     * A course is about to be reset: before Moodle deletes enrolments and grades (and the plugin, its own data), the
     * close of each student is stored in the history. It never prevents the reset.
     *
     * @param \core\event\course_reset_started $event
     */
    public static function course_reset_started(\core\event\course_reset_started $event): void {
        try {
            $options = (array) ($event->other['reset_options'] ?? []);
            $shift = !empty($options['reset_start_date'])
                ? (int) $options['reset_start_date'] - (int) ($options['reset_start_date_old'] ?? 0)
                : 0;
            $reset = !empty($options['unenrol_users']) || !empty($options['reset_gradebook_grades'])
                || $shift >= cycle::NEWCYCLE_DAYS * DAYSECS;
            if ($reset) {
                \local_alertatemprana\local\history::capture(get_course((int) $event->courseid), true);
            }
        } catch (\Throwable $e) {
            debugging('local_alertatemprana: history not saved before the reset: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * A course is reset with the Moodle tool (remove enrolments, delete grades or move dates):
     * it is a new cycle and the plugin starts from scratch.
     *
     * @param \core\event\course_reset_ended $event
     */
    public static function course_reset_ended(\core\event\course_reset_ended $event): void {
        $courseid = (int) $event->courseid;
        $options = (array) ($event->other['reset_options'] ?? []);
        // Options of the Moodle "Reset course" tool: enrolment, grades or change of start date.
        $shift = !empty($options['reset_start_date'])
            ? (int) $options['reset_start_date'] - (int) ($options['reset_start_date_old'] ?? 0)
            : 0;
        $reset = !empty($options['unenrol_users']) || !empty($options['reset_gradebook_grades'])
            || $shift >= cycle::NEWCYCLE_DAYS * DAYSECS;
        if ($reset && config::get($courseid)['autoreset']) {
            cycle::purge($courseid);
        } else {
            cycle::on_course_updated($courseid);
        }
    }

    /**
     * A course is edited: if the start date moves by a month or more, a new cycle begins.
     *
     * @param \core\event\course_updated $event
     */
    public static function course_updated(\core\event\course_updated $event): void {
        $fields = $event->other['updatedfields'] ?? null;
        cycle::on_course_updated((int) $event->courseid, $fields === null || array_key_exists('startdate', $fields));
    }

    /**
     * A user is deleted: what is about them is removed and what they wrote is unlinked.
     *
     * @param \core\event\user_deleted $event
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        global $DB;
        $userid = (int) $event->objectid;
        $DB->delete_records('local_alertatemprana_snap', ['userid' => $userid]);
        $DB->delete_records('local_alertatemprana_fup', ['userid' => $userid]);
        $DB->delete_records('local_alertatemprana_exp', ['userid' => $userid]);
        $DB->delete_records('local_alertatemprana_med', ['userid' => $userid]);
        $DB->delete_records('local_alertatemprana_dis', ['userid' => $userid]);
        $DB->set_field('local_alertatemprana_dis', 'authorid', 0, ['authorid' => $userid]);
        $DB->set_field('local_alertatemprana_dis', 'revokedby', 0, ['revokedby' => $userid]);
        $DB->set_field('local_alertatemprana_fup', 'authorid', 0, ['authorid' => $userid]);
        $DB->set_field('local_alertatemprana_cfg', 'usermodified', 0, ['usermodified' => $userid]);
        $DB->set_field('local_alertatemprana_exp', 'usermodified', 0, ['usermodified' => $userid]);
        $DB->set_field('local_alertatemprana_med', 'usermodified', 0, ['usermodified' => $userid]);
        // Deleted class tutor or year coordinator: their appointments disappear (otherwise, they would stay current).
        $DB->delete_records('local_alertatemprana_guide', ['userid' => $userid]);
        $DB->set_field('local_alertatemprana_guide', 'usermodified', 0, ['usermodified' => $userid]);
        // Notices and notes: those about the user are deleted; those they wrote are left without author.
        $DB->delete_records('local_alertatemprana_gnote', ['userid' => $userid]);
        $DB->set_field('local_alertatemprana_gnote', 'authorid', 0, ['authorid' => $userid]);
        \local_alertatemprana\local\casehistory::forget_author($userid);
        // Grades per question and history.
        \local_alertatemprana\local\qexam::delete_user($userid);
        $DB->delete_records('local_alertatemprana_hist', ['userid' => $userid]);
        // Plugin usage.
        $DB->delete_records('local_alertatemprana_usage', ['userid' => $userid]);
    }

    /**
     * A gradebook item is deleted: also its grades per question.
     *
     * @param \core\event\grade_item_deleted $event
     */
    public static function grade_item_deleted(\core\event\grade_item_deleted $event): void {
        \local_alertatemprana\local\qexam::delete_item((int) $event->objectid);
    }
}
