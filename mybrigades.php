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
 * Early warning page outside the courses, with one tab for each role of the user: "All courses"
 * (manager or administrator), "My year" (year coordinator) and "My group" (class tutor). The management can also open the
 * view of any year (?year=category), the same one its year coordinator sees.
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
    // Whoever only appoints tutors goes to the management; the rest see a notice.
    if (guides::manageable_categories()) {
        redirect(new moodle_url('/local/alertatemprana/guides.php'));
    }
    $PAGE->set_url($self);
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('guide_noassignment', 'local_alertatemprana') . ' ' .
        get_string('guide_noassignment_help', 'local_alertatemprana'), 'info', false);
    echo $OUTPUT->continue_button(new moodle_url('/my/'));
    echo $OUTPUT->footer();
    exit;
}

// Chosen tab or, by default, that of the highest role.
$current = null;
$yearview = null;
if ($year) {
    // The coordinator of that year goes to their own tab; the management sees the year without being appointed in it.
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
// The appointment and help pages go back to this tab.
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
    if (\local_alertatemprana\local\recess::can_manage()) {
        $buttons[] = ['label' => get_string('recess_title', 'local_alertatemprana'),
            'url' => (new moodle_url('/local/alertatemprana/recess.php'))->out(false)];
    }
    if (guides::can_manage_all()) {
        $buttons[] = ['label' => get_string('guides_title', 'local_alertatemprana'),
            'url' => (new moodle_url('/local/alertatemprana/guides.php', $return))->out(false)];
    }
} else {
    // Situation and course with which the list opens (from the table per year of the management).
    $start = ['status' => optional_param('s', '', PARAM_ALPHANUM), 'subject' => optional_param('c', 0, PARAM_INT)];
    $content = $OUTPUT->render_from_template(
        'local_alertatemprana/mybrigades',
        guideviews::mybrigades($current) + ['recess' => \local_alertatemprana\local\recess::notice((int) $current->categoryid),
            'startstatus' => $start['status'], 'startsubject' => $start['subject'] ?: '']
    );
    if ($current->role === guides::ROLE_COORDINATOR && guides::is_live($current, false)) {
        $buttons[] = ['label' => get_string('guides_title_coordinator', 'local_alertatemprana'),
            'url' => (new moodle_url('/local/alertatemprana/guides.php', ['categoryid' => $current->categoryid] + $return))
                ->out(false)];
    }
}

// Help of the role of the tab: the administration one in "All courses", the tutor one in the others.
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
