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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form to suspend the classes, resume them or correct the dates of a recess.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recess_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $s = fn(string $id): string => get_string($id, 'local_alertatemprana');
        $mform->addElement('hidden', 'action', 'edit');
        $mform->setType('action', PARAM_ALPHA);
        $mform->addElement('hidden', 'r', 0);
        $mform->setType('r', PARAM_INT);
        $mform->addElement('date_selector', 'start', $s('recess_start'));
        $mform->addElement('date_selector', 'end', $s('recess_end'), ['optional' => true]);
        $mform->addHelpButton('end', 'recess_end', 'local_alertatemprana');
        $mform->addElement(
            'autocomplete',
            'categories',
            $s('recess_categories'),
            \core_course_category::make_categories_list('', 0, ' / '),
            ['multiple' => true, 'noselectionstring' => $s('recess_site')]
        );
        $mform->addHelpButton('categories', 'recess_categories', 'local_alertatemprana');
        $this->add_action_buttons(true, $this->_customdata['submit']);
    }

    /**
     * Server-side validation: the classes resume after the recess starts.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!empty($data['end']) && (int) $data['end'] <= (int) $data['start']) {
            $errors['end'] = get_string('err_recessend', 'local_alertatemprana');
        }
        return $errors;
    }
}
