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
 * Early warning: a student in all their courses and global list of students at risk.
 *
 * - Without userid: global list (requires local/alertatemprana:viewglobal on the site).
 * - With userid: the student in all their courses. With viewglobal all are seen; otherwise, only the courses where
 *   the user can see Early warning (and, with separate groups, only if the student is in their groups).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->libdir . '/filelib.php');

use local_alertatemprana\local\helper;
use local_alertatemprana\local\views;

$userid = optional_param('userid', 0, PARAM_INT);
$courseid = optional_param('courseid', 0, PARAM_INT);
$q = optional_param('q', '', PARAM_TEXT);
$filter = optional_param('filter', 'risk', PARAM_ALPHANUM);
$brigade = optional_param('brigade', '', PARAM_ALPHANUM);
$page = optional_param('page', 0, PARAM_INT);

require_login();
$system = context_system::instance();
$canglobal = has_capability('local/alertatemprana:viewglobal', $system);

if (!$userid) {
    admin_externalpage_setup('local_alertatemprana_global', '', ['filter' => $filter, 'q' => $q, 'brigade' => $brigade]);
    $filter = in_array($filter, views::GLOBAL_FILTERS, true) ? $filter : 'risk';
    if (optional_param('export', '', PARAM_ALPHA) === 'pdf') {
        // Site overview for a meeting: the same figures as on the screen.
        $pdf = \local_alertatemprana\local\sitereport::pdf(
            \local_alertatemprana\local\sitestats::panorama(views::latest_snapshots())
        );
        send_file(
            $pdf,
            clean_filename('alerta_temprana_panorama_' . userdate(time(), '%Y%m%d', 99, false)) . '.pdf',
            0,
            0,
            true,
            true,
            'application/pdf'
        );
        exit;
    }
    if (optional_param('export', '', PARAM_ALPHA) === 'xlsx') {
        \core_php_time_limit::raise(120);
        raise_memory_limit(MEMORY_EXTRA);
        \local_alertatemprana\local\xlsx_exports::global_list($q, $filter, $brigade)
            ->send('alerta_temprana_global_' . userdate(time(), '%Y%m%d', 99, false));
        exit;
    }
    $PAGE->add_body_class('lat-page');
    $ctx = views::global_list($q, $filter, $page, null, $brigade);
    \local_alertatemprana\local\usage::record('global');
    echo $OUTPUT->header();
    echo $OUTPUT->render_from_template('local_alertatemprana/global_list', $ctx);
    echo helper::footer();
    echo $OUTPUT->footer();
    exit;
}

// Page of origin (the global list with its filters, My year or My group): "back" leads exactly there, also
// after saving a note.
$returnurl = optional_param('returnurl', '', PARAM_LOCALURL);
$url = new moodle_url(
    '/local/alertatemprana/global.php',
    ['userid' => $userid] + ($returnurl !== '' ? ['returnurl' => $returnurl] : [])
);
$PAGE->set_url($url);
$PAGE->set_context($system);
$PAGE->set_pagelayout('report');
$PAGE->add_body_class('lat-page');

// The course of origin (if arriving from a record) only serves to go back.
$back = null;
if (
    $courseid && ($origin = get_course($courseid)) && has_capability(
        'local/alertatemprana:view',
        context_course::instance($courseid)
    )
) {
    $back = helper::url($courseid, 'student', ['userid' => $userid]);
    $PAGE->navbar->add(format_string($origin->shortname), new moodle_url('/course/view.php', ['id' => $courseid]));
}

// The class tutor and the year coordinator see the students of their cohort or category in all their courses, with their
// assessments (according to the site setting); the rest see only the courses where they are teachers.
$asguide = !$canglobal && \local_alertatemprana\local\guides::can_view_student((int) $USER->id, $userid);
$grades = '';
if ($canglobal || $asguide) {
    $mode = \local_alertatemprana\local\guides::grades_mode_for_user();
    $grades = $mode === 'levels' ? '' : $mode;
}
$notes = \local_alertatemprana\local\guidenotes::class;
// Correct or delete an own note (only in the first 24 hours).
$notesurl = new moodle_url($url, ['courseid' => $courseid], 'lat-notes');
if (optional_param('editnote', 0, PARAM_INT) && confirm_sesskey()) {
    $notes::update_note(required_param('editnote', PARAM_INT), required_param('note', PARAM_TEXT));
    redirect($notesurl, get_string('gnote_updated', 'local_alertatemprana'), null, \core\output\notification::NOTIFY_SUCCESS);
}
if ($deleteid = optional_param('deletenote', 0, PARAM_INT)) {
    $note = $notes::editable($deleteid);
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        $notes::delete_note($deleteid);
        redirect($notesurl, get_string('gnote_deleted', 'local_alertatemprana'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $PAGE->set_title(get_string('gnote_delete', 'local_alertatemprana'));
    $PAGE->set_heading(get_string('pluginname', 'local_alertatemprana'));
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('gnote_delete_confirm', 'local_alertatemprana', s(shorten_text($note->message, 200))),
        new moodle_url($url, ['courseid' => $courseid, 'deletenote' => $deleteid, 'confirm' => 1, 'sesskey' => sesskey()]),
        $notesurl
    );
    echo $OUTPUT->footer();
    exit;
}
// History: the management, the year coordinator and the tutor; the teacher, only if the site enables it (and only of
// their students).
$teacher = !$canglobal && !$asguide;
$showhistory = !$teacher || (bool) get_config('local_alertatemprana', 'teacherhistory');
$historyresults = !($asguide && \local_alertatemprana\local\guides::grades_mode_for_user() === 'levels');
$ctx = views::global_student($userid, $canglobal || $asguide, $grades, $showhistory, $historyresults);
if ($teacher && empty($ctx['hasrows']) && empty($ctx['hasended'])) {
    // A teacher only sees the students of their courses: the history does not open others to them.
    throw new moodle_exception('global_nocourses', 'local_alertatemprana');
}
// Risk file archived in the history, again in PDF or Word.
$histexp = optional_param('histexp', 0, PARAM_INT);
if ($histexp && $showhistory) {
    $doc = \local_alertatemprana\local\history::archived_document($histexp, $userid);
    $format = optional_param('format', 'pdf', PARAM_ALPHA);
    if (!$doc || !in_array($format, ['pdf', 'docx'], true)) {
        throw new moodle_exception('invalidparameter');
    }
    $name = \local_alertatemprana\local\expediente_export::filename($doc);
    if ($format === 'docx') {
        send_file(
            \local_alertatemprana\local\expediente_export::docx($doc),
            $name . '.docx',
            0,
            0,
            true,
            true,
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        );
    } else {
        send_file(\local_alertatemprana\local\expediente_export::pdf($doc), $name . '.pdf', 0, 0, true, true, 'application/pdf');
    }
    exit;
}
// Note of the class tutor: about one of the running courses of the student or private. Nothing is chosen beforehand, so that
// nobody sends to a teacher what was private.
$notecourse = optional_param('notecourse', '', PARAM_ALPHANUM);
$notetext = '';
if (optional_param('addnote', 0, PARAM_BOOL) && confirm_sesskey()) {
    if (!$notes::can_write($userid)) {
        throw new moodle_exception('nopermissions', 'error', '', get_string('gnote_add', 'local_alertatemprana'));
    }
    $notetext = optional_param('note', '', PARAM_TEXT);
    $running = $ctx['casecourses'][(int) $notecourse] ?? null;
    $about = $notecourse !== '0' && $running && !$running['past'] ? get_course((int) $notecourse) : null;
    if (trim($notetext) !== '' && ($about || $notecourse === '0')) {
        $noteid = $notes::add_note($userid, $notetext, $about);
        if ($about && $notes::send_failed()) {
            redirect($notesurl);
        }
        $to = $about ? (string) $DB->get_field($notes::TABLE, 'recipients', ['id' => $noteid]) : '';
        $saved = $about ? ($to !== '' ? 'gnote_sent' : 'gnote_sent_nobody') : 'gnote_saved';
        redirect($notesurl, get_string($saved, 'local_alertatemprana', $to), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    \core\notification::error(get_string('gnote_incomplete', 'local_alertatemprana'));
}
$ctx['guide'] = \local_alertatemprana\local\guides::guides_of([$userid])[$userid] ?? '';
if ($notes::can_view($userid)) {
    $casefile = \local_alertatemprana\local\casefile::class;
    $ctx['shownotes'] = true;
    $ctx['canwritenote'] = $notes::can_write($userid);
    $studentpage = new moodle_url($url, ['courseid' => $courseid]);
    $ctx = $casefile::build($userid, $ctx['casecourses'], $studentpage, $ctx['canwritenote']) + $ctx;
    if ($ctx['canwritenote']) {
        $ctx['noteoptions'] = $casefile::options($userid, $ctx['casecourses'], $notecourse);
        $ctx['notetext'] = $notetext;
    }
    $ctx['noteaction'] = $studentpage->out(false);
    foreach ($ctx['privatenotes'] as &$item) {
        if ($item['canedit']) {
            $item['deleteurl'] = (new moodle_url($url, ['courseid' => $courseid, 'deletenote' => $item['id']]))->out(false);
        }
    }
    unset($item);
    $ctx['sesskey'] = sesskey();
    $ctx['notemax'] = $notes::MAXLENGTH;
    $ctx['help']['gnote'] = helper::help('gnote');
}
if ($asguide) {
    $PAGE->navbar->add(
        \local_alertatemprana\local\guides::nav_label(),
        new moodle_url('/local/alertatemprana/mybrigades.php')
    );
}
$title = get_string('global_title_student', 'local_alertatemprana', $ctx['name']);
$PAGE->set_title($title);
$PAGE->set_heading(get_string('pluginname', 'local_alertatemprana'));
$PAGE->navbar->add($title);
$ctx['backurl'] = $back ? $back->out(false) : '';
$ctx['hasback'] = (bool) $back;
if (!$back && $returnurl !== '') {
    $origin = helper::back_link();
    $ctx['backurl'] = $origin['url'];
    $ctx['backlabel'] = $origin['label'];
    $ctx['hasback'] = true;
    // The link to the global list is superfluous: "back" already leads to it or to the tab of origin.
    $ctx['fromlist'] = true;
}
if ($asguide) {
    // The tutor does not have the global list of the whole site: they go back to their group.
    $ctx['canglobal'] = false;
    if (!$back && $returnurl === '') {
        $ctx['backurl'] = (new moodle_url('/local/alertatemprana/mybrigades.php'))->out(false);
        $ctx['backlabel'] = \local_alertatemprana\local\guides::nav_label();
        $ctx['hasback'] = true;
    }
}

\local_alertatemprana\local\usage::record('global');
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_alertatemprana/global_student', $ctx);
echo helper::footer();
echo $OUTPUT->footer();

// Who viewed the student in all their courses is recorded in the Moodle log.
\local_alertatemprana\event\student_global_viewed::create(['context' => $system, 'relateduserid' => $userid])->trigger();
