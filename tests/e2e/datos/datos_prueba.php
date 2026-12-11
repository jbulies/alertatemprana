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
 * Datos de prueba ficticios para Alerta temprana: cursos, estudiantes con distintos perfiles, actividades,
 * calificaciones, entregas, foros, registros de actividad e instantáneas históricas.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define('CLI_SCRIPT', true);
require(getenv('AT_MOODLE_CONFIG') ?: __DIR__ . '/../../../../../config.php');
require_once(__DIR__ . '/comun.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/mod/quiz/lib.php');

core_php_time_limit::raise();
raise_memory_limit(MEMORY_HUGE);
\core\session\manager::set_user(get_admin());
mt_srand(2026);

$gen = new testing_data_generator();
$now = time();
$today = usergetmidnight($now);
$WEEK = WEEKSECS;
$DAY = DAYSECS;

function rnd(float $a, float $b): float {
    return $a + ($b - $a) * mt_rand() / mt_getrandmax();
}
function gauss(float $mu, float $sd): float {
    $u = max(1e-9, mt_rand() / mt_getrandmax());
    $v = mt_rand() / mt_getrandmax();
    return $mu + $sd * sqrt(-2 * log($u)) * cos(2 * M_PI * $v);
}
function clamp(float $x, float $a, float $b): float {
    return max($a, min($b, $x));
}
function nota5(float $pct): int {
    return $pct >= 90 ? 5 : ($pct >= 75 ? 4 : ($pct >= 60 ? 3 : 2));
}

// ---------------------------------------------------------------- Usuarios.
$nombres = ['Ana', 'Carlos', 'María', 'José', 'Luis', 'Carmen', 'Pedro', 'Rosa', 'Juan', 'Elena', 'Miguel', 'Laura',
    'Francisco', 'Isabel', 'Antonio', 'Lucía', 'Manuel', 'Teresa', 'Diego', 'Patricia', 'Rafael', 'Sofía', 'Andrés',
    'Beatriz', 'Esteban', 'Marta', 'Pablo', 'Clara', 'Ernesto', 'Nadia', 'Salvador', 'Mercedes', 'Fausto', 'Pilar'];
$apellidos = ['Nguema', 'Obama', 'Mba', 'Ondo', 'Esono', 'Nsue', 'Ela', 'Mangue', 'Abeso', 'Bikoro', 'Pérez', 'González',
    'Rodríguez', 'Fernández', 'López', 'Martínez', 'Sánchez', 'Ramírez', 'Torres', 'Díaz', 'Castillo', 'Herrera', 'Nchama', 'Eyang'];

$teacher = $DB->get_record('user', ['username' => 'profesor']) ?: $gen->create_user([
    'username' => 'profesor', 'password' => at_password('AT_TEACHER_PASS'), 'firstname' => 'Pepe', 'lastname' => 'Profesor (ficticio)',
    'email' => 'profesor@example.com', 'lang' => 'es',
]);

$students = [];
for ($i = 1; $i <= 32; $i++) {
    $username = sprintf('est%02d', $i);
    $u = $DB->get_record('user', ['username' => $username]);
    if (!$u) {
        $u = $gen->create_user([
            'username' => $username, 'password' => at_password('AT_STUDENT_PASS'),
            'firstname' => $nombres[($i * 7) % count($nombres)],
            'lastname' => $apellidos[($i * 5) % count($apellidos)] . ' ' . $apellidos[($i * 11 + 3) % count($apellidos)],
            'email' => $username . '@example.com', 'idnumber' => sprintf('2026%04d', $i), 'lang' => 'es',
        ]);
    }
    // Perfil: 1-20 buenos, 21-26 intermedios, 27-32 en riesgo (4 dejan el curso).
    if ($i <= 20) {
        $p = ['a' => rnd(0.72, 0.96), 'e' => rnd(0.55, 0.85), 'drop' => 99];
    } else if ($i <= 26) {
        $p = ['a' => rnd(0.55, 0.70), 'e' => rnd(0.28, 0.45), 'drop' => 99];
    } else {
        $p = ['a' => rnd(0.30, 0.52), 'e' => rnd(0.18, 0.35), 'drop' => $i <= 30 ? mt_rand(5, 7) : 99];
    }
    $students[$i] = ['user' => $u, 'p' => $p];
}

$category = $DB->get_record('course_categories', ['name' => 'Facultad de Medicina']) ?: $gen->create_category(['name' => 'Facultad de Medicina']);

/**
 * Crea un curso completo con actividad simulada.
 */
function crear_curso(array $def, array $students, $teacher, $category): \stdClass {
    global $DB, $gen, $now, $WEEK, $DAY;
    if ($c = $DB->get_record('course', ['shortname' => $def['shortname']])) {
        echo "Ya existe {$def['shortname']}\n";
        return $c;
    }
    $start = $def['start'];
    $course = $gen->create_course([
        'fullname' => $def['fullname'], 'shortname' => $def['shortname'], 'category' => $category->id,
        'startdate' => $start, 'enddate' => $def['end'], 'format' => 'weeks', 'numsections' => $def['weeks'],
        'summary' => 'Curso de prueba con datos ficticios.',
    ]);
    $cid = (int) $course->id;
    $ctx = context_course::instance($cid);
    $gen->enrol_user($teacher->id, $cid, 'editingteacher');

    $groups = [];
    foreach (['Brigada 1', 'Brigada 2'] as $g) {
        $groups[] = $gen->create_group(['courseid' => $cid, 'name' => $g]);
    }
    $members = [];
    $k = 0;
    foreach ($def['students'] as $i) {
        $s = $students[$i];
        $gen->enrol_user($s['user']->id, $cid, 'student', 'manual', $start - 3 * $DAY);
        $gen->create_group_member(['groupid' => $groups[$k % 2]->id, 'userid' => $s['user']->id]);
        $members[$i] = $s;
        $k++;
    }

    $events = [];    // Momentos de actividad de cada usuario (para el log).
    $gradetimes = []; // itemid => userid => momento.
    $elapsedweeks = (int) floor(($now - $start) / $WEEK);

    // Cuestionarios.
    foreach ($def['quizzes'] as $n => $w) {
        $close = $start + $w * $WEEK - $DAY + 20 * HOURSECS;
        $quiz = $gen->create_module('quiz', [
            'course' => $cid, 'name' => 'Cuestionario ' . ($n + 1) . ': ' . $def['topics'][$n % count($def['topics'])],
            'section' => $w, 'timeopen' => $close - 6 * $DAY, 'timeclose' => $close, 'grade' => 5, 'gradepass' => 3,
        ]);
        $DB->set_field('quiz', 'sumgrades', 10, ['id' => $quiz->id]);
        $gi = grade_item::fetch(['courseid' => $cid, 'itemtype' => 'mod', 'itemmodule' => 'quiz', 'iteminstance' => $quiz->id, 'itemnumber' => 0]);
        if ($close > $now) {
            continue;
        }
        foreach ($members as $i => $s) {
            $p = $s['p'];
            if ($w > $p['drop'] || rnd(0, 1) > 0.35 + $p['e']) {
                continue; // No lo hizo.
            }
            $pct = clamp(gauss($p['a'] * 100, 12), 5, 100);
            $finish = (int) ($close - rnd(0.2, 5.5) * $DAY);
            $uid = (int) $s['user']->id;
            static $unique = 900000;
            $unique++;
            $DB->insert_record('quiz_attempts', (object) [
                'quiz' => $quiz->id, 'userid' => $uid, 'attempt' => 1, 'uniqueid' => $unique, 'layout' => '',
                'currentpage' => 0, 'preview' => 0, 'state' => 'finished', 'timestart' => $finish - 1800,
                'timefinish' => $finish, 'timemodified' => $finish, 'timemodifiedoffline' => 0, 'sumgrades' => round($pct / 10, 2),
            ]);
            $DB->insert_record('quiz_grades', (object) ['quiz' => $quiz->id, 'userid' => $uid, 'grade' => round($pct / 20, 2), 'timemodified' => $finish]);
            $gi->update_raw_grade($uid, round($pct / 20, 2), 'mod/quiz');
            $gradetimes[$gi->id][$uid] = $finish;
            $events[$uid][] = $finish;
        }
    }

    // Tareas con entrega en línea.
    foreach ($def['assigns'] as $n => $w) {
        $due = $start + $w * $WEEK - 2 * $DAY + 23 * HOURSECS;
        $assign = $gen->create_module('assign', [
            'course' => $cid, 'name' => 'Tarea ' . ($n + 1) . ': informe práctico', 'section' => $w, 'duedate' => $due,
            'allowsubmissionsfromdate' => $due - 10 * $DAY, 'assignsubmission_onlinetext_enabled' => 1, 'grade' => 5, 'gradepass' => 3,
        ]);
        $gi = grade_item::fetch(['courseid' => $cid, 'itemtype' => 'mod', 'itemmodule' => 'assign', 'iteminstance' => $assign->id, 'itemnumber' => 0]);
        if ($due > $now) {
            continue;
        }
        foreach ($members as $i => $s) {
            $p = $s['p'];
            $uid = (int) $s['user']->id;
            if ($w > $p['drop'] || rnd(0, 1) > 0.25 + $p['e']) {
                continue; // No entregó.
            }
            $late = rnd(0, 1) > 0.6 + $p['e'] * 0.5;
            $t = (int) ($late ? $due + rnd(0.3, 3) * $DAY : $due - rnd(0.2, 4) * $DAY);
            if ($t > $now) {
                continue;
            }
            $DB->insert_record('assign_submission', (object) [
                'assignment' => $assign->id, 'userid' => $uid, 'timecreated' => $t - 3600, 'timemodified' => $t,
                'status' => 'submitted', 'groupid' => 0, 'attemptnumber' => 0, 'latest' => 1,
            ]);
            $events[$uid][] = $t;
            $gt = (int) min($now - HOURSECS, $t + rnd(1, 4) * $DAY);
            $gi->update_raw_grade($uid, nota5(clamp(gauss($p['a'] * 100, 10), 0, 100)), 'mod/assign');
            $gradetimes[$gi->id][$uid] = $gt;
        }
    }

    // Evaluaciones manuales (clases presenciales).
    foreach ($def['manual'] as $n => [$name, $w]) {
        $item = new grade_item(['courseid' => $cid, 'itemtype' => 'manual', 'itemname' => $name, 'gradetype' => GRADE_TYPE_VALUE,
            'grademax' => 5, 'grademin' => 0, 'gradepass' => 3], false);
        $item->insert('manual');
        $t = $start + $w * $WEEK - 3 * $DAY + 10 * HOURSECS;
        if ($t > $now) {
            continue;
        }
        foreach ($members as $i => $s) {
            $p = $s['p'];
            $uid = (int) $s['user']->id;
            if ($w > $p['drop'] + 1) {
                $grade = 2; // Ausente a la evaluación presencial.
            } else {
                $grade = nota5(clamp(gauss($p['a'] * 100, 12), 0, 100));
            }
            $item->update_final_grade($uid, $grade, 'manual');
            $gradetimes[$item->id][$uid] = $t;
        }
    }

    // Foro de debate.
    $forum = $gen->create_module('forum', ['course' => $cid, 'name' => 'Foro de dudas', 'section' => 0]);
    $fg = $gen->get_plugin_generator('mod_forum');
    $disc = $fg->create_discussion(['course' => $cid, 'forum' => $forum->id, 'userid' => $teacher->id,
        'name' => 'Dudas de la semana', 'message' => 'Escriban aquí sus dudas.', 'timemodified' => $start + $DAY]);
    foreach ($members as $i => $s) {
        $p = $s['p'];
        $uid = (int) $s['user']->id;
        $nposts = (int) round($p['e'] * 6 * rnd(0.5, 1.3));
        for ($j = 0; $j < $nposts; $j++) {
            $t = (int) ($start + rnd(0.05, 1) * (min($now, $start + $p['drop'] * $WEEK) - $start));
            $fg->create_post(['discussion' => $disc->id, 'parent' => $disc->firstpost, 'userid' => $uid,
                'message' => 'Consulta sobre el tema.', 'created' => $t, 'modified' => $t]);
            $events[$uid][] = $t;
        }
    }

    grade_regrade_final_grades($cid);
    // Fechas reales de cada calificación.
    foreach ($gradetimes as $itemid => $byuser) {
        foreach ($byuser as $uid => $t) {
            $DB->execute('UPDATE {grade_grades} SET timecreated = ?, timemodified = ? WHERE itemid = ? AND userid = ?', [$t, $t, $itemid, $uid]);
        }
    }

    // Registro de actividad (días con accesos).
    $rows = [];
    $lastaccess = [];
    $endact = min($now, $def['end']);
    foreach ($members as $i => $s) {
        $p = $s['p'];
        $uid = (int) $s['user']->id;
        $stop = min($endact, $start + $p['drop'] * $WEEK);
        $times = $events[$uid] ?? [];
        for ($d = $start; $d < $stop; $d += $DAY) {
            if (rnd(0, 1) < $p['e'] * 0.75) {
                $n = mt_rand(1, 4);
                for ($j = 0; $j < $n; $j++) {
                    $times[] = (int) ($d + rnd(8, 22) * HOURSECS);
                }
            }
        }
        foreach ($times as $t) {
            if ($t > $now || $t < $start) {
                continue;
            }
            $rows[] = [
                'eventname' => '\\core\\event\\course_viewed', 'component' => 'core', 'action' => 'viewed', 'target' => 'course',
                'objecttable' => null, 'objectid' => null, 'crud' => 'r', 'edulevel' => 2, 'contextid' => $ctx->id,
                'contextlevel' => CONTEXT_COURSE, 'contextinstanceid' => $cid, 'userid' => $uid, 'courseid' => $cid,
                'relateduserid' => null, 'anonymous' => 0, 'other' => 'N;', 'timecreated' => $t, 'origin' => 'web',
                'ip' => '127.0.0.1', 'realuserid' => null,
            ];
            $lastaccess[$uid] = max($lastaccess[$uid] ?? 0, $t);
        }
    }
    foreach (array_chunk($rows, 1000) as $chunk) {
        $DB->insert_records('logstore_standard_log', $chunk);
    }
    foreach ($lastaccess as $uid => $t) {
        $DB->delete_records('user_lastaccess', ['userid' => $uid, 'courseid' => $cid]);
        $DB->insert_record('user_lastaccess', (object) ['userid' => $uid, 'courseid' => $cid, 'timeaccess' => $t]);
        if ($t > (int) $DB->get_field('user', 'lastaccess', ['id' => $uid])) {
            $DB->update_record('user', (object) ['id' => $uid, 'lastaccess' => $t, 'currentlogin' => $t, 'lastlogin' => $t]);
        }
    }
    echo "Curso {$def['shortname']} (id {$cid}): " . count($members) . ' estudiantes, ' . count($rows) . " registros de actividad\n";
    return $course;
}

$bio = crear_curso([
    'fullname' => 'Bioestadística', 'shortname' => 'BIO-2026', 'weeks' => 16,
    'start' => usergetmidnight($now - 10 * $WEEK - 2 * $DAY), 'end' => usergetmidnight($now + 6 * $WEEK),
    'students' => range(1, 32),
    'topics' => ['Estadística descriptiva', 'Medidas de tendencia central', 'Dispersión', 'Probabilidad', 'Distribución normal',
        'Muestreo', 'Estimación', 'Pruebas de hipótesis', 'Chi cuadrado', 'Correlación y regresión', 'Análisis de supervivencia', 'Repaso'],
    'quizzes' => [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 12, 14],
    'assigns' => [3, 6, 9, 13],
    'manual' => [['Seminario 1', 2], ['Seminario 2', 4], ['Clase práctica 1', 5], ['Seminario 3', 7], ['Clase práctica 2', 9], ['Seminario 4', 11], ['Prueba parcial', 8]],
], $students, $teacher, $category);

$met = crear_curso([
    'fullname' => 'Metodología de la Investigación', 'shortname' => 'MET-2026', 'weeks' => 14,
    'start' => usergetmidnight($now - 7 * $WEEK), 'end' => usergetmidnight($now + 7 * $WEEK),
    'students' => array_merge(range(1, 12), range(21, 32)),
    'topics' => ['El problema científico', 'Objetivos e hipótesis', 'Diseños de investigación', 'Revisión bibliográfica', 'Ética', 'Protocolo'],
    'quizzes' => [1, 3, 5, 7, 9],
    'assigns' => [4, 8],
    'manual' => [['Seminario 1', 3], ['Taller de protocolo', 6], ['Seminario 2', 9]],
], $students, $teacher, $category);

$inf = crear_curso([
    'fullname' => 'Informática Médica (curso terminado)', 'shortname' => 'INF-2026', 'weeks' => 10,
    'start' => usergetmidnight($now - 22 * $WEEK), 'end' => usergetmidnight($now - 10 * $WEEK),
    'students' => range(5, 24),
    'topics' => ['Ofimática', 'Bases de datos', 'Búsqueda bibliográfica', 'Estadística con software'],
    'quizzes' => [2, 4, 6, 8],
    'assigns' => [5],
    'manual' => [['Práctica de laboratorio', 7]],
], $students, $teacher, $category);

// ---------------------------------------------------------------- Instantáneas históricas (una por semana).
use local_alertatemprana\local\calculator;
use local_alertatemprana\local\config;
foreach ([$bio, $met] as $course) {
    $cid = (int) $course->id;
    if ($DB->record_exists('local_alertatemprana_snap', ['courseid' => $cid])) {
        continue;
    }
    $cfg = config::get($cid);
    for ($k = 6; $k >= 1; $k--) {
        $asof = $now - $k * $WEEK;
        if ($asof < $course->startdate + 2 * $WEEK) {
            continue;
        }
        $res = calculator::compute($course, $cfg, $asof);
        $day = usergetmidnight($asof);
        foreach ($res['users'] as $uid => $r) {
            $points = [];
            foreach ($r['components'] as $key => $comp) {
                $points[$key] = $comp['points'];
            }
            $DB->insert_record('local_alertatemprana_snap', (object) ['courseid' => $cid, 'userid' => $uid, 'snapdate' => $day,
                'score' => $r['score'], 'level' => $r['level'], 'components' => json_encode($points), 'timecreated' => $asof]);
        }
    }
    \local_alertatemprana\local\snapshots::take(get_course($cid), false);
    $levels = $DB->get_records_sql_menu('SELECT level, COUNT(1) FROM {local_alertatemprana_snap} WHERE courseid = ? AND snapdate = ? GROUP BY level', [$cid, $today]);
    echo "Instantáneas de {$course->shortname}: niveles hoy " . json_encode($levels) . "\n";
}
purge_all_caches();
echo "LISTO\n";
