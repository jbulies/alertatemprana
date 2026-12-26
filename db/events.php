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
 * Event observers of Alerta temprana.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Events that change data of the calculation. With 'internal' => false they are handled after the transaction is
// committed, so that nobody recalculates with the previous data right after invalidating.
$datachanged = [
    '\core\event\user_graded',
    '\core\event\grade_deleted',
    '\core\event\grade_item_created',
    '\core\event\grade_item_updated',
    '\core\event\grade_item_deleted',
    '\core\event\user_enrolment_created',
    '\core\event\user_enrolment_updated',
    '\core\event\user_enrolment_deleted',
    '\core\event\role_assigned',
    '\core\event\role_unassigned',
    '\core\event\group_member_added',
    '\core\event\group_member_removed',
    '\core\event\group_deleted',
    '\core\event\grouping_group_assigned',
    '\core\event\grouping_group_unassigned',
    '\core\event\course_module_created',
    '\core\event\course_module_updated',
    '\core\event\course_module_deleted',
    '\mod_assign\event\assessable_submitted',
    '\mod_assign\event\submission_created',
    '\mod_assign\event\submission_updated',
    '\mod_assign\event\submission_status_updated',
    '\mod_assign\event\submission_removed',
    '\mod_assign\event\extension_granted',
    '\mod_assign\event\user_override_created',
    '\mod_assign\event\user_override_updated',
    '\mod_assign\event\user_override_deleted',
    '\mod_assign\event\group_override_created',
    '\mod_assign\event\group_override_updated',
    '\mod_assign\event\group_override_deleted',
    '\mod_quiz\event\user_override_created',
    '\mod_quiz\event\user_override_updated',
    '\mod_quiz\event\user_override_deleted',
    '\mod_quiz\event\group_override_created',
    '\mod_quiz\event\group_override_updated',
    '\mod_quiz\event\group_override_deleted',
    '\mod_assign\event\workflow_state_updated',
    '\mod_quiz\event\attempt_submitted',
    '\mod_quiz\event\attempt_abandoned',
    '\mod_quiz\event\attempt_becameoverdue',
    '\mod_quiz\event\attempt_deleted',
    '\mod_quiz\event\attempt_regraded',
    '\mod_forum\event\discussion_created',
    '\mod_forum\event\discussion_deleted',
    '\mod_forum\event\post_created',
    '\mod_forum\event\post_deleted',
];

$observers = array_map(fn($name) => [
    'eventname' => $name,
    'callback' => '\local_alertatemprana\observer::data_changed',
    'internal' => false,
], $datachanged);

array_push(
    $observers,
    [
        'eventname' => '\core\event\course_deleted',
        'callback' => '\local_alertatemprana\observer::course_deleted',
    ],
    [
        'eventname' => '\core\event\course_reset_started',
        'callback' => '\local_alertatemprana\observer::course_reset_started',
    ],
    [
        'eventname' => '\core\event\course_reset_ended',
        'callback' => '\local_alertatemprana\observer::course_reset_ended',
    ],
    [
        'eventname' => '\core\event\course_updated',
        'callback' => '\local_alertatemprana\observer::course_updated',
    ],
    [
        'eventname' => '\core\event\user_deleted',
        'callback' => '\local_alertatemprana\observer::user_deleted',
    ],
    [
        'eventname' => '\core\event\grade_item_deleted',
        'callback' => '\local_alertatemprana\observer::grade_item_deleted',
    ],
);
