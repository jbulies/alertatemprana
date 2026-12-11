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
 * Jefes de año y profesores guía: el administrador nombra jefes de año; el jefe de año, los guías de sus cohortes.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_alertatemprana\local\guides;
use local_alertatemprana\local\guideviews;
use local_alertatemprana\local\helper;

$categoryid = optional_param('categoryid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

require_login();
$system = context_system::instance();
$PAGE->set_context($system);
// Página de la que se vino (un curso, «Mi año»...): se conserva en todas las páginas de nombramientos.
$back = helper::back_link();
$keep = !empty($back['returnurl']) ? ['returnurl' => $back['returnurl']] : [];
$url = new moodle_url('/local/alertatemprana/guides.php', ($categoryid ? ['categoryid' => $categoryid] : []) + $keep);
$PAGE->set_url($url);
$PAGE->set_pagelayout('report');
$PAGE->add_body_class('lat-page');
// El administrador nombra jefes de año y guías; el jefe de año, solo los guías de su categoría.
$title = get_string(guides::can_manage_all() ? 'guides_title' : 'guides_title_coordinator', 'local_alertatemprana');
$PAGE->set_title($title);
$PAGE->set_heading(get_string('pluginname', 'local_alertatemprana'));
$PAGE->navbar->add(guides::nav_label(), new moodle_url('/local/alertatemprana/mybrigades.php'));
$PAGE->navbar->add($title, new moodle_url('/local/alertatemprana/guides.php'));

if (!$categoryid) {
    // El jefe de un solo año va directo a sus cohortes.
    $mine = guides::manageable_categories();
    if (!guides::can_manage_all() && count($mine) === 1) {
        redirect(new moodle_url('/local/alertatemprana/guides.php', ['categoryid' => array_key_first($mine)] + $keep));
    }
    $ctx = guideviews::manage_index($keep) + ['title' => $title, 'back' => $back ?: null];
    if (!$ctx['hascategories'] && !guides::can_manage_all()) {
        throw new required_capability_exception($system, 'local/alertatemprana:manageguides', 'nopermissions', '');
    }
    \local_alertatemprana\local\usage::record('guides');
    echo $OUTPUT->header();
    echo $OUTPUT->render_from_template('local_alertatemprana/guides_index', $ctx);
    echo helper::footer();
    echo $OUTPUT->footer();
    exit;
}

$category = core_course_category::get($categoryid, MUST_EXIST, true);
if (!guides::can_manage_category($categoryid)) {
    throw new required_capability_exception($system, 'local/alertatemprana:manageguides', 'nopermissions', '');
}
$PAGE->navbar->add(format_string($category->name), $url);

if ($action === 'finish') {
    require_sesskey();
    $a = $DB->get_record(
        'local_alertatemprana_guide',
        ['id' => required_param('a', PARAM_INT), 'categoryid' => $categoryid],
        '*',
        MUST_EXIST
    );
    // El jefe de año gestiona los guías de su categoría; a los jefes de año solo los gestiona el administrador.
    if ($a->role === guides::ROLE_COORDINATOR && !guides::can_manage_all()) {
        throw new required_capability_exception($system, 'local/alertatemprana:manageguides', 'nopermissions', '');
    }
    guides::finish((int) $a->id);
    redirect($url, get_string('guide_finished', 'local_alertatemprana'), null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($action === 'assign') {
    $role = optional_param('role', guides::ROLE_GUIDE, PARAM_ALPHA) === guides::ROLE_COORDINATOR
        ? guides::ROLE_COORDINATOR : guides::ROLE_GUIDE;
    if ($role === guides::ROLE_COORDINATOR && !guides::can_manage_all()) {
        throw new required_capability_exception($system, 'local/alertatemprana:manageguides', 'nopermissions', '');
    }
    $cohortid = 0;
    if ($role === guides::ROLE_GUIDE) {
        $cohortid = required_param('cohortid', PARAM_INT);
        if (!isset(guides::category_cohorts($categoryid)[$cohortid])) {
            throw new moodle_exception('invalidrecord', 'error');
        }
        $targetname = format_string($DB->get_field('cohort', 'name', ['id' => $cohortid]));
        $where = ['role' => $role, 'cohortid' => $cohortid];
    } else {
        $targetname = format_string($category->get_nested_name(false));
        $where = ['role' => $role, 'categoryid' => $categoryid];
    }
    $current = array_filter($DB->get_records('local_alertatemprana_guide', $where), fn($a) => guides::is_live($a, false));
    $names = [];
    foreach ($current as $a) {
        $names[] = fullname(core_user::get_user((int) $a->userid));
    }
    // El formulario se envía a la dirección completa (con la página de origen): por defecto Moodle quita los parámetros.
    $form = new \local_alertatemprana\form\guide_form(new moodle_url($url, ['action' => 'assign', 'role' => $role,
        'cohortid' => $cohortid]), [
        'role' => $role,
        'targetname' => $targetname,
        'categoryid' => $categoryid,
        'cohortid' => $cohortid,
        'hascurrent' => !empty($current),
        'current' => implode(', ', $names),
    ]);
    if ($form->is_cancelled()) {
        redirect($url);
    }
    if ($data = $form->get_data()) {
        // La fecha de fin incluye todo ese día.
        $timeend = !empty($data->timeend) ? (int) $data->timeend + DAYSECS - 1 : 0;
        guides::assign(
            $role,
            $role === guides::ROLE_GUIDE ? $cohortid : $categoryid,
            (int) $data->userid,
            (int) $data->timestart,
            $timeend,
            !empty($data->replace)
        );
        redirect($url, get_string('guide_assigned', 'local_alertatemprana'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $PAGE->navbar->add(get_string('guide_' . $role . '_assign', 'local_alertatemprana'));
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('guide_' . $role . '_assign', 'local_alertatemprana'));
    echo html_writer::div(get_string('guide_' . $role . '_assign_desc', 'local_alertatemprana'), 'lat-muted mb-3');
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

// Con origen conocido se vuelve a él; si no, a la lista de categorías (si gestiona varias) o a «Mi año».
if (empty($back['returnurl']) && (guides::can_manage_all() || count(guides::manageable_categories()) > 1)) {
    $back = ['url' => (new moodle_url('/local/alertatemprana/guides.php'))->out(false), 'label' => $title];
}
$ctx = guideviews::manage_category($category, $keep) + ['title' => $title, 'back' => $back ?: null];
\local_alertatemprana\local\usage::record('guides');
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_alertatemprana/guides_category', $ctx);
echo helper::footer();
echo $OUTPUT->footer();
