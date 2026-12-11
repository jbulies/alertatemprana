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
 * Cache definitions of Alerta temprana.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$definitions = [
    // Resultado de cada curso. Se invalida al instante cuando cambian sus datos (ver «versions»); el plazo solo limita
    // cuánto puede tardar en reflejarse la actividad (accesos), que no genera eventos.
    'results' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => false,
        'staticacceleration' => false,
        'ttl' => 1800,
    ],
    // Resultado de los cursos ya terminados (calculados a su fecha de fin): sus datos casi no cambian y cualquier cambio
    // los invalida igual por la versión; se conservan una semana para no recalcularlos cada media hora.
    'pastresults' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => false,
        'staticacceleration' => false,
        'ttl' => 7 * DAYSECS,
    ],
    // Versión de los datos de cada curso: cambia con cada calificación, entrega, intento, matrícula, etc.
    'versions' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => true,
        'staticacceleration' => false,
    ],
    // Puntajes de semanas pasadas de cada estudiante (gráfica de evolución), ligados a la versión de los datos.
    'history' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => true,
        'staticacceleration' => false,
        'ttl' => DAYSECS,
    ],
    // Eventos por día de los días ya cerrados (los registros pasados no cambian).
    'activity' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => true,
        'staticacceleration' => false,
        'ttl' => DAYSECS,
    ],
];
