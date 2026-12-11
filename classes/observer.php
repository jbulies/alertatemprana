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

namespace local_alertatemprana;

use local_alertatemprana\local\config;
use local_alertatemprana\local\cycle;

/**
 * Limpieza de datos cuando Moodle borra un curso o un usuario.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Cambió algo que entra en el cálculo (calificación, entrega, intento, mensaje de foro, matrícula o actividad):
     * lo calculado antes para ese curso deja de usarse y la próxima consulta toma los datos nuevos.
     *
     * Solo actúa en los cursos con Alerta temprana activada; en los demás no hace nada más que leer su ajuste.
     *
     * @param \core\event\base $event
     */
    public static function data_changed(\core\event\base $event): void {
        $courseid = (int) $event->courseid;
        if ($courseid <= 0 || $courseid == SITEID) {
            return;
        }
        try {
            if (config::is_enabled($courseid)) {
                \local_alertatemprana\local\calculator::bump_version($courseid);
            }
        } catch (\Throwable $e) {
            // Nunca se interrumpe la acción del usuario (calificar, entregar…) por un fallo de la caché.
            debugging('local_alertatemprana: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Se borra un curso: se elimina todo lo que Alerta temprana guardó de él.
     *
     * @param \core\event\course_deleted $event
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        $courseid = (int) $event->objectid;
        $DB->delete_records('local_alertatemprana_snap', ['courseid' => $courseid]);
        $DB->delete_records('local_alertatemprana_fup', ['courseid' => $courseid]);
        $DB->delete_records('local_alertatemprana_exp', ['courseid' => $courseid]);
        $DB->delete_records('local_alertatemprana_med', ['courseid' => $courseid]);
        $DB->delete_records('local_alertatemprana_dis', ['courseid' => $courseid]);
        $DB->delete_records('local_alertatemprana_cfg', ['courseid' => $courseid]);
        \local_alertatemprana\local\qexam::delete_course($courseid);
        config::purge_results($courseid);
        \local_alertatemprana\local\expedientes::reset_seq($courseid);
        cycle::forget($courseid);
    }

    /**
     * Va a reiniciarse un curso: antes de que Moodle borre matrículas y calificaciones (y el plugin, lo suyo), se guarda el
     * cierre de cada estudiante en el historial. Nunca impide el reinicio.
     *
     * @param \core\event\course_reset_started $event
     */
    public static function course_reset_started(\core\event\course_reset_started $event): void {
        try {
            $options = (array) ($event->other['reset_options'] ?? []);
            $shift = !empty($options['reset_start_date'])
                ? (int) $options['reset_start_date'] - (int) ($options['reset_start_date_old'] ?? 0)
                : 0;
            $reset = !empty($options['unenrol_users']) || !empty($options['reset_gradebook_grades'])
                || $shift >= cycle::NEWCYCLE_DAYS * DAYSECS;
            if ($reset) {
                \local_alertatemprana\local\history::capture(get_course((int) $event->courseid), true);
            }
        } catch (\Throwable $e) {
            debugging('local_alertatemprana: historial no guardado antes del reinicio: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Se reinicia un curso con la herramienta de Moodle (quitar matrículas, borrar calificaciones o mover fechas):
     * es un ciclo nuevo y el plugin empieza de cero.
     *
     * @param \core\event\course_reset_ended $event
     */
    public static function course_reset_ended(\core\event\course_reset_ended $event): void {
        $courseid = (int) $event->courseid;
        $options = (array) ($event->other['reset_options'] ?? []);
        // Opciones de la herramienta «Reiniciar curso» de Moodle: matrícula, calificaciones o cambio de fecha de inicio.
        $shift = !empty($options['reset_start_date'])
            ? (int) $options['reset_start_date'] - (int) ($options['reset_start_date_old'] ?? 0)
            : 0;
        $reset = !empty($options['unenrol_users']) || !empty($options['reset_gradebook_grades'])
            || $shift >= cycle::NEWCYCLE_DAYS * DAYSECS;
        if ($reset && config::get($courseid)['autoreset']) {
            cycle::purge($courseid);
        } else {
            cycle::on_course_updated($courseid);
        }
    }

    /**
     * Se edita un curso: si la fecha de inicio se corre un mes o más, comienza un ciclo nuevo.
     *
     * @param \core\event\course_updated $event
     */
    public static function course_updated(\core\event\course_updated $event): void {
        if (isset($event->other['updatedfields']) && !array_key_exists('startdate', $event->other['updatedfields'])) {
            return;
        }
        cycle::on_course_updated((int) $event->courseid);
    }

    /**
     * Se borra un usuario: se elimina lo que trata sobre él y se desvincula lo que él escribió.
     *
     * @param \core\event\user_deleted $event
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        global $DB;
        $userid = (int) $event->objectid;
        $DB->delete_records('local_alertatemprana_snap', ['userid' => $userid]);
        $DB->delete_records('local_alertatemprana_fup', ['userid' => $userid]);
        $DB->delete_records('local_alertatemprana_exp', ['userid' => $userid]);
        $DB->delete_records('local_alertatemprana_med', ['userid' => $userid]);
        $DB->delete_records('local_alertatemprana_dis', ['userid' => $userid]);
        $DB->set_field('local_alertatemprana_dis', 'authorid', 0, ['authorid' => $userid]);
        $DB->set_field('local_alertatemprana_dis', 'revokedby', 0, ['revokedby' => $userid]);
        $DB->set_field('local_alertatemprana_fup', 'authorid', 0, ['authorid' => $userid]);
        $DB->set_field('local_alertatemprana_cfg', 'usermodified', 0, ['usermodified' => $userid]);
        $DB->set_field('local_alertatemprana_exp', 'usermodified', 0, ['usermodified' => $userid]);
        $DB->set_field('local_alertatemprana_med', 'usermodified', 0, ['usermodified' => $userid]);
        // Profesor guía o jefe de año borrado: sus nombramientos desaparecen (si no, seguirían vigentes).
        $DB->delete_records('local_alertatemprana_guide', ['userid' => $userid]);
        $DB->set_field('local_alertatemprana_guide', 'usermodified', 0, ['usermodified' => $userid]);
        // Avisos y notas: se borran los que tratan sobre el usuario; los que escribió quedan sin autor.
        $DB->delete_records('local_alertatemprana_gnote', ['userid' => $userid]);
        $DB->set_field('local_alertatemprana_gnote', 'authorid', 0, ['authorid' => $userid]);
        // Notas por pregunta e historial.
        \local_alertatemprana\local\qexam::delete_user($userid);
        $DB->delete_records('local_alertatemprana_hist', ['userid' => $userid]);
    }

    /**
     * Se borra un elemento del libro de calificaciones: también sus notas por pregunta.
     *
     * @param \core\event\grade_item_deleted $event
     */
    public static function grade_item_deleted(\core\event\grade_item_deleted $event): void {
        \local_alertatemprana\local\qexam::delete_item((int) $event->objectid);
    }
}
