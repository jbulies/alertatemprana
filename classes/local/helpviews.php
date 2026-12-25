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

namespace local_alertatemprana\local;

/**
 * Help in three blocks according to the role: teacher (from a course), class tutor and year coordinator, and administration.
 * Each user sees only the blocks of their roles; it opens in the one of the place they came from.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class helpviews {
    /** @var string Block of the class tutor and the year coordinator. */
    public const GUIDE = 'guide';
    /** @var string Block of the administration. */
    public const ADMIN = 'admin';

    /**
     * Help blocks outside the courses the user can see.
     *
     * @return bool[] guide, admin
     */
    public static function available(): array {
        global $USER;
        $all = guides::can_view_all() || guides::can_manage_all();
        return [
            self::GUIDE => $all || guides::active((int) $USER->id) || guides::manageable_categories(),
            self::ADMIN => $all || has_capability('moodle/site:config', \context_system::instance()),
        ];
    }

    /** @var string[] String prefix of each manual. */
    private const MANUALS = ['help' => 'man_teacher_', 'help_guide' => 'man_guide_', 'help_admin' => 'man_admin_'];

    /**
     * Renders a help manual in the user's language. Its texts are language strings (man_*), so they are translated
     * in AMOS and follow the language customisation, terms included.
     *
     * @param string $base help, help_guide or help_admin.
     * @param array $ctx Template context.
     * @return string HTML.
     */
    public static function render(string $base, array $ctx): string {
        global $OUTPUT;
        $a = (object) self::flatten($ctx);
        $prefix = self::MANUALS[$base];
        $strings = [];
        $all = get_string_manager()->load_component_strings('local_alertatemprana', current_language());
        foreach (array_keys($all) as $key) {
            if (str_starts_with($key, $prefix)) {
                $strings[$key] = get_string($key, 'local_alertatemprana', $a);
            }
        }
        return $OUTPUT->render_from_template('local_alertatemprana/' . $base, $ctx + ['s' => $strings]);
    }

    /**
     * Scalar values of the context as string placeholders: t.group becomes {$a->t_group}. HTML-escaped, as the
     * template would have escaped them.
     *
     * @param array $ctx
     * @param string $prefix
     * @return string[]
     */
    public static function flatten(array $ctx, string $prefix = ''): array {
        $out = [];
        foreach ($ctx as $key => $value) {
            if (is_array($value) && !array_is_list($value)) {
                $out += self::flatten($value, $prefix . $key . '_');
            } else if (is_scalar($value)) {
                $out[$prefix . $key] = s(is_bool($value) ? (int) $value : $value);
            }
        }
        return $out;
    }

    /**
     * Buttons to switch block. They are only shown if there is more than one. Inside a course, all the blocks are
     * shown in the Help tab of the course, without leaving it.
     *
     * @param string $current teacher, guide or admin.
     * @param int $courseid Course the help is seen from (0 = outside a course).
     * @param array $keep Parameters kept outside a course (origin page).
     * @return array ['roles' => [...], 'hasroles' => bool]
     */
    public static function roles(string $current, int $courseid = 0, array $keep = []): array {
        $roles = [];
        if ($courseid) {
            $roles[] = ['label' => get_string('help_for_teacher', 'local_alertatemprana'),
                'url' => helper::url($courseid, 'help')->out(false), 'active' => $current === 'teacher'];
        }
        foreach (self::available() as $key => $can) {
            if ($can) {
                $url = $courseid ? helper::url($courseid, 'help', ['for' => $key])
                    : new \moodle_url('/local/alertatemprana/help.php', ['for' => $key] + $keep);
                $roles[] = ['label' => get_string('help_for_' . $key, 'local_alertatemprana'),
                    'url' => $url->out(false), 'active' => $current === $key];
            }
        }
        return ['roles' => $roles, 'hasroles' => count($roles) > 1];
    }

    /** @var string[] Terms of the institution used by the manuals (term_* strings). */
    public const TERMS = ['agroup', 'allgroups', 'coordinator', 'coordinators', 'group', 'groups', 'ofthegroup',
        'ofthegroups', 'thegroup', 'thegroups', 'tutor', 'tutors', 'tutorshort', 'tutorsshort'];

    /**
     * Terms of the institution for the manuals: group, class tutor, year coordinator and their forms. They come from
     * language strings, so Moodle's language customisation also changes them in the help. Each term
     * also comes with an initial capital (Group, Thegroup...) and "mygroup" is the name of the group tab.
     *
     * @return string[]
     */
    public static function terms(): array {
        $out = ['mygroup' => get_string('nav_mybrigade', 'local_alertatemprana')];
        foreach (self::TERMS as $key) {
            $text = get_string('term_' . $key, 'local_alertatemprana');
            $out[$key] = $text;
            $out[ucfirst($key)] = \core_text::strtoupper(\core_text::substr($text, 0, 1)) . \core_text::substr($text, 1);
        }
        return $out;
    }

    /**
     * Data common to all the manuals: the terms of the institution and whether the Cuban profile is used.
     *
     * @return array ['t' => terms, 'cuba' => bool]
     */
    public static function common(): array {
        return ['t' => self::terms(), 'cuba' => profile::is_cuba()];
    }

    /**
     * Data of the help of the class tutor and the year coordinator.
     *
     * @return array
     */
    public static function guide(): array {
        global $USER;
        $iscoordinator = false;
        foreach (guides::active((int) $USER->id) as $a) {
            $iscoordinator = $iscoordinator || $a->role === guides::ROLE_COORDINATOR;
        }
        $mode = guides::grades_mode();
        return [
            'grace' => guides::grace_days(),
            'gradeslevels' => $mode === 'levels',
            'gradesfailed' => $mode === 'failed',
            'gradesall' => $mode === 'all',
            'digest' => digest::enabled(),
            'iscoordinator' => $iscoordinator,
            'huburl' => (new \moodle_url('/local/alertatemprana/mybrigades.php'))->out(false),
            'prefsurl' => (new \moodle_url('/message/notificationpreferences.php'))->out(false),
        ];
    }

    /**
     * Data of the help of the administration.
     *
     * @return array
     */
    public static function admin(): array {
        $source = brigades::setting();
        $mode = guides::grades_mode();
        $system = \context_system::instance();
        return [
            'grace' => guides::grace_days(),
            'historydays' => history::REFRESH_DAYS,
            'digest' => digest::enabled(),
            'sitedigest' => sitedigest::enabled(),
            'usage' => usage::enabled(),
            'usageurl' => (new \moodle_url('/local/alertatemprana/usage.php'))->out(false),
            'sourceauto' => $source === brigades::SOURCE_AUTO,
            'sourcecohorts' => $source === brigades::SOURCE_COHORTS,
            'sourcegroups' => $source === brigades::SOURCE_GROUPS,
            'gradeslevels' => $mode === 'levels',
            'gradesfailed' => $mode === 'failed',
            'gradesall' => $mode === 'all',
            'canconfig' => has_capability('moodle/site:config', $system),
            'settingsurl' => (new \moodle_url('/admin/settings.php', ['section' => 'local_alertatemprana']))->out(false),
            'guidesurl' => (new \moodle_url('/local/alertatemprana/guides.php'))->out(false),
            'recessurl' => (new \moodle_url('/local/alertatemprana/recess.php'))->out(false),
            'globalurl' => (new \moodle_url('/local/alertatemprana/mybrigades.php', ['tab' => 'all']))->out(false),
            'cohortsurl' => (new \moodle_url('/cohort/index.php', ['contextid' => $system->id, 'showall' => 1]))->out(false),
            'tasksurl' => (new \moodle_url('/admin/tool/task/scheduledtasks.php'))->out(false),
            'permissionsurl' => (new \moodle_url('/admin/roles/manage.php'))->out(false),
        ];
    }
}
