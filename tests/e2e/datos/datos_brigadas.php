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
 * Datos de prueba permanentes: categorías por año con cohortes de brigada (idempotente: no duplica ni borra).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define('CLI_SCRIPT', true);
require(getenv('AT_MOODLE_CONFIG') ?: __DIR__ . '/../../../../../config.php');
require_once(__DIR__ . '/comun.php');
require_once($CFG->dirroot . '/cohort/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
\core\session\manager::set_user(get_admin());

function cat(string $idnumber, string $name, int $parent): int {
    global $DB;
    if ($id = $DB->get_field('course_categories', 'id', ['idnumber' => $idnumber])) {
        return (int) $id;
    }
    return (int) core_course_category::create(['name' => $name, 'idnumber' => $idnumber, 'parent' => $parent])->id;
}
function cohort(string $idnumber, string $name, int $catid, string $desc): int {
    global $DB;
    if ($id = $DB->get_field('cohort', 'id', ['idnumber' => $idnumber])) {
        return (int) $id;
    }
    return (int) cohort_add_cohort((object) ['name' => $name, 'idnumber' => $idnumber,
        'contextid' => context_coursecat::instance($catid)->id, 'description' => $desc, 'descriptionformat' => FORMAT_HTML]);
}
function members(int $cohortid, array $uids): void {
    foreach ($uids as $uid) {
        cohort_add_member($cohortid, $uid);
    }
}
$pre = cat('PREGRADO', 'Pregrado', 0);
$y1 = cat('PRIMER_ANIO', 'Primer Año', $pre);
$s1 = cat('PRIMER_ANIO_S1', 'Primer semestre', $y1);
$y4 = cat('CUARTO_ANIO', 'Cuarto Año', $pre);

$b11 = cohort('BRIGADA_1_1', 'Brigada 1.1', $y1, 'Estudiantes de la Brigada 1.1 del Primer Año');
$b12 = cohort('BRIGADA_1_2', 'Brigada 1.2', $y1, 'Estudiantes de la Brigada 1.2 del Primer Año');
// Brigada según el grupo que ya tenían en BIO-2026 (o en MET-2026 si no están en BIO).
$assigned = [];
foreach ([2, 3] as $cid) {
    foreach ($DB->get_records_sql("SELECT gm.id, gm.userid, g.name FROM {groups_members} gm JOIN {groups} g ON g.id = gm.groupid
            WHERE g.courseid = ?", [$cid]) as $r) {
        if (!isset($assigned[$r->userid])) {
            $assigned[$r->userid] = $r->name === 'Brigada 1' ? $b11 : $b12;
        }
    }
}
foreach ($assigned as $uid => $coh) {
    members($coh, [$uid]);
}
// Cuarto Año: 4 grupos con los estudiantes de INF-2026.
$g4 = [];
for ($i = 1; $i <= 4; $i++) {
    $g4[] = cohort('4TO_G' . $i, '4to - G' . $i, $y4, 'Estudiantes del Grupo ' . $i . ' del Cuarto Año');
}
$inf = array_keys(get_enrolled_users(context_course::instance(4), 'moodle/course:isincompletionreports', 0, 'u.id', 'u.id'));
foreach ($inf as $i => $uid) {
    members($g4[$i % 4], [$uid]);
}
// Cursos en su categoría (solo se mueven si aún no están).
foreach ([2 => $s1, 3 => $s1, 4 => $y4] as $cid => $catid) {
    if ((int) $DB->get_field('course', 'category', ['id' => $cid]) !== $catid) {
        move_courses([$cid], $catid);
    }
}
foreach ($DB->get_records_sql("SELECT c.id, c.name, COUNT(m.id) n FROM {cohort} c LEFT JOIN {cohort_members} m ON m.cohortid = c.id
        GROUP BY c.id, c.name ORDER BY c.name") as $c) {
    echo "$c->name: $c->n\n";
}
