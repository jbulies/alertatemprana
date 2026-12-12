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

namespace local_alertatemprana\form;

use local_alertatemprana\local\dismissals;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form to dismiss a student's alert (false alarm or justified risk).
 *
 * Also used in bulk actions, with the list of students in a hidden field.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dismiss_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        foreach ($this->_customdata['hidden'] ?? [] as $name => $value) {
            $mform->addElement('hidden', $name, $value);
            $mform->setType($name, is_int($value) ? PARAM_INT : PARAM_RAW_TRIMMED);
        }
        $mform->addElement('select', 'reason', get_string('dis_reason', 'local_alertatemprana'), dismissals::reason_options());
        $mform->addHelpButton('reason', 'dis_reason', 'local_alertatemprana');
        $mform->addElement('textarea', 'note', get_string('dis_note', 'local_alertatemprana'), ['rows' => 4, 'cols' => 60]);
        $mform->setType('note', PARAM_TEXT);
        $mform->addElement('date_selector', 'timeuntil', get_string('dis_timeuntil', 'local_alertatemprana'), ['optional' => true]);
        $mform->addHelpButton('timeuntil', 'dis_timeuntil', 'local_alertatemprana');
        $this->add_action_buttons(true, get_string($this->_customdata['submit'] ?? 'dis_save', 'local_alertatemprana'));
    }

    /**
     * Server-side validation: the reason "other" needs an explanation.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if ($data['reason'] === 'other' && trim((string) $data['note']) === '') {
            $errors['note'] = get_string('err_disnote', 'local_alertatemprana');
        }
        if (!empty($data['timeuntil']) && (int) $data['timeuntil'] < usergetmidnight(time())) {
            $errors['timeuntil'] = get_string('err_dispast', 'local_alertatemprana');
        }
        return $errors;
    }
}
