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
 * Alerta temprana: un estudiante en todos sus cursos y lista global de estudiantes en riesgo.
 *
 * - Sin userid: lista global (requiere local/alertatemprana:viewglobal en el sitio).
 * - Con userid: el estudiante en todos sus cursos. Con viewglobal se ven todos; si no, solo los cursos en los que
 *   el usuario puede ver Alerta temprana (y, con grupos separados, solo si el estudiante está en sus grupos).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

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
    $filter = in_array($filter, ['risk', 'high', 'multi', 'failing', 'failing2', 'history'], true) ? $filter : 'risk';
    if (optional_param('export', '', PARAM_ALPHA) === 'pdf') {
        // Panorama del sitio para una reunión: se lee del resumen diario, no recorre las instantáneas.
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

// Página de origen (la lista global con sus filtros, Mi año o Mi brigada): «volver» lleva exactamente allí, también
// después de guardar una nota.
$returnurl = optional_param('returnurl', '', PARAM_LOCALURL);
$url = new moodle_url(
    '/local/alertatemprana/global.php',
    ['userid' => $userid] + ($returnurl !== '' ? ['returnurl' => $returnurl] : [])
);
$PAGE->set_url($url);
$PAGE->set_context($system);
$PAGE->set_pagelayout('report');
$PAGE->add_body_class('lat-page');

// El curso de origen (si se llegó desde una ficha) solo sirve para volver.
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

// El profesor guía y el jefe de año ven a los estudiantes de su cohorte o categoría en todos sus cursos, con sus
// evaluaciones (según el ajuste del sitio); el resto ve solo los cursos donde es profesor.
$asguide = !$canglobal && \local_alertatemprana\local\guides::can_view_student((int) $USER->id, $userid);
$grades = '';
if ($canglobal || $asguide) {
    $mode = \local_alertatemprana\local\guides::grades_mode_for_user();
    $grades = $mode === 'levels' ? '' : $mode;
}
// Notas del profesor guía: se guardan antes de mostrar la página.
$notes = \local_alertatemprana\local\guidenotes::class;
if (optional_param('addnote', 0, PARAM_BOOL) && confirm_sesskey()) {
    if (!$notes::can_write($userid)) {
        throw new moodle_exception('nopermissions', 'error', '', get_string('gnote_add', 'local_alertatemprana'));
    }
    $text = optional_param('note', '', PARAM_TEXT);
    if (trim($text) !== '') {
        $notes::add_note($userid, $text);
        redirect(
            new moodle_url($url, ['courseid' => $courseid], 'lat-notes'),
            get_string('gnote_saved', 'local_alertatemprana'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}
// Corregir o borrar una nota propia (solo en las primeras 24 horas).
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
// Historial: la dirección, el jefe de año y el guía; el profesor, solo si el sitio lo activa (y solo de sus estudiantes).
$teacher = !$canglobal && !$asguide;
$showhistory = !$teacher || (bool) get_config('local_alertatemprana', 'teacherhistory');
$historyresults = !($asguide && \local_alertatemprana\local\guides::grades_mode_for_user() === 'levels');
$ctx = views::global_student($userid, $canglobal || $asguide, $grades, $showhistory, $historyresults);
if ($teacher && empty($ctx['hasrows']) && empty($ctx['hasended'])) {
    // Un profesor solo ve a los estudiantes de sus cursos: el historial no le abre a otros.
    throw new moodle_exception('global_nocourses', 'local_alertatemprana');
}
// Expediente archivado en el historial, de nuevo en PDF o Word.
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
$ctx['guide'] = \local_alertatemprana\local\guides::guides_of([$userid])[$userid] ?? '';
if ($notes::can_view($userid)) {
    $timeline = $notes::timeline($userid);
    $ctx['shownotes'] = true;
    $ctx['notes'] = $timeline;
    $ctx['hasnotes'] = !empty($timeline);
    $ctx['canwritenote'] = $notes::can_write($userid);
    $ctx['noteaction'] = (new moodle_url($url, ['courseid' => $courseid]))->out(false);
    foreach ($ctx['notes'] as &$item) {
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
    // El enlace a la lista global sobra: «volver» ya lleva a ella o a la pestaña de origen.
    $ctx['fromlist'] = true;
}
if ($asguide) {
    // El guía no tiene la lista global de todo el sitio: vuelve a su brigada.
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

// Queda registrado en el log de Moodle quién consultó al estudiante en todos sus cursos.
\local_alertatemprana\event\student_global_viewed::create(['context' => $system, 'relateduserid' => $userid])->trigger();
