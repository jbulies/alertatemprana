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

namespace local_alertatemprana;

use core\hook\navigation\primary_extend;
use core\hook\navigation\secondary_extend;
use core_course\hook\after_form_definition;
use core_course\hook\before_course_deleted;
use core_course\hook\after_form_submission;
use local_alertatemprana\local\config;
use core\navigation\views\secondary;

/**
 * Callbacks of Moodle hooks.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Notice asking the administration to choose the institutional profile, until it is confirmed. It only appears after
     * upgrading from a version without profiles: the site keeps the Cuban profile (what it already had) until someone decides.
     *
     * @param \core\hook\output\before_standard_top_of_body_html_generation $hook
     */
    public static function profile_notice(\core\hook\output\before_standard_top_of_body_html_generation $hook): void {
        global $CFG, $PAGE, $SESSION;
        if (
            during_initial_install() || !empty($CFG->upgraderunning) || !isloggedin() || isguestuser()
            || !\local_alertatemprana\local\profile::needs_confirmation()
            || !has_capability('moodle/site:config', \context_system::instance())
        ) {
            return;
        }
        // Only once: if a page did not pick up the previous notice, another one is not piled up.
        $title = get_string('profile_notice_title', 'local_alertatemprana');
        foreach ($SESSION->notifications ?? [] as $pending) {
            if (str_contains((string) ($pending->message ?? ''), $title)) {
                return;
            }
        }
        $returnurl = $PAGE->has_set_url() ? $PAGE->url->out_as_local_url(false) : '';
        // Links with sesskey: the notification area does not allow forms.
        $button = function (string $profile, string $label, string $class) use ($returnurl): string {
            $url = new \moodle_url('/local/alertatemprana/profile.php', ['sesskey' => sesskey(), 'profile' => $profile,
                'returnurl' => $returnurl]);
            return \html_writer::link($url, $label, ['class' => 'btn btn-sm me-2 mt-2 ' . $class]);
        };
        $s = fn(string $id): string => get_string($id, 'local_alertatemprana');
        // Shown in the notification area of the page, below the header.
        \core\notification::add(
            \html_writer::tag('strong', $s('profile_notice_title')) . ' ' . $s('profile_notice_text') . \html_writer::div(
                $button(\local_alertatemprana\local\profile::CUBA, $s('profile_notice_cuba'), 'btn-primary text-white') .
                $button(\local_alertatemprana\local\profile::GENERAL, $s('profile_notice_general'), 'btn-outline-secondary')
            ),
            \core\notification::WARNING
        );
    }

    /**
     * Keeps the "Early warning" tab visible in the secondary navigation of the course.
     *
     * Moodle shows at most 5 tabs and sends the rest to the "More" menu. If the administrator
     * chose the "visible tab" option (default), the tab is placed in 5th position
     * and the last standard tab moves to the "More" menu.
     *
     * @param secondary_extend $hook
     */
    public static function secondary_extend(secondary_extend $hook): void {
        if ((get_config('local_alertatemprana', 'tabposition') ?: 'tab') !== 'tab') {
            return;
        }
        $secondary = $hook->get_secondaryview();
        $node = $secondary->get('alertatemprana');
        if (!$node) {
            return;
        }
        $keys = $secondary->children->get_key_list();
        $position = array_search('alertatemprana', $keys, true);
        $max = secondary::MAX_DISPLAYED_NAV_NODES;
        if ($position === false || $position < $max) {
            return; // Already visible.
        }
        $node->remove();
        $secondary->add_node($node, $keys[$max - 1]);
    }

    /**
     * Adds to the course settings form (and the creation form) the switch to enable or disable Early warning.
     *
     * @param after_form_definition $hook
     */
    public static function course_form_definition(after_form_definition $hook): void {
        $mform = $hook->mform;
        // The course being edited, from the form itself: when it is defined, its fields do not have the course data yet (the id
        // came out empty and the checkbox showed the value of a new course, so saving the course settings
        // disabled Early warning without anyone touching the checkbox).
        $course = self::form_course($hook);
        $courseid = $course && !empty($course->id) ? (int) $course->id : 0;
        if ($courseid && !has_capability('local/alertatemprana:configure', \context_course::instance($courseid))) {
            return;
        }
        $mform->addElement('header', 'local_alertatemprana_header', get_string('pluginname', 'local_alertatemprana'));
        $mform->addElement(
            'advcheckbox',
            'local_alertatemprana_enabled',
            get_string('cfg_enabled', 'local_alertatemprana'),
            get_string('course_form_desc', 'local_alertatemprana')
        );
        $mform->setDefault(
            'local_alertatemprana_enabled',
            (int) ($courseid ? config::is_enabled($courseid) : self::new_course_default($mform, $course))
        );
        $mform->setExpanded('local_alertatemprana_header', false);
    }

    /**
     * The course of the course settings form (null if there is none yet, when creating it).
     *
     * @param after_form_definition $hook
     * @return \stdClass|null
     */
    private static function form_course(after_form_definition $hook): ?\stdClass {
        try {
            $course = $hook->formwrapper->get_course();
        } catch (\Throwable $e) {
            return null;
        }
        return is_object($course) ? $course : null;
    }

    /**
     * Default value for a new course according to the category where it is created.
     *
     * @param \MoodleQuickForm $mform
     * @param \stdClass|null $course Course of the form, if it already has the category.
     * @return bool
     */
    private static function new_course_default(\MoodleQuickForm $mform, ?\stdClass $course = null): bool {
        if (config::enabled_by_default()) {
            return true;
        }
        $category = !empty($course->category) ? $course->category
            : ($mform->elementExists('category') ? $mform->getElementValue('category') : 0);
        if (is_array($category)) {
            $category = reset($category);
        }
        return config::category_default((int) ($category ?: optional_param('category', 0, PARAM_INT)));
    }

    /**
     * Saves the switch when creating or editing a course.
     *
     * @param after_form_submission $hook
     */
    public static function course_form_submission(after_form_submission $hook): void {
        $data = $hook->get_data();
        if (!isset($data->local_alertatemprana_enabled) || empty($data->id)) {
            return; // The field was not shown (for example, the user cannot configure).
        }
        if (!$hook->isnewcourse && !has_capability('local/alertatemprana:configure', \context_course::instance((int) $data->id))) {
            return;
        }
        // Saving the course settings only changes Early warning if someone changed the checkbox.
        if (!$hook->isnewcourse && (bool) $data->local_alertatemprana_enabled === config::is_enabled((int) $data->id)) {
            return;
        }
        config::set_enabled((int) $data->id, (bool) $data->local_alertatemprana_enabled);
    }

    /**
     * "Early warning" in the top bar for class tutors, year coordinators and those who appoint tutors.
     *
     * So the tutor reaches their group even if not enrolled in any of its courses.
     *
     * @param primary_extend $hook
     */
    public static function primary_extend(primary_extend $hook): void {
        global $USER;
        if (!isloggedin() || isguestuser() || during_initial_install()) {
            return;
        }
        try {
            // A single entry named after the highest role: manager, year coordinator ("My year") or tutor ("My group").
            $label = \local_alertatemprana\local\guides::nav_label();
        } catch (\Throwable $e) {
            // Before the database is upgraded the table may not exist yet.
            return;
        }
        if ($label === '') {
            return;
        }
        $hook->get_primaryview()->add(
            $label,
            new \moodle_url('/local/alertatemprana/mybrigades.php'),
            \navigation_node::TYPE_CUSTOM,
            null,
            'local_alertatemprana_mybrigades'
        );
    }

    /**
     * Before a course is deleted: the closing of its students is saved in the history (the history belongs to the student
     * and outlives the course). It never prevents the deletion.
     *
     * @param before_course_deleted $hook
     */
    public static function before_course_deleted(before_course_deleted $hook): void {
        try {
            \local_alertatemprana\local\history::capture($hook->course, true);
        } catch (\Throwable $e) {
            debugging('local_alertatemprana: historial no guardado antes de borrar el curso: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
