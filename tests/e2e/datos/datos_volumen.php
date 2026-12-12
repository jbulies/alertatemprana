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
 * Prueba de volumen de Alerta temprana (datos permanentes del Moodle local; idempotente: si ya existen, no repite).
 * 6 años, 400 estudiantes en partes iguales; brigadas: 2 por año en 1.º-3.º y 4 grupos en 4.º-6.º.
 * Por año: 5-7 asignaturas en marcha (semestre actual) y 5-7 terminadas (curso pasado), con los mismos estudiantes.
 * Notas, actividad en el registro, jefes de año, profesores guía y algunos seguimientos y expedientes en cursos terminados.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define('CLI_SCRIPT', true);
require(getenv('AT_MOODLE_CONFIG') ?: __DIR__ . '/../../../../../config.php');
require_once(__DIR__ . '/comun.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/cohort/lib.php');
core_php_time_limit::raise();
raise_memory_limit(MEMORY_HUGE);

use local_alertatemprana\local\guides;

$t0 = microtime(true);
$say = function (string $m) use ($t0) {
    mtrace(sprintf('[%6.1fs] %s', microtime(true) - $t0, $m));
};
\core\session\manager::set_user(get_admin());
mt_srand(2026);
$gen = new testing_data_generator();
$now = time();

$root = $DB->get_record('course_categories', ['name' => 'Carrera (volumen)']);
if ($root) {
    $say('Los datos de volumen ya existen: no se repiten.');
    exit(0);
}
$root = $gen->create_category(['name' => 'Carrera (volumen)']);

// Profesores: 45 (uno por asignatura en marcha, que también dio la terminada; jefes y guías salen de ellos).
$teachers = [];
for ($i = 1; $i <= 45; $i++) {
    $teachers[] = $gen->create_user(['username' => sprintf('vol_p%02d', $i), 'password' => at_password('AT_TEACHER_PASS'),
        'firstname' => 'Profesor', 'lastname' => sprintf('Volumen %02d', $i), 'email' => sprintf('vol_p%02d@example.com', $i)]);
}
$say('Profesores: ' . count($teachers));

$counts = [67, 67, 67, 67, 66, 66];
$names = ['Primer', 'Segundo', 'Tercer', 'Cuarto', 'Quinto', 'Sexto'];
$n = 0;
$tix = 0;
$stats = ['courses' => 0, 'enrol' => 0, 'grades' => 0, 'logs' => 0];
foreach ($counts as $y => $size) {
    $year = $y + 1;
    $cat = $gen->create_category(['name' => $names[$y] . ' Año (vol)', 'parent' => $root->id]);
    $sem1 = $gen->create_category(['name' => 'Semestre actual', 'parent' => $cat->id]);
    $sem0 = $gen->create_category(['name' => 'Semestre anterior', 'parent' => $cat->id]);
    $ctx = context_coursecat::instance($cat->id);
    $nb = $year <= 3 ? 2 : 4;
    $cohorts = [];
    for ($b = 1; $b <= $nb; $b++) {
        $cname = $year <= 3 ? "Brigada V$year.$b" : "V{$year}to - G$b";
        $cohorts[$b] = (int) $gen->create_cohort(['name' => $cname, 'contextid' => $ctx->id])->id;
    }
    // Estudiantes del año, repartidos por igual entre sus brigadas; un 20 % «flojos».
    $students = [];
    for ($i = 0; $i < $size; $i++) {
        $n++;
        $u = $gen->create_user(['username' => sprintf('vol_e%03d', $n), 'password' => at_password('AT_STUDENT_PASS'),
            'firstname' => 'Estudiante', 'lastname' => sprintf('V%d-%03d', $year, $n), 'email' => sprintf('vol_e%03d@example.com', $n)]);
        cohort_add_member($cohorts[1 + ($i % $nb)], $u->id);
        $students[] = ['u' => $u, 'weak' => mt_rand(1, 100) <= 20, 'b' => 1 + ($i % $nb)];
    }
    $say("Año $year: $size estudiantes en $nb brigadas");

    foreach ([1 => $sem1, 0 => $sem0] as $running => $sem) {
        $ncourses = mt_rand(5, 7);
        for ($c = 1; $c <= $ncourses; $c++) {
            $start = $running ? $now - 60 * DAYSECS : $now - 330 * DAYSECS;
            $end = $running ? $now + 60 * DAYSECS : $now - 200 * DAYSECS;
            $short = sprintf('V%d-%s%d', $year, $running ? 'A' : 'P', $c);
            $course = $gen->create_course(['category' => $sem->id, 'shortname' => $short,
                'fullname' => "Asignatura $short (" . ($running ? 'en marcha' : 'curso pasado') . ')',
                'startdate' => $start, 'enddate' => $end]);
            $stats['courses']++;
            $teacher = $teachers[$tix++ % count($teachers)];
            $gen->enrol_user($teacher->id, $course->id, 'editingteacher', 'manual', $start);
            foreach ($students as $s) {
                $gen->enrol_user($s['u']->id, $course->id, 'student', 'manual', $start);
                $stats['enrol']++;
            }
            // Evaluaciones manuales (escala 0-5, aprueba con 3). En marcha: 6, las 4 primeras calificadas casi a todos,
            // la 5.ª solo a la brigada 1 (se califica por brigadas) y la 6.ª sin calificar. Terminadas: 5 calificadas.
            $nitems = $running ? 6 : 5;
            for ($k = 1; $k <= $nitems; $k++) {
                $gi = $gen->create_grade_item(['courseid' => $course->id, 'itemtype' => 'manual',
                    'itemname' => "Evaluación $k", 'grademax' => 5, 'gradepass' => 3]);
                if ($running && $k === 6) {
                    continue;
                }
                $item = grade_item::fetch(['id' => $gi->id]);
                foreach ($students as $s) {
                    if ($running && $k === 5 && $s['b'] !== 1) {
                        continue;
                    }
                    if (mt_rand(1, 100) <= ($s['weak'] ? 25 : 5)) {
                        continue; // Sin nota.
                    }
                    $grade = $s['weak'] ? mt_rand(2, 3) : mt_rand(3, 5);
                    $item->update_final_grade($s['u']->id, $grade, 'volumen');
                    $stats['grades']++;
                }
            }
            // Actividad en el registro estándar (accesos a la asignatura en distintos días).
            $cctx = context_course::instance($course->id);
            $rows = [];
            $lastaccess = [];
            $span = (int) (min($now, $end) - $start);
            foreach ($students as $s) {
                $days = $s['weak'] ? mt_rand(0, 6) : mt_rand(12, 35);
                for ($d = 0; $d < $days; $d++) {
                    $t = $start + mt_rand(0, max(1, $span));
                    if (!$s['weak'] && $running && $d < 4) {
                        $t = $now - mt_rand(1, 10) * DAYSECS; // Los activos entraron también estos días.
                    }
                    $rows[] = ['eventname' => '\\core\\event\\course_viewed', 'component' => 'core', 'action' => 'viewed',
                        'target' => 'course', 'crud' => 'r', 'edulevel' => 2, 'contextid' => $cctx->id,
                        'contextlevel' => CONTEXT_COURSE, 'contextinstanceid' => $course->id, 'userid' => $s['u']->id,
                        'courseid' => $course->id, 'anonymous' => 0, 'timecreated' => $t, 'origin' => 'web'];
                    $lastaccess[$s['u']->id] = max($lastaccess[$s['u']->id] ?? 0, $t);
                }
            }
            foreach (array_chunk($rows, 2000) as $chunk) {
                $DB->insert_records('logstore_standard_log', $chunk);
            }
            $stats['logs'] += count($rows);
            foreach ($lastaccess as $uid => $t) {
                $DB->insert_record('user_lastaccess', ['userid' => $uid, 'courseid' => $course->id, 'timeaccess' => $t]);
            }
            // Historia en cursos terminados: algunos estudiantes flojos tuvieron seguimiento y expediente.
            if (!$running) {
                foreach ($students as $s) {
                    if ($s['weak'] && mt_rand(1, 100) <= 30) {
                        \local_alertatemprana\local\followups::add((int) $course->id, (int) $s['u']->id, 'resolved',
                            'Seguimiento del curso pasado (volumen).', null, null);
                        if (mt_rand(1, 100) <= 50) {
                            \local_alertatemprana\local\expedientes::save((int) $course->id, (int) $s['u']->id, []);
                        }
                    }
                }
            }
        }
    }
    // Jefe de año y profesores guía (todos vigentes, desde el inicio del semestre).
    guides::assign(guides::ROLE_COORDINATOR, (int) $cat->id, (int) $teachers[($year * 7) % 45]->id, $now - 60 * DAYSECS, 0, false);
    foreach ($cohorts as $b => $cid) {
        guides::assign(guides::ROLE_GUIDE, $cid, (int) $teachers[($year * 7 + $b) % 45]->id, $now - 60 * DAYSECS, 0, false);
    }
    $say("Año $year listo: " . json_encode($stats));
}
$say('Hecho: ' . json_encode($stats));
