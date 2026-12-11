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
 * Cuestionario con preguntas aleatorias en Bioestadística (datos ficticios): 2 preguntas fijas y 4 posiciones al azar de
 * un banco de 16. Un intento por estudiante. Excluido del cálculo de riesgo. Sirve para probar el análisis por banco.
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

use core_question\local\bank\condition;
use local_alertatemprana\local\config;
use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;

const NAME = 'Cuestionario de prueba: preguntas aleatorias';
$course = $DB->get_record('course', ['shortname' => 'BIO-2026'], '*', MUST_EXIST);
$cid = (int) $course->id;
if ($DB->record_exists('quiz', ['course' => $cid, 'name' => NAME])) {
    exit("Ya existe el cuestionario.\n");
}
\core\session\manager::set_user(get_admin());
$gen = \core\test\phpunit\phpunit_util::get_data_generator();
$qgen = $gen->get_plugin_generator('core_question');
$quiz = $gen->get_plugin_generator('mod_quiz')->create_instance(['course' => $cid, 'name' => NAME, 'sumgrades' => 6,
    'grade' => 10, 'preferredbehaviour' => 'deferredfeedback']);
$cm = get_coursemodule_from_instance('quiz', $quiz->id, $cid, false, MUST_EXIST);
$ctxid = context_module::instance($cm->id)->id;

// Dos preguntas fijas.
$fixedcat = $qgen->create_question_category(['contextid' => $ctxid, 'name' => 'Fijas']);
$difficulty = [];
foreach (['La moda es el valor más frecuente.' => -1.5, 'El rango es la diferencia entre el máximo y el mínimo.' => -0.5]
        as $text => $d) {
    $q = $qgen->create_question('truefalse', null, ['category' => $fixedcat->id, 'name' => 'Fija: ' . substr($text, 0, 20),
        'questiontext' => ['text' => '<p>' . $text . '</p>', 'format' => FORMAT_HTML]]);
    quiz_add_quiz_question($q->id, $quiz, 0, 1);
    $difficulty[(int) $q->id] = $d;
}
// Banco de 16: dificultad variada; «Banco 13» está mal planteada (la aciertan más los que menos saben); «Banco 16», casi
// imposible.
$bankcat = $qgen->create_question_category(['contextid' => $ctxid, 'name' => 'Banco de inferencia']);
$temas = ['intervalo de confianza', 'error tipo I', 'error tipo II', 'potencia', 'valor p', 'nivel de significación',
    'hipótesis nula', 'muestreo aleatorio', 'tamaño de muestra', 'prueba t', 'chi cuadrado', 'correlación',
    'regresión lineal', 'odds ratio', 'riesgo relativo', 'supervivencia'];
foreach ($temas as $i => $tema) {
    $n = $i + 1;
    $q = $qgen->create_question('truefalse', null, ['category' => $bankcat->id, 'name' => sprintf('Banco %02d: %s', $n, $tema),
        'questiontext' => ['text' => "<p>Afirmación sobre $tema (pregunta $n del banco).</p>", 'format' => FORMAT_HTML]]);
    $difficulty[(int) $q->id] = $n === 13 ? 'mala' : ($n === 16 ? 3.0 : -1.4 + 0.2 * $n);
}
$filter = ['filter' => ['category' => ['jointype' => condition::JOINTYPE_DEFAULT, 'values' => [$bankcat->id],
    'filteroptions' => ['includesubcategories' => false]]]];
$quizobj = quiz_settings::create($quiz->id);
$quizobj->get_structure()->add_random_questions(0, 4, $filter);
$quizobj->get_grade_calculator()->recompute_quiz_sumgrades();

$cfg = config::get($cid);
config::save($cid, ['excluded' => array_values(array_unique(array_merge($cfg['excluded'], [(int) $cm->id])))]);

mt_srand(20261130);
$students = get_role_users($DB->get_field('role', 'id', ['shortname' => 'student']), context_course::instance($cid), false,
    'u.id, u.lastname, u.firstname');
$quizobj = quiz_settings::create($quiz->id);
$now = time();
$n = 0;
foreach ($students as $u) {
    $ability = (mt_rand(0, 1000) / 1000 - 0.5) * 4;
    $attempt = quiz_prepare_and_start_new_attempt($quizobj, 1, null, false, [], [], (int) $u->id);
    $attemptobj = quiz_attempt::create($attempt->id);
    $responses = [];
    foreach ($attemptobj->get_slots() as $slot) {
        $qid = (int) $attemptobj->get_question_attempt($slot)->get_question_id();
        $d = $difficulty[$qid] ?? 0.0;
        $logit = $d === 'mala' ? -0.9 * $ability : $ability - $d;
        $right = mt_rand(0, 1000) / 1000 < 1 / (1 + exp(-1.7 * $logit));
        $responses[$slot] = ['answer' => $right ? 1 : 0];
    }
    $time = $now - mt_rand(3600, 86400);
    $attemptobj->process_submitted_actions($time, false, $responses);
    $attemptobj->process_submit($time, false);
    $attemptobj->process_grade_submission($time);
    $n++;
}
echo "Cuestionario {$quiz->id} (cm {$cm->id}): 2 fijas + 4 aleatorias de 16, $n intentos.\n";
