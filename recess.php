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
 * Early warning: the administration suspends and resumes the classes (recesses).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_alertatemprana\form\recess_form;
use local_alertatemprana\local\helper;
use local_alertatemprana\local\recess;

$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('r', 0, PARAM_INT);

admin_externalpage_setup('local_alertatemprana_recess');
$PAGE->add_body_class('lat-page');
$url = new moodle_url('/local/alertatemprana/recess.php');
$s = fn(string $key, $a = null): string => get_string($key, 'local_alertatemprana', $a);
$all = recess::all();
$current = $all[$id] ?? null;
if ($id && !$current) {
    throw new moodle_exception('invalidrecord', 'error');
}
$done = fn(string $key) => redirect($url, $s($key), null, \core\output\notification::NOTIFY_SUCCESS);

if ($action === 'delete' && $current) {
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        recess::delete($id);
        $done('recess_deleted');
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        $s('recess_delete_confirm'),
        new moodle_url($url, ['action' => 'delete', 'r' => $id, 'confirm' => 1, 'sesskey' => sesskey()]),
        $url
    );
    echo $OUTPUT->footer();
    exit;
}

if ($action === 'edit') {
    // Resuming is setting the day the classes resume: the form opens with today's date.
    $resume = $current && optional_param('resume', 0, PARAM_BOOL);
    $title = $s($resume ? 'recess_resume' : ($current ? 'recess_edit' : 'recess_suspend'));
    $form = new recess_form($url, ['submit' => $current && !$resume ? get_string('savechanges') : $title]);
    $today = usergetmidnight(time());
    $form->set_data([
        'r' => $id,
        'start' => $current['start'] ?? $today,
        'end' => $resume ? max($today, $current['start'] + DAYSECS) : ($current['end'] ?? 0),
        'categories' => $current['categories'] ?? [],
    ]);
    if ($form->is_cancelled()) {
        redirect($url);
    }
    if ($data = $form->get_data()) {
        recess::save((int) $data->r, (int) $data->start, (int) ($data->end ?? 0), $data->categories ?? []);
        $done('recess_saved');
    }
    $PAGE->navbar->add($title);
    echo $OUTPUT->header();
    echo $OUTPUT->heading($title, 3);
    $form->display();
    echo helper::footer();
    echo $OUTPUT->footer();
    exit;
}

$rows = [];
$date = fn(int $time): string => userdate($time, get_string('strftimedaydate', 'langconfig'));
foreach ($all as $r) {
    $link = fn(array $params): string => (new moodle_url($url, ['r' => $r['id']] + $params))->out(false);
    $open = $r['start'] <= time() && (!$r['end'] || $r['end'] > time());
    $rows[] = [
        'scope' => $r['categories'] ? recess::scope($r) : $s('recess_site'),
        'start' => $date($r['start']),
        'end' => $r['end'] ? $date($r['end']) : $s('recess_noend'),
        'open' => $open,
        'state' => $s($open ? 'recess_state_open' : ($r['start'] > time() ? 'recess_state_future' : 'recess_state_past')),
        'resumeurl' => $open ? $link(['action' => 'edit', 'resume' => 1]) : '',
        'editurl' => $link(['action' => 'edit']),
        'deleteurl' => $link(['action' => 'delete']),
    ];
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_alertatemprana/recess', [
    'notices' => recess::notices(),
    'rows' => $rows,
    'hasrows' => (bool) $rows,
    'suspendurl' => (new moodle_url($url, ['action' => 'edit']))->out(false),
]);
echo helper::footer();
echo $OUTPUT->footer();
