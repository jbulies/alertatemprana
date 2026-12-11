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
 * Uso del plugin por persona y por asignatura (administrador o gestor del sitio).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_alertatemprana\local\helper;
use local_alertatemprana\local\usage;
use local_alertatemprana\local\usagereport;

$days = optional_param('days', 30, PARAM_INT);
$role = optional_param('role', '', PARAM_ALPHA);
$inactive = optional_param('inactive', 0, PARAM_BOOL);
$download = optional_param('download', 0, PARAM_BOOL);
if (!in_array($days, usage::PERIODS, true)) {
    $days = 30;
}
if (!in_array($role, usage::ROLES, true)) {
    $role = '';
}

admin_externalpage_setup('local_alertatemprana_usage', '', ['days' => $days, 'role' => $role, 'inactive' => (int) $inactive]);
require_capability('local/alertatemprana:viewusage', context_system::instance());
$PAGE->add_body_class('lat-page');

if ($download && usage::enabled()) {
    \core_php_time_limit::raise(120);
    raise_memory_limit(MEMORY_EXTRA);
    usagereport::xlsx($days, $role, (bool) $inactive)->send('alerta_temprana_uso_' . userdate(time(), '%Y%m%d', 99, false));
    exit;
}

$ctx = usagereport::page($days, $role, (bool) $inactive);
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_alertatemprana/usage', $ctx);
echo helper::footer();
echo $OUTPUT->footer();
