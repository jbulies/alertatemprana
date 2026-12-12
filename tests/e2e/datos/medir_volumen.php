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
 * Mide tiempo, consultas y memoria de las operaciones pesadas de Alerta temprana con los datos de volumen.
 * Uso: php medir_volumen.php [operación...]  (sin argumentos: todas). Cada una en frío (caché vacía) y en caliente.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define('CLI_SCRIPT', true);
require(getenv('AT_MOODLE_CONFIG') ?: __DIR__ . '/../../../../../config.php');
require_once(__DIR__ . '/comun.php');
core_php_time_limit::raise();
raise_memory_limit(MEMORY_HUGE);

use local_alertatemprana\local\{brigades, calculator, digest, guidereports, guides, guideviews, views};

$only = array_slice($argv, 1);
$cache = \cache::make('local_alertatemprana', 'results');
$cold = function () use ($cache) {
    $cache->purge();
    \cache::make('local_alertatemprana', 'pastresults')->purge();
    brigades::reset();
};
$measure = function (string $name, callable $fn) {
    global $DB;
    gc_collect_cycles();
    $q0 = $DB->perf_get_queries();
    $m0 = memory_get_usage();
    $t = microtime(true);
    $fn();
    $secs = microtime(true) - $t;
    printf("%-58s %7.2f s %7d consultas %7.1f MB\n", $name, $secs, $DB->perf_get_queries() - $q0,
        (memory_get_peak_usage() - $m0) / 1048576);
};
$want = fn($k) => !$only || in_array($k, $only, true);

$admin = get_admin();
\core\session\manager::set_user($admin);
$root = $DB->get_record('course_categories', ['name' => 'Carrera (volumen)'], '*', MUST_EXIST);
$year1 = $DB->get_record('course_categories', ['name' => 'Primer Año (vol)'], '*', MUST_EXIST);
$course = $DB->get_record('course', ['shortname' => 'V1-A1'], '*', MUST_EXIST);
$coord = $DB->get_record(guides::TABLE, ['role' => 'coordinator', 'categoryid' => $year1->id]);
$ctx1 = context_coursecat::instance($year1->id);
$cohort = $DB->get_record('cohort', ['contextid' => $ctx1->id, 'name' => 'Brigada V1.1']);
$guide = $DB->get_record(guides::TABLE, ['role' => 'guide', 'cohortid' => $cohort->id]);
$student = $DB->get_record('user', ['username' => 'vol_e001']);
$ncourses = $DB->count_records_sql("SELECT COUNT(1) FROM {course} c JOIN {course_categories} cc ON cc.id = c.category
    WHERE cc.path LIKE ?", [$root->path . '/%']);
echo "Cursos de volumen: $ncourses; estudiantes del año 1: " . count(guides::students($coord)) . "\n\n";

if ($want('curso')) {
    $cold();
    $measure('Curso de 67 estudiantes: cálculo (frío)', fn() => calculator::get_course_result($course));
    $measure('Curso de 67 estudiantes: cálculo (caliente)', fn() => calculator::get_course_result($course));
    $context = context_course::instance($course->id);
    $cfg = \local_alertatemprana\local\config::get((int) $course->id);
    $measure('Curso: pantalla Resumen (caliente)', fn() => views::overview($course, $context,
        calculator::get_course_result($course), $cfg, 0));
}
if ($want('jefe')) {
    \core\session\manager::set_user(core_user::get_user($coord->userid));
    $cold();
    $measure('Mi año (jefe, año 1) en frío', fn() => guideviews::mybrigades($coord));
    $measure('Mi año (jefe, año 1) en caliente', fn() => guideviews::mybrigades($coord));
    \core\session\manager::set_user(core_user::get_user($guide->userid));
    $measure('Mi brigada (guía, 1 brigada) en caliente', fn() => guideviews::mybrigades($guide));
    \core\session\manager::set_user($admin);
}
if ($want('estudiante')) {
    $cold();
    $measure('Estudiante en todos sus cursos (frío)', fn() => views::global_student((int) $student->id, true, 'failed'));
    $measure('Estudiante en todos sus cursos (caliente)', fn() => views::global_student((int) $student->id, true, 'failed'));
    $other = (int) $DB->get_field('user', 'id', ['username' => 'vol_e002']);
    $measure('Otro estudiante del mismo año (caché compartida)', fn() => views::global_student($other, true, 'failed'));
    \cache::make('local_alertatemprana', 'results')->purge();
    $measure('Estudiante pasada media hora (solo cursos en marcha)', fn() => views::global_student((int) $student->id, true, 'failed'));
}
if ($want('informe')) {
    $a = guidereports::target(guides::ROLE_COORDINATOR, (int) $year1->id);
    $measure('Informe del año: datos (caliente)', function () use ($a, &$r) {
        $r = guidereports::build($a);
    });
    $measure('Informe del año: Excel', fn() => guidereports::xlsx($r)->content());
    $measure('Informe del año: PDF', fn() => guidereports::pdf($r));
}
if ($want('global')) {
    $measure('Todos los cursos: lista global (riesgo)', fn() => views::global_list('', 'risk', 0));
}
if ($want('resumen')) {
    $cold();
    $sink = null;
    $measure('Resumen semanal: todos los guías y jefes (frío)', fn() => digest::run());
}
if ($want('noche')) {
    $measure('Tarea nocturna completa (todos los cursos)', function () {
        $task = new \local_alertatemprana\task\snapshot_task();
        ob_start();
        $task->execute();
        ob_end_clean();
    });
}
