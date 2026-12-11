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
 * Una medida del plan del expediente de riesgo (consulta docente, encuentro comprobatorio, evaluación extra, otra).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class measure_form extends \moodleform {
    /**
     * Definición del formulario.
     */
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id', $this->_customdata['courseid']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'userid', $this->_customdata['userid']);
        $mform->setType('userid', PARAM_INT);
        $mform->addElement('hidden', 'action', 'measure');
        $mform->setType('action', PARAM_ALPHA);
        $mform->addElement('hidden', 'mid', $this->_customdata['mid']);
        $mform->setType('mid', PARAM_INT);

        $types = [];
        foreach (expedientes::TYPES as $type) {
            $types[$type] = get_string('mtype_' . $type, 'local_alertatemprana');
        }
        $mform->addElement('select', 'mtype', get_string('exp_m_type', 'local_alertatemprana'), $types);
        $mform->addElement('textarea', 'measure', get_string('exp_m_measure', 'local_alertatemprana'), ['rows' => 3, 'cols' => 60]);
        $mform->setType('measure', PARAM_TEXT);
        $mform->addRule('measure', get_string('required'), 'required', null, 'client');
        $mform->addElement('date_selector', 'duedate', get_string('exp_m_duedate', 'local_alertatemprana'), ['optional' => true]);

        $outcomes = [];
        foreach (expedientes::OUTCOMES as $o) {
            $outcomes[$o] = get_string('moutcome_' . $o, 'local_alertatemprana');
        }
        $mform->addElement('select', 'outcome', get_string('exp_m_outcome', 'local_alertatemprana'), $outcomes);
        $mform->addElement('text', 'result', get_string('exp_m_result', 'local_alertatemprana'), ['size' => 20, 'maxlength' =>
            100]);
        $mform->setType('result', PARAM_TEXT);
        $mform->addElement('static', 'result_desc', '', \html_writer::div(
            get_string('exp_m_result_desc', 'local_alertatemprana'),
            'form-text text-muted'
        ));

        $progress = [];
        foreach (expedientes::PROGRESS as $p) {
            $progress[$p] = $p === '' ? get_string('mprogress_none', 'local_alertatemprana') : get_string(
                'mprogress_' . $p,
                'local_alertatemprana'
            );
        }
        $mform->addElement('select', 'progress', get_string('exp_m_progress', 'local_alertatemprana'), $progress);
        $mform->addElement('textarea', 'assessment', get_string('exp_m_assessment', 'local_alertatemprana'), ['rows' => 4,
            'cols' => 60]);
        $mform->setType('assessment', PARAM_TEXT);

        $this->add_action_buttons(true, get_string('exp_m_save', 'local_alertatemprana'));
    }
}
