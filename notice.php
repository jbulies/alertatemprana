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
 * Early warning: notify the class tutor (or, if the group has none, the year coordinator) about a student.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use core\output\notification;
use local_alertatemprana\form\notice_form;
use local_alertatemprana\local\calculator;
use local_alertatemprana\local\guidenotes;
use local_alertatemprana\local\helper;
use local_alertatemprana\local\views;

$id = required_param('id', PARAM_INT);
$userid = required_param('userid', PARAM_INT);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/alertatemprana:view', $context);
require_capability('local/alertatemprana:followup', $context);

$data = calculator::get_course_result($course);
$users = views::scope($course, $context, $data, 0);
if (!isset($users[$userid])) {
    throw new moodle_exception('nostudent', 'local_alertatemprana');
}
$student = $data['students'][$userid];

$url = new moodle_url('/local/alertatemprana/notice.php', ['id' => $id, 'userid' => $userid]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_course($course);
$PAGE->set_pagelayout('incourse');
$PAGE->set_secondary_active_tab('alertatemprana');
$PAGE->set_title(get_string('notice_title', 'local_alertatemprana'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->add_body_class('lat-page');

$back = helper::url($id, 'student', ['userid' => $userid]);
$recipients = guidenotes::recipients($userid, (int) $USER->id, $id);
if (!$recipients['users']) {
    redirect($back, get_string('notice_nobody', 'local_alertatemprana'), null, notification::NOTIFY_WARNING);
}
$form = new notice_form($url, ['student' => fullname($student), 'to' => guidenotes::recipients_text($recipients)]);

if ($form->is_cancelled()) {
    redirect($back);
} else if ($formdata = $form->get_data()) {
    $to = guidenotes::notify($course, $student, $formdata->message);
    if ($to !== '' && guidenotes::send_failed()) {
        redirect($back);
    }
    redirect(
        $back,
        get_string('notice_sent', 'local_alertatemprana', $to),
        null,
        $to !== '' ? notification::NOTIFY_SUCCESS : notification::NOTIFY_WARNING
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('notice_title', 'local_alertatemprana'));
echo html_writer::tag('p', get_string('notice_intro', 'local_alertatemprana'), ['class' => 'lat-lead']);
$form->display();
echo $OUTPUT->footer();
