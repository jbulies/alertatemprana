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
 * Early warning: the administration confirms or changes the institutional profile (from the header notice).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_alertatemprana\local\profile;

require_login();
require_capability('moodle/site:config', context_system::instance());
require_sesskey();

$choice = required_param('profile', PARAM_ALPHA);
profile::set($choice);
$return = optional_param('returnurl', '', PARAM_LOCALURL);
redirect(
    $return !== '' ? new moodle_url($return) : new moodle_url('/admin/settings.php', ['section' => 'local_alertatemprana']),
    get_string('profile_saved', 'local_alertatemprana', get_string('profile_' . profile::get(), 'local_alertatemprana')),
    null,
    \core\output\notification::NOTIFY_SUCCESS
);
