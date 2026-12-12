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
 * Examen manual corto de Bioestadística (datos ficticios), excluido del cálculo de riesgo: «Examen de 3 preguntas
 * (prueba)», notas de 2 a 5 y nota del libro sacada de la tabla de decisiones. Temas distintos: las preguntas se
 * relacionan poco entre sí y la α sale baja, como en un examen real de 3 preguntas.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define('CLI_SCRIPT', true);
require(getenv('AT_MOODLE_CONFIG') ?: __DIR__ . '/../../../../../config.php');
require_once(__DIR__ . '/comun.php');
require_once($CFG->libdir . '/gradelib.php');

use local_alertatemprana\local\config;
use local_alertatemprana\local\decisiontable;
use local_alertatemprana\local\qexam;

$course = $DB->get_record('course', ['shortname' => 'BIO-2026'], '*', MUST_EXIST);
$cid = (int) $course->id;
\core\session\manager::set_user($DB->get_record('user', ['username' => 'profesor'], '*', MUST_EXIST));

$name = 'Examen de 3 preguntas (prueba)';
$gi = grade_item::fetch(['courseid' => $cid, 'itemtype' => 'manual', 'itemname' => $name]);
if (!$gi) {
    $gi = new grade_item(['courseid' => $cid, 'itemtype' => 'manual', 'itemname' => $name, 'gradetype' => GRADE_TYPE_VALUE,
        'grademax' => 5, 'grademin' => 0, 'gradepass' => 3], false);
    $gi->insert('manual');
}
$cfg = config::get($cid);
config::save($cid, ['excludedgi' => array_values(array_unique(array_merge($cfg['excludedgi'], [(int) $gi->id])))]);
if (qexam::get((int) $gi->id)) {
    exit("El examen de 3 preguntas ya tiene notas por pregunta (ítem {$gi->id}).\n");
}
$exam = qexam::configure($cid, (int) $gi->id, qexam::GRADES, 3, [], [
    1 => 'Medidas de dispersión',
    2 => 'Muestreo',
    3 => 'Correlación',
]);
$students = get_role_users($DB->get_field('role', 'id', ['shortname' => 'student']), context_course::instance($cid), false,
    'u.id, u.lastname, u.firstname', 'u.lastname, u.firstname');
mt_srand(3032026);
// La 1 fácil, la 2 difícil, la 3 muy difícil; mucho ruido por tema (cada pregunta, un contenido distinto).
$difficulty = [1 => -0.9, 2 => 0.2, 3 => 0.6];
$changes = [];
$book = [];
foreach ($students as $u) {
    $ability = (mt_rand(0, 1000) / 1000 - 0.5) * 1.6;
    $grades = [];
    foreach ($difficulty as $q => $d) {
        $level = $ability - $d + (mt_rand(0, 1000) / 1000 - 0.5) * 3.0;
        $grades[$q] = $level > 1.0 ? 5 : ($level > 0.2 ? 4 : ($level > -0.6 ? 3 : 2));
        $changes[] = ['userid' => (int) $u->id, 'qnum' => $q, 'value' => (string) $grades[$q]];
    }
    $r = decisiontable::grade(array_values($grades));
    $book[(int) $u->id] = $r && $r['grades'] ? $r['grades'][0] : 3;
}
[$saved, $errors] = qexam::save_scores($exam, $changes, array_fill_keys(array_map(fn($u) => (int) $u->id, $students), true));
foreach ($book as $uid => $g) {
    $gi->update_final_grade($uid, $g, 'import');
}
echo "Examen de 3 preguntas {$gi->id}: $saved notas por pregunta, " . count($errors) . " errores, " . count($book)
    . " notas en el libro.\n";
