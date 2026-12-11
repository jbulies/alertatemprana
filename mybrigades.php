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
 * Página de Alerta temprana fuera de los cursos, con una pestaña por cada papel del usuario: «Todos los cursos»
 * (gestor o administrador), «Mi año» (jefe de año) y «Mi brigada» (profesor guía). La dirección puede abrir además la
 * vista de cualquier año (?year=categoría), la misma que ve su jefe de año.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_alertatemprana\local\guidereports;
use local_alertatemprana\local\guides;
use local_alertatemprana\local\guideviews;
use local_alertatemprana\local\helper;
use local_alertatemprana\local\views;

$tab = optional_param('tab', '', PARAM_ALPHA);
$aid = optional_param('a', 0, PARAM_INT);
$year = optional_param('year', 0, PARAM_INT);

require_login();
$system = context_system::instance();
$label = guides::nav_label();
$self = new moodle_url('/local/alertatemprana/mybrigades.php');
$PAGE->set_context($system);
$PAGE->set_pagelayout('report');
$PAGE->add_body_class('lat-page');
$PAGE->set_title($label ?: get_string('pluginname', 'local_alertatemprana'));
$PAGE->set_heading(get_string('pluginname', 'local_alertatemprana'));

$canall = guides::can_view_all();
$assignments = guides::active((int) $USER->id);
if (!$canall && !$assignments) {
    // Quien solo nombra guías va a la gestión; el resto ve un aviso.
    if (guides::manageable_categories()) {
        redirect(new moodle_url('/local/alertatemprana/guides.php'));
    }
    $PAGE->set_url($self);
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('guide_noassignment', 'local_alertatemprana'), 'info');
    echo $OUTPUT->footer();
    exit;
}

// Pestaña elegida o, por defecto, la del papel más alto.
$current = null;
$yearview = null;
if ($year) {
    // El jefe de ese año va a su propia pestaña; la dirección ve el año sin estar nombrada en él.
    foreach ($assignments as $a) {
        if ($a->role === guides::ROLE_COORDINATOR && (int) $a->categoryid === $year) {
            $aid = (int) $a->id;
        }
    }
    if (!$aid) {
        $yearview = guidereports::year_view($year);
        if (!$yearview) {
            throw new moodle_exception('nopermissions', 'error', '', get_string('guide_yearview', 'local_alertatemprana'));
        }
    }
}
if ($yearview) {
    $current = $yearview;
} else if ($aid && isset($assignments[$aid])) {
    $current = $assignments[$aid];
} else if (!($canall && ($tab === 'all' || !$aid)) && $assignments) {
    $current = reset($assignments);
}
$PAGE->set_url($current ? guideviews::page_url($current) : new moodle_url($self, ['tab' => 'all']));
$PAGE->navbar->add($label);
// Las páginas de nombramientos y de ayuda vuelven a esta pestaña.
$return = ['returnurl' => $PAGE->url->out_as_local_url(false)];

$tabs = [];
if ($canall) {
    $tabs[] = ['label' => get_string('tab_all', 'local_alertatemprana'), 'active' => !$current,
        'url' => (new moodle_url($self, ['tab' => 'all']))->out(false)];
}
if ($yearview) {
    $tabs[] = ['label' => guideviews::tab_label($yearview), 'active' => true, 'url' => $PAGE->url->out(false)];
}
foreach ($assignments as $a) {
    $tabs[] = ['label' => guideviews::tab_label($a), 'active' => $current && (int) $a->id === (int) $current->id,
        'url' => (new moodle_url($self, ['a' => $a->id]))->out(false)];
}

\core_php_time_limit::raise(120);
$buttons = [];
if (!$current) {
    $q = optional_param('q', '', PARAM_TEXT);
    $filter = optional_param('filter', 'risk', PARAM_ALPHANUM);
    $filter = in_array($filter, ['risk', 'high', 'multi', 'failing', 'failing2', 'history'], true) ? $filter : 'risk';
    $content = $OUTPUT->render_from_template('local_alertatemprana/global_list', views::global_list(
        $q,
        $filter,
        optional_param('page', 0, PARAM_INT),
        new moodle_url($self, ['tab' => 'all']),
        optional_param('brigade', '', PARAM_ALPHANUM)
    ));
    if (guides::can_manage_all()) {
        $buttons[] = ['label' => get_string('guides_title', 'local_alertatemprana'),
            'url' => (new moodle_url('/local/alertatemprana/guides.php', $return))->out(false)];
    }
} else {
    // Situación y asignatura con que se abre la lista (desde la tabla por año de la dirección).
    $start = ['status' => optional_param('s', '', PARAM_ALPHANUM), 'subject' => optional_param('c', 0, PARAM_INT)];
    $content = $OUTPUT->render_from_template(
        'local_alertatemprana/mybrigades',
        guideviews::mybrigades($current) + ['startstatus' => $start['status'], 'startsubject' => $start['subject'] ?: '']
    );
    if ($current->role === guides::ROLE_COORDINATOR && guides::is_live($current, false)) {
        $buttons[] = ['label' => get_string('guides_title_coordinator', 'local_alertatemprana'),
            'url' => (new moodle_url('/local/alertatemprana/guides.php', ['categoryid' => $current->categoryid] + $return))
                ->out(false)];
    }
}

// Ayuda del papel de la pestaña: la de la administración en «Todos los cursos», la del guía en las demás.
$buttons[] = ['label' => get_string('view_help', 'local_alertatemprana'), 'secondary' => true,
    'url' => (new moodle_url('/local/alertatemprana/help.php', ['for' => $current ? 'guide' : 'admin'] + $return))->out(false)];

\local_alertatemprana\local\usage::record('myyear');
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_alertatemprana/hub', [
    'tabs' => $tabs,
    'hastabs' => count($tabs) > 1,
    'buttons' => $buttons,
    'hasbuttons' => !empty($buttons),
    'content' => $content,
]);
echo helper::footer();
echo $OUTPUT->footer();

if ($current && $current->id) {
    \local_alertatemprana\event\brigade_viewed::create(['context' => $system, 'objectid' => (int) $current->id])->trigger();
}
