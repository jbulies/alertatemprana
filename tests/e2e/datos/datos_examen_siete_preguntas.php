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
 * Dato de prueba permanente (0.17.7): «Examen de 7 preguntas (prueba)» en Bioestadística (curso 2), ítem 555 en la
 * instalación local. Solo añade; si ya existe, no hace nada.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define('CLI_SCRIPT', true);
require(getenv('AT_MOODLE_CONFIG') ?: __DIR__ . '/../../../../../config.php');
require_once(__DIR__ . '/comun.php');
require_once($CFG->libdir . '/gradelib.php');
use local_alertatemprana\local\qexam;
use local_alertatemprana\local\decisiontable;
global $DB;
\core\session\manager::set_user(get_admin());
$name = 'Examen de 7 preguntas (prueba)';
if ($DB->record_exists('grade_items', ['courseid' => 2, 'itemname' => $name])) {
    die("ya existe\n");
}
$gi = new grade_item(['courseid' => 2, 'itemtype' => 'manual', 'itemname' => $name, 'gradetype' => GRADE_TYPE_VALUE,
    'grademax' => 5, 'grademin' => 0, 'gradepass' => 3], false);
$gi->insert('local_alertatemprana');
$users = array_map('intval', $DB->get_fieldset_select('grade_grades', 'userid', 'itemid = 554'));
$names = [1 => 'Estadística descriptiva', 2 => 'Probabilidad', 3 => 'Distribución normal', 4 => 'Muestreo',
    5 => 'Pruebas de hipótesis', 6 => 'Correlación y regresión', 7 => 'Interpretación de un estudio'];
$exam = qexam::configure(2, (int) $gi->id, qexam::GRADES, 7, array_fill(1, 7, 5), $names);
mt_srand(7);
$gauss = function() { $u = max(1e-9, mt_rand() / mt_getrandmax()); $v = mt_rand() / mt_getrandmax();
    return sqrt(-2 * log($u)) * cos(2 * M_PI * $v); };
// Dificultad (desplazamiento) y peso de la habilidad de cada pregunta; la 7 casi no depende de la habilidad.
$shift = [1 => 0.6, 2 => 0.0, 3 => -0.3, 4 => 0.2, 5 => -0.6, 6 => -0.1, 7 => 0.3];
$load = [1 => 0.8, 2 => 0.9, 3 => 0.8, 4 => 0.7, 5 => 0.9, 6 => 0.8, 7 => 0.1];
$changes = [];
$book = [];
foreach ($users as $uid) {
    $theta = $gauss();
    $gr = [];
    for ($q = 1; $q <= 7; $q++) {
        $g = (int) max(2, min(5, round(3.5 + $shift[$q] + $load[$q] * $theta + 0.7 * $gauss())));
        $gr[] = $g;
        $changes[] = ['userid' => $uid, 'qnum' => $q, 'value' => (string) $g];
    }
    $t = decisiontable::grade($gr);
    $book[$uid] = $t && $t['grades'] ? $t['grades'][0] : (int) round(array_sum($gr) / 7);
}
[$saved, $errors] = qexam::save_scores($exam, $changes, $users);
foreach ($book as $uid => $g) {
    $gi->update_final_grade($uid, $g, 'local_alertatemprana');
}
echo "item {$gi->id} exam {$exam->id} saved $saved errors " . count($errors) . "\n";
