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
 * Asignatura en marcha sin ninguna evaluación en Moodle (libro de calificaciones vacío, sin tareas): los estudiantes de
 * Bioestadística matriculados también aquí, en su misma categoría (año). Su riesgo no se calcula. Se puede repetir.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define('CLI_SCRIPT', true);
require(getenv('AT_MOODLE_CONFIG') ?: __DIR__ . '/../../../../../config.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/enrol/manual/lib.php');

$bio = $DB->get_record('course', ['shortname' => 'BIO-2026'], '*', MUST_EXIST);
$course = $DB->get_record('course', ['shortname' => 'SINEV-2026']);
if (!$course) {
    $course = create_course((object) [
        'fullname' => 'Asignatura sin evaluaciones',
        'shortname' => 'SINEV-2026',
        'category' => $bio->category,
        'startdate' => $bio->startdate,
        'enddate' => $bio->enddate,
        'format' => 'topics',
        'numsections' => 2,
    ]);
}
\local_alertatemprana\local\config::set_enabled((int) $course->id, true);
$instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
$plugin = new enrol_manual_plugin();
$student = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
$teacher = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
$n = 0;
foreach (get_enrolled_users(context_course::instance($bio->id), '', 0, 'u.id') as $u) {
    $isstudent = user_has_role_assignment($u->id, $student, context_course::instance($bio->id)->id);
    $plugin->enrol_user($instance, $u->id, $isstudent ? $student : $teacher, $bio->startdate);
    $n += $isstudent ? 1 : 0;
}
echo "{$course->shortname} ({$course->id}): $n estudiantes, sin evaluaciones\n";
