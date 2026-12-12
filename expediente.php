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
 * Early warning: risk file of a student (view, edit data, measures plan).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use core\output\notification;
use local_alertatemprana\form\expediente_form;
use local_alertatemprana\form\measure_form;
use local_alertatemprana\local\calculator;
use local_alertatemprana\local\config;
use local_alertatemprana\local\expedientes;
use local_alertatemprana\local\helper;
use local_alertatemprana\local\views;

$id = required_param('id', PARAM_INT);
$userid = required_param('userid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$mid = optional_param('mid', 0, PARAM_INT);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/alertatemprana:view', $context);
$canedit = has_capability('local/alertatemprana:followup', $context);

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

$url = new moodle_url('/local/alertatemprana/expediente.php', ['id' => $id, 'userid' => $userid]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_course($course);
$PAGE->set_pagelayout('incourse');
$PAGE->set_secondary_active_tab('alertatemprana');
$PAGE->set_title(get_string('exp_title', 'local_alertatemprana') . ': ' . fullname($student));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->add_body_class('lat-page');

$self = $url;
$form = null;
$mode = '';

if ($canedit && $action === 'edit') {
    $mode = 'edit';
    $suggest = expedientes::suggest($course, $cfg, $userid);
    $hours = (float) $cfg['exp_hours'];
    $suggestionkey = \local_alertatemprana\local\profile::is_cuba() ? 'exp_suggestion' : 'exp_suggestion_general';
    $form = new expediente_form(new moodle_url($url, ['action' => 'edit']), [
        'courseid' => $id,
        'userid' => $userid,
        'hoursinfo' => $hours > 0
            ? get_string('exp_hoursinfo', 'local_alertatemprana', (object) ['total' => format_float($hours, 1, true, true),
                'pct20' => format_float($hours * 0.2, 1, true, true)])
            : get_string('exp_hoursinfo_none', 'local_alertatemprana'),
        'suggestion' => get_string($suggestionkey, 'local_alertatemprana', (object) [
            'total' => $suggest['eval_total'], 'fail' => $suggest['eval_fail'],
            'ft' => $suggest['freq_total'], 'ff' => $suggest['freq_fail'], 'pt' => $suggest['part_total'], 'pf' =>
                $suggest['part_fail'],
        ]),
    ]);
    $exp = expedientes::get($id, $userid);
    if ($exp) {
        $set = (array) $exp;
        foreach (array_merge(expedientes::HOURS, expedientes::COUNTS) as $field) {
            $set[$field] = $exp->$field === null ? '' : rtrim(rtrim(number_format((float) $exp->$field, 1, '.', ''), '0'), '.');
        }
    } else {
        $set = ['datemade' => time(), 'number' => ''] + array_map('strval', $suggest);
    }
    $form->set_data($set);
    if ($form->is_cancelled()) {
        redirect($self);
    } else if ($fd = $form->get_data()) {
        $values = (array) $fd;
        if (!empty($fd->syncevals)) {
            $values = array_merge($values, $suggest);
        }
        // Without the Cuban profile, its fields are not in the form: the stored ones are kept.
        if (!\local_alertatemprana\local\profile::is_cuba()) {
            foreach (expedientes::CUBAN_FIELDS as $field) {
                $values[$field] = $exp ? $exp->$field : null;
            }
        }
        expedientes::save($id, $userid, $values);
        redirect($self, get_string('exp_saved', 'local_alertatemprana'), null, notification::NOTIFY_SUCCESS);
    }
} else if ($canedit && $action === 'measure') {
    $mode = 'measure';
    $existing = $mid ? expedientes::measure($mid, $id, $userid) : null;
    $form = new measure_form(new moodle_url($url, ['action' => 'measure', 'mid' => $mid]), ['courseid' => $id, 'userid' => $userid,
        'mid' => $mid]);
    if ($existing) {
        $form->set_data((array) $existing);
    } else {
        $form->set_data(['mtype' => 'consult', 'duedate' => time()]);
    }
    if ($form->is_cancelled()) {
        redirect($self);
    } else if ($fd = $form->get_data()) {
        expedientes::save_measure($id, $userid, (array) $fd, $mid);
        redirect($self, get_string('exp_m_saved', 'local_alertatemprana'), null, notification::NOTIFY_SUCCESS);
    }
} else if ($canedit && $action === 'delmeasure' && $mid) {
    if (optional_param('confirm', 0, PARAM_BOOL)) {
        require_sesskey();
        expedientes::delete_measure($mid, $id, $userid);
        redirect($self, get_string('exp_m_deleted', 'local_alertatemprana'), null, notification::NOTIFY_SUCCESS);
    }
    $mode = 'delete';
}

\local_alertatemprana\local\usage::record('expediente', $id);
echo $OUTPUT->header();
echo helper::tertiary_navigation($id, 'expedientes', $context);

if ($mode === 'delete') {
    echo $OUTPUT->confirm(
        get_string('exp_m_confirmdelete', 'local_alertatemprana'),
        new single_button(
            new moodle_url($url, ['action' => 'delmeasure', 'mid' => $mid, 'confirm' => 1]),
            get_string('delete'),
            'post'
        ),
        $self
    );
} else if ($form) {
    echo html_writer::start_div('lat-wrap');
    echo $OUTPUT->heading(get_string($mode === 'edit' ? 'exp_edit' : ($mid ? 'exp_m_edit' : 'exp_m_add'), 'local_alertatemprana') .
        ': ' . fullname($student), 3, 'lat-title');
    $form->display();
    echo html_writer::end_div();
} else {
    $doc = expedientes::document($course, $student, $cfg);
    $ctx = views::expediente($course, $context, $cfg, $student, $result, $doc, $canedit);
    echo $OUTPUT->render_from_template('local_alertatemprana/expediente', $ctx);
    // Who viewed the risk file is recorded in the Moodle log.
    \local_alertatemprana\event\expediente_viewed::create(['context' => $context, 'relateduserid' => $userid])->trigger();
}
echo helper::footer();
echo $OUTPUT->footer();
