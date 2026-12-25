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
 * Recesses: periods without classes, on the whole site or in some categories. Their days do not count against the
 * student (inactivity, frequency, trend) nor the teacher ("no follow-up"), and no notices are sent meanwhile.
 *
 * They are kept in the plugin settings (a few a year). A recess goes from its first day without classes to the day
 * the classes resume (not included); without that day, it is still open.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recess {
    /** @var string Setting where they are stored (JSON). */
    public const CONFIG = 'recesses';

    /**
     * All the recesses, the latest first.
     *
     * @return array[] id => [id, start, end (0 = open), categories (empty = whole site)]
     */
    public static function all(): array {
        $stored = json_decode((string) get_config('local_alertatemprana', self::CONFIG), true);
        $list = [];
        foreach (is_array($stored) ? $stored : [] as $r) {
            $list[(int) $r['id']] = ['id' => (int) $r['id'], 'start' => (int) $r['start'], 'end' => (int) $r['end'],
                'categories' => array_map('intval', $r['categories'])];
        }
        uasort($list, fn($a, $b) => [$b['start'], $b['id']] <=> [$a['start'], $a['id']]);
        return $list;
    }

    /**
     * Creates or changes a recess.
     *
     * @param int $id 0 = new.
     * @param int $start First day without classes.
     * @param int $end Day the classes resume (0 = not known yet).
     * @param int[] $categories Categories (with their subcategories); empty, the whole site.
     * @return int Id of the recess.
     */
    public static function save(int $id, int $start, int $end = 0, array $categories = []): int {
        if ($start <= 0 || ($end > 0 && $end <= $start)) {
            throw new \coding_exception('A recess must end after it starts');
        }
        $list = self::all();
        if ($id && !isset($list[$id])) {
            throw new \moodle_exception('invalidrecord', 'error');
        }
        $id = $id ?: ($list ? max(array_keys($list)) : 0) + 1;
        $list[$id] = ['id' => $id, 'start' => $start, 'end' => $end,
            'categories' => array_values(array_unique(array_map('intval', $categories)))];
        self::store($list);
        return $id;
    }

    /**
     * Deletes a recess: its days count again.
     *
     * @param int $id
     */
    public static function delete(int $id): void {
        $list = self::all();
        unset($list[$id]);
        self::store($list);
    }

    /**
     * Stores the list, leaves a record in Moodle's log of setting changes and refreshes today's snapshots.
     *
     * @param array[] $list
     */
    private static function store(array $list): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $old = get_config('local_alertatemprana', self::CONFIG);
        $new = json_encode(array_values($list));
        set_config(self::CONFIG, $new, 'local_alertatemprana');
        add_to_config_log(self::CONFIG, $old === false ? null : $old, $new, 'local_alertatemprana');
        \local_alertatemprana\task\refresh_today_task::queue();
    }

    /**
     * Periods without classes of a category (its own, those of its parent categories and those of the whole site).
     *
     * @param int $categoryid 0 = only those of the whole site.
     * @return array[] [start, end (not included; PHP_INT_MAX if open)], in order and without overlaps
     */
    public static function periods(int $categoryid): array {
        global $DB;
        $all = self::all();
        if (!$all) {
            return [];
        }
        $path = '';
        if ($categoryid && array_filter($all, fn($r) => $r['categories'])) {
            $path = (string) $DB->get_field('course_categories', 'path', ['id' => $categoryid]);
        }
        return self::merge($all, $path);
    }

    /**
     * Periods without classes of several courses, with a single query.
     *
     * @param int[] $courseids
     * @return array courseid => periods (as in periods())
     */
    public static function course_periods(array $courseids): array {
        global $DB;
        $all = self::all();
        if (!$all || !$courseids) {
            return array_fill_keys($courseids, []);
        }
        $paths = [];
        if (array_filter($all, fn($r) => $r['categories'])) {
            foreach (array_chunk($courseids, 1000) as $chunk) {
                [$in, $params] = $DB->get_in_or_equal($chunk);
                $paths += $DB->get_records_sql_menu(
                    "SELECT c.id, cc.path FROM {course} c JOIN {course_categories} cc ON cc.id = c.category WHERE c.id $in",
                    $params
                );
            }
        }
        $out = [];
        foreach ($courseids as $cid) {
            $out[$cid] = self::merge($all, (string) ($paths[$cid] ?? ''));
        }
        return $out;
    }

    /**
     * Recesses that apply to a category path, joined when they overlap.
     *
     * @param array[] $all
     * @param string $path Path of the category (/1/5/9), empty for the whole site only.
     * @return array[]
     */
    private static function merge(array $all, string $path): array {
        $ids = array_map('intval', array_filter(explode('/', $path)));
        $found = [];
        foreach ($all as $r) {
            if (!$r['categories'] || array_intersect($r['categories'], $ids)) {
                $found[] = [$r['start'], $r['end'] ?: PHP_INT_MAX];
            }
        }
        sort($found);
        $out = [];
        foreach ($found as [$start, $end]) {
            $last = count($out) - 1;
            if ($last >= 0 && $start <= $out[$last][1]) {
                $out[$last][1] = max($out[$last][1], $end);
            } else {
                $out[] = [$start, $end];
            }
        }
        return $out;
    }

    /**
     * Start of the recess in which a moment falls.
     *
     * @param array[] $periods From periods().
     * @param int $time
     * @return int 0 if there were classes.
     */
    public static function since(array $periods, int $time): int {
        foreach ($periods as [$start, $end]) {
            if ($time >= $start && $time < $end) {
                return $start;
            }
        }
        return 0;
    }

    /**
     * Time with classes between two moments, in seconds.
     *
     * @param array[] $periods From periods().
     * @param int $from
     * @param int $to
     * @return int
     */
    public static function class_time(array $periods, int $from, int $to): int {
        $time = max(0, $to - $from);
        foreach ($periods as [$start, $end]) {
            $time -= max(0, min($end, $to) - max($start, $from));
        }
        return $time;
    }

    /**
     * Moment from which a given time with classes has passed: the start of a window that skips the recesses.
     *
     * @param array[] $periods From periods().
     * @param int $until End of the window.
     * @param int $seconds Length of the window.
     * @return int
     */
    public static function back(array $periods, int $until, int $seconds): int {
        foreach (array_reverse($periods) as [$start, $end]) {
            if ($start >= $until) {
                continue;
            }
            $after = $until - min($until, $end);
            if ($seconds <= $after) {
                break;
            }
            $seconds -= $after;
            $until = $start;
        }
        return $until - $seconds;
    }

    /**
     * Whether the user can suspend and resume the classes.
     *
     * @return bool
     */
    public static function can_manage(): bool {
        return has_capability('local/alertatemprana:managerecess', \context_system::instance());
    }

    /**
     * Where a recess applies, in words.
     *
     * @param array $recess
     * @return string Plain text, already formatted.
     */
    public static function scope(array $recess): string {
        if (!$recess['categories']) {
            return get_string('recess_site', 'local_alertatemprana');
        }
        $names = array_intersect_key(
            \core_course_category::make_categories_list('', 0, ' / '),
            array_flip($recess['categories'])
        );
        return $names ? implode(', ', $names) : get_string('recess_nocategory', 'local_alertatemprana');
    }

    /**
     * Notice of the recess in progress in a category.
     *
     * @param int $categoryid 0 = the whole site.
     * @return string Empty if there are classes.
     */
    public static function notice(int $categoryid): string {
        $since = self::since(self::periods($categoryid), time());
        return $since ? get_string(
            'banner_recess',
            'local_alertatemprana',
            userdate($since, get_string('strftimedaydate', 'langconfig'))
        ) : '';
    }

    /**
     * Notices of all the recesses in progress, for the management.
     *
     * @return string[]
     */
    public static function notices(): array {
        $out = [];
        foreach (self::all() as $r) {
            if (self::since([[$r['start'], $r['end'] ?: PHP_INT_MAX]], time())) {
                $out[] = get_string('recess_notice', 'local_alertatemprana', (object) [
                    'scope' => self::scope($r),
                    'date' => userdate($r['start'], get_string('strftimedaydate', 'langconfig')),
                ]);
            }
        }
        return $out;
    }

    /**
     * Mark for the label of a chart whose date falls in a recess.
     *
     * @param array[] $periods From periods().
     * @param int $time
     * @return string
     */
    public static function mark(array $periods, int $time): string {
        return self::since($periods, $time) ? ' · ' . get_string('recess_mark', 'local_alertatemprana') : '';
    }
}
