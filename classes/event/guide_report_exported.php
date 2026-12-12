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

namespace local_alertatemprana\event;

/**
 * The report of a group or of a year was downloaded (Excel or PDF).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guide_report_exported extends \core\event\base {
    /**
     * Fixed data of the event.
     */
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_guide_report_exported', 'local_alertatemprana');
    }

    /**
     * Description (in English, like Moodle's).
     *
     * @return string
     */
    public function get_description() {
        $what = $this->other['role'] === 'coordinator' ? 'year (category)' : 'group (cohort)';
        return "The user with id '$this->userid' exported the early warning report of the $what with id "
            . "'{$this->other['targetid']}' as {$this->other['format']}.";
    }

    /**
     * Checks when the event is created.
     */
    protected function validate_data() {
        parent::validate_data();
        foreach (['format', 'role', 'targetid'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("other['$key'] must be set.");
            }
        }
    }
}
