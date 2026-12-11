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
 * Avisar al profesor guía (o al jefe de año) sobre un estudiante desde un curso.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notice_form extends \moodleform {
    /**
     * Definición del formulario.
     */
    protected function definition() {
        $mform = $this->_form;
        $student = s($this->_customdata['student']);
        $mform->addElement('static', 'student', get_string('col_student', 'local_alertatemprana'), $student);
        $mform->addElement('static', 'to', get_string('notice_to', 'local_alertatemprana'), s($this->_customdata['to']));
        $mform->addElement('textarea', 'message', get_string('notice_message', 'local_alertatemprana'), ['rows' => 6,
            'cols' => 60, 'maxlength' => \local_alertatemprana\local\guidenotes::MAXLENGTH]);
        $mform->setType('message', PARAM_TEXT);
        $mform->addRule('message', null, 'required', null, 'client');
        $mform->addHelpButton('message', 'notice_message', 'local_alertatemprana');
        $this->add_action_buttons(true, get_string('notice_send', 'local_alertatemprana'));
    }

    /**
     * El aviso no puede estar vacío.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (trim((string) ($data['message'] ?? '')) === '') {
            $errors['message'] = get_string('required');
        }
        return $errors;
    }
}
