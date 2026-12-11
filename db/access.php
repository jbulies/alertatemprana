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
 * Capabilities of Alerta temprana.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$capabilities = [
    'local/alertatemprana:view' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes' => [
            'teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW,
            'student' => CAP_PROHIBIT,
        ],
        'riskbitmask' => RISK_PERSONAL,
    ],
    'local/alertatemprana:followup' => [
        'captype' => 'write',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes' => [
            'teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW,
            'student' => CAP_PROHIBIT,
        ],
        'riskbitmask' => RISK_PERSONAL | RISK_SPAM,
    ],
    'local/alertatemprana:configure' => [
        'captype' => 'write',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes' => [
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW,
            'student' => CAP_PROHIBIT,
        ],
        'riskbitmask' => RISK_CONFIG,
    ],
    // Ver a un estudiante en todos sus cursos y la lista global de estudiantes en riesgo.
    'local/alertatemprana:viewglobal' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => [
            'manager' => CAP_ALLOW,
            'student' => CAP_PROHIBIT,
        ],
        'riskbitmask' => RISK_PERSONAL,
    ],
    'local/alertatemprana:receivealerts' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes' => [
            'teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'student' => CAP_PROHIBIT,
        ],
    ],
    // Nombrar jefes de año y profesores guía en todas las categorías.
    // Escribir notas de acompañamiento en cualquier estudiante. El guía y el jefe de año escriben en los suyos por su
    // nombramiento, sin este permiso; ver todos los cursos (viewglobal) ya no basta para escribir.
    'local/alertatemprana:writenotes' => [
        'captype' => 'write',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => [
            'manager' => CAP_ALLOW,
        ],
        'riskbitmask' => RISK_PERSONAL | RISK_SPAM,
    ],
    'local/alertatemprana:manageguides' => [
        'captype' => 'write',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => [
            'manager' => CAP_ALLOW,
        ],
        'riskbitmask' => RISK_PERSONAL,
    ],
    // Ver el uso del plugin por persona (con la medición del uso activada en los ajustes del sitio).
    'local/alertatemprana:viewusage' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => [
            'manager' => CAP_ALLOW,
        ],
        'riskbitmask' => RISK_PERSONAL,
    ],
];
