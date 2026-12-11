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
 * Alerta temprana: ayuda fuera de los cursos, para el profesor guía y el jefe de año o para la administración.
 * La ayuda del profesor se abre desde la pestaña Alerta temprana de cada curso.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_alertatemprana\local\guides;
use local_alertatemprana\local\helper;
use local_alertatemprana\local\helpviews;

$for = optional_param('for', '', PARAM_ALPHA);

require_login();
$available = array_filter(helpviews::available());
if (!$available) {
    throw new moodle_exception('nopermissions', 'error', '', get_string('view_help', 'local_alertatemprana'));
}
if (!isset($available[$for])) {
    $for = array_key_first($available);
}

$PAGE->set_context(context_system::instance());
// Página de la que se vino; se conserva al cambiar de bloque de ayuda.
$back = helper::back_link();
$keep = !empty($back['returnurl']) ? ['returnurl' => $back['returnurl']] : [];
$url = new moodle_url('/local/alertatemprana/help.php', ['for' => $for] + $keep);
$PAGE->set_url($url);
$PAGE->set_pagelayout('report');
$PAGE->add_body_class('lat-page');
$title = get_string('help_title_' . $for, 'local_alertatemprana');
$PAGE->set_title($title);
$PAGE->set_heading(get_string('pluginname', 'local_alertatemprana'));
$label = guides::nav_label();
if ($label !== '') {
    $PAGE->navbar->add($label, new moodle_url('/local/alertatemprana/mybrigades.php'));
}
$PAGE->navbar->add($title);

$ctx = ($for === helpviews::ADMIN ? helpviews::admin() : helpviews::guide()) + helpviews::roles($for, 0, $keep)
    + ['back' => $back ?: null];

\local_alertatemprana\local\usage::record('help');
echo $OUTPUT->header();
echo $OUTPUT->render_from_template(helpviews::template('help_' . $for), $ctx);
echo helper::footer();
echo $OUTPUT->footer();
