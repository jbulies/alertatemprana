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
use local_alertatemprana\local\sitestats;
use local_alertatemprana\local\snapshots;

/**
 * Rebuilds today's snapshot and the site summary with the current calculation. It is queued by the upgrade to a version
 * that changes the calculation: without it, the management overview would show until the next night the figures of the
 * snapshot taken with the previous version. It sends no notifications (today's already went out with the nightly task).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class refresh_today_task extends \core\task\adhoc_task {
    /**
     * Runs the task.
     */
    public function execute() {
        global $DB;
        $enabled = config::enabled_courseids();
        if ($enabled === null) {
            $courses = $DB->get_records_select('course', 'id <> :site', ['site' => SITEID], 'id');
        } else {
            $courses = $enabled ? $DB->get_records_list('course', 'id', $enabled, 'id') : [];
            unset($courses[SITEID]);
        }
        foreach ($courses as $course) {
            $cfg = config::get((int) $course->id);
            if (!$cfg['enabled'] || !$cfg['snapshots']) {
                continue;
            }
            try {
                snapshots::take($course, false);
            } catch (\Throwable $e) {
                mtrace("  local_alertatemprana: error in course {$course->id}: " . $e->getMessage());
            }
        }
        try {
            sitestats::run();
        } catch (\Throwable $e) {
            mtrace("  local_alertatemprana: error in the site summary: " . $e->getMessage());
        }
    }

    /**
     * Queues the task only once (if it is already in the queue, it does not repeat it).
     */
    public static function queue(): void {
        \core\task\manager::queue_adhoc_task(new self(), true);
    }
}
