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
 * Alerta temprana: exportación a CSV (estudiantes o validación) para analizar en Excel, R o SPSS.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/csvlib.class.php');

use local_alertatemprana\local\calculator;
use local_alertatemprana\local\config;
use local_alertatemprana\local\helper;
use local_alertatemprana\local\validation;
use local_alertatemprana\local\views;

$id = required_param('id', PARAM_INT);
$type = required_param('type', PARAM_ALPHA);
$groupid = optional_param('group', 0, PARAM_INT);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/alertatemprana:view', $context);

$cfg = config::get($id);
$writer = new csv_export_writer('semicolon');
$stamp = userdate(time(), '%Y%m%d', 99, false);

if ($type === 'students') {
    $data = calculator::get_course_result($course);
    $groups = helper::visible_groups($course, $context);
    // Los mismos filtros que la lista en pantalla (grupo, nivel, nombre, solo descartadas).
    $unused = [];
    $users = \local_alertatemprana\local\xlsx_exports::filter_students($course, $context, $data, views::valid_group(
        $groupid,
        $groups
    ), [
        'level' => optional_param('level', -1, PARAM_INT),
        'q' => optional_param('q', '', PARAM_TEXT),
        'dis' => optional_param('dis', 0, PARAM_BOOL),
    ], $unused);
    $usergroups = helper::user_groups($id);
    $writer->set_filename('alerta_temprana_estudiantes_' . clean_filename($course->shortname) . '_' . $stamp);
    $header = [
        get_string('csv_lastname', 'local_alertatemprana'),
        get_string('csv_firstname', 'local_alertatemprana'),
        get_string('csv_groups', 'local_alertatemprana'),
        get_string('score', 'local_alertatemprana'),
        get_string('csv_level', 'local_alertatemprana'),
        get_string('csv_daysinactive', 'local_alertatemprana'),
        get_string('col_gradeavg', 'local_alertatemprana'),
        get_string('kpi_dismissed', 'local_alertatemprana'),
    ];
    $dismissed = \local_alertatemprana\local\dismissals::active($id);
    foreach (config::COMPONENTS as $key) {
        $header[] = helper::component_name($key) . ' (' . get_string('csv_risk', 'local_alertatemprana') . ' 0-100)';
        $header[] = helper::component_name($key) . ' (' . get_string('points', 'local_alertatemprana') . ')';
    }
    $writer->add_data($header);
    foreach ($users as $uid => $r) {
        $u = $data['students'][$uid];
        $row = [
            $u->lastname,
            $u->firstname,
            isset($usergroups[$uid]) ? implode(', ', $usergroups[$uid]) : '',
            $r['score'] ?? '',
            helper::level_name($r['level']),
            $r['daysinactive'],
            $r['gradeavg'] !== null ? round($r['gradeavg'], 1) : '',
            isset($dismissed[$uid]) ? \local_alertatemprana\local\dismissals::reason_name($dismissed[$uid]->reason) : '',
        ];
        foreach (config::COMPONENTS as $key) {
            $c = $r['components'][$key];
            $row[] = $c['risk'] !== null ? round(100 * $c['risk']) : '';
            $row[] = $c['points'] ?? '';
        }
        $writer->add_data($row);
    }
    \local_alertatemprana\local\usage::record('export', $id);
    $writer->download_file();
    exit;
}

if ($type === 'validation') {
    $itemid = required_param('item', PARAM_INT);
    $cutoff = optional_param('cutoff', '', PARAM_RAW_TRIMMED);
    $thresholdparam = optional_param('threshold', '', PARAM_RAW_TRIMMED);
    $items = validation::outcome_items($id);
    if (
        !isset($items[$itemid]) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $cutoff, $m) || !checkdate(
            (int) $m[2],
            (int) $m[3],
            (int) $m[1]
        )
    ) {
        throw new moodle_exception('invalidparameter');
    }
    $threshold = $thresholdparam !== '' ? (float) $thresholdparam : (float) $cfg['amber'];
    $item = $items[$itemid];
    $out = validation::outcomes($item, (int) $cfg['passpercent'], config::minstart($id));
    $allowed = helper::allowed_userids($course, $context);
    $fail = $allowed === null ? $out['fail'] : array_intersect_key($out['fail'], array_flip($allowed));
    $asof = make_timestamp((int) $m[1], (int) $m[2], (int) $m[3], 23, 59, 59);
    // Igual que en la pantalla: por defecto se excluyen los riesgos justificados por el profesor.
    if (optional_param('excludejust', 1, PARAM_BOOL)) {
        $fail = array_diff_key($fail, \local_alertatemprana\local\dismissals::justified_between($id, $asof, max(
            $asof,
            (int) ($out['first'] ?? time())
        )));
    }
    $calc = calculator::compute($course, $cfg, $asof, array_keys($fail));

    $writer->set_filename('alerta_temprana_validacion_' . clean_filename($course->shortname) . '_' . $stamp);
    $writer->add_data([
        get_string('csv_userid', 'local_alertatemprana'),
        get_string('score', 'local_alertatemprana'),
        get_string('csv_level', 'local_alertatemprana'),
        get_string('csv_alert', 'local_alertatemprana') . ' (>= ' . $threshold . ')',
        get_string('csv_grade', 'local_alertatemprana'),
        get_string('csv_failed', 'local_alertatemprana'),
    ]);
    foreach ($calc['users'] as $uid => $r) {
        if ($r['score'] === null || !isset($fail[$uid])) {
            continue;
        }
        $writer->add_data([
            $uid,
            $r['score'],
            helper::level_name($r['level']),
            (int) ($r['score'] >= $threshold),
            round($out['pct'][$uid], 1),
            (int) $fail[$uid],
        ]);
    }
    \local_alertatemprana\local\usage::record('export', $id);
    $writer->download_file();
    exit;
}

throw new moodle_exception('invalidparameter');
