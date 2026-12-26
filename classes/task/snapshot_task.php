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

namespace local_alertatemprana\task;

use local_alertatemprana\local\config;
use local_alertatemprana\local\coursetotals;
use local_alertatemprana\local\history;
use local_alertatemprana\local\reviews;
use local_alertatemprana\local\sitestats;
use local_alertatemprana\local\snapshots;

/**
 * Daily task: stores the risk snapshot of each monitored course and sends the notifications.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class snapshot_task extends \core\task\scheduled_task {
    /**
     * Name of the task.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_snapshot', 'local_alertatemprana');
    }

    /**
     * Runs the task.
     */
    public function execute() {
        global $DB;
        // With the plugin disabled by default only the courses enabled by hand are read; the others are not touched.
        $enabled = config::enabled_courseids();
        if ($enabled === null) {
            $courses = $DB->get_records_select('course', 'id <> :site', ['site' => SITEID], 'id');
        } else {
            $courses = $enabled ? $DB->get_records_list('course', 'id', $enabled, 'id') : [];
            unset($courses[SITEID]);
        }
        foreach ($courses as $course) {
            $cfg = config::get((int) $course->id);
            if (!$cfg['enabled']) {
                continue;
            }
            // Overdue follow-up reviews and measures (up to two weeks after the end of the course).
            $ended = (int) $course->enddate > (int) $course->startdate && time() > (int) $course->enddate + 14 * DAYSECS;
            if (!$ended && $course->visible) {
                try {
                    $sent = reviews::notify_due($course, $cfg);
                    if ($sent) {
                        mtrace("  local_alertatemprana: course {$course->id} - $sent overdue review notices");
                    }
                } catch (\Throwable $e) {
                    mtrace("  local_alertatemprana: error in the review notices of course {$course->id}: " . $e->getMessage());
                }
            }
            // Course totals pending recalculation (used by My year and My group), only in running courses.
            $running = (int) $course->enddate <= (int) $course->startdate || time() <= (int) $course->enddate;
            if ($running) {
                $regrade = coursetotals::regrade_if_needed((int) $course->id);
                if ($regrade['errors']) {
                    // It is usually a badly written formula in the gradebook: the course diagnostics explain it to the teacher.
                    mtrace("  local_alertatemprana: course {$course->id} - Moodle could not regrade the gradebook: " .
                        implode(' | ', $regrade['errors']));
                } else if ($regrade['done']) {
                    mtrace("  local_alertatemprana: course {$course->id} - gradebook regraded");
                }
            }
            // History: close of the ended courses (updated during the first days, in case the final grade arrives late).
            try {
                $n = history::nightly($course);
                if ($n) {
                    mtrace("  local_alertatemprana: course {$course->id} - history of $n students");
                }
            } catch (\Throwable $e) {
                mtrace("  local_alertatemprana: error in the history of course {$course->id}: " . $e->getMessage());
            }
            if (!$cfg['snapshots']) {
                continue;
            }
            try {
                $n = snapshots::take($course, true);
                mtrace("  local_alertatemprana: course {$course->id} - $n students recorded");
            } catch (\Throwable $e) {
                mtrace("  local_alertatemprana: error in course {$course->id}: " . $e->getMessage());
            }
        }
        snapshots::purge_old();
        history::purge_old();
        // Plugin usage: whatever is older than the retention period or, with tracking disabled, everything.
        \local_alertatemprana\local\usage::purge_old();
        // Summary of the day for the management overview (and the missing previous days).
        try {
            $days = sitestats::run();
            mtrace("  local_alertatemprana: site summary of $days days");
        } catch (\Throwable $e) {
            mtrace("  local_alertatemprana: error in the site summary: " . $e->getMessage());
        }
    }
}
