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
 * Support functions: students, groups, texts, navigation and activity map.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class helper {
    /** @var string[] Views of the selector (tertiary navigation). */
    public const VIEWS = ['overview', 'students', 'item', 'followup', 'expedientes', 'validation', 'diagnostics', 'settings',
        'help'];

    /**
     * Runs a query and returns all rows as a list (without relying on the first column as key).
     *
     * @param string $sql
     * @param array $params
     * @return \stdClass[]
     */
    public static function fetch(string $sql, array $params = []): array {
        global $DB;
        $rows = [];
        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $row) {
            $rows[] = $row;
        }
        $rs->close();
        return $rows;
    }

    /**
     * Text to compare in a search: without capitals or accents ("Pérez" and "perez" match).
     *
     * @param string $text
     * @return string
     */
    public static function fold(string $text): string {
        return \core_text::strtolower(\core_text::specialtoascii($text));
    }

    /**
     * Whether the text contains all the searched words, in any order and ignoring capitals and accents.
     *
     * @param string $text
     * @param string $q
     * @return bool
     */
    public static function matches(string $text, string $q): bool {
        $text = self::fold($text);
        foreach (preg_split('/\s+/u', self::fold($q), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if (strpos($text, $word) === false) {
                return false;
            }
        }
        return true;
    }

    /**
     * Enrolled (active) students of the course.
     *
     * @param \context_course $context
     * @param int $groupid
     * @param int[]|null $userids Limit to these users.
     * @return \stdClass[] Indexed by id.
     */
    public static function get_students(\context_course $context, int $groupid = 0, ?array $userids = null): array {
        $users = get_enrolled_users(
            $context,
            'moodle/course:isincompletionreports',
            $groupid,
            'u.*',
            'u.lastname, u.firstname',
            0,
            0,
            true
        );
        if ($userids !== null) {
            $users = array_intersect_key($users, array_flip($userids));
        }
        return $users;
    }

    /**
     * Students a user can see (honours separate groups mode).
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param int|null $userid Default, the current user.
     * @return int[]|null null = all.
     */
    public static function allowed_userids(\stdClass $course, \context_course $context, ?int $userid = null): ?array {
        global $USER;
        $userid = $userid ?? (int) $USER->id;
        if (
            groups_get_course_groupmode($course) != SEPARATEGROUPS
                || has_capability('moodle/site:accessallgroups', $context, $userid)
        ) {
            return null;
        }
        $ids = [];
        foreach (array_keys(groups_get_all_groups($course->id, $userid, 0, 'g.id')) as $groupid) {
            foreach (self::group_member_ids((int) $groupid) as $uid) {
                $ids[$uid] = $uid;
            }
        }
        return array_values($ids);
    }

    /**
     * Groups (category cohorts or course groups) the current user can choose.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @return \stdClass[]
     */
    public static function visible_groups(\stdClass $course, \context_course $context): array {
        return brigades::visible($course, $context);
    }

    /**
     * Ids of the members of a Moodle group (for separate groups mode).
     *
     * @param int $groupid
     * @return int[]
     */
    public static function group_member_ids(int $groupid): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select('groups_members', 'userid', 'groupid = :g', ['g' => $groupid]));
    }

    /**
     * Group of each student (category cohort or course groups).
     *
     * @param int $courseid
     * @return string[][] userid => [names]
     */
    public static function user_groups(int $courseid): array {
        return brigades::labels($courseid);
    }

    /**
     * Name of the risk level.
     *
     * @param int $level
     * @return string
     */
    public static function level_name(int $level): string {
        return get_string('level_' . $level, 'local_alertatemprana');
    }

    /**
     * Short note under the level label: the reason ("because of failed assessments") if the level was set by a rule, because
     * then the score is only the threshold of the rule and not a measure; otherwise, the score ("score 42").
     *
     * @param array|null $r Result of a student.
     * @return string Empty if there is no score.
     */
    public static function level_note(?array $r): string {
        if (!empty($r['noevals'])) {
            return get_string('noevals_tag', 'local_alertatemprana');
        }
        if (!empty($r['forced'])) {
            return get_string('forcedtag_' . $r['forced'], 'local_alertatemprana');
        }
        if (!isset($r['score']) || empty($r['level'])) {
            return '';
        }
        return get_string('scoretag', 'local_alertatemprana', round((float) $r['score']));
    }

    /**
     * CSS class of the risk level.
     *
     * @param int $level
     * @return string
     */
    public static function level_class(int $level): string {
        return 'lat-lv' . $level;
    }

    /**
     * Name of a follow-up status.
     *
     * @param string $status
     * @return string
     */
    public static function status_name(string $status): string {
        return get_string('status_' . $status, 'local_alertatemprana');
    }

    /**
     * Short name of an indicator.
     *
     * @param string $key
     * @return string
     */
    public static function component_name(string $key): string {
        return get_string('comp_' . $key, 'local_alertatemprana');
    }

    /**
     * Discreet signature shown at the bottom of all the plugin screens.
     *
     * @return string
     */
    public static function footer(): string {
        $credit = \html_writer::div(
            get_string('developedby', 'local_alertatemprana') . ' jbulies',
            'footer-left'
        );
        return \html_writer::div($credit, 'lat-credit');
    }

    /**
     * "?" help icon (the same as Moodle's): clicking or tapping it shows an explanation.
     * It uses the strings h_<name> (title) and h_<name>_help (text).
     *
     * @param string $name
     * @return string
     */
    public static function help(string $name): string {
        global $OUTPUT;
        return $OUTPUT->help_icon('h_' . $name, 'local_alertatemprana');
    }

    /**
     * Short date for the axis of a chart ("18 Dec"): long dates are wider than the margin of the chart on phones.
     *
     * @param int $time Timestamp.
     * @return string
     */
    public static function chart_date(int $time): string {
        return userdate($time, get_string('chart_date', 'local_alertatemprana'));
    }

    /**
     * Rendered chart with its height: Moodle draws it to fill the height of its container, and without a fixed height
     * each chart came out at a different height (squashed or with gaps beside it). The first time on the page it loads the
     * module that makes numeric axes start at 0 (Chart.js 4 ignores the minimum set by Moodle).
     *
     * @param \core\chart_base $chart
     * @param float $height Height in rem.
     * @return string HTML
     */
    public static function chart(\core\chart_base $chart, float $height = 16.0): string {
        global $OUTPUT, $PAGE;
        static $axesready = false;
        if (!$axesready) {
            $PAGE->requires->js_call_amd('local_alertatemprana/charts', 'init');
            $axesready = true;
        }
        return '<div class="lat-chart" style="--lat-chart-h: ' . sprintf('%.2f', $height) . 'rem">' .
            $OUTPUT->render($chart) . '</div>';
    }

    /**
     * Whole percentages that add up to exactly 100 (largest remainder method): the parts that lost most decimals
     * get the missing point, and a part with someone has at least 1 %. With decimals, the floating point sum
     * may exceed 100 by a millionth, and the chart stretches the axis up to 120 (Chart.js ignores the maximum set by
     * Moodle).
     *
     * @param int[] $counts Count of each part.
     * @return int[] Percentage of each part, in the same order (all 0 if there is none).
     */
    public static function percentages(array $counts): array {
        $total = array_sum($counts);
        if ($total <= 0) {
            return array_map(fn() => 0, $counts);
        }
        $out = [];
        $rest = [];
        foreach ($counts as $i => $n) {
            $exact = 100 * $n / $total;
            $out[$i] = (int) floor($exact);
            $rest[$i] = $exact - $out[$i];
        }
        arsort($rest);
        foreach (array_slice(array_keys($rest), 0, 100 - array_sum($out)) as $i) {
            $out[$i]++;
        }
        // A part with someone does not stay at 0 %: the point comes from the largest part.
        foreach ($counts as $i => $n) {
            if ($n > 0 && $out[$i] === 0) {
                $out[$i] = 1;
                $out[array_search(max($out), $out, true)]--;
            }
        }
        return $out;
    }

    /**
     * Whole percentages of high and medium risk of a group, shared with percentages() so that high + medium + the
     * rest add up to 100 and high + medium is the percentage at risk (rounded separately they could add up to 101).
     *
     * @param int $high
     * @param int $medium
     * @param int $total Students of the group.
     * @return int[] [high, medium]
     */
    public static function risk_pcts(int $high, int $medium, int $total): array {
        [$h, $m] = self::percentages([$high, $medium, max(0, $total - $high - $medium)]);
        return [$h, $m];
    }

    /**
     * Risk bar of a row (risk_bar template): widths with decimals so the bar is accurate, and texts as
     * whole numbers that add up.
     *
     * @param int $high
     * @param int $medium
     * @param int $total Students of the row.
     * @return array [barhigh, barmedium, high, medium, bartotal, bartext]
     */
    public static function risk_bar(int $high, int $medium, int $total): array {
        [$hpct, $mpct] = self::risk_pcts($high, $medium, $total);
        return [
            'barhigh' => $total ? round(100 * $high / $total, 1) : 0,
            'barmedium' => $total ? round(100 * $medium / $total, 1) : 0,
            'high' => $hpct,
            'medium' => $mpct,
            'bartotal' => ($hpct + $mpct) . ' %',
            'bartext' => get_string('site_bar', 'local_alertatemprana', (object) ['high' => $hpct, 'medium' => $mpct]),
        ];
    }

    /**
     * Class of an alert figure card: its colour only when there is something (with 0, grey).
     *
     * @param int $value
     * @param string $class Class with a value (lat-lv3, lat-lv2…).
     * @return string
     */
    public static function kpi_class(int $value, string $class): string {
        return $value > 0 ? $class : 'lat-lv0';
    }

    /**
     * Several help icons for the templates.
     *
     * @param string[] $names
     * @return string[] name => HTML
     */
    public static function helps(array $names): array {
        $out = [];
        foreach ($names as $name) {
            $out[$name] = self::help($name);
        }
        return $out;
    }

    /**
     * Help icon of an indicator (strings comp_<indicator> and comp_<indicator>_help).
     *
     * @param string $key
     * @return string
     */
    public static function component_help(string $key): string {
        global $OUTPUT;
        return $OUTPUT->help_icon('comp_' . $key, 'local_alertatemprana');
    }

    /**
     * Sentence that explains the value of an indicator for a student.
     *
     * @param string $key
     * @param array $comp Indicator data.
     * @return string
     */
    public static function describe(string $key, array $comp): string {
        $d = $comp['data'] ?? [];
        $s = fn(string $id, $a = null) => get_string($id, 'local_alertatemprana', $a);
        if (($comp['risk'] ?? null) === null) {
            return $s('desc_nodata');
        }
        switch ($key) {
            case 'inactivity':
                if (!empty($d['never'])) {
                    $text = $s((int) $d['days'] === 1 ? 'desc_inactivity_never_one' : 'desc_inactivity_never', $d['days']);
                } else if ($d['days'] <= 1 && !empty($d['recess'])) {
                    return $s('desc_inactivity_recess');
                } else {
                    $text = $d['days'] <= 1 ? $s('desc_inactivity_recent') : $s('desc_inactivity', $d['days']);
                }
                // The days without classes are not counted: it is said, so that the figure matches the calendar.
                return $text . (!empty($d['recess']) ? ' ' . $s('desc_recess', $d['recess']) : '');
            case 'frequency':
                return $s((int) $d['days'] === 1 ? 'desc_frequency_one' : 'desc_frequency', (object) $d);
            case 'trend':
                return $s('desc_trend', (object) $d);
            case 'gradeperf':
                return $s('desc_gradeperf', (object) $d);
            case 'gradefail':
                return $s((int) $d['total'] === 1 ? 'desc_gradefail_one' : 'desc_gradefail', (object) $d);
            case 'missed':
                return $s((int) $d['total'] === 1 ? 'desc_missed_one' : 'desc_missed', (object) $d);
            case 'assign':
                if ($d['late'] > 0) {
                    return $s('desc_assign_late', (object) $d);
                }
                return $s((int) $d['total'] === 1 ? 'desc_assign_one' : 'desc_assign', (object) $d);
            case 'forum':
                return $s((int) $d['posts'] === 1 ? 'desc_forum_one' : 'desc_forum', (object) $d);
        }
        return '';
    }

    /** @var string[] Participation indicators (access to the platform). */
    private const ACCESS_KEYS = ['inactivity', 'frequency', 'trend', 'forum'];

    /** @var string[] Rule => indicator that explains it. */
    private const RULE_COMPONENT = ['failures' => 'gradefail', 'performance' => 'gradeperf', 'inactivity' => 'inactivity'];

    /**
     * Main risk factors of a student. The best access indicator and the best academic one
     * (grades, assessments without result, assignments) are chosen before filling by contribution, so that access, which
     * usually weighs more, does not hide the grades; and the indicators that trigger a risk rule always have priority.
     *
     * @param array $result Result of calculator for a student.
     * @param int $max
     * @return string[] Sentences.
     */
    public static function factors(array $result, int $max = 3): array {
        return array_map(fn($key) => self::describe($key, $result['components'][$key]), self::factor_keys($result, $max));
    }

    /**
     * Risk factors that are not already the reason of a rule met, with the name of their indicator.
     *
     * @param array $result Result of calculator for a student.
     * @param int $max
     * @return array[] [['key', 'label', 'text']]
     */
    public static function extra_factor_items(array $result, int $max = 2): array {
        $rulekeys = [];
        foreach (array_keys($result['reasons'] ?? []) as $rule) {
            if (isset(self::RULE_COMPONENT[$rule])) {
                $rulekeys[] = self::RULE_COMPONENT[$rule];
            }
        }
        $keys = array_values(array_diff(self::factor_keys($result, $max + count($rulekeys)), $rulekeys));
        return array_map(fn($key) => [
            'key' => $key,
            'label' => self::component_name($key),
            'text' => self::describe($key, $result['components'][$key]),
        ], array_slice($keys, 0, $max));
    }

    /**
     * Indicators that explain the risk most, in order (see factors()).
     *
     * @param array $result
     * @param int $max
     * @return string[] Indicator keys.
     */
    private static function factor_keys(array $result, int $max): array {
        $points = [];
        foreach ($result['components'] as $key => $comp) {
            if ($comp['risk'] !== null && $comp['risk'] >= 0.5 && ($comp['points'] ?? 0) > 0) {
                $points[$key] = (float) $comp['points'];
            }
        }
        // The indicators of a rule met count even if their risk is moderate.
        $forced = [];
        foreach (array_keys($result['reasons'] ?? []) as $rule) {
            $key = self::RULE_COMPONENT[$rule] ?? null;
            if ($key !== null && isset($result['components'][$key]) && $result['components'][$key]['risk'] !== null) {
                $points[$key] = max($points[$key] ?? 0.0, (float) ($result['components'][$key]['points'] ?? 0));
                $forced[$key] = true;
            }
        }
        $rank = fn(string $key): float => $points[$key] + (isset($forced[$key]) ? 1000 : 0);
        $access = array_filter(array_keys($points), fn($k) => in_array($k, self::ACCESS_KEYS, true));
        $academic = array_diff(array_keys($points), $access);
        usort($access, fn($x, $y) => $rank($y) <=> $rank($x));
        usort($academic, fn($x, $y) => $rank($y) <=> $rank($x));
        $chosen = [];
        $pools = [$academic, $access];
        // First the best of each group; then whatever is missing in order of contribution.
        foreach ($max >= 2 ? $pools : [] as $pool) {
            if ($pool && count($chosen) < $max) {
                $chosen[] = array_shift($pool);
            }
        }
        $rest = array_values(array_diff(array_merge($academic, $access), $chosen));
        usort($rest, fn($x, $y) => $rank($y) <=> $rank($x));
        $chosen = array_merge($chosen, array_slice($rest, 0, max(0, $max - count($chosen))));
        usort($chosen, fn($x, $y) => $rank($y) <=> $rank($x));
        return $chosen;
    }

    /**
     * Risk rules met by a student, each with its level and the sentence that explains it. All are shown,
     * even if the score is already above the threshold of the rule.
     *
     * @param array $result Result of calculator for a student.
     * @return array[] List of ['label', 'text', 'levelclass', 'levelname'], from highest to lowest level.
     */
    public static function reason_items(array $result): array {
        $items = [];
        foreach ($result['reasons'] ?? [] as $rule => $level) {
            $key = self::RULE_COMPONENT[$rule] ?? null;
            if ($key === null || !isset($result['components'][$key])) {
                continue;
            }
            $items[] = [
                'level' => (int) $level,
                'label' => get_string('reason_' . $rule, 'local_alertatemprana'),
                'text' => self::describe($key, $result['components'][$key]),
                'levelclass' => self::level_class((int) $level),
                'levelname' => self::level_name((int) $level),
            ];
        }
        usort($items, fn($x, $y) => $y['level'] <=> $x['level']);
        return $items;
    }

    /**
     * "Back" link of the pages that are not inside a course (appointments, help of the tutor and of the
     * administration). It goes back to the page it came from (returnurl parameter); if there is none, to "My year / My group"
     * or to "Early warning", according to the role.
     *
     * @return array ['url' => string, 'label' => string, 'returnurl' => string] or [] if there is nowhere to go back to.
     */
    public static function back_link(): array {
        global $DB, $USER;
        $return = optional_param('returnurl', '', PARAM_LOCALURL);
        if ($return !== '') {
            $url = new \moodle_url($return);
            $label = get_string('back', 'local_alertatemprana');
            $path = $url->get_path(false);
            $courseid = (int) $url->get_param('id');
            if (str_ends_with($path, '/local/alertatemprana/index.php') && $courseid) {
                $name = $DB->get_field('course', 'fullname', ['id' => $courseid]);
                if ($name !== false) {
                    $label = get_string('back_to', 'local_alertatemprana', format_string($name));
                }
            } else if (
                str_ends_with($path, '/local/alertatemprana/global.php')
                || (str_ends_with($path, '/local/alertatemprana/mybrigades.php') && $url->get_param('tab') === 'all')
            ) {
                $label = get_string('back_to_list', 'local_alertatemprana');
            } else if (str_ends_with($path, '/local/alertatemprana/mybrigades.php') && guides::nav_label() !== '') {
                $label = get_string('back_to', 'local_alertatemprana', guides::nav_label());
            }
            return ['url' => $url->out(false), 'label' => $label, 'returnurl' => $url->out_as_local_url(false)];
        }
        if (guides::can_view_all() || guides::active((int) $USER->id)) {
            return ['url' => (new \moodle_url('/local/alertatemprana/mybrigades.php'))->out(false),
                'label' => get_string('back_to', 'local_alertatemprana', guides::nav_label()), 'returnurl' => ''];
        }
        return [];
    }

    /**
     * URL of a plugin view.
     *
     * @param int $courseid
     * @param string $view
     * @param array $extra Additional parameters.
     * @return \moodle_url
     */
    public static function url(int $courseid, string $view = 'overview', array $extra = []): \moodle_url {
        return new \moodle_url('/local/alertatemprana/index.php', ['id' => $courseid, 'view' => $view] + $extra);
    }

    /**
     * Tertiary navigation bar: view selector and actions.
     *
     * @param int $courseid
     * @param string $current Current view.
     * @param \context_course $context
     * @param string $actions HTML of the actions on the right.
     * @return string
     */
    public static function tertiary_navigation(
        int $courseid,
        string $current,
        \context_course $context,
        string $actions = ''
    ): string {
        global $OUTPUT;
        $options = [];
        $selected = null;
        foreach (self::VIEWS as $view) {
            if ($view === 'settings' && !has_capability('local/alertatemprana:configure', $context)) {
                continue;
            }
            $url = self::url($courseid, $view)->out(false);
            $options[$url] = get_string('view_' . $view, 'local_alertatemprana');
            if ($view === $current) {
                $selected = $url;
            }
        }
        $select = new \core\output\select_menu('alertaview', $options, $selected);
        $select->set_label(get_string('viewselector', 'local_alertatemprana'), ['class' => 'visually-hidden']);
        $html = \html_writer::tag(
            'div',
            $OUTPUT->render_from_template('core/tertiary_navigation_selector', $select->export_for_template($OUTPUT)),
            ['class' => 'navitem']
        );
        if ($actions !== '') {
            $html .= \html_writer::div($actions, 'navitem ms-auto lat-actions');
        }
        return \html_writer::tag(
            'div',
            $html,
            ['class' => 'tertiary-navigation full-width-bottom-border ms-0 d-flex align-items-center', 'id' =>
                'tertiary-navigation']
        );
    }

    /**
     * Events per day of a group of students.
     *
     * @param int $courseid
     * @param int[] $userids
     * @param int $since
     * @param int $until
     * @return int[] Day index (days since 1970 in the user's time zone) => events.
     */
    public static function day_counts(int $courseid, array $userids, int $since, int $until): array {
        global $DB;
        if (!$userids || !$DB->get_manager()->table_exists('logstore_standard_log')) {
            return [];
        }
        $offset = calculator::tz_offset($until);
        // Days already closed (with an hour of margin for the logs written at the end of a request)
        // do not change: they are cached. The first (partial) day and the recent ones are always counted live.
        $first = (int) floor(($since + $offset) / DAYSECS) + 1;
        $today = (int) floor(($until + $offset) / DAYSECS);
        $closed = $until - ($today * DAYSECS - $offset) >= HOURSECS ? $today : $today - 1;
        if ($first >= $closed) {
            return self::count_days($courseid, $userids, $offset, $since, $until);
        }
        $edge1 = $first * DAYSECS - $offset - 1;
        $edge2 = $closed * DAYSECS - $offset - 1;
        $ids = array_map('intval', $userids);
        sort($ids);
        $key = 'd' . md5($courseid . '|' . implode(',', $ids) . '|' . $first . '|' . $closed . '|' . $offset);
        $cache = \cache::make('local_alertatemprana', 'activity');
        $middle = $cache->get($key);
        if (!is_array($middle)) {
            $middle = self::count_days($courseid, $userids, $offset, $edge1, $edge2);
            $cache->set($key, $middle);
        }
        // The three ranges do not overlap: each day comes from only one.
        return self::count_days($courseid, $userids, $offset, $since, $edge1) + $middle
            + self::count_days($courseid, $userids, $offset, $edge2, $until);
    }

    /**
     * Counts the events per day in the interval (from, to].
     *
     * @param int $courseid
     * @param int[] $userids
     * @param int $offset Time offset.
     * @param int $from Exclusive.
     * @param int $to Inclusive.
     * @return int[] Day index => events.
     */
    private static function count_days(int $courseid, array $userids, int $offset, int $from, int $to): array {
        global $DB;
        if ($to <= $from) {
            return [];
        }
        [$uinsql, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'dc');
        $expr = "FLOOR((timecreated + $offset) / 86400.0)";
        $sql = "SELECT $expr AS day, COUNT(1) AS n
                  FROM {logstore_standard_log}
                 WHERE courseid = :courseid AND anonymous = 0 AND timecreated > :since AND timecreated <= :until
                       AND userid $uinsql
              GROUP BY $expr";
        $counts = [];
        foreach (self::fetch($sql, ['courseid' => $courseid, 'since' => $from, 'until' => $to] + $uparams) as $row) {
            $counts[(int) $row->day] = (int) $row->n;
        }
        return $counts;
    }

    /**
     * Builds the weekly heat map (rows = days of the week, columns = weeks).
     *
     * @param int[] $counts Result of day_counts().
     * @param int $weeks Number of weeks.
     * @param int|null $until Final moment (default, now).
     * @param int $coursestart Course start (0 = do not number the weeks).
     * @return array Context for the template.
     */
    public static function heatmap(array $counts, int $weeks = 12, ?int $until = null, int $coursestart = 0): array {
        $until = $until ?? time();
        $offset = calculator::tz_offset($until);
        $today = (int) floor(($until + $offset) / DAYSECS);
        $monday = $today - (($today + 3) % 7);
        $first = $monday - 7 * ($weeks - 1);
        $max = $counts ? max($counts) : 0;
        $rows = [];
        for ($wd = 0; $wd < 7; $wd++) {
            $cells = [];
            for ($w = 0; $w < $weeks; $w++) {
                $day = $first + 7 * $w + $wd;
                if ($day > $today) {
                    $cells[] = ['future' => true];
                    continue;
                }
                $n = $counts[$day] ?? 0;
                $level = $n <= 0 || $max <= 0 ? 0 : max(1, (int) ceil(4 * $n / $max));
                $date = userdate($day * DAYSECS - $offset + 3600, get_string('strftimedatefullshort', 'langconfig'));
                $cells[] = [
                    'future' => false,
                    'level' => $level,
                    'title' => get_string('heat_cell', 'local_alertatemprana', (object) ['date' => $date, 'n' => $n]),
                ];
            }
            $rows[] = ['label' => get_string('wd' . $wd, 'local_alertatemprana'), 'cells' => $cells];
        }
        $labels = [];
        for ($w = 0; $w < $weeks; $w++) {
            $number = 0;
            if ($coursestart > 0) {
                $weekstart = ($first + 7 * $w) * DAYSECS - $offset + 3600;
                $number = (int) floor(($weekstart - $coursestart) / WEEKSECS) + 1;
            }
            $labels[] = ['text' => $number >= 1 ? (string) $number : ''];
        }
        return [
            'rows' => $rows,
            'total' => array_sum($counts),
            'has' => $max > 0,
            'weeks' => $weeks,
            'weeklabels' => $labels,
            'hasweeklabels' => $coursestart > 0,
        ];
    }

    /**
     * HTML of a user's picture.
     *
     * @param \stdClass $user
     * @param int $courseid
     * @param int $size
     * @return string
     */
    public static function picture(\stdClass $user, int $courseid, int $size = 36): string {
        global $OUTPUT;
        return $OUTPUT->user_picture($user, ['size' => $size, 'courseid' => $courseid, 'link' => false, 'class' => 'lat-avatar']);
    }

    /**
     * Fecha corta y legible.
     *
     * @param int|null $time
     * @return string
     */
    public static function date(?int $time): string {
        return $time ? userdate($time, get_string('strftimedatetimeshort', 'langconfig')) : '-';
    }
}
