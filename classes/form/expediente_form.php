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

use local_alertatemprana\local\expedientes;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * General data of a student's risk file.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class expediente_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id', $this->_customdata['courseid']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'userid', $this->_customdata['userid']);
        $mform->setType('userid', PARAM_INT);

        $text = function (string $name, string $size = '8') use ($mform) {
            $mform->addElement('text', $name, get_string('exp_f_' . $name, 'local_alertatemprana'), ['size' => $size,
                'inputmode' => 'decimal']);
            $mform->setType($name, PARAM_RAW_TRIMMED);
        };

        // The fields of the official Cuban template (number in the list, absences per type of class, frequent and
        // partial assessments) only with the Cuban profile.
        $cuba = \local_alertatemprana\local\profile::is_cuba();
        $mform->addElement('header', 'generalhdr', get_string('exp_general', 'local_alertatemprana'));
        if ($cuba) {
            $mform->addElement('text', 'number', get_string('exp_f_number', 'local_alertatemprana'), ['size' => 8,
                'maxlength' => 20]);
            $mform->setType('number', PARAM_TEXT);
            $mform->addElement('static', 'number_desc', '', \html_writer::div(
                get_string('exp_f_number_desc', 'local_alertatemprana'),
                'form-text text-muted'
            ));
        }
        $mform->addElement('date_selector', 'datemade', get_string('exp_f_datemade', 'local_alertatemprana'));

        $mform->addElement('header', 'absencehdr', get_string('exp_attendance', 'local_alertatemprana'));
        if (!empty($this->_customdata['hoursinfo'])) {
            $mform->addElement('static', 'hoursinfo', '', $this->_customdata['hoursinfo']);
        }
        $text('abs_total');
        $text('abs_unjust');
        if ($cuba) {
            $mform->addElement('static', 'fodhdr', '', \html_writer::tag('strong', get_string('exp_fod', 'local_alertatemprana')));
            foreach (['abs_conf', 'abs_taller', 'abs_practice', 'abs_seminar', 'abs_et'] as $field) {
                $text($field);
            }
        }

        $mform->addElement('header', 'evalhdr', get_string('exp_evaluation', 'local_alertatemprana'));
        if (!empty($this->_customdata['suggestion'])) {
            $mform->addElement('static', 'suggestion', '', $this->_customdata['suggestion']);
        }
        $fields = $cuba ? ['eval_total', 'eval_fail', 'freq_total', 'freq_fail', 'part_total', 'part_fail']
            : ['eval_total', 'eval_fail'];
        foreach ($fields as $field) {
            $text($field, '5');
        }
        $mform->addElement(
            'advcheckbox',
            'syncevals',
            get_string('exp_syncevals', 'local_alertatemprana'),
            get_string('exp_syncevals_desc', 'local_alertatemprana')
        );

        $mform->addElement('header', 'noteshdr', get_string('exp_f_notes', 'local_alertatemprana'));
        $mform->addElement('textarea', 'notes', get_string('exp_f_notes', 'local_alertatemprana'), ['rows' => 5, 'cols' => 60]);
        $mform->setType('notes', PARAM_TEXT);
        $mform->addElement('static', 'notes_desc', '', \html_writer::div(
            get_string('exp_f_notes_desc', 'local_alertatemprana'),
            'form-text text-muted'
        ));
        $mform->setExpanded('generalhdr', true);
        $mform->setExpanded('absencehdr', true);
        $mform->setExpanded('evalhdr', true);
        $mform->setExpanded('noteshdr', true);

        $this->add_action_buttons(true, get_string('exp_save', 'local_alertatemprana'));
    }

    /**
     * Server-side validation.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        foreach (array_merge(expedientes::HOURS, expedientes::COUNTS) as $field) {
            $value = trim((string) ($data[$field] ?? ''));
            if ($value !== '' && (!is_numeric(str_replace(',', '.', $value)) || (float) str_replace(',', '.', $value) < 0)) {
                $errors[$field] = get_string('err_exp_number', 'local_alertatemprana');
            }
        }
        $abs = str_replace(',', '.', trim((string) ($data['abs_total'] ?? '')));
        $unjust = str_replace(',', '.', trim((string) ($data['abs_unjust'] ?? '')));
        if (is_numeric($abs) && is_numeric($unjust) && (float) $unjust > (float) $abs) {
            $errors['abs_unjust'] = get_string('err_exp_unjust', 'local_alertatemprana');
        }
        foreach ([['eval_fail', 'eval_total'], ['freq_fail', 'freq_total'], ['part_fail', 'part_total']] as [$part, $whole]) {
            $a = trim((string) ($data[$part] ?? ''));
            $b = trim((string) ($data[$whole] ?? ''));
            if (is_numeric($a) && is_numeric($b) && (float) $a > (float) $b) {
                $errors[$part] = get_string('err_exp_fail', 'local_alertatemprana');
            }
        }
        return $errors;
    }
}
