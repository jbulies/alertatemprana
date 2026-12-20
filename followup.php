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

/**
 * Early warning: record a follow-up (and, if desired, send a message) to a student.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use core\output\notification;
use local_alertatemprana\form\followup_form;
use local_alertatemprana\local\calculator;
use local_alertatemprana\local\casehistory;
use local_alertatemprana\local\config;
use local_alertatemprana\local\followups;
use local_alertatemprana\local\guidenotes;
use local_alertatemprana\local\guides;
use local_alertatemprana\local\helper;
use local_alertatemprana\local\views;

$id = required_param('id', PARAM_INT);
$userid = required_param('userid', PARAM_INT);
$presetstatus = optional_param('status', 'contacted', PARAM_ALPHA);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/alertatemprana:view', $context);
require_capability('local/alertatemprana:followup', $context);

$cfg = config::get($id);
$data = calculator::get_course_result($course);
$users = views::scope($course, $context, $data, 0);
if (!isset($users[$userid])) {
    throw new moodle_exception('nostudent', 'local_alertatemprana');
}
$student = $data['students'][$userid];
$result = $users[$userid];

$url = new moodle_url('/local/alertatemprana/followup.php', ['id' => $id, 'userid' => $userid]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_course($course);
$PAGE->set_pagelayout('incourse');
$PAGE->set_secondary_active_tab('alertatemprana');
$PAGE->set_title(get_string('fup_title', 'local_alertatemprana'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->add_body_class('lat-page');

$back = helper::url($id, 'student', ['userid' => $userid]);
$pendingmeasures = casehistory::pending_measures($id, $userid);
$form = new followup_form($url, ['courseid' => $id, 'userid' => $userid, 'pendingmeasures' => $pendingmeasures]);
$presetstatus = in_array($presetstatus, followups::CHOICES, true) ? $presetstatus : 'contacted';
$form->set_data([
    'nextreview' => followups::proposed_review($presetstatus),
    'status' => $presetstatus,
    'message' => followups::message_text($course, $student, $cfg),
]);

if ($form->is_cancelled()) {
    redirect($back);
} else if ($formdata = $form->get_data()) {
    $sent = false;
    if (!empty($formdata->sendmessage)) {
        $sent = followups::send_student_message($course, $student, $USER, $formdata->message);
    }
    followups::add(
        $id,
        $userid,
        $formdata->status,
        (string) $formdata->note,
        $result['score'],
        $result['level'],
        $sent,
        (int) ($formdata->nextreview ?? 0)
    );
    $message = get_string($sent ? 'fup_saved_sent' : 'fup_saved', 'local_alertatemprana');
    if ($formdata->status === 'resolved' && $pendingmeasures > 0) {
        $message .= ' ' . get_string(
            $pendingmeasures === 1 ? 'case_resolve_pending_one' : 'case_resolve_pending',
            'local_alertatemprana',
            $pendingmeasures
        );
        redirect($back, $message, null, notification::NOTIFY_WARNING);
    }
    // Could not talk to the student: their tutor knows the group and can help to find them.
    $recipients = $formdata->status === 'noreply' ? guidenotes::recipients($userid, (int) $USER->id, $id) : null;
    if ($recipients && $recipients['users']) {
        $message .= ' ' . get_string('fup_noreply_tutor', 'local_alertatemprana') . ' ' . html_writer::link(
            new moodle_url('/local/alertatemprana/notice.php', ['id' => $id, 'userid' => $userid]),
            get_string(
                $recipients['role'] === guides::ROLE_COORDINATOR ? 'notice_button_coordinator' : 'notice_button',
                'local_alertatemprana'
            )
        );
    }
    redirect($back, $message, null, notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo helper::tertiary_navigation($id, 'students', $context);
echo html_writer::start_div('lat-wrap');
echo $OUTPUT->heading(get_string('fup_title', 'local_alertatemprana'), 3, 'lat-title');
echo html_writer::div(
    helper::picture($student, $id, 48) .
    html_writer::div(
        html_writer::tag('strong', fullname($student)) .
        html_writer::span(
            helper::level_name($result['level']) . ($result['score'] !== null ? ' · ' . round($result['score']) : ''),
            'lat-pill ' . helper::level_class($result['level'])
        ) .
        html_writer::div(implode(' · ', helper::factors($result, 3)), 'lat-muted'),
        'lat-fup-who'
    ),
    'lat-fup-card'
);
$form->display();
echo html_writer::end_div();
echo helper::footer();
echo $OUTPUT->footer();
