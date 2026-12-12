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
 * Profesor sin permiso de edición en Bioestadística (para probar permisos).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define('CLI_SCRIPT', true);
require(getenv('AT_MOODLE_CONFIG') ?: __DIR__ . '/../../../../../config.php');
require_once(__DIR__ . '/comun.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/enrol/manual/lib.php');
$course = $DB->get_record('course', ['shortname' => 'BIO-2026'], '*', MUST_EXIST);
$user = $DB->get_record('user', ['username' => 'noeditor']);
if (!$user) {
    $id = user_create_user((object) ['username' => 'noeditor', 'password' => at_password('AT_TEACHER_PASS'), 'firstname' => 'Norma',
        'lastname' => 'Sin Edición', 'email' => 'noeditor@example.com', 'auth' => 'manual', 'confirmed' => 1,
        'mnethostid' => $CFG->mnet_localhost_id, 'lang' => 'es']);
    $user = $DB->get_record('user', ['id' => $id]);
}
$instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
(new enrol_manual_plugin())->enrol_user($instance, $user->id, $DB->get_field('role', 'id', ['shortname' => 'teacher']));
echo "noeditor ({$user->id}) es profesor sin edición en {$course->shortname}\n";
