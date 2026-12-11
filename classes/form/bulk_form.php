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
use local_alertatemprana\local\followups;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Formulario de las acciones en bloque sobre varios estudiantes.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bulk_form extends \moodleform {
    /**
     * Definición del formulario (los campos dependen de la acción).
     */
    protected function definition() {
        $mform = $this->_form;
        $action = $this->_customdata['action'];
        $mform->addElement('hidden', 'id', $this->_customdata['courseid']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'bulkaction', $action);
        $mform->setType('bulkaction', PARAM_ALPHA);
        $mform->addElement('hidden', 'userlist', $this->_customdata['userlist']);
        $mform->setType('userlist', PARAM_SEQUENCE);

        if ($action === 'followup') {
            $statuses = [];
            foreach (followups::STATUSES as $status) {
                $statuses[$status] = get_string('status_' . $status, 'local_alertatemprana');
            }
            $mform->addElement('select', 'status', get_string('fup_status', 'local_alertatemprana'), $statuses);
            $mform->addElement('textarea', 'note', get_string('fup_note', 'local_alertatemprana'), ['rows' => 4, 'cols' => 60]);
            $mform->setType('note', PARAM_TEXT);
            $mform->addElement('date_selector', 'nextreview', get_string('fup_nextreview', 'local_alertatemprana'), ['optional' =>
                true]);
            $mform->addHelpButton('nextreview', 'fup_nextreview', 'local_alertatemprana');
            $mform->hideIf('nextreview', 'status', 'eq', 'resolved');
            $mform->addElement(
                'advcheckbox',
                'sendmessage',
                get_string('fup_sendmessage', 'local_alertatemprana'),
                get_string('fup_sendmessage_desc', 'local_alertatemprana')
            );
            $this->message_fields('sendmessage');
        } else if ($action === 'message') {
            $mform->addElement('hidden', 'sendmessage', 1);
            $mform->setType('sendmessage', PARAM_INT);
            $this->message_fields('');
        } else if ($action === 'dismiss') {
            $mform->addElement('select', 'reason', get_string('dis_reason', 'local_alertatemprana'), dismissals::reason_options());
            $mform->addHelpButton('reason', 'dis_reason', 'local_alertatemprana');
            $mform->addElement('textarea', 'note', get_string('dis_note', 'local_alertatemprana'), ['rows' => 4, 'cols' => 60]);
            $mform->setType('note', PARAM_TEXT);
            $mform->addElement('date_selector', 'timeuntil', get_string('dis_timeuntil', 'local_alertatemprana'), ['optional' =>
                true]);
            $mform->addHelpButton('timeuntil', 'dis_timeuntil', 'local_alertatemprana');
        } else {
            $mform->addElement('static', 'expinfo', '', \html_writer::div(get_string(
                'bulk_expediente_desc',
                'local_alertatemprana'
            ), 'lat-lead'));
        }
        $this->add_action_buttons(true, get_string('bulk_apply', 'local_alertatemprana', $this->_customdata['n']));
    }

    /**
     * Campos del mensaje al estudiante: plantilla predeterminada (en el idioma de cada uno) o un texto propio.
     *
     * @param string $toggle Casilla que muestra los campos ('' = siempre visibles).
     */
    private function message_fields(string $toggle): void {
        $mform = $this->_form;
        $mform->addElement(
            'advcheckbox',
            'usedefault',
            get_string('bulk_usedefault', 'local_alertatemprana'),
            get_string('bulk_usedefault_desc', 'local_alertatemprana')
        );
        $mform->setDefault('usedefault', 1);
        $mform->addElement('textarea', 'message', get_string('fup_message', 'local_alertatemprana'), ['rows' => 6, 'cols' => 60]);
        $mform->setType('message', PARAM_TEXT);
        $mform->addElement('static', 'message_desc', '', \html_writer::div(
            get_string('bulk_message_desc', 'local_alertatemprana'),
            'form-text text-muted'
        ));
        $mform->hideIf('message', 'usedefault', 'checked');
        $mform->hideIf('message_desc', 'usedefault', 'checked');
        if ($toggle !== '') {
            $mform->hideIf('usedefault', $toggle, 'notchecked');
            $mform->hideIf('message', $toggle, 'notchecked');
            $mform->hideIf('message_desc', $toggle, 'notchecked');
        }
    }

    /**
     * Validación del servidor.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!empty($data['sendmessage']) && empty($data['usedefault']) && trim((string) ($data['message'] ?? '')) === '') {
            $errors['message'] = get_string('err_messagerequired', 'local_alertatemprana');
        }
        if (
            ($data['bulkaction'] ?? '') === 'dismiss' && ($data['reason'] ?? '') === 'other' && trim((string) ($data['note'] ??
            '')) === ''
        ) {
            $errors['note'] = get_string('err_disnote', 'local_alertatemprana');
        }
        return $errors;
    }
}
