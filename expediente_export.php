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
 * Early warning: export the risk file of a student (editable Word or PDF).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

use local_alertatemprana\local\calculator;
use local_alertatemprana\local\config;
use local_alertatemprana\local\expediente_export;
use local_alertatemprana\local\expedientes;
use local_alertatemprana\local\views;

$id = required_param('id', PARAM_INT);
$userid = required_param('userid', PARAM_INT);
$format = required_param('format', PARAM_ALPHA);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/alertatemprana:view', $context);

$cfg = config::get($id);
if (!$cfg['enabled'] || !in_array($format, ['docx', 'pdf'], true)) {
    throw new moodle_exception('invalidparameter');
}
$data = calculator::get_course_result($course);
$users = views::scope($course, $context, $data, 0);
if (!isset($users[$userid])) {
    throw new moodle_exception('nostudent', 'local_alertatemprana');
}
$doc = expedientes::document($course, $data['students'][$userid], $cfg);
// Continuation sheet: only the chosen measures.
if (optional_param('continuation', 0, PARAM_BOOL)) {
    $doc = expediente_export::continuation($doc, optional_param_array('measures', [], PARAM_INT));
    if (!$doc['measures']) {
        redirect(
            new moodle_url('/local/alertatemprana/expediente.php', ['id' => $id, 'userid' => $userid]),
            get_string('exp_cont_none', 'local_alertatemprana'),
            null,
            \core\output\notification::NOTIFY_WARNING
        );
    }
}
$name = expediente_export::filename($doc);

// Who downloaded the risk file is recorded in the Moodle log.
\local_alertatemprana\event\expediente_exported::create([
    'context' => $context,
    'relateduserid' => $userid,
    'other' => ['format' => $format],
])->trigger();
\local_alertatemprana\local\usage::record('export', $course->id);

if ($format === 'docx') {
    send_file(
        expediente_export::docx($doc),
        $name . '.docx',
        0,
        0,
        true,
        true,
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
    );
} else {
    send_file(expediente_export::pdf($doc), $name . '.pdf', 0, 0, true, false, 'application/pdf');
}
