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
 * Alerta temprana: descartar (o reactivar) la alerta de un estudiante.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use core\output\notification;
use local_alertatemprana\form\dismiss_form;
use local_alertatemprana\local\calculator;
use local_alertatemprana\local\config;
use local_alertatemprana\local\dismissals;
use local_alertatemprana\local\helper;
use local_alertatemprana\local\views;

$id = required_param('id', PARAM_INT);
$userid = required_param('userid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/alertatemprana:view', $context);
require_capability('local/alertatemprana:followup', $context);

$cfg = config::get($id);
if (!$cfg['enabled']) {
    redirect(helper::url($id, 'overview'));
}
$data = calculator::get_course_result($course);
$users = views::scope($course, $context, $data, 0);
if (!isset($users[$userid])) {
    throw new moodle_exception('nostudent', 'local_alertatemprana');
}
$student = $data['students'][$userid];
$result = $users[$userid];
$back = helper::url($id, 'student', ['userid' => $userid]);

if ($action === 'revoke') {
    require_sesskey();
    dismissals::revoke_all($id, $userid);
    redirect($back, get_string('dis_revoked', 'local_alertatemprana'), null, notification::NOTIFY_SUCCESS);
}

$url = new moodle_url('/local/alertatemprana/dismiss.php', ['id' => $id, 'userid' => $userid]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_course($course);
$PAGE->set_pagelayout('incourse');
$PAGE->set_secondary_active_tab('alertatemprana');
$PAGE->set_title(get_string('dis_title', 'local_alertatemprana'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->add_body_class('lat-page');

$form = new dismiss_form($url, ['hidden' => ['id' => $id, 'userid' => $userid]]);
$form->set_data(['reason' => 'falsealarm', 'timeuntil' => 0]);
if ($form->is_cancelled()) {
    redirect($back);
} else if ($fd = $form->get_data()) {
    dismissals::add($id, $userid, $fd->reason, (string) $fd->note, (int) ($fd->timeuntil ?? 0), $result['score'], $result['level']);
    redirect($back, get_string('dis_saved', 'local_alertatemprana'), null, notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo helper::tertiary_navigation($id, 'students', $context);
echo html_writer::start_div('lat-wrap');
echo $OUTPUT->heading(get_string('dis_title', 'local_alertatemprana'), 3, 'lat-title');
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
echo html_writer::div(get_string('dis_intro', 'local_alertatemprana'), 'lat-lead mb-3');
$form->display();
echo html_writer::end_div();
echo helper::footer();
echo $OUTPUT->footer();
