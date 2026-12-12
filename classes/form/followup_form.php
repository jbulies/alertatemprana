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

use local_alertatemprana\local\followups;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form to record a follow-up of a student.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class followup_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id', $this->_customdata['courseid']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'userid', $this->_customdata['userid']);
        $mform->setType('userid', PARAM_INT);

        $statuses = [];
        foreach (followups::STATUSES as $status) {
            $statuses[$status] = get_string('status_' . $status, 'local_alertatemprana');
        }
        $mform->addElement('select', 'status', get_string('fup_status', 'local_alertatemprana'), $statuses);
        // Closing the case with risk file measures pending is allowed, but they should be reviewed first.
        $pending = (int) ($this->_customdata['pendingmeasures'] ?? 0);
        if ($pending > 0) {
            $mform->addElement('static', 'resolvedwarn', '', \html_writer::div(
                get_string($pending === 1 ? 'case_resolve_pending_one' : 'case_resolve_pending', 'local_alertatemprana', $pending),
                'alert alert-warning mb-0'
            ));
            $mform->hideIf('resolvedwarn', 'status', 'neq', 'resolved');
        }
        $mform->addElement('textarea', 'note', get_string('fup_note', 'local_alertatemprana'), ['rows' => 5, 'cols' => 60]);
        $mform->setType('note', PARAM_TEXT);
        $mform->addElement('static', 'note_desc', '', \html_writer::div(
            get_string('fup_note_desc', 'local_alertatemprana'),
            'form-text text-muted'
        ));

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
        $mform->addElement('textarea', 'message', get_string('fup_message', 'local_alertatemprana'), ['rows' => 6, 'cols' => 60]);
        $mform->setType('message', PARAM_TEXT);
        $mform->hideIf('message', 'sendmessage', 'notchecked');

        $this->add_action_buttons(true, get_string('fup_save', 'local_alertatemprana'));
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
        if (!empty($data['sendmessage']) && trim($data['message']) === '') {
            $errors['message'] = get_string('err_messagerequired', 'local_alertatemprana');
        }
        if (empty($data['sendmessage']) && trim($data['note']) === '' && $data['status'] === 'pending') {
            $errors['note'] = get_string('err_noteorstatus', 'local_alertatemprana');
        }
        return $errors;
    }
}
