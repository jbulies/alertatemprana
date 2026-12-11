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
use local_alertatemprana\local\sitestats;
use local_alertatemprana\local\snapshots;

/**
 * Rehace la instantánea de hoy y el resumen del sitio con el cálculo actual. La encola la actualización de una versión
 * que cambia el cálculo: sin ella, el panorama de la dirección mostraría hasta la noche siguiente las cifras de la
 * instantánea tomada con la versión anterior. No envía avisos (los de hoy ya salieron con la tarea nocturna).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class refresh_today_task extends \core\task\adhoc_task {
    /**
     * Ejecuta la tarea.
     */
    public function execute() {
        global $DB;
        $enabled = config::enabled_courseids();
        if ($enabled === null) {
            $courses = $DB->get_records_select('course', 'id <> :site', ['site' => SITEID], 'id');
        } else {
            $courses = $enabled ? $DB->get_records_list('course', 'id', $enabled, 'id') : [];
            unset($courses[SITEID]);
        }
        foreach ($courses as $course) {
            $cfg = config::get((int) $course->id);
            if (!$cfg['enabled'] || !$cfg['snapshots']) {
                continue;
            }
            try {
                snapshots::take($course, false);
            } catch (\Throwable $e) {
                mtrace("  local_alertatemprana: error en el curso {$course->id}: " . $e->getMessage());
            }
        }
        try {
            sitestats::run();
        } catch (\Throwable $e) {
            mtrace("  local_alertatemprana: error en el resumen del sitio: " . $e->getMessage());
        }
    }

    /**
     * Encola la tarea una sola vez (si ya está en la cola, no la repite).
     */
    public static function queue(): void {
        \core\task\manager::queue_adhoc_task(new self(), true);
    }
}
