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
 * Servicios de Alerta temprana.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_alertatemprana_search_users' => [
        'classname' => \local_alertatemprana\external\search_users::class,
        'description' => 'Busca usuarios para nombrar jefes de año y profesores guía.',
        'type' => 'read',
        'ajax' => true,
    ],
    'local_alertatemprana_save_item_scores' => [
        'classname' => \local_alertatemprana\external\save_item_scores::class,
        'description' => 'Guarda notas por pregunta de un examen (análisis por pregunta).',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'moodle/grade:edit',
    ],
];
