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
 * Early warning settings per course (with site defaults).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config {
    /** @var string[] Indicators of the model, in display order. */
    public const COMPONENTS = ['inactivity', 'frequency', 'trend', 'gradeperf', 'gradefail', 'missed', 'assign', 'forum'];

    /** @var array Types and limits of each setting: [type, minimum, maximum]. */
    private const SCHEMA = [
        'enabled' => ['bool'],
        'snapshots' => ['bool'],
        'forcelevels' => ['bool'],
        'inactivecap' => ['bool'],
        'forceperf' => ['bool'],
        'perf_red' => ['int', 1, 99],
        'useweights' => ['bool'],
        'forcefail' => ['bool'],
        'fail_amber' => ['int', 1, 100],
        'fail_red' => ['int', 1, 100],
        'fail_min' => ['int', 1, 10],
        'notify_teachers' => ['bool'],
        'notify_students' => ['bool'],
        'window' => ['int', 7, 60],
        'activedays' => ['int', 1, 30],
        'inactive_amber' => ['int', 2, 90],
        'inactive_red' => ['int', 3, 120],
        'passpercent' => ['int', 1, 100],
        'amber' => ['int', 1, 99],
        'red' => ['int', 2, 100],
        'forumposts' => ['int', 1, 20],
        'w_inactivity' => ['int', 0, 100],
        'w_frequency' => ['int', 0, 100],
        'w_trend' => ['int', 0, 100],
        'w_gradeperf' => ['int', 0, 100],
        'w_gradefail' => ['int', 0, 100],
        'w_missed' => ['int', 0, 100],
        'w_assign' => ['int', 0, 100],
        'w_forum' => ['int', 0, 100],
        'studentmessage' => ['text'],
        'excluded' => ['intarray'],
        'excludedgi' => ['intarray'],
        'partialgi' => ['intarray'],
        'appliedpct' => ['int', 10, 100],
        'usecoursedates' => ['bool'],
        'grace_weeks' => ['int', 0, 8],
        'autoreset' => ['bool'],
        'cut4' => ['int', 2, 99],
        'cut5' => ['int', 3, 100],
        'exp_colectivo' => ['text'],
        'exp_curso' => ['text'],
        'exp_hours' => ['int', 0, 3000],
        'notify_reviews' => ['bool'],
        'diag_passmark' => ['int', 0, 1000],
        'diag_scalemax' => ['int', 1, 1000],
    ];

    /**
     * Types and limits of all the settings (including a diag_<key> switch for each diagnostics check).
     *
     * @return array
     */
    private static function schema(): array {
        $schema = self::SCHEMA;
        foreach (diagnostics::CHECKS as $key) {
            $schema['diag_' . $key] = ['bool'];
        }
        return $schema;
    }

    /** @var array Request cache. */
    private static array $loaded = [];

    /**
     * Default values (site settings + fixed values of the model).
     *
     * @param int $courseid Course (to know whether its category is enabled by default); 0 = general site value.
     * @return array
     */
    public static function defaults(int $courseid = 0): array {
        $site = fn(string $name, int $fallback): int => (int) (get_config('local_alertatemprana', $name) ?: $fallback);
        return [
            'enabled' => $courseid ? self::course_default($courseid) : self::enabled_by_default(),
            'snapshots' => true,
            'forcelevels' => true,
            'inactivecap' => get_config('local_alertatemprana', 'default_inactivecap') !== '0',
            'forceperf' => true,
            'perf_red' => 30,
            'useweights' => true,
            'forcefail' => true,
            'fail_amber' => 25,
            'fail_red' => 50,
            'fail_min' => 2,
            'notify_teachers' => false,
            'notify_students' => false,
            'window' => $site('default_window', 14),
            'activedays' => $site('default_activedays', 4),
            'inactive_amber' => $site('default_inactive_amber', 7),
            'inactive_red' => $site('default_inactive_red', 14),
            'passpercent' => $site('default_passpercent', 60),
            'amber' => $site('default_amber', 35),
            'red' => $site('default_red', 60),
            'forumposts' => 1,
            'w_inactivity' => 12,
            'w_frequency' => 8,
            'w_trend' => 5,
            'w_gradeperf' => 30,
            'w_gradefail' => 15,
            'w_missed' => 15,
            'w_assign' => 10,
            'w_forum' => 5,
            'studentmessage' => '',
            'excluded' => [],
            'excludedgi' => [],
            'partialgi' => [],
            'appliedpct' => 50,
            'usecoursedates' => true,
            'grace_weeks' => 2,
            'autoreset' => true,
            'cut4' => 75,
            'cut5' => 90,
            'exp_colectivo' => '',
            'exp_curso' => '',
            'exp_hours' => 0,
            'notify_reviews' => true,
            'diag_passmark' => 3,
            'diag_scalemax' => 5,
        ] + array_fill_keys(array_map(fn($k) => 'diag_' . $k, diagnostics::CHECKS), true);
    }

    /**
     * Whether new courses are monitored unless somebody says otherwise.
     *
     * @return bool
     */
    public static function enabled_by_default(): bool {
        $value = get_config('local_alertatemprana', 'enabledbydefault');
        return $value === false ? true : (bool) $value;
    }

    /**
     * Categories whose courses (and those of all their subcategories) are monitored by default.
     *
     * They only count if the site does not monitor all courses by default.
     *
     * @return int[]
     */
    public static function enabled_categories(): array {
        if (self::enabled_by_default()) {
            return [];
        }
        $value = (string) get_config('local_alertatemprana', 'enabledcategories');
        return $value === '' ? [] : array_values(array_filter(array_map('intval', explode(',', $value))));
    }

    /**
     * Whether the courses of a category are monitored by default: all of them, or those inside a chosen category
     * (directly or in any of its subcategories). The categories above the chosen one are not enabled.
     *
     * @param int $categoryid
     * @return bool
     */
    public static function category_default(int $categoryid): bool {
        if (self::enabled_by_default()) {
            return true;
        }
        $selected = self::enabled_categories();
        if (!$selected || $categoryid <= 0) {
            return false;
        }
        $category = \core_course_category::get($categoryid, IGNORE_MISSING, true);
        if (!$category) {
            return false;
        }
        // The category path (for example /3/7/12) contains the category itself and all those above it.
        $path = array_map('intval', explode('/', trim((string) $category->path, '/')));
        return (bool) array_intersect($path, $selected);
    }

    /**
     * Whether the courses of a category are monitored, by default or because some course inside it is enabled.
     *
     * @param int $categoryid
     * @return bool
     */
    public static function category_monitored(int $categoryid): bool {
        global $DB;
        if (self::category_default($categoryid)) {
            return true;
        }
        $enabled = self::enabled_courseids();
        $path = (string) $DB->get_field('course_categories', 'path', ['id' => $categoryid]);
        if (!$enabled || $path === '') {
            return false;
        }
        $like = $DB->sql_like('cc.path', ':path');
        $inside = $DB->get_fieldset_sql(
            "SELECT c.id FROM {course} c JOIN {course_categories} cc ON cc.id = c.category WHERE cc.id = :cat OR $like",
            ['cat' => $categoryid, 'path' => $DB->sql_like_escape($path) . '/%']
        );
        return (bool) array_intersect(array_map('intval', $inside), $enabled);
    }

    /**
     * Default value of a course according to the site settings and its category.
     *
     * @param int $courseid
     * @return bool
     */
    public static function course_default(int $courseid): bool {
        global $DB;
        if (self::enabled_by_default()) {
            return true;
        }
        if (!self::enabled_categories()) {
            return false;
        }
        return self::category_default((int) $DB->get_field('course', 'category', ['id' => $courseid]));
    }

    /**
     * Courses with Early warning enabled when the site does not enable it for all by default.
     *
     * @return int[]|null Ids of the enabled courses, or null if it is enabled by default (each course must be checked).
     */
    public static function enabled_courseids(): ?array {
        global $DB;
        if (self::enabled_by_default()) {
            return null;
        }
        // Courses inside the chosen categories or their subcategories.
        $ids = [];
        $selected = self::enabled_categories();
        if ($selected) {
            $where = [];
            $params = [];
            foreach ($selected as $i => $catid) {
                $where[] = 'cc.id = :id' . $i;
                $where[] = $DB->sql_like('cc.path', ':p' . $i);
                $params['id' . $i] = $catid;
                $params['p' . $i] = '%/' . $catid . '/%';
            }
            $sql = "SELECT c.id FROM {course} c JOIN {course_categories} cc ON cc.id = c.category WHERE " . implode(' OR ', $where);
            $ids = array_fill_keys(array_map('intval', $DB->get_fieldset_sql($sql, $params)), true);
        }
        // What each course decided on its own overrides the above.
        foreach ($DB->get_records('local_alertatemprana_cfg', null, 'courseid', 'id, courseid, config') as $record) {
            $stored = json_decode($record->config, true);
            if (!is_array($stored) || !array_key_exists('enabled', $stored)) {
                continue;
            }
            if ($stored['enabled']) {
                $ids[(int) $record->courseid] = true;
            } else {
                unset($ids[(int) $record->courseid]);
            }
        }
        return array_keys($ids);
    }

    /**
     * Forgets the settings already read in this request. For the tests, which change the site settings and reuse
     * the course ids from one test to another.
     */
    public static function reset_cache(): void {
        self::$loaded = [];
    }

    /**
     * Effective settings of a course.
     *
     * @param int $courseid
     * @return array
     */
    public static function get(int $courseid): array {
        global $DB;
        if (!isset(self::$loaded[$courseid])) {
            $values = self::defaults($courseid);
            $record = $DB->get_record('local_alertatemprana_cfg', ['courseid' => $courseid]);
            if ($record) {
                $stored = json_decode($record->config, true);
                if (is_array($stored)) {
                    $values = array_merge($values, $stored);
                }
            }
            self::$loaded[$courseid] = self::clean($values);
        }
        return self::$loaded[$courseid];
    }

    /**
     * Whether the course is monitored.
     *
     * @param int $courseid
     * @return bool
     */
    public static function is_enabled(int $courseid): bool {
        return (bool) self::get($courseid)['enabled'];
    }

    /**
     * Saves the settings of a course.
     *
     * @param int $courseid
     * @param array $values
     */
    public static function save(int $courseid, array $values): void {
        global $DB, $USER;
        $clean = self::clean(array_merge(self::get($courseid), $values));
        // Enabling is only saved if it departs from the default (site or category): so the course
        // keeps following the general rule even if the administrator changes it later.
        if ($clean['enabled'] === self::course_default($courseid)) {
            unset($clean['enabled']);
        }
        $now = time();
        $record = $DB->get_record('local_alertatemprana_cfg', ['courseid' => $courseid]);
        if ($record) {
            $record->config = json_encode($clean);
            $record->timemodified = $now;
            $record->usermodified = $USER->id;
            $DB->update_record('local_alertatemprana_cfg', $record);
        } else {
            $DB->insert_record('local_alertatemprana_cfg', (object) [
                'courseid' => $courseid,
                'config' => json_encode($clean),
                'timemodified' => $now,
                'usermodified' => $USER->id,
            ]);
        }
        unset(self::$loaded[$courseid]);
        self::purge_results($courseid);
    }

    /**
     * Enables or disables monitoring of a course without touching the rest of its settings.
     *
     * If the requested value matches its default (site or category), it is not saved: so the course follows the default
     * value even if the administrator changes it later.
     *
     * @param int $courseid
     * @param bool $enabled
     */
    public static function set_enabled(int $courseid, bool $enabled): void {
        global $DB, $USER;
        $record = $DB->get_record('local_alertatemprana_cfg', ['courseid' => $courseid]);
        $default = self::course_default($courseid);
        if (!$record && $enabled === $default) {
            return;
        }
        $stored = $record ? (json_decode($record->config, true) ?: []) : [];
        if ($enabled === $default) {
            unset($stored['enabled']);
        } else {
            $stored['enabled'] = $enabled;
        }
        if ($record) {
            $record->config = json_encode($stored);
            $record->timemodified = time();
            $record->usermodified = $USER->id;
            $DB->update_record('local_alertatemprana_cfg', $record);
        } else {
            $DB->insert_record('local_alertatemprana_cfg', (object) [
                'courseid' => $courseid,
                'config' => json_encode($stored),
                'timemodified' => time(),
                'usermodified' => $USER->id,
            ]);
        }
        unset(self::$loaded[$courseid]);
        self::purge_results($courseid);
    }

    /**
     * Deletes the course's own settings (back to the defaults).
     *
     * @param int $courseid
     */
    public static function reset(int $courseid): void {
        global $DB;
        $DB->delete_records('local_alertatemprana_cfg', ['courseid' => $courseid]);
        unset(self::$loaded[$courseid]);
        self::purge_results($courseid);
    }

    /**
     * Normalises and limits the values.
     *
     * @param array $values
     * @return array
     */
    public static function clean(array $values): array {
        $out = [];
        foreach (self::schema() as $key => $rule) {
            $value = $values[$key] ?? null;
            switch ($rule[0]) {
                case 'bool':
                    $out[$key] = (bool) $value;
                    break;
                case 'int':
                    $out[$key] = max($rule[1], min($rule[2], (int) $value));
                    break;
                case 'text':
                    $out[$key] = trim((string) $value);
                    break;
                case 'intarray':
                    $out[$key] = array_values(array_unique(array_map('intval', (array) $value)));
                    break;
            }
        }
        // Coherencia entre umbrales.
        if ($out['red'] <= $out['amber']) {
            $out['red'] = min(100, $out['amber'] + 1);
            if ($out['red'] <= $out['amber']) {
                $out['amber'] = $out['red'] - 1;
            }
        }
        if ($out['perf_red'] >= $out['passpercent']) {
            $out['perf_red'] = max(1, $out['passpercent'] - 1);
        }
        if ($out['fail_red'] <= $out['fail_amber']) {
            $out['fail_red'] = min(100, $out['fail_amber'] + 1);
            if ($out['fail_red'] <= $out['fail_amber']) {
                $out['fail_amber'] = $out['fail_red'] - 1;
            }
        }
        // Cut-offs of the 2-3-4-5 scale: 3 from the pass mark, 4 and 5 above it.
        $out['cut4'] = max($out['passpercent'] + 1, $out['cut4']);
        $out['cut5'] = max($out['cut4'] + 1, $out['cut5']);
        if ($out['cut5'] > 100) {
            $out['cut5'] = 100;
            $out['cut4'] = min($out['cut4'], 99);
        }
        $out['exp_colectivo'] = \core_text::substr($out['exp_colectivo'], 0, 120);
        $out['exp_curso'] = \core_text::substr($out['exp_curso'], 0, 20);
        if ($out['inactive_red'] <= $out['inactive_amber']) {
            $out['inactive_red'] = $out['inactive_amber'] + 1;
        }
        return $out;
    }

    /**
     * Weights of the indicators.
     *
     * @param array $cfg Settings.
     * @return int[] Indicator => weight.
     */
    public static function weights(array $cfg): array {
        $weights = [];
        foreach (self::COMPONENTS as $key) {
            $weights[$key] = (int) $cfg['w_' . $key];
        }
        return $weights;
    }

    /**
     * Invalidates the cached result of a course.
     *
     * @param int $courseid
     */
    public static function purge_results(int $courseid): void {
        calculator::bump_version($courseid);
        \cache::make('local_alertatemprana', 'results')->delete('course' . $courseid);
        \cache::make('local_alertatemprana', 'pastresults')->delete('course' . $courseid);
    }

    /**
     * Start date from which the plugin reads course data (0 = no limit).
     *
     * With the course dates enabled, nothing before the start counts: every new or reset course starts from scratch.
     *
     * @param int $courseid
     * @return int
     */
    public static function minstart(int $courseid): int {
        global $DB;
        $cfg = self::get($courseid);
        if (empty($cfg['usecoursedates'])) {
            return 0;
        }
        return max(0, (int) $DB->get_field('course', 'startdate', ['id' => $courseid]));
    }
}
