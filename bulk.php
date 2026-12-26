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
 * Early warning: bulk actions (follow-up, message, risk files or dismissing the alert of several students).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use core\output\notification;
use local_alertatemprana\form\bulk_form;
use local_alertatemprana\local\calculator;
use local_alertatemprana\local\casehistory;
use local_alertatemprana\local\config;
use local_alertatemprana\local\dismissals;
use local_alertatemprana\local\expedientes;
use local_alertatemprana\local\followups;
use local_alertatemprana\local\helper;
use local_alertatemprana\local\views;

$id = required_param('id', PARAM_INT);
$action = required_param('bulkaction', PARAM_ALPHA);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/alertatemprana:view', $context);
require_capability('local/alertatemprana:followup', $context);

// The list from which the action was started: same filters, order and page.
$filters = [
    'group' => optional_param('group', 0, PARAM_INT),
    'level' => optional_param('level', -1, PARAM_INT),
    'q' => optional_param('q', '', PARAM_TEXT),
    'dis' => optional_param('dis', 0, PARAM_INT),
    'sort' => optional_param('sort', 'score', PARAM_ALPHA),
    'dir' => optional_param('dir', 'desc', PARAM_ALPHA),
    'page' => optional_param('page', 0, PARAM_INT),
];
$back = helper::url($id, 'students', $filters);
if (!in_array($action, ['followup', 'message', 'expediente', 'dismiss'], true)) {
    throw new moodle_exception('invalidparameter');
}
$cfg = config::get($id);
if (!$cfg['enabled']) {
    redirect(helper::url($id, 'overview'));
}

// First step: the boxes ticked in the list arrive. Next steps: the list travels in a hidden field.
$selected = optional_param_array('userids', [], PARAM_INT);
if ($selected) {
    require_sesskey();
    $ids = $selected;
} else {
    $ids = explode(',', optional_param('userlist', '', PARAM_SEQUENCE));
}
$data = calculator::get_course_result($course);
$users = views::scope($course, $context, $data, 0);
$ids = array_values(array_unique(array_intersect(array_map('intval', $ids), array_keys($users))));
if (!$ids) {
    redirect($back, get_string('bulk_none', 'local_alertatemprana'), null, notification::NOTIFY_WARNING);
}

$url = new moodle_url('/local/alertatemprana/bulk.php', ['id' => $id, 'bulkaction' => $action] + $filters);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_course($course);
$PAGE->set_pagelayout('incourse');
$PAGE->set_secondary_active_tab('alertatemprana');
$PAGE->set_title(get_string('bulk_' . $action, 'local_alertatemprana'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->add_body_class('lat-page');

$form = new bulk_form($url, ['courseid' => $id, 'action' => $action, 'userlist' => implode(',', $ids), 'n' => count($ids)]);
$form->set_data(['status' => 'contacted', 'nextreview' => followups::proposed_review('contacted'), 'timeuntil' => 0,
    'reason' => 'medical', 'usedefault' => 1]);

if ($form->is_cancelled()) {
    redirect($back);
} else if ($fd = $form->get_data()) {
    $done = 0;
    $skipped = 0;
    $sentcount = 0;
    $withpending = 0;
    $coursename = format_string($course->fullname, true, ['context' => $context]);
    foreach ($ids as $uid) {
        $student = $data['students'][$uid];
        $r = $users[$uid];
        switch ($action) {
            case 'followup':
            case 'message':
                $sent = false;
                if (!empty($fd->sendmessage)) {
                    $text = !empty($fd->usedefault)
                        ? followups::message_text($course, $student, $cfg)
                        : strtr((string) $fd->message, ['{name}' => $student->firstname, '{course}' => $coursename]);
                    $sent = followups::send_student_message($course, $student, $USER, $text);
                    $sentcount += $sent ? 1 : 0;
                }
                if ($action === 'followup') {
                    if ($fd->status === 'resolved' && casehistory::pending_measures($id, $uid) > 0) {
                        $withpending++;
                    }
                    followups::add(
                        $id,
                        $uid,
                        $fd->status,
                        (string) $fd->note,
                        $r['score'],
                        $r['level'],
                        $sent,
                        (int) ($fd->nextreview ?? 0)
                    );
                }
                $done++;
                break;
            case 'expediente':
                if (expedientes::get($id, $uid)) {
                    $skipped++;
                    break;
                }
                expedientes::save($id, $uid, ['datemade' => time(), 'number' => ''] + expedientes::suggest($course, $cfg, $uid));
                $done++;
                break;
            case 'dismiss':
                dismissals::add($id, $uid, $fd->reason, (string) $fd->note, (int) ($fd->timeuntil ?? 0), $r['score'], $r['level']);
                $done++;
                break;
        }
    }
    $message = get_string('bulk_done_' . $action, 'local_alertatemprana', (object) ['n' => $done, 'skipped' => $skipped, 'sent' =>
        $sentcount]);
    if ($withpending > 0) {
        // Cases closed with risk file measures still pending: a warning is shown (it is not prevented).
        $message .= ' ' . get_string(
            $withpending === 1 ? 'case_resolve_pending_bulk_one' : 'case_resolve_pending_bulk',
            'local_alertatemprana',
            $withpending
        );
        redirect($back, $message, null, notification::NOTIFY_WARNING);
    }
    redirect($back, $message, null, notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo helper::tertiary_navigation($id, 'students', $context);
echo html_writer::start_div('lat-wrap');
echo $OUTPUT->heading(get_string('bulk_' . $action, 'local_alertatemprana'), 3, 'lat-title');
echo html_writer::div(get_string('bulk_intro', 'local_alertatemprana', count($ids)), 'lat-lead');
$pills = '';
foreach ($ids as $uid) {
    $r = $users[$uid];
    $pills .= html_writer::span(
        fullname($data['students'][$uid]) . ' · ' . ($r['score'] !== null ? round($r['score']) : '-'),
        'lat-pill ' . helper::level_class($r['level'])
    ) . ' ';
}
echo html_writer::div($pills, 'lat-bulklist');
$form->display();
echo html_writer::end_div();
echo helper::footer();
echo $OUTPUT->footer();
