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
 * Alerta temprana: página principal del plugin dentro de un curso.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use core\output\notification;
use local_alertatemprana\form\settings_form;
use local_alertatemprana\local\calculator;
use local_alertatemprana\local\config;
use local_alertatemprana\local\cycle;
use local_alertatemprana\local\helper;
use local_alertatemprana\local\helpviews;
use local_alertatemprana\local\itemanalysis;
use local_alertatemprana\local\qexam;
use local_alertatemprana\local\qviews;
use local_alertatemprana\local\snapshots;
use local_alertatemprana\local\views;

$id = required_param('id', PARAM_INT);
$view = optional_param('view', 'overview', PARAM_ALPHA);
$userid = optional_param('userid', 0, PARAM_INT);
$groupid = optional_param('group', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/alertatemprana:view', $context);

// La planilla de notas por pregunta se abre desde el análisis de ítems (no está en el menú).
if ($view !== 'student' && $view !== 'itemscores' && !in_array($view, helper::VIEWS, true)) {
    $view = 'overview';
}
if ($view === 'settings') {
    require_capability('local/alertatemprana:configure', $context);
}

$urlparams = ['id' => $id, 'view' => $view];
if ($view === 'student') {
    $urlparams['userid'] = $userid;
}
if ($view === 'itemscores') {
    // Introducir notas por pregunta: el mismo permiso que editar el libro de calificaciones.
    require_capability('moodle/grade:edit', $context);
    $urlparams['item'] = required_param('item', PARAM_INT);
    $scoreitem = itemanalysis::items($id)[$urlparams['item']] ?? null;
    if (!$scoreitem || $scoreitem->itemmodule === 'quiz') {
        throw new moodle_exception('invalidrecord', 'error');
    }
}
if ($groupid) {
    $urlparams['group'] = $groupid;
}
$PAGE->set_url('/local/alertatemprana/index.php', $urlparams);
$PAGE->set_context($context);
$PAGE->set_course($course);
$PAGE->set_pagelayout('incourse');
$PAGE->set_secondary_active_tab('alertatemprana');
$PAGE->set_title(get_string('pluginname', 'local_alertatemprana') . ': ' . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->add_body_class('lat-page');

$cfg = config::get($id);

// Acciones (siempre por POST con sesskey).
if ($action !== '') {
    require_sesskey();
    $return = new moodle_url($PAGE->url);
    switch ($action) {
        case 'refresh':
            calculator::get_course_result($course, true);
            redirect($return);
            break;
        case 'snapshot':
            require_capability('local/alertatemprana:configure', $context);
            $n = snapshots::take($course, false);
            if ($n > 0) {
                redirect($return, get_string('snapshot_done', 'local_alertatemprana', $n), null, notification::NOTIFY_SUCCESS);
            }
            redirect($return, get_string('snapshot_none', 'local_alertatemprana'), null, notification::NOTIFY_WARNING);
            break;
        case 'enable':
            require_capability('local/alertatemprana:configure', $context);
            config::save($id, ['enabled' => true]);
            redirect($return, get_string('cfg_saved', 'local_alertatemprana'), null, notification::NOTIFY_SUCCESS);
            break;
        case 'newcycle':
            require_capability('local/alertatemprana:configure', $context);
            if (!optional_param('confirm', 0, PARAM_BOOL)) {
                echo $OUTPUT->header();
                echo $OUTPUT->confirm(
                    get_string('newcycle_confirm', 'local_alertatemprana'),
                    new single_button(
                        new moodle_url($PAGE->url, ['action' => 'newcycle', 'confirm' => 1]),
                        get_string('newcycle_btn', 'local_alertatemprana'),
                        'post'
                    ),
                    $return
                );
                echo helper::footer();
                echo $OUTPUT->footer();
                exit;
            }
            cycle::purge($id);
            redirect($return, get_string('newcycle_done', 'local_alertatemprana'), null, notification::NOTIFY_SUCCESS);
            break;
        case 'reset':
            require_capability('local/alertatemprana:configure', $context);
            config::reset($id);
            redirect($return, get_string('cfg_resetdone', 'local_alertatemprana'), null, notification::NOTIFY_SUCCESS);
            break;
        case 'qsetup':
            // Configuración del examen con notas por pregunta.
            if ($view !== 'itemscores') {
                break;
            }
            $numq = required_param('numq', PARAM_INT);
            $scale = required_param('scale', PARAM_ALPHA);
            $maxes = [];
            $names = [];
            for ($q = 1; $q <= qexam::MAXQ; $q++) {
                $maxes[$q] = unformat_float(optional_param('max' . $q, '', PARAM_RAW_TRIMMED));
                $names[$q] = optional_param('name' . $q, '', PARAM_TEXT);
            }
            try {
                qexam::configure($id, (int) $scoreitem->id, $scale, $numq, $maxes, $names);
            } catch (invalid_parameter_exception $e) {
                redirect(
                    new moodle_url($return, ['setup' => 1]),
                    get_string('qs_err_setup', 'local_alertatemprana'),
                    null,
                    notification::NOTIFY_ERROR
                );
            }
            redirect($return, get_string('qs_setup_saved', 'local_alertatemprana'), null, notification::NOTIFY_SUCCESS);
            break;
        case 'diagoff':
        case 'diagon':
            // Activar o desactivar una comprobación del diagnóstico desde su propia pantalla.
            require_capability('local/alertatemprana:configure', $context);
            $key = optional_param('key', '', PARAM_ALPHANUMEXT);
            if (in_array($key, \local_alertatemprana\local\diagnostics::CHECKS, true)) {
                config::save($id, ['diag_' . $key => $action === 'diagon']);
            }
            redirect($return, get_string('cfg_saved', 'local_alertatemprana'), null, notification::NOTIFY_SUCCESS);
            break;
    }
}

// Configuración: el formulario se procesa antes de mostrar la página.
$form = null;
if ($view === 'settings') {
    $form = new settings_form($PAGE->url, ['course' => $course]);
    $form->set_data($cfg);
    if ($form->is_cancelled()) {
        redirect(helper::url($id, 'overview'));
    } else if ($data = $form->get_data()) {
        config::save($id, (array) $data);
        redirect($PAGE->url, get_string('cfg_saved', 'local_alertatemprana'), null, notification::NOTIFY_SUCCESS);
    }
}

// Acciones de la barra terciaria.
$actions = '';
if (in_array($view, ['overview', 'students', 'student', 'followup'], true) && $cfg['enabled']) {
    $actions .= html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false), 'class' => 'd-inline']);
    $actions .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $actions .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'refresh']);
    $actions .= html_writer::tag('button', get_string('refresh', 'local_alertatemprana'), ['type' => 'submit', 'class' =>
        'btn btn-outline-secondary btn-sm']);
    $actions .= html_writer::end_tag('form');
}

\local_alertatemprana\local\usage::record($view, $id);
echo $OUTPUT->header();
echo helper::tertiary_navigation(
    $id,
    $view === 'student' ? 'students' : ($view === 'itemscores' ? 'item' : $view),
    $context,
    $actions
);

if (!$cfg['enabled'] && !in_array($view, ['settings', 'help', 'diagnostics'], true)) {
    $own = $DB->get_record('local_alertatemprana_cfg', ['courseid' => $id], 'id, usermodified, timemodified');
    $by = $own ? core_user::get_user((int) $own->usermodified) : null;
    echo $OUTPUT->render_from_template('local_alertatemprana/disabled', [
        // Si se desactivó en el curso (no por el valor del sitio o de la categoría): quién y cuándo, para que no sea un
        // misterio (por ejemplo, al guardar los ajustes del curso).
        'lastchange' => $own ? get_string('disabled_lastchange', 'local_alertatemprana', (object) [
            'who' => $by ? fullname($by) : '-',
            'when' => userdate((int) $own->timemodified, get_string('strftimedatetime', 'langconfig')),
        ]) : '',
        'canenable' => has_capability('local/alertatemprana:configure', $context),
        'action' => $PAGE->url->out(false),
        'sesskey' => sesskey(),
        'settingsurl' => helper::url($id, 'settings')->out(false),
    ]);
    echo helper::footer();
    echo $OUTPUT->footer();
    exit;
}

if ($cfg['enabled'] && has_capability('local/alertatemprana:configure', $context)) {
    $cyclestate = cycle::check($id);
    if ($cyclestate['newcycle'] && !$cfg['autoreset']) {
        echo $OUTPUT->notification(get_string('newcycle_pending', 'local_alertatemprana', (object) [
            'old' => userdate($cyclestate['old'], get_string('strftimedatefullshort', 'langconfig')),
            'new' => userdate($cyclestate['new'], get_string('strftimedatefullshort', 'langconfig')),
        ]), notification::NOTIFY_WARNING);
    }
}

switch ($view) {
    case 'settings':
        echo html_writer::start_div('lat-wrap lat-settings');
        echo $OUTPUT->heading(get_string('view_settings', 'local_alertatemprana'), 3, 'lat-title');
        echo html_writer::div(get_string('cfg_intro', 'local_alertatemprana'), 'lat-lead');
        $form->display();
        echo $OUTPUT->render_from_template('local_alertatemprana/resetform', [
            'action' => $PAGE->url->out(false),
            'sesskey' => sesskey(),
        ]);
        echo html_writer::end_div();
        break;

    case 'diagnostics':
        echo $OUTPUT->render_from_template('local_alertatemprana/diagnostics', views::diagnostics($course, $context, $cfg));
        break;

    case 'help':
        // Manual en el idioma del usuario. La ayuda del guía y la de la administración también se ven aquí, sin salir
        // del curso.
        $for = optional_param('for', '', PARAM_ALPHA);
        if (!empty(helpviews::available()[$for])) {
            $ctx = ($for === helpviews::ADMIN ? helpviews::admin() : helpviews::guide())
                + helpviews::roles($for, (int) $course->id);
            $name = 'help_' . $for;
        } else {
            $ctx = views::help($course, $context, $cfg);
            $name = 'help';
        }
        echo $OUTPUT->render_from_template(helpviews::template($name), $ctx);
        break;

    case 'item':
        $data = calculator::get_course_result($course);
        $ctx = views::item(
            $course,
            $context,
            $data,
            $cfg,
            optional_param('item', 0, PARAM_INT),
            optional_param('qgroup', 0, PARAM_INT)
        );
        echo $OUTPUT->render_from_template('local_alertatemprana/item', $ctx);
        break;

    case 'itemscores':
        $ctx = qviews::entry(
            $course,
            $context,
            $cfg,
            $scoreitem,
            optional_param('setup', 0, PARAM_BOOL)
        );
        echo $OUTPUT->render_from_template('local_alertatemprana/itemscores', $ctx);
        break;

    case 'expedientes':
        $data = calculator::get_course_result($course);
        $ctx = views::expedientes($course, $context, $data, $cfg);
        echo $OUTPUT->render_from_template('local_alertatemprana/expedientes', $ctx);
        break;

    case 'validation':
        $ctx = views::validation($course, $context, $cfg, [
            'item' => optional_param('item', 0, PARAM_INT),
            'cutoff' => optional_param('cutoff', '', PARAM_RAW_TRIMMED),
            'threshold' => optional_param('threshold', '', PARAM_RAW_TRIMMED),
            'excludejust' => optional_param('excludejust', 1, PARAM_BOOL),
        ]);
        echo $OUTPUT->render_from_template('local_alertatemprana/validation', $ctx);
        break;

    default:
        $data = calculator::get_course_result($course);
        if ($view === 'student') {
            $ctx = views::student($course, $context, $data, $cfg, $userid);
            echo $OUTPUT->render_from_template('local_alertatemprana/student', $ctx);
            // Queda registrado en el log de Moodle quién consultó la ficha.
            \local_alertatemprana\event\student_viewed::create(['context' => $context, 'relateduserid' => $userid])->trigger();
        } else if ($view === 'students') {
            $ctx = views::students($course, $context, $data, $cfg, [
                'group' => $groupid,
                'level' => optional_param('level', -1, PARAM_INT),
                'q' => optional_param('q', '', PARAM_TEXT),
                'sort' => optional_param('sort', 'score', PARAM_ALPHA),
                'dir' => optional_param('dir', 'desc', PARAM_ALPHA),
                'page' => optional_param('page', 0, PARAM_INT),
                'dis' => optional_param('dis', 0, PARAM_BOOL),
            ]);
            echo $OUTPUT->render_from_template('local_alertatemprana/students', $ctx);
        } else if ($view === 'followup') {
            $status = optional_param('status', '', PARAM_ALPHA);
            if ($status !== '' && !in_array($status, \local_alertatemprana\local\followups::STATUSES, true)) {
                $status = '';
            }
            $ctx = views::followup($course, $context, $data, $cfg, $status);
            echo $OUTPUT->render_from_template('local_alertatemprana/followup', $ctx);
        } else {
            $groups = helper::visible_groups($course, $context);
            $ctx = views::overview($course, $context, $data, $cfg, views::valid_group($groupid, $groups));
            echo $OUTPUT->render_from_template('local_alertatemprana/overview', $ctx);
        }
}

echo helper::footer();
echo $OUTPUT->footer();
