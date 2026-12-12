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
 * Hook callbacks of Alerta temprana.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        'hook' => \core\hook\output\before_standard_top_of_body_html_generation::class,
        'callback' => [\local_alertatemprana\hook_callbacks::class, 'profile_notice'],
    ],
    [
        'hook' => \core\hook\navigation\primary_extend::class,
        'callback' => [\local_alertatemprana\hook_callbacks::class, 'primary_extend'],
    ],
    [
        'hook' => \core\hook\navigation\secondary_extend::class,
        'callback' => [\local_alertatemprana\hook_callbacks::class, 'secondary_extend'],
    ],
    [
        'hook' => \core_course\hook\before_course_deleted::class,
        'callback' => [\local_alertatemprana\hook_callbacks::class, 'before_course_deleted'],
    ],
    [
        'hook' => \core_course\hook\after_form_definition::class,
        'callback' => [\local_alertatemprana\hook_callbacks::class, 'course_form_definition'],
    ],
    [
        'hook' => \core_course\hook\after_form_submission::class,
        'callback' => [\local_alertatemprana\hook_callbacks::class, 'course_form_submission'],
    ],
];
