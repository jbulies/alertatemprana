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

use local_alertatemprana\local\digest;
use local_alertatemprana\local\sitedigest;

/**
 * Tarea semanal (lunes por la mañana): resumen para cada profesor guía y jefe de año vigente, y resumen del sitio para
 * quien ve el panorama de todo el sitio.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guide_digest_task extends \core\task\scheduled_task {
    /**
     * Nombre de la tarea.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_digest', 'local_alertatemprana');
    }

    /**
     * Ejecuta la tarea.
     */
    public function execute() {
        if (digest::enabled()) {
            $sent = digest::run();
            mtrace("  local_alertatemprana: $sent resúmenes semanales enviados a guías y jefes de año");
        } else {
            mtrace('  local_alertatemprana: resumen semanal de guías y jefes de año desactivado');
        }
        if (sitedigest::enabled()) {
            $sent = sitedigest::run();
            mtrace("  local_alertatemprana: $sent resúmenes del sitio enviados");
        } else {
            mtrace('  local_alertatemprana: resumen semanal del sitio desactivado');
        }
    }
}
