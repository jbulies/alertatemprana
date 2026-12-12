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
 * Early warning: help outside the courses, for the class tutor and the year coordinator or for the administration.
 * The teacher help is opened from the Early warning tab of each course.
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
// Page the user came from; it is kept when changing help block.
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
    + ['back' => $back ?: null] + helpviews::common();

\local_alertatemprana\local\usage::record('help');
echo $OUTPUT->header();
echo helpviews::render('help_' . $for, $ctx);
echo helper::footer();
echo $OUTPUT->footer();
