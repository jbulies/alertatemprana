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
 * Nombrar un profesor guía (de una cohorte) o un jefe de año (de una categoría).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guide_form extends \moodleform {
    /**
     * Definición del formulario.
     */
    protected function definition() {
        $mform = $this->_form;
        $role = $this->_customdata['role'];
        $mform->addElement('static', 'target', get_string('guide_' . $role . '_target', 'local_alertatemprana'), s(
            $this->_customdata['targetname']
        ));
        $mform->addElement(
            'autocomplete',
            'userid',
            get_string('guide_f_user', 'local_alertatemprana'),
            [],
            [
                // Busca entre todos los usuarios activos del sitio mientras se escribe (como los selectores de Moodle).
                'ajax' => 'local_alertatemprana/user_selector',
                'noselectionstring' => get_string('guide_f_user_choose', 'local_alertatemprana'),
                'valuehtmlcallback' => function ($value) {
                    $user = \core_user::get_user((int) $value);
                    return $user && !$user->deleted ? s(fullname($user)) : false;
                },
            ]
        );
        $mform->setType('userid', PARAM_INT);
        $mform->addRule('userid', null, 'required', null, 'client');
        $mform->addHelpButton('userid', 'guide_f_user', 'local_alertatemprana');
        $mform->addElement('date_selector', 'timestart', get_string('guide_f_from', 'local_alertatemprana'));
        $mform->setDefault('timestart', usergetmidnight(time()));
        $mform->addElement('date_selector', 'timeend', get_string('guide_f_to', 'local_alertatemprana'), ['optional' => true]);
        $mform->addHelpButton('timeend', 'guide_f_to', 'local_alertatemprana');
        if (!empty($this->_customdata['hascurrent'])) {
            $mform->addElement('advcheckbox', 'replace', get_string('guide_f_replace', 'local_alertatemprana'), get_string(
                'guide_f_replace_desc',
                'local_alertatemprana',
                s($this->_customdata['current'])
            ));
            $mform->setDefault('replace', 1);
        } else {
            $mform->addElement('hidden', 'replace', 0);
            $mform->setType('replace', PARAM_INT);
        }
        foreach (['categoryid', 'cohortid'] as $field) {
            $mform->addElement('hidden', $field, (int) ($this->_customdata[$field] ?? 0));
            $mform->setType($field, PARAM_INT);
        }
        foreach (['action' => 'assign', 'role' => $role] as $field => $value) {
            $mform->addElement('hidden', $field, $value);
            $mform->setType($field, PARAM_ALPHA);
        }
        $this->add_action_buttons(true, get_string('guide_f_save', 'local_alertatemprana'));
    }

    /**
     * Validación: un profesor elegido y un fin posterior al inicio.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (empty($data['userid'])) {
            $errors['userid'] = get_string('required');
        }
        if (!empty($data['timeend']) && (int) $data['timeend'] < (int) $data['timestart']) {
            $errors['timeend'] = get_string('guide_f_to_error', 'local_alertatemprana');
        }
        return $errors;
    }
}
