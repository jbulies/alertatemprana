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
 * Library callbacks of Alerta temprana.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds the "Alerta temprana" tab to the secondary navigation of the course.
 *
 * @param navigation_node $navigation Course administration node.
 * @param stdClass $course Course record.
 * @param context $context Course context.
 */
function local_alertatemprana_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context) {
    if ($course->id == SITEID) {
        return;
    }
    if (!has_capability('local/alertatemprana:view', $context)) {
        return;
    }
    // If monitoring is off for this course only people who can configure it see the tab (to switch it on).
    if (
        !\local_alertatemprana\local\config::is_enabled($course->id)
            && !has_capability('local/alertatemprana:configure', $context)
    ) {
        return;
    }
    $url = new moodle_url('/local/alertatemprana/index.php', ['id' => $course->id]);
    $navigation->add(
        get_string('pluginname', 'local_alertatemprana'),
        $url,
        navigation_node::TYPE_CUSTOM,
        null,
        'alertatemprana',
        new pix_icon('i/report', '')
    );
}

/**
 * Adds a link to the student's view in all courses on the user profile (only for people allowed to see it).
 *
 * @param \core_user\output\myprofile\tree $tree
 * @param stdClass $user Profile owner.
 * @param bool $iscurrentuser
 * @param stdClass|null $course
 */
function local_alertatemprana_myprofile_navigation(\core_user\output\myprofile\tree $tree, $user, $iscurrentuser, $course) {
    if ($iscurrentuser || isguestuser($user)) {
        return;
    }
    $allowed = has_capability('local/alertatemprana:viewglobal', context_system::instance());
    $params = ['userid' => $user->id];
    if (!$allowed && $course && $course->id != SITEID) {
        $context = context_course::instance($course->id);
        $allowed = has_capability('local/alertatemprana:view', $context) && is_enrolled($context, $user, '', true);
        $params['courseid'] = $course->id;
    }
    if (!$allowed) {
        return;
    }
    $tree->add_node(new \core_user\output\myprofile\node(
        'reports',
        'local_alertatemprana_global',
        get_string('global_profile', 'local_alertatemprana'),
        null,
        new moodle_url('/local/alertatemprana/global.php', $params)
    ));
}
