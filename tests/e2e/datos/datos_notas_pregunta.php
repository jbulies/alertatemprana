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
 * Exámenes manuales con notas por pregunta en Bioestadística (datos ficticios), excluidos del cálculo de riesgo:
 * - «Examen final escrito (prueba)»: 5 preguntas de 2 a 5 con las notas ya introducidas y la nota del libro sacada de la
 *   tabla de decisiones (con dos errores de tecleo a propósito, dos estudiantes a medias y algunos sin presentarse).
 * - «Examen parcial (prueba de planilla)»: sin configurar, para probar la planilla en el navegador.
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

$items = [];
foreach (['Examen final escrito (prueba)', 'Examen parcial (prueba de planilla)'] as $name) {
    $gi = grade_item::fetch(['courseid' => $cid, 'itemtype' => 'manual', 'itemname' => $name]);
    if (!$gi) {
        $gi = new grade_item(['courseid' => $cid, 'itemtype' => 'manual', 'itemname' => $name, 'gradetype' => GRADE_TYPE_VALUE,
            'grademax' => 5, 'grademin' => 0, 'gradepass' => 3], false);
        $gi->insert('manual');
    }
    $items[] = $gi;
}
$cfg = config::get($cid);
config::save($cid, ['excludedgi' => array_values(array_unique(array_merge($cfg['excludedgi'],
    array_map(fn($g) => (int) $g->id, $items))))]);

$final = $items[0];
if (qexam::get((int) $final->id)) {
    exit("El examen final ya tiene notas por pregunta.\n");
}
$exam = qexam::configure($cid, (int) $final->id, qexam::GRADES, 5, [], [
    1 => 'Estadística descriptiva',
    2 => 'Probabilidad',
    3 => 'Distribución normal',
    4 => 'Pruebas de hipótesis',
    5 => 'Medidas de tendencia central',
]);
$students = get_role_users($DB->get_field('role', 'id', ['shortname' => 'student']), context_course::instance($cid), false,
    'u.id, u.lastname, u.firstname', 'u.lastname, u.firstname');
mt_srand(5052026);
// Dificultad de cada pregunta (más alta, más difícil). La 4 está mal planteada: discrimina al revés. La 5 es muy fácil.
$difficulty = [1 => -0.3, 2 => 0.5, 3 => 0.1, 4 => 0.0, 5 => -1.6];
$changes = [];
$book = [];
$n = 0;
$partial = 0;
foreach ($students as $u) {
    $n++;
    if ($n % 11 === 0) {
        continue; // No se presentó.
    }
    $ability = (mt_rand(0, 1000) / 1000 - 0.5) * 3.2;
    $grades = [];
    foreach ($difficulty as $q => $d) {
        $level = ($q === 4 ? -0.8 * $ability : $ability) - $d + (mt_rand(0, 1000) / 1000 - 0.5) * 1.4;
        $grades[$q] = $level > 1.0 ? 5 : ($level > 0.2 ? 4 : ($level > -0.6 ? 3 : 2));
    }
    $missing = ($partial < 2 && $n % 7 === 3) ? 5 : 0;
    if ($missing) {
        $partial++;
    }
    foreach ($grades as $q => $g) {
        if ($q !== $missing) {
            $changes[] = ['userid' => (int) $u->id, 'qnum' => $q, 'value' => (string) $g];
        }
    }
    $r = decisiontable::grade(array_values($grades));
    $grade = $r && $r['grades'] ? $r['grades'][0] : 3;
    $book[(int) $u->id] = $grade;
}
// Dos errores de tecleo en el libro.
$typos = 0;
foreach ($book as $uid => $g) {
    if ($typos < 2 && $g >= 3) {
        $book[$uid] = $g === 5 ? 4 : $g + 1;
        $typos++;
    }
}
[$saved, $errors] = qexam::save_scores($exam, $changes, array_fill_keys(array_map(fn($u) => (int) $u->id, $students), true));
foreach ($book as $uid => $g) {
    $final->update_final_grade($uid, $g, 'import');
}
echo "Examen final {$final->id}: $saved notas por pregunta, " . count($errors) . " errores, " . count($book)
    . " notas en el libro ($partial a medias, $typos errores de tecleo). Parcial: {$items[1]->id}.\n";
