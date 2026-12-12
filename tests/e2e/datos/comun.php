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
 * Ayudas comunes de los scripts de datos de prueba.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Contraseña de los usuarios de prueba, de una variable de entorno (no se guarda en el repositorio).
 *
 * @param string $name AT_TEACHER_PASS (profesores, guías y jefes de año) o AT_STUDENT_PASS (estudiantes).
 * @return string
 */
function at_password(string $name): string {
    $value = (string) getenv($name);
    if ($value === '') {
        fwrite(STDERR, "Falta la variable de entorno $name con la contraseña de los usuarios de prueba.\n");
        exit(1);
    }
    return $value;
}
