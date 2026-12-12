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
 * Early warning: report of a group (class tutor) or of a year (year coordinator), in Excel or PDF.
 *
 * It is reached with the own appointment (a), or, without being appointed, with the cohort or the category if that year
 * can be seen (administrator, manager or its year coordinator).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

use local_alertatemprana\local\guidereports;
use local_alertatemprana\local\guides;

$aid = optional_param('a', 0, PARAM_INT);
$cohortid = optional_param('cohortid', 0, PARAM_INT);
$categoryid = optional_param('categoryid', 0, PARAM_INT);
$format = required_param('format', PARAM_ALPHA);

require_login();
$system = context_system::instance();
$PAGE->set_context($system);
$PAGE->set_url(new moodle_url('/local/alertatemprana/report.php', ['a' => $aid, 'cohortid' => $cohortid,
    'categoryid' => $categoryid, 'format' => $format]));
if (!in_array($format, ['xlsx', 'pdf'], true)) {
    throw new moodle_exception('invalidparameter');
}

if ($aid) {
    $assignments = guides::active((int) $USER->id);
    if (!isset($assignments[$aid])) {
        throw new moodle_exception('nopermissions', 'error', '', get_string('rep_download', 'local_alertatemprana'));
    }
    $a = $assignments[$aid];
} else if ($cohortid) {
    $catid = guides::cohort_category($cohortid);
    if (!$catid || !guidereports::can_report_category($catid)) {
        throw new moodle_exception('nopermissions', 'error', '', get_string('rep_download', 'local_alertatemprana'));
    }
    $a = guidereports::target(guides::ROLE_GUIDE, $cohortid);
} else if ($categoryid && guides::category_cohorts($categoryid)) {
    if (!guidereports::can_report_category($categoryid)) {
        throw new moodle_exception('nopermissions', 'error', '', get_string('rep_download', 'local_alertatemprana'));
    }
    $a = guidereports::target(guides::ROLE_COORDINATOR, $categoryid);
} else {
    throw new moodle_exception('invalidparameter');
}

\core_php_time_limit::raise(300);
raise_memory_limit(MEMORY_EXTRA);
$report = guidereports::build($a);

// Who downloaded the report is recorded in the Moodle log.
\local_alertatemprana\event\guide_report_exported::create([
    'context' => $system,
    'other' => ['format' => $format, 'role' => $a->role,
        'targetid' => (int) ($a->role === guides::ROLE_GUIDE ? $a->cohortid : $a->categoryid)],
])->trigger();

\local_alertatemprana\local\usage::record('export');
if ($format === 'xlsx') {
    guidereports::xlsx($report)->send($report['filename']);
} else {
    send_file(guidereports::pdf($report), $report['filename'] . '.pdf', 0, 0, true, true, 'application/pdf');
}
