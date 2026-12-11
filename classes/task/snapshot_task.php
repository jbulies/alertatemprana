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

namespace local_alertatemprana\task;

use local_alertatemprana\local\config;
use local_alertatemprana\local\coursetotals;
use local_alertatemprana\local\history;
use local_alertatemprana\local\reviews;
use local_alertatemprana\local\sitestats;
use local_alertatemprana\local\snapshots;

/**
 * Tarea diaria: guarda la instantánea de riesgo de cada curso monitoreado y envía los avisos.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class snapshot_task extends \core\task\scheduled_task {
    /**
     * Nombre de la tarea.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_snapshot', 'local_alertatemprana');
    }

    /**
     * Ejecuta la tarea.
     */
    public function execute() {
        global $DB;
        // Con el plugin desactivado por defecto solo se leen los cursos activados a mano; los demás no se tocan.
        $enabled = config::enabled_courseids();
        if ($enabled === null) {
            $courses = $DB->get_records_select('course', 'id <> :site', ['site' => SITEID], 'id');
        } else {
            $courses = $enabled ? $DB->get_records_list('course', 'id', $enabled, 'id') : [];
            unset($courses[SITEID]);
        }
        foreach ($courses as $course) {
            $cfg = config::get((int) $course->id);
            if (!$cfg['enabled']) {
                continue;
            }
            // Revisiones de seguimiento y medidas vencidas (hasta dos semanas después del fin del curso).
            $ended = (int) $course->enddate > (int) $course->startdate && time() > (int) $course->enddate + 14 * DAYSECS;
            if (!$ended) {
                try {
                    $sent = reviews::notify_due($course, $cfg);
                    if ($sent) {
                        mtrace("  local_alertatemprana: curso {$course->id} - $sent avisos de revisiones vencidas");
                    }
                } catch (\Throwable $e) {
                    mtrace("  local_alertatemprana: error en los avisos de revisión del curso {$course->id}: " . $e->getMessage());
                }
            }
            // Totales del curso pendientes de recalcular (los usan Mi año y Mi brigada), solo en cursos en marcha.
            $running = (int) $course->enddate <= (int) $course->startdate || time() <= (int) $course->enddate;
            if ($running) {
                $regrade = coursetotals::regrade_if_needed((int) $course->id);
                if ($regrade['errors']) {
                    // Suele ser una fórmula mal escrita en el libro: el diagnóstico del curso lo explica al profesor.
                    mtrace("  local_alertatemprana: curso {$course->id} - Moodle no pudo recalcular el libro de calificaciones: " .
                        implode(' | ', $regrade['errors']));
                } else if ($regrade['done']) {
                    mtrace("  local_alertatemprana: curso {$course->id} - libro de calificaciones recalculado");
                }
            }
            // Historial: cierre de los cursos terminados (los primeros días se actualiza, por si la nota final llega tarde).
            try {
                $n = history::nightly($course);
                if ($n) {
                    mtrace("  local_alertatemprana: curso {$course->id} - historial de $n estudiantes");
                }
            } catch (\Throwable $e) {
                mtrace("  local_alertatemprana: error en el historial del curso {$course->id}: " . $e->getMessage());
            }
            if (!$cfg['snapshots']) {
                continue;
            }
            try {
                $n = snapshots::take($course, true);
                mtrace("  local_alertatemprana: curso {$course->id} - $n estudiantes registrados");
            } catch (\Throwable $e) {
                mtrace("  local_alertatemprana: error en el curso {$course->id}: " . $e->getMessage());
            }
        }
        snapshots::purge_old();
        history::purge_old();
        // Uso del plugin: lo más antiguo que el plazo de conservación o, con la medición desactivada, todo.
        \local_alertatemprana\local\usage::purge_old();
        // Resumen del día para el panorama de la administración (y los días anteriores que falten).
        try {
            $days = sitestats::run();
            mtrace("  local_alertatemprana: resumen del sitio de $days días");
        } catch (\Throwable $e) {
            mtrace("  local_alertatemprana: error en el resumen del sitio: " . $e->getMessage());
        }
    }
}
