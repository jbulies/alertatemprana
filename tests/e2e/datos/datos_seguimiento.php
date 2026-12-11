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
 * Seguimientos, expedientes, medidas y un descarte de ejemplo en Bioestadística (datos ficticios).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define('CLI_SCRIPT', true);
require(getenv('AT_MOODLE_CONFIG') ?: __DIR__ . '/../../../../../config.php');
require_once(__DIR__ . '/comun.php');

use local_alertatemprana\local\config;
use local_alertatemprana\local\dismissals;
use local_alertatemprana\local\expedientes;
use local_alertatemprana\local\followups;

$course = $DB->get_record('course', ['shortname' => 'BIO-2026'], '*', MUST_EXIST);
$cid = (int) $course->id;
if ($DB->record_exists('local_alertatemprana_fup', ['courseid' => $cid])) {
    exit("Ya hay seguimientos.\n");
}
\core\session\manager::set_user($DB->get_record('user', ['username' => 'profesor'], '*', MUST_EXIST));
$cfg = config::get($cid);
$today = usergetmidnight(time());
$snap = $DB->get_records('local_alertatemprana_snap', ['courseid' => $cid, 'snapdate' => $today], 'score DESC', 'userid, score, level');
$reds = array_values(array_filter($snap, fn($s) => (int) $s->level === 3));
$ambers = array_values(array_filter($snap, fn($s) => (int) $s->level === 2));

$notes = [
    'Conversé con el estudiante: refiere dificultades de conexión y problemas familiares. Se acuerda consulta docente.',
    'Se envió mensaje y se citó a consulta. Se comprometió a ponerse al día con los cuestionarios.',
    'Sin respuesta al mensaje. Se informa al profesor guía de la brigada.',
    'Mejoró la participación en la última semana. Se mantiene en observación.',
];
foreach (array_slice($reds, 0, 4) as $k => $s) {
    $uid = (int) $s->userid;
    $status = ['contacted', 'contacted', 'pending', 'monitoring'][$k];
    $next = [$today + 3 * DAYSECS, $today - 2 * DAYSECS, 0, $today + 7 * DAYSECS][$k];
    $id = followups::add($cid, $uid, $status, $notes[$k], (float) $s->score, (int) $s->level, $k < 2, $next);
    $DB->set_field('local_alertatemprana_fup', 'timecreated', time() - (6 - $k) * DAYSECS, ['id' => $id]);
    if ($k < 3) {
        expedientes::save($cid, $uid, ['datemade' => time() - (5 - $k) * DAYSECS, 'number' => (string) (10 + $k * 7),
            'abs_total' => 12 + 4 * $k, 'abs_unjust' => 6 + 2 * $k, 'abs_conf' => 4, 'abs_practice' => 4 + 2 * $k, 'abs_seminar' => 4 + 2 * $k,
            'notes' => 'Estudiante con bajo rendimiento y asistencia irregular.'] + expedientes::suggest($course, $cfg, $uid));
        expedientes::save_measure($cid, $uid, ['mtype' => 'consult', 'measure' => 'Consulta docente individual sobre pruebas de hipótesis',
            'duedate' => $today - 4 * DAYSECS, 'outcome' => 'passed', 'result' => 'Asistió', 'progress' => 'advance',
            'assessment' => 'Muestra mejor comprensión de los contenidos.']);
        expedientes::save_measure($cid, $uid, ['mtype' => 'retest', 'measure' => 'Encuentro comprobatorio del tema 7',
            'duedate' => $today + ($k === 1 ? -1 : 5) * DAYSECS, 'outcome' => 'pending']);
    }
}
if ($ambers) {
    $s = $ambers[0];
    dismissals::add($cid, (int) $s->userid, 'medical', 'Certificado médico por 10 días.', $today + 10 * DAYSECS, (float) $s->score, (int) $s->level);
}
\cache::make('local_alertatemprana', 'results')->purge();
echo 'Seguimientos: ' . $DB->count_records('local_alertatemprana_fup', ['courseid' => $cid]) . ', expedientes: '
    . $DB->count_records('local_alertatemprana_exp', ['courseid' => $cid]) . ', medidas: ' . $DB->count_records('local_alertatemprana_med', ['courseid' => $cid])
    . ', descartes: ' . $DB->count_records('local_alertatemprana_dis', ['courseid' => $cid]) . PHP_EOL;
