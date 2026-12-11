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
 * Alerta temprana: exportar a Excel (.xlsx) los datos de una vista y sus gráficos.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_alertatemprana\local\config;
use local_alertatemprana\local\xlsx_exports;

$id = required_param('id', PARAM_INT);
$type = required_param('type', PARAM_ALPHA);
$groupid = optional_param('group', 0, PARAM_INT);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/alertatemprana:view', $context);

$cfg = config::get($id);
if (!$cfg['enabled']) {
    throw new moodle_exception('invalidparameter');
}
\core_php_time_limit::raise(120);
raise_memory_limit(MEMORY_EXTRA);

switch ($type) {
    case 'overview':
        $book = xlsx_exports::overview($course, $context, $cfg, $groupid);
        break;
    case 'students':
        $book = xlsx_exports::students($course, $context, $cfg, $groupid, [
            'level' => optional_param('level', -1, PARAM_INT),
            'q' => optional_param('q', '', PARAM_TEXT),
            'dis' => optional_param('dis', 0, PARAM_BOOL),
        ]);
        break;
    case 'followup':
        $book = xlsx_exports::followup($course, $context, $cfg);
        break;
    case 'validation':
        $book = xlsx_exports::validation($course, $context, $cfg, [
            'item' => required_param('item', PARAM_INT),
            'cutoff' => optional_param('cutoff', '', PARAM_RAW_TRIMMED),
            'threshold' => optional_param('threshold', '', PARAM_RAW_TRIMMED),
            'excludejust' => optional_param('excludejust', 1, PARAM_BOOL),
        ]);
        break;
    case 'item':
        $book = xlsx_exports::item($course, $context, $cfg, required_param('item', PARAM_INT));
        break;
    case 'student':
        $book = xlsx_exports::student($course, $context, $cfg, required_param('userid', PARAM_INT));
        break;
    case 'expedientes':
        $book = xlsx_exports::expedientes($course, $context, $cfg);
        break;
    default:
        throw new moodle_exception('invalidparameter');
}
\local_alertatemprana\local\usage::record('export', $id);
$book->send('alerta_temprana_' . $type . '_' . clean_filename($course->shortname) . '_' . userdate(time(), '%Y%m%d', 99, false));
