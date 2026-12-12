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
 * Cuestionario real de 10 preguntas en Bioestadística con un intento de cada estudiante (datos ficticios), para probar el
 * enlace a las preguntas y el análisis por pregunta. Queda excluido del cálculo de riesgo para no cambiar los demás datos.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define('CLI_SCRIPT', true);
require(getenv('AT_MOODLE_CONFIG') ?: __DIR__ . '/../../../../../config.php');
require_once(__DIR__ . '/comun.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->libdir . '/questionlib.php');

use local_alertatemprana\local\config;
use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;

const NAME = 'Cuestionario de prueba: análisis por pregunta';
$course = $DB->get_record('course', ['shortname' => 'BIO-2026'], '*', MUST_EXIST);
$cid = (int) $course->id;
if ($DB->record_exists('quiz', ['course' => $cid, 'name' => NAME])) {
    exit("Ya existe el cuestionario.\n");
}
\core\session\manager::set_user(get_admin());
$gen = \core\test\phpunit\phpunit_util::get_data_generator();
$qgen = $gen->get_plugin_generator('core_question');
$quiz = $gen->get_plugin_generator('mod_quiz')->create_instance([
    'course' => $cid,
    'name' => NAME,
    'sumgrades' => 10,
    'grade' => 10,
    'preferredbehaviour' => 'deferredfeedback',
]);
$cm = get_coursemodule_from_instance('quiz', $quiz->id, $cid, false, MUST_EXIST);
$cat = $qgen->create_question_category(['contextid' => context_module::instance($cm->id)->id, 'name' => 'Análisis por pregunta']);

// Diez preguntas de dificultad creciente; la 9 discrimina al revés (la aciertan más los que peor van) y la 10 es casi
// imposible, para que el análisis tenga de todo.
$texts = [
    ['truefalse', 'La media aritmética es una medida de tendencia central.', -2.5],
    ['truefalse', 'La desviación estándar nunca puede ser negativa.', -1.8],
    ['multichoice', '¿Qué medida es más robusta frente a valores extremos?', -1.0],
    ['multichoice', '¿Qué gráfico es adecuado para una variable cualitativa nominal?', -0.5],
    ['truefalse', 'En una distribución normal, media, mediana y moda coinciden.', 0.0],
    ['multichoice', '¿Qué prueba compara dos medias de muestras independientes?', 0.4],
    ['multichoice', '¿Qué significa un valor p menor que 0,05?', 0.9],
    ['multichoice', '¿Qué coeficiente mide la relación lineal entre dos variables cuantitativas?', 1.4],
    ['truefalse', 'Un intervalo de confianza del 95 % contiene el parámetro con probabilidad 0,95 una vez calculado.', 0.2],
    ['multichoice', '¿Qué supuesto exige la prueba de chi cuadrado sobre las frecuencias esperadas?', 2.6],
];
$slot = 0;
foreach ($texts as [$type, $text, $unused]) {
    $slot++;
    $q = $qgen->create_question($type, $type === 'multichoice' ? 'one_of_four' : null, [
        'category' => $cat->id,
        'name' => 'P' . $slot,
        'questiontext' => ['text' => '<p>' . $text . '</p>', 'format' => FORMAT_HTML],
    ]);
    quiz_add_quiz_question($q->id, $quiz, 0, 1);
}

// Excluir el cuestionario del cálculo de riesgo de este curso.
$cfg = config::get($cid);
config::save($cid, ['excluded' => array_values(array_unique(array_merge($cfg['excluded'], [(int) $cm->id])))]);

// Un intento por estudiante: acierta con una probabilidad que depende de su capacidad y de la dificultad de la pregunta.
mt_srand(20261129);
$context = context_course::instance($cid);
$students = get_role_users($DB->get_field('role', 'id', ['shortname' => 'student']), $context, false, 'u.id, u.username, u.lastname, u.firstname');
$quizobj = quiz_settings::create($quiz->id);
$now = time();
$n = 0;
foreach ($students as $u) {
    if (mt_rand(1, 100) <= 12) {
        continue; // Algunos no lo hacen.
    }
    $ability = (mt_rand(0, 1000) / 1000 - 0.5) * 4.5;
    $attempt = quiz_prepare_and_start_new_attempt($quizobj, 1, null, false, [], [], (int) $u->id);
    $responses = [];
    foreach ($texts as $i => [$type, $unused, $difficulty]) {
        // La pregunta 9 está mal planteada: la aciertan más quienes menos saben.
        $logit = $i === 8 ? -$ability * 0.9 + 0.1 : $ability - $difficulty;
        $right = mt_rand(0, 1000) / 1000 < 1 / (1 + exp(-1.7 * $logit));
        $responses[$i + 1] = $type === 'truefalse' ? ['answer' => $right ? 1 : 0] : ['answer' => $right ? 'One' : 'Two'];
    }
    $attemptobj = quiz_attempt::create($attempt->id);
    $time = $now - mt_rand(3600, 86400);
    $attemptobj->process_submitted_actions($time, false, $responses);
    $attemptobj->process_submit($time, false);
    $attemptobj->process_grade_submission($time);
    $n++;
}
echo "Cuestionario {$quiz->id} (cm {$cm->id}) con 10 preguntas y $n intentos.\n";
