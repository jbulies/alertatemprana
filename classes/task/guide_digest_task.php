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

use local_alertatemprana\local\digest;
use local_alertatemprana\local\sitedigest;

/**
 * Weekly task (Monday morning): summary for each current class tutor and year coordinator, and site summary for
 * whoever sees the overview of the whole site.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guide_digest_task extends \core\task\scheduled_task {
    /**
     * Name of the task.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_digest', 'local_alertatemprana');
    }

    /**
     * Runs the task.
     */
    public function execute() {
        if (digest::enabled()) {
            $sent = digest::run();
            mtrace("  local_alertatemprana: $sent weekly digests sent to class tutors and year coordinators");
        } else {
            mtrace('  local_alertatemprana: weekly digest for class tutors and year coordinators turned off');
        }
        if (sitedigest::enabled()) {
            $sent = sitedigest::run();
            mtrace("  local_alertatemprana: $sent site digests sent");
        } else {
            mtrace('  local_alertatemprana: weekly site digest turned off');
        }
    }
}
