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

namespace local_alertatemprana\local;

/**
 * Ciclos del curso: al reiniciar o reutilizar un curso, el plugin empieza de cero.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cycle {
    /** @var int Desplazamiento mínimo de la fecha de inicio (en días) para considerarlo un ciclo nuevo y no una corrección. */
    public const NEWCYCLE_DAYS = 30;

    /**
     * Borra todo lo que el plugin guardó del curso: instantáneas, seguimientos, expedientes y medidas.
     *
     * La configuración del curso (pesos, umbrales, interruptor) se conserva.
     *
     * @param int $courseid
     */
    public static function purge(int $courseid): void {
        global $DB;
        // Antes de borrar, el cierre del ciclo que termina pasa al historial de sus estudiantes (si ya se guardó al reiniciar
        // el curso, queda como estaba).
        self::archive($courseid);
        foreach (['snap', 'fup', 'exp', 'med', 'dis'] as $table) {
            $DB->delete_records('local_alertatemprana_' . $table, ['courseid' => $courseid]);
        }
        qexam::purge_scores($courseid);
        config::purge_results($courseid);
        expedientes::reset_seq($courseid);
        self::remember($courseid);
    }

    /**
     * Guarda en el historial el cierre del ciclo que termina, con sus propias fechas: la fecha de inicio con la que se
     * guardaron los datos y, como fin, el día anterior al nuevo inicio (o hoy, si el nuevo aún no empieza). Cubre las
     * formas de empezar un ciclo que no pasan por «Reiniciar curso»: correr la fecha de inicio o el botón «Nuevo ciclo».
     * Nunca impide el borrado.
     *
     * @param int $courseid
     */
    private static function archive(int $courseid): void {
        try {
            $course = clone get_course($courseid);
            $old = self::recorded($courseid);
            $newstart = (int) $course->startdate;
            if ($old > 0 && $old !== $newstart) {
                $course->startdate = $old;
                $limit = min($newstart, time()) - 1;
                if ((int) $course->enddate <= $old || (int) $course->enddate > $limit) {
                    $course->enddate = $limit;
                }
            }
            history::capture($course, true);
        } catch (\Throwable $e) {
            debugging('local_alertatemprana: historial no guardado en el ciclo nuevo: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Anota la fecha de inicio del ciclo actual.
     *
     * @param int $courseid
     * @return int
     */
    public static function remember(int $courseid): int {
        global $DB;
        $start = (int) $DB->get_field('course', 'startdate', ['id' => $courseid]);
        set_config('cyclestart_' . $courseid, $start, 'local_alertatemprana');
        return $start;
    }

    /**
     * Fecha de inicio con la que se guardaron los datos (la primera vez, la del curso).
     *
     * @param int $courseid
     * @return int
     */
    public static function recorded(int $courseid): int {
        $value = get_config('local_alertatemprana', 'cyclestart_' . $courseid);
        return $value === false ? self::remember($courseid) : (int) $value;
    }

    /**
     * Quita la marca de ciclo de un curso (al borrarlo).
     *
     * @param int $courseid
     */
    public static function forget(int $courseid): void {
        unset_config('cyclestart_' . $courseid, 'local_alertatemprana');
    }

    /**
     * Compara la fecha de inicio actual con la registrada.
     *
     * @param int $courseid
     * @return array ['changed' => bool, 'newcycle' => bool, 'old' => int, 'new' => int]
     */
    public static function check(int $courseid): array {
        global $DB;
        $old = self::recorded($courseid);
        $new = (int) $DB->get_field('course', 'startdate', ['id' => $courseid]);
        $changed = $new !== $old;
        return [
            'changed' => $changed,
            'newcycle' => $changed && $new - $old >= self::NEWCYCLE_DAYS * DAYSECS,
            'old' => $old,
            'new' => $new,
        ];
    }

    /**
     * Se actualizó el curso: si la fecha de inicio se corrió un mes o más, es un ciclo nuevo y se empieza de cero.
     * Los cambios pequeños se consideran correcciones y solo actualizan la fecha de referencia.
     *
     * @param int $courseid
     * @return bool Si se borraron datos.
     */
    public static function on_course_updated(int $courseid): bool {
        $state = self::check($courseid);
        if (!$state['changed']) {
            return false;
        }
        if ($state['newcycle'] && config::get($courseid)['autoreset']) {
            self::purge($courseid);
            return true;
        }
        if (!$state['newcycle']) {
            self::remember($courseid);
        }
        return false;
    }
}
