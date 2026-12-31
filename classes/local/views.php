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

use core\chart_axis;
use core\chart_bar;
use core\chart_line;
use core\chart_series;

/**
 * Prepares the data of each view for the templates.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class views {
    /** @var string[] Situations the global list can be filtered by. */
    public const GLOBAL_FILTERS = ['risk', 'high', 'medium', 'unattended', 'multi', 'failing', 'failing2', 'failed', 'history'];

    /** @var string[] Colour of each state of an assessment. */
    private const EVALCLASS = ['passed' => 'lat-lv1', 'failed' => 'lat-lv3', 'missing' => 'lat-lv2', 'pending' => 'lat-lv0',
        'notapplicable' => 'lat-lv0'];

    /** @var string[] Colour of each state of an assignment. */
    private const ASSIGNCLASS = ['submitted' => 'lat-lv1', 'graded' => 'lat-lv1', 'late' => 'lat-lv2', 'missing' => 'lat-lv3',
        'notdue' => 'lat-lv0', 'notapplicable' => 'lat-lv0'];

    /** @var string[] Colour of each level (0 no data, 1 green, 2 yellow, 3 red). */
    private const LEVEL_COLORS = [0 => '#8a94a3', 1 => '#2f8f5b', 2 => '#e8a317', 3 => '#c8372d'];

    /**
     * Results visible to the current user (groups and group filter).
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $data Result of the calculator.
     * @param int $groupid
     * @return array userid => result
     */
    public static function scope(\stdClass $course, \context_course $context, array $data, int $groupid = 0): array {
        $users = $data['users'];
        $allowed = helper::allowed_userids($course, $context);
        if ($allowed !== null) {
            $users = array_intersect_key($users, array_flip($allowed));
        }
        if ($groupid) {
            $users = array_intersect_key($users, array_flip(brigades::members((int) $course->id, $groupid)));
        }
        return $users;
    }

    /**
     * Validates the requested group against the groups the user can see.
     *
     * @param int $groupid
     * @param \stdClass[] $groups
     * @return int
     */
    public static function valid_group(int $groupid, array $groups): int {
        return isset($groups[$groupid]) ? $groupid : 0;
    }

    /**
     * Text "N days ago" of the last access.
     *
     * @param array $r Result of a student.
     * @return string
     */
    public static function last_access_text(array $r): string {
        if ($r['neverseen']) {
            return get_string('never');
        }
        if ($r['daysinactive'] === null) {
            return get_string('comp_nodata', 'local_alertatemprana');
        }
        if ($r['daysinactive'] < 1) {
            return get_string('ago_today', 'local_alertatemprana');
        }
        return $r["daysinactive"] == 1 ? get_string("ago_day", "local_alertatemprana") : get_string(
            "ago_days",
            "local_alertatemprana",
            $r["daysinactive"]
        );
    }

    /**
     * Explains why a rule raised the score.
     *
     * @param array $r Result of a student.
     * @return string
     */
    public static function forced_text(array $r): string {
        return get_string('forced_' . $r['forced'], 'local_alertatemprana', (object) [
            'raw' => round($r['rawscore'] ?? 0),
            'score' => round($r['score']),
        ]);
    }

    /**
     * Notice about the phase of the course (not started yet, initial phase or ended).
     *
     * @param array $tl Result of calculator::timeline().
     * @param array $cfg
     * @return array
     */
    public static function banner(array $tl, array $cfg): array {
        $running = in_array($tl['phase'], ['initial', 'running'], true);
        if ($running && !empty($tl['recess']) && empty($tl['noevals'])) {
            return ['has' => true, 'class' => 'alert-info', 'text' => get_string(
                'banner_recess',
                'local_alertatemprana',
                userdate($tl['recess'], get_string('strftimedaydate', 'langconfig'))
            )];
        }
        if (!$tl['use']) {
            return ['has' => false];
        }
        $date = fn(int $t): string => userdate($t, get_string('strftimedaydate', 'langconfig'));
        if (!empty($tl['noevals']) && in_array($tl['phase'], ['initial', 'running'], true)) {
            return ['has' => true, 'class' => 'alert-warning', 'text' => get_string('banner_noevals', 'local_alertatemprana')];
        }
        switch ($tl['phase']) {
            case 'notstarted':
                return ['has' => true, 'class' => 'alert-warning', 'text' => get_string(
                    'banner_notstarted',
                    'local_alertatemprana',
                    $date($tl['start'])
                )];
            case 'initial':
                return ['has' => true, 'class' => 'alert-info', 'text' => get_string(
                    'banner_initial',
                    'local_alertatemprana',
                    (object) [
                    'week' => $tl['classweek'] ?? $tl['week'],
                    'grace' => (int) ($tl['grace'] ?? $cfg['grace_weeks']),
                    ]
                )];
            case 'ended':
                if (!empty($tl['activityend'])) {
                    return ['has' => true, 'class' => 'alert-secondary', 'text' => get_string(
                        'banner_ended_activity',
                        'local_alertatemprana',
                        (object) ['end' => $date($tl['end']), 'activity' => $date($tl['activityend'])]
                    )];
                }
                return ['has' => true, 'class' => 'alert-secondary', 'text' => get_string(
                    'banner_ended',
                    'local_alertatemprana',
                    $date($tl['end'])
                )];
        }
        return ['has' => false];
    }

    /**
     * "Course calendar" panel: current week, progress and dates.
     *
     * @param array $tl Result of calculator::timeline().
     * @return array
     */
    public static function course_panel(array $tl): array {
        if (!$tl['use']) {
            return ['has' => false];
        }
        $fmt = fn(int $t): string => userdate($t, get_string('strftimedatefullshort', 'langconfig'));
        $week = max(0, (int) $tl['week']);
        if ($week < 1) {
            $weektext = get_string('tl_notstarted', 'local_alertatemprana');
        } else if ($tl['weeks']) {
            $weektext = get_string('tl_week', 'local_alertatemprana', (object) ['week' => min($week, $tl['weeks']), 'weeks' =>
                $tl['weeks']]);
        } else {
            $weektext = get_string('tl_week_open', 'local_alertatemprana', $week);
        }
        $remaining = '';
        if ($tl['remaining'] !== null && $tl['phase'] !== 'ended') {
            $remaining = $tl['remaining'] == 1
                ? get_string('tl_remaining_one', 'local_alertatemprana')
                : get_string('tl_remaining', 'local_alertatemprana', $tl['remaining']);
        }
        return [
            'has' => true,
            'weektext' => $weektext,
            'hasend' => $tl['end'] > 0,
            'noend' => $tl['end'] == 0,
            'progress' => (int) ($tl['progress'] ?? 0),
            'start' => $fmt($tl['start']),
            'end' => $tl['end'] > 0 ? $fmt($tl['end']) : '',
            'remaining' => $remaining,
            'hasremaining' => $remaining !== '',
        ];
    }

    /**
     * Rendered chart with its height (see helper::chart()).
     *
     * @param \core\chart_base $chart
     * @param float $height Height in rem.
     * @return string
     */
    private static function chart(\core\chart_base $chart, float $height = 16.0): string {
        return helper::chart($chart, $height);
    }

    /**
     * Summary: triage strip, key indicators, charts and cases that need attention.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $data
     * @param array $cfg
     * @param int $groupid
     * @return array
     */
    public static function overview(\stdClass $course, \context_course $context, array $data, array $cfg, int $groupid): array {
        $users = self::scope($course, $context, $data, $groupid);
        $groups = helper::visible_groups($course, $context);
        $total = count($users);
        $levels = [0 => 0, 1 => 0, 2 => 0, 3 => 0];
        $sum = 0;
        $scored = 0;
        $inactive = 0;
        foreach ($users as $r) {
            $levels[$r['level']]++;
            if ($r['score'] !== null) {
                $sum += $r['score'];
                $scored++;
            }
            if ($r['daysinactive'] >= 7) {
                $inactive++;
            }
        }
        $link = fn(int $level) => helper::url((int) $course->id, 'students', ['level' => $level, 'group' => $groupid])->out(false);
        $kpis = [
            ['label' => get_string('kpi_total', 'local_alertatemprana'), 'value' => $total, 'class' => 'lat-kpi-total', 'url' =>
                $link(-1)],
            ['label' => helper::level_name(3), 'value' => $levels[3], 'class' => 'lat-lv3', 'url' => $link(3)],
            ['label' => helper::level_name(2), 'value' => $levels[2], 'class' => 'lat-lv2', 'url' => $link(2)],
            ['label' => helper::level_name(1), 'value' => $levels[1], 'class' => 'lat-lv1', 'url' => $link(1)],
            ['label' => get_string('kpi_avg', 'local_alertatemprana'), 'value' => $scored ? round($sum / $scored) : '-', 'class' =>
                'lat-kpi-total', 'url' => ''],
            ['label' => get_string('kpi_inactive', 'local_alertatemprana'), 'value' => $inactive, 'class' => 'lat-kpi-total',
                'url' => ''],
        ];

        $segments = [];
        foreach ([3, 2, 1, 0] as $level) {
            if ($levels[$level] > 0 && $total > 0) {
                $segments[] = [
                    'class' => helper::level_class($level),
                    'pct' => round(100 * $levels[$level] / $total, 2),
                    'n' => $levels[$level],
                    'label' => helper::level_name($level),
                    'show' => $levels[$level] / $total >= 0.08,
                ];
            }
        }

        // Mean risk per group.
        $groupchart = '';
        if (!$groupid && count($groups) > 1) {
            $labels = [];
            $values = [];
            $colors = [];
            foreach ($groups as $g) {
                $members = array_flip(brigades::members((int) $course->id, (int) $g->id));
                $gs = 0;
                $gn = 0;
                foreach (array_intersect_key($users, $members) as $r) {
                    if ($r['score'] !== null) {
                        $gs += $r['score'];
                        $gn++;
                    }
                }
                if ($gn > 0) {
                    $labels[] = format_string($g->name);
                    $values[] = round($gs / $gn, 1);
                    $avg = $gs / $gn;
                    $colors[] = $avg >= $cfg['red'] ? self::LEVEL_COLORS[3]
                        : ($avg >= $cfg['amber'] ? self::LEVEL_COLORS[2] : self::LEVEL_COLORS[1]);
                }
            }
            if ($labels) {
                $bar = new chart_bar();
                $series = new chart_series(get_string('kpi_avg', 'local_alertatemprana'), $values);
                $series->set_colors($colors);
                $bar->add_series($series);
                $bar->set_labels($labels);
                $bar->get_yaxis(0, true)->set_min(0);
                $bar->get_yaxis(0, true)->set_max(100);
                $bar->set_legend_options(['display' => false]);
                $groupchart = self::chart($bar);
            }
        }

        // Evolution (snapshots).
        $timeline = '';
        $series = snapshots::series((int) $course->id, array_keys($users));
        if (count($series) >= 2) {
            $labels = [];
            $periods = recess::periods((int) $course->category);
            $by = [3 => [], 2 => [], 1 => []];
            foreach ($series as $date => $counts) {
                $labels[] = helper::chart_date($date) . recess::mark($periods, (int) $date);
                foreach ([3, 2, 1] as $level) {
                    $by[$level][] = $counts[$level] ?? 0;
                }
            }
            $line = new chart_line();
            foreach ([3, 2, 1] as $level) {
                $s = new chart_series(helper::level_name($level), $by[$level]);
                $s->set_color(self::LEVEL_COLORS[$level]);
                $line->add_series($s);
            }
            $line->set_labels($labels);
            $line->get_yaxis(0, true)->set_min(0);
            $timeline = self::chart($line);
        }

        // Activity heat map.
        $weeks = 12;
        $tl = $data['meta']['timeline'];
        $now = calculator::last_moment($tl);
        $heat = helper::heatmap(
            helper::day_counts((int) $course->id, array_keys($users), $now - ($weeks * 7 + 7) * DAYSECS, $now),
            $weeks,
            $now,
            $tl['use'] ? $tl['start'] : 0
        );

        // Most frequent risk factors.
        $factors = [];
        foreach (config::COMPONENTS as $key) {
            $n = 0;
            $applicable = 0;
            foreach ($users as $r) {
                if ($r['components'][$key]['risk'] !== null) {
                    $applicable++;
                    if ($r['components'][$key]['risk'] >= 0.5) {
                        $n++;
                    }
                }
            }
            if ($applicable > 0) {
                $factors[] = [
                    'name' => helper::component_name($key),
                    'n' => $n,
                    'applicable' => $applicable,
                    'pct' => round(100 * $n / $applicable),
                    'class' => $n / $applicable >= 0.5 ? 'lat-lv3' : ($n / $applicable >= 0.25 ? 'lat-lv2' : 'lat-lv1'),
                ];
            }
        }
        usort($factors, fn($a, $b) => $b['pct'] <=> $a['pct']);

        // Cases that need attention (without those the teacher dismissed).
        $latest = casehistory::latest((int) $course->id);
        $dismissed = array_intersect_key(dismissals::active((int) $course->id), $users);
        $attention = [];
        $candidates = array_filter(
            $users,
            fn($r, $uid) => $r['level'] >= calculator::LEVEL_MEDIUM && !isset($dismissed[$uid]),
            ARRAY_FILTER_USE_BOTH
        );
        uasort($candidates, fn($a, $b) => ($b['level'] <=> $a['level']) ?: (($b['score'] ?? 0) <=> ($a['score'] ?? 0)));
        foreach (array_slice($candidates, 0, 8, true) as $uid => $r) {
            $user = $data['students'][$uid];
            $fup = $latest[$uid] ?? null;
            $urgent = $r['level'] == calculator::LEVEL_HIGH && $tl['phase'] === 'running' && $tl['remaining'] !== null &&
                $tl['remaining'] <= 4;
            $attention[] = [
                'urgent' => $urgent,
                'urgenttext' => $urgent ? get_string('urgent_weeks', 'local_alertatemprana', $tl['remaining']) : '',
                'picture' => helper::picture($user, (int) $course->id, 36),
                'name' => fullname($user),
                'url' => helper::url((int) $course->id, 'student', ['userid' => $uid])->out(false),
                'score' => round($r['score'] ?? 0),
                'levelclass' => helper::level_class($r['level']),
                'levelname' => helper::level_name($r['level']),
                'levelnote' => helper::level_note($r),
                'factors' => array_map(fn($t) => ['text' => $t], helper::factors($r, 3)),
                'hasfactors' => (bool) helper::factors($r, 1),
                'status' => $fup ? helper::status_name($fup->status) : get_string('status_none', 'local_alertatemprana'),
                'statusclass' => $fup ? 'lat-st-' . $fup->status : 'lat-st-none',
            ];
        }

        if ($dismissed) {
            $kpis[] = [
                'label' => get_string('kpi_dismissed', 'local_alertatemprana'),
                'value' => count($dismissed),
                'class' => 'lat-kpi-total',
                'url' => helper::url((int) $course->id, 'students', ['dis' => 1, 'group' => $groupid])->out(false),
            ];
        }
        $diagproblems = diagnostics::problems($course, $cfg);

        $cansnapshot = has_capability('local/alertatemprana:configure', $context);
        return [
            'diagproblems' => $diagproblems,
            'hasdiag' => $diagproblems > 0,
            'diagurl' => helper::url((int) $course->id, 'diagnostics')->out(false),
            'empty' => $total === 0,
            'kpis' => $kpis,
            'segments' => $segments,
            'groupchart' => $groupchart,
            'timeline' => $timeline,
            'hastimeline' => $timeline !== '',
            'cansnapshot' => $cansnapshot,
            'snapshoturl' => helper::url((int) $course->id, 'overview', ['group' => $groupid])->out(false),
            'sesskey' => sesskey(),
            'heatmap' => $heat,
            'factors' => $factors,
            'hasfactors' => !empty($factors),
            'attention' => $attention,
            'hasattention' => !empty($attention),
            'studentsurl' => helper::url((int) $course->id, 'students', ['level' => 3, 'group' => $groupid])->out(false),
            'filter' => self::group_filter($course, $groups, $groupid, 'overview', []),
            'xlsxurl' => (new \moodle_url('/local/alertatemprana/xlsx.php', ['id' => (int) $course->id, 'type' => 'overview',
                'group' => $groupid]))->out(false),
            'computed' => helper::date($data['computed'] ?? time()),
            'haslogs' => !empty($data['meta']['haslogs']),
            'logwarning' => empty($data['meta']['haslogs']) && $total > 0,
            'fallback' => !empty($data['meta']['lastaccessfallback']),
            'weeks' => $weeks,
            'course' => self::course_panel($tl),
            'banner' => self::banner($tl, $cfg),
            'help' => helper::helps(['triage', 'kpis', 'attention', 'heat', 'factors', 'timeline', 'groups', 'course']),
        ];
    }

    /**
     * Data of the group selector.
     *
     * @param \stdClass $course
     * @param \stdClass[] $groups
     * @param int $groupid
     * @param string $view
     * @param array $hidden Other parameters that are kept.
     * @return array
     */
    private static function group_filter(\stdClass $course, array $groups, int $groupid, string $view, array $hidden): array {
        $options = [['value' => 0, 'name' => get_string('allgroups', 'local_alertatemprana'), 'selected' => $groupid === 0]];
        foreach ($groups as $g) {
            $options[] = ['value' => (int) $g->id, 'name' => format_string($g->name), 'selected' => (int) $g->id === $groupid];
        }
        $fields = [['name' => 'id', 'value' => $course->id], ['name' => 'view', 'value' => $view]];
        foreach ($hidden as $name => $value) {
            $fields[] = ['name' => $name, 'value' => $value];
        }
        return [
            'action' => (new \moodle_url('/local/alertatemprana/index.php'))->out(false),
            'hasgroups' => count($groups) > 0,
            'groups' => $options,
            'hidden' => $fields,
        ];
    }

    /**
     * List of students with filters, sorting and pagination.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $data
     * @param array $cfg
     * @param array $params group, level, q, sort, dir, page
     * @return array
     */
    public static function students(\stdClass $course, \context_course $context, array $data, array $cfg, array $params): array {
        global $OUTPUT;
        $cid = (int) $course->id;
        $groups = helper::visible_groups($course, $context);
        $groupid = self::valid_group((int) $params['group'], $groups);
        $users = self::scope($course, $context, $data, $groupid);
        $level = (int) $params['level'];
        $q = trim((string) $params['q']);
        $dis = !empty($params['dis']);
        $latest = casehistory::latest($cid);
        $usergroups = helper::user_groups($cid);
        $dismissed = dismissals::active($cid);
        $mine = guides::mine(array_keys($users));

        $rows = [];
        foreach ($users as $uid => $r) {
            $user = $data['students'][$uid];
            if ($level >= 0 && $r['level'] !== $level) {
                continue;
            }
            if ($dis && !isset($dismissed[$uid])) {
                continue;
            }
            if ($q !== '' && !helper::matches(fullname($user), $q)) {
                continue;
            }
            $rows[$uid] = $r;
        }

        $sort = $params['sort'];
        $dir = $params['dir'] === 'asc' ? 1 : -1;
        $key = function (int $uid, array $r) use ($sort, $data, $latest) {
            switch ($sort) {
                case 'name':
                    return \core_text::strtolower($data['students'][$uid]->lastname . ' ' . $data['students'][$uid]->firstname);
                case 'access':
                    return $r['daysinactive'];
                case 'grade':
                    return $r['gradeavg'] ?? -1;
                case 'status':
                    return isset($latest[$uid]) ? array_search($latest[$uid]->status, followups::STATUSES) : -1;
                default:
                    return $r['score'] ?? -1;
            }
        };
        uksort($rows, function ($a, $b) use ($rows, $key, $dir) {
            $cmp = $key($a, $rows[$a]) <=> $key($b, $rows[$b]);
            return $cmp * $dir;
        });

        $perpage = 40;
        $total = count($rows);
        $page = max(0, min((int) $params['page'], max(0, (int) ceil($total / $perpage) - 1)));
        $slice = array_slice($rows, $page * $perpage, $perpage, true);

        $out = [];
        // Who repeats the course (failed it in a previous cycle): one query for the page.
        $repeats = history::repeats($course, array_keys($slice));
        foreach ($slice as $uid => $r) {
            $user = $data['students'][$uid];
            $fup = $latest[$uid] ?? null;
            $taskdata = $r['components']['assign']['data'] ?? [];
            $out[] = dismissals::badge($dismissed[$uid] ?? null) + [
                'uid' => $uid,
                'picture' => helper::picture($user, $cid, 36),
                'name' => fullname($user),
                'url' => helper::url($cid, 'student', ['userid' => $uid])->out(false),
                'groups' => isset($usergroups[$uid]) ? implode(', ', $usergroups[$uid]) : '',
                'mybrigade' => isset($mine[$uid]),
                'repeat' => $repeats[$uid] ?? '',
                'hasscore' => $r['score'] !== null,
                'score' => $r['score'] !== null ? round($r['score']) : '-',
                'barpct' => $r['score'] !== null ? max(2, min(100, round($r['score']))) : 0,
                'levelclass' => helper::level_class($r['level']),
                'levelname' => helper::level_name($r['level']),
                'levelnote' => helper::level_note($r),
                'forced' => (bool) $r['forced'],
                'forcedtext' => $r['forced'] ? self::forced_text($r) : '',
                'last' => self::last_access_text($r),
                'gradeavg' => $r['gradeavg'] !== null ? round($r['gradeavg']) . ' %' : '-',
                'tasks' => !empty($taskdata) ? ($taskdata['total'] - $taskdata['missing']) . '/' . $taskdata['total'] : '-',
                'factors' => array_map(fn($t) => ['text' => $t], helper::factors($r, 2)),
                'status' => $fup ? helper::status_name($fup->status) : '',
                'hasstatus' => (bool) $fup,
                'statusclass' => $fup ? 'lat-st-' . $fup->status : '',
                'canfollow' => has_capability('local/alertatemprana:followup', $context),
                'followurl' => (new \moodle_url('/local/alertatemprana/followup.php', ['id' => $cid, 'userid' =>
                    $uid]))->out(false),
            ];
        }

        $base = ['group' => $groupid, 'level' => $level, 'q' => $q, 'dis' => (int) $dis];
        $head = [];
        foreach (
            ['name' => 'col_student', 'score' => 'col_risk', 'access' => 'col_lastaccess', 'grade' => 'col_gradeavg',
            'status' => 'col_followup'] as $col => $label
        ) {
            $active = $sort === $col;
            $newdir = $active && $params['dir'] === 'desc' ? 'asc' : 'desc';
            if ($col === 'name' && !$active) {
                $newdir = 'asc';
            }
            $head[$col] = [
                'label' => get_string($label, 'local_alertatemprana'),
                'url' => helper::url($cid, 'students', $base + ['sort' => $col, 'dir' => $newdir])->out(false),
                'active' => $active,
                'asc' => $active && $params['dir'] === 'asc',
                'desc' => $active && $params['dir'] === 'desc',
            ];
        }

        $levelchips = [];
        $levelchips[] = [
            'label' => get_string('all'),
            'url' => helper::url($cid, 'students', ['group' => $groupid, 'q' => $q, 'sort' => $sort, 'dir' =>
                $params['dir']])->out(false),
            'active' => $level < 0 && !$dis,
            'class' => 'lat-chip-all',
        ];
        foreach ([3, 2, 1, 0] as $lv) {
            $levelchips[] = [
                'label' => helper::level_name($lv),
                'url' => helper::url($cid, 'students', ['group' => $groupid, 'level' => $lv, 'q' => $q, 'sort' => $sort, 'dir' =>
                    $params['dir']])->out(false),
                'active' => $level === $lv && !$dis,
                'class' => helper::level_class($lv),
            ];
        }
        if ($dismissed) {
            $levelchips[] = [
                'label' => get_string('kpi_dismissed', 'local_alertatemprana') . ' (' . count(array_intersect_key(
                    $dismissed,
                    $users
                )) . ')',
                'url' => helper::url($cid, 'students', ['group' => $groupid, 'dis' => 1, 'q' => $q, 'sort' => $sort, 'dir' =>
                    $params['dir']])->out(false),
                'active' => $dis,
                'class' => 'lat-chip-dis',
            ];
        }
        $canbulk = has_capability('local/alertatemprana:followup', $context);
        $bulkactions = [];
        foreach (['followup', 'message', 'expediente', 'dismiss'] as $ba) {
            $bulkactions[] = ['value' => $ba, 'name' => get_string('bulk_' . $ba, 'local_alertatemprana')];
        }

        $listparams = $base + ['sort' => $sort, 'dir' => $params['dir'], 'page' => $page];
        $pagingurl = helper::url($cid, 'students', $base + ['sort' => $sort, 'dir' => $params['dir']]);
        // The downloads carry the same filters as the list on screen.
        $filterparams = ['group' => $groupid, 'level' => $level, 'q' => $q, 'dis' => (int) $dis];
        $exporturl = new \moodle_url('/local/alertatemprana/export.php', ['id' => $cid, 'type' => 'students'] + $filterparams);
        return [
            'rows' => $out,
            'hasrows' => !empty($out),
            'total' => $total,
            'head' => $head,
            'levelchips' => $levelchips,
            'paging' => $total > $perpage ? $OUTPUT->paging_bar($total, $page, $perpage, $pagingurl) : '',
            'filter' => self::group_filter($course, $groups, $groupid, 'students', ['level' => $level, 'sort' => $sort, 'dir' =>
                $params['dir'], 'dis' => (int) $dis]),
            'q' => $q,
            'exporturl' => $exporturl->out(false),
            'xlsxurl' => (new \moodle_url('/local/alertatemprana/xlsx.php', ['id' => $cid, 'type' =>
                'students'] + $filterparams))->out(false),
            'canexport' => true,
            'canbulk' => $canbulk,
            'bulkactions' => $bulkactions,
            'bulkurl' => (new \moodle_url('/local/alertatemprana/bulk.php'))->out(false),
            // The list after a bulk action is the same one: filters, order and page.
            'bulkfilters' => array_map(
                fn($name, $value) => ['name' => $name, 'value' => $value],
                array_keys($listparams),
                $listparams
            ),
            'courseid' => $cid,
            'sesskey' => sesskey(),
            'banner' => self::banner($data['meta']['timeline'], $cfg),
            'help' => helper::helps(['students', 'riskcol', 'whycol', 'levelchips', 'bulk']),
        ];
    }

    /**
     * State of an assessment of a student. An assignment without a grade says the same as in the list of assignments (not
     * submitted, submitted…) instead of a generic "pending".
     *
     * @param array $meta Data of the course.
     * @param array $r Result of the student.
     * @param string $key 'q' and the quiz, or 'g' and the grade item.
     * @return string[] [text, class]
     */
    public static function eval_state(array $meta, array $r, string $key): array {
        $state = $r['items'][$key]['state'] ?? 'pending';
        $item = $key[0] === 'g' ? $meta['items'][(int) substr($key, 1)] : null;
        if ($state === 'pending' && $item && $item['tracked']) {
            foreach ($meta['assigns'] as $aid => $ai) {
                if ($ai['cmid'] === $item['cmid']) {
                    $astate = $r['assignstate'][$aid] ?? 'notdue';
                    return [get_string('assignstate_' . $astate, 'local_alertatemprana'), self::ASSIGNCLASS[$astate]];
                }
            }
        }
        return [get_string('evalstate_' . $state, 'local_alertatemprana'), self::EVALCLASS[$state]];
    }

    /**
     * Detail of a student.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $data
     * @param array $cfg
     * @param int $userid
     * @return array
     */
    public static function student(\stdClass $course, \context_course $context, array $data, array $cfg, int $userid): array {
        $cid = (int) $course->id;
        $users = self::scope($course, $context, $data, 0);
        if (!isset($users[$userid])) {
            throw new \moodle_exception('nostudent', 'local_alertatemprana');
        }
        $r = $users[$userid];
        $user = $data['students'][$userid];
        $meta = $data['meta'];
        $now = time();

        // Indicadores explicados.
        $components = [];
        foreach (config::COMPONENTS as $key) {
            $comp = $r['components'][$key];
            $risk = $comp['risk'];
            $components[] = [
                'name' => helper::component_name($key),
                'text' => helper::describe($key, $comp),
                'hasdata' => $risk !== null,
                'riskpct' => $risk !== null ? round(100 * $risk) : 0,
                'class' => $risk === null ? 'lat-lv0' : ($risk >= 0.66 ? 'lat-lv3' : ($risk >= 0.33 ? 'lat-lv2' : 'lat-lv1')),
                'weight' => $comp['weight'],
                'points' => $comp['points'] !== null ? $comp['points'] : '-',
                'unused' => $comp['weight'] == 0,
                'help' => helper::component_help($key),
            ];
        }

        // Contribution of each indicator to the score.

        // Weekly evolution recalculated with the data that existed at each date, with the interventions of each week.
        $caseevents = casehistory::events($cid, [$userid]);
        $interventions = array_column(array_filter($caseevents, fn($e) => ($e['type'] === 'followup' && $e['status'] !== 'pending')
            || $e['type'] === 'expediente' || ($e['type'] === 'measure' && $e['status'] === 'measure')), 'time');
        $points = [];
        $labels = [];
        $marks = [];
        $marksn = [];
        $prevasof = 0;
        $periods = recess::periods((int) $course->category);
        // In an ended course, the last weeks of the course and not those since then.
        $last = calculator::last_moment($meta['timeline']);
        for ($k = 9; $k >= 0; $k--) {
            if ($k === 0) {
                $asof = $last;
                $score = $r['score'];
            } else {
                // At the close of that day: a fixed instant of the past, whose calculation is kept while the data do not change.
                $asof = usergetmidnight($last - $k * 7 * DAYSECS) + DAYSECS - 1;
                $score = calculator::past_score($course, $cfg, $userid, $asof);
            }
            $tlk = calculator::timeline($course, $cfg, $asof);
            $labels[] = ($tlk['use'] && $tlk['week'] >= 1 ? get_string('tl_wk_short', 'local_alertatemprana', $tlk['week']) .
                ' · ' : '')
                . helper::chart_date($tlk['asof']) . recess::mark($periods, (int) $tlk['asof']);
            $points[] = $score;
            // Interventions between the previous point and this one: they are marked on the score line.
            $until = $k === 0 ? $now : $asof;
            $n = count(array_filter($interventions, fn($time) => $time > $prevasof && $time <= $until));
            $marksn[] = $n;
            $marks[] = $n > 0 && $score !== null ? $score : null;
            $prevasof = $asof;
        }
        $evolution = '';
        if (count(array_filter($points, fn($p) => $p !== null)) >= 2) {
            $line = new chart_line();
            // The interventions go first: Chart.js draws the first series on top and its points are not hidden.
            if (array_filter($marks, fn($m) => $m !== null)) {
                $done = new chart_series(get_string('case_interventions', 'local_alertatemprana'), $marks);
                $done->set_color('#0e7c7b');
                $line->add_series($done);
            }
            $s = new chart_series(get_string('score', 'local_alertatemprana'), $points);
            $s->set_color('#1d2733');
            $line->add_series($s);
            $amber = new chart_series(helper::level_name(2), array_fill(0, count($points), (int) $cfg['amber']));
            $amber->set_color(self::LEVEL_COLORS[2]);
            $amber->set_fill(false);
            $line->add_series($amber);
            $red = new chart_series(helper::level_name(3), array_fill(0, count($points), (int) $cfg['red']));
            $red->set_color(self::LEVEL_COLORS[3]);
            $line->add_series($red);
            $line->set_labels($labels);
            $line->get_yaxis(0, true)->set_min(0);
            $line->get_yaxis(0, true)->set_max(100);
            $evolution = self::chart($line);
        }

        // Actividad.
        $weeks = 12;
        $tl = $meta['timeline'];
        $heat = helper::heatmap(
            helper::day_counts($cid, [$userid], $last - ($weeks * 7 + 7) * DAYSECS, $last),
            $weeks,
            $last,
            $tl['use'] ? $tl['start'] : 0
        );

        // Assessments: quizzes and the whole gradebook (manual, face-to-face, assignments, others).
        $evaluations = [];
        foreach ($meta['quizzes'] as $qid => $qi) {
            $st = $r['items']['q' . $qid] ?? ['pct' => null, 'grade' => null, 'state' => 'pending'];
            $evaluations[] = [
                'name' => $qi['name'],
                'deadline' => isset($r['owndates']['q' . $qid]) ? deadlines::label($r['owndates']['q' . $qid], $qi['timeclose'])
                    . ($r['owndates']['q' . $qid] ? ': ' . helper::date($r['owndates']['q' . $qid]) : '') : '',
                'url' => (new \moodle_url('/mod/quiz/view.php', ['id' => $qi['cmid']]))->out(false),
                'hasurl' => true,
                'kind' => get_string('kind_quiz', 'local_alertatemprana'),
                'result' => $st['pct'] !== null ? round($st['pct']) . ' %' : '-',
                'groupavg' => $qi['avg'] !== null ? round($qi['avg']) . ' %' : '-',
                'weight' => round(100 * ($qi['weight'] ?? 0), 1) . ' %',
                'state' => self::eval_state($meta, $r, 'q' . $qid)[0],
                'stateclass' => self::eval_state($meta, $r, 'q' . $qid)[1],
            ];
        }
        foreach ($meta['items'] as $iid => $item) {
            $st = $r['items']['g' . $iid] ?? ['pct' => null, 'grade' => null, 'state' => 'pending'];
            $url = $item['cmid'] ? (new \moodle_url('/mod/' . $item['modname'] . '/view.php', ['id' =>
                $item['cmid']]))->out(false) : '';
            [$statetext, $class] = self::eval_state($meta, $r, 'g' . $iid);
            $evaluations[] = [
                'name' => $item['name'],
                'deadline' => '',
                'url' => $url,
                'hasurl' => $url !== '',
                'kind' => get_string('kind_' . $item['kind'], 'local_alertatemprana'),
                'result' => $st['pct'] !== null ? scales::result($item, (float) $st['grade'], (float) $st['pct']) : '-',
                'groupavg' => $item['avg'] !== null ? round($item['avg']) . ' %' : '-',
                'weight' => round(100 * ($item['weight'] ?? 0), 1) . ' %',
                'state' => $statetext,
                'stateclass' => $class,
            ];
        }

        // Tareas.
        $assigns = [];
        foreach ($meta['assigns'] as $aid => $ai) {
            $state = $r['assignstate'][$aid] ?? 'notdue';
            $due = $r['owndates']['a' . $aid] ?? $ai['duedate'];
            $assigns[] = [
                'name' => $ai['name'],
                'url' => (new \moodle_url('/mod/assign/view.php', ['id' => $ai['cmid']]))->out(false),
                'due' => helper::date($due),
                'deadline' => deadlines::label($due, $ai['duedate']),
                'state' => get_string('assignstate_' . $state, 'local_alertatemprana'),
                'stateclass' => self::ASSIGNCLASS[$state],
            ];
        }

        // Case history: follow-ups, risk file, measures and dismissed alerts in a single timeline.
        $history = casehistory::rows($cid, $caseevents);
        // Only the review of the last follow-up is still current.
        foreach ($history as $i => $row) {
            if ($row['type'] === 'followup') {
                if ($row['reviewts'] > 0 && $row['reviewts'] < $now) {
                    $history[$i]['reviewdue'] = true;
                }
                break;
            }
        }
        // The measures plan ended with progress and the case is still open: closing it is suggested.
        $caselatest = casehistory::latest($cid)[$userid] ?? null;
        $suggestclose = isset(casehistory::plan_completed($cid)[$userid]) && $caselatest && $caselatest->status !== 'resolved';

        // Dismissed alert (if any).
        global $DB;
        $dis = dismissals::active($cid)[$userid] ?? null;
        $disinfo = dismissals::badge($dis);
        if ($dis) {
            $author = $dis->authorid ? $DB->get_record('user', ['id' => $dis->authorid]) : null;
            $disinfo += [
                'disnote' => (string) $dis->note,
                'hasdisnote' => trim((string) $dis->note) !== '',
                'disby' => get_string('dis_by', 'local_alertatemprana', (object) [
                    'name' => $author ? fullname($author) : '-',
                    'date' => helper::date((int) $dis->timecreated),
                ]),
            ];
        }
        $canfollow = has_capability('local/alertatemprana:followup', $context);
        // Notify the class tutor: only where the groups are cohorts (otherwise, there is no tutor).
        global $USER;
        $recipients = $canfollow && brigades::uses_cohorts($cid)
            ? guidenotes::recipients($userid, (int) $USER->id, $cid) : null;
        $lastnotice = $recipients !== null ? guidenotes::last_notice($cid, $userid) : null;

        return $disinfo + [
            'cannotice' => $recipients && $recipients['users'],
            // If the teacher is the student's own tutor, there is nobody to notify nor anything to explain.
            'noticeblocked' => $recipients && !$recipients['users'] && !$recipients['self'],
            'noticeblockedtext' => $recipients && !empty($recipients['nobrigade'])
                ? get_string('notice_nobrigade', 'local_alertatemprana') : get_string('notice_nobody', 'local_alertatemprana'),
            'noticeurl' => (new \moodle_url('/local/alertatemprana/notice.php', ['id' => $cid, 'userid' => $userid]))->out(false),
            'noticelabel' => $recipients && $recipients['role'] === guides::ROLE_COORDINATOR
                ? get_string('notice_button_coordinator', 'local_alertatemprana')
                : get_string('notice_button', 'local_alertatemprana'),
            'lastnotice' => $lastnotice ? get_string('notice_last', 'local_alertatemprana', (object) [
                'date' => helper::date((int) $lastnotice->timecreated),
                'to' => (string) $lastnotice->recipients,
            ]) : '',
            'candismiss' => $canfollow && !$dis,
            'canrevoke' => $canfollow && (bool) $dis,
            'dismissurl' => (new \moodle_url('/local/alertatemprana/dismiss.php', ['id' => $cid, 'userid' => $userid]))->out(false),
            'sesskey' => sesskey(),
            'globalurl' => (new \moodle_url('/local/alertatemprana/global.php', ['userid' => $userid, 'courseid' =>
                $cid]))->out(false),
            'picture' => helper::picture($user, $cid, 72),
            'name' => fullname($user),
            'profileurl' => (new \moodle_url('/user/view.php', ['id' => $userid, 'course' => $cid]))->out(false),
            'groups' => implode(', ', helper::user_groups($cid)[$userid] ?? []),
            'guide' => guides::guides_in_course($cid, [$userid])[$userid] ?? '',
            'repeat' => history::repeats($course, [$userid])[$userid] ?? '',
            'levelclass' => helper::level_class($r['level']),
            'levelname' => helper::level_name($r['level']),
            'levelnote' => helper::level_note($r),
            'hasscore' => $r['score'] !== null,
            'score' => $r['score'] !== null ? round($r['score']) : '-',
            'markerpct' => $r['score'] !== null ? max(0, min(100, $r['score'])) : 0,
            'greenpct' => (int) $cfg['amber'],
            'amberpct' => (int) $cfg['red'] - (int) $cfg['amber'],
            'redpct' => 100 - (int) $cfg['red'],
            'redstart' => (int) $cfg['red'],
            'forced' => (bool) $r['forced'],
            'forcedtext' => $r['forced'] ? self::forced_text($r) : '',
            'reasons' => helper::reason_items($r),
            'hasreasons' => !empty($r['reasons']),
            'last' => self::last_access_text($r),
            'lastdate' => $r['lastaccess'] ? helper::date($r['lastaccess']) : '-',
            'components' => $components,
            'evolution' => $evolution,
            'heatmap' => $heat,
            'weeks' => $weeks,
            'hasevals' => !empty($evaluations),
            'evaluations' => $evaluations,
            'hasassigns' => !empty($assigns),
            'assigns' => $assigns,
            'history' => $history,
            'hashistory' => !empty($history),
            'suggestclose' => $suggestclose && has_capability('local/alertatemprana:followup', $context),
            'closeurl' => (new \moodle_url('/local/alertatemprana/followup.php', ['id' => $cid, 'userid' => $userid,
                'status' => 'resolved']))->out(false),
            'canfollow' => has_capability('local/alertatemprana:followup', $context),
            'followurl' => (new \moodle_url('/local/alertatemprana/followup.php', ['id' => $cid, 'userid' => $userid]))->out(false),
            'backurl' => helper::url($cid, 'students')->out(false),
            'asof' => helper::date($data['computed'] ?? $now),
            'banner' => self::banner($tl, $cfg),
            'course' => self::course_panel($tl),
            'help' => helper::helps(['score', 'why', 'evolution', 'heatstudent', 'evals', 'assigns', 'history']),
            'xl' => [
                'evolabels' => $labels,
                'evopoints' => $points,
                'evointerventions' => $marksn,
                'user' => $user,
                'r' => $r,
            ],
            'expurl' => (new \moodle_url('/local/alertatemprana/expediente.php', ['id' => $cid, 'userid' => $userid]))->out(false),
            'xlsxurl' => (new \moodle_url('/local/alertatemprana/xlsx.php', ['id' => $cid, 'type' => 'student', 'userid' =>
                $userid]))->out(false),
        ];
    }

    /**
     * Link data to a student's risk file (for the follow-up and risk file lists).
     *
     * @param int $courseid
     * @param int $userid
     * @param array $overview Result of expedientes::overview().
     * @param bool $canedit Whether the user can create or edit risk files.
     * @return array
     */
    public static function exp_link(int $courseid, int $userid, array $overview, bool $canedit): array {
        $o = $overview[$userid] ?? null;
        $has = $o !== null && $o['exp'] !== null;
        $base = ['id' => $courseid, 'userid' => $userid];
        return [
            'hasexp' => $has,
            'expurl' => (new \moodle_url('/local/alertatemprana/expediente.php', $base))->out(false),
            'createurl' => (new \moodle_url('/local/alertatemprana/expediente.php', $base + ['action' => 'edit']))->out(false),
            'cancreate' => !$has && $canedit,
            'nocreate' => !$has && !$canedit,
            'expmeasures' => $o['measures'] ?? 0,
            'exppending' => $o['pending'] ?? 0,
            'haspendingm' => ($o['pending'] ?? 0) > 0,
        ];
    }

    /**
     * Follow-up view: students in follow-up (with their risk file), unattended cases and history.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $data
     * @param array $cfg
     * @param string $status Status filter ('' = all).
     * @return array
     */
    public static function followup(\stdClass $course, \context_course $context, array $data, array $cfg, string $status): array {
        $cid = (int) $course->id;
        $users = self::scope($course, $context, $data, 0);
        $allowed = array_keys($users);
        $latest = casehistory::latest($cid);
        $expoverview = expedientes::overview($cid);
        $canedit = has_capability('local/alertatemprana:followup', $context);
        $nfup = [];
        foreach (followups::history($cid, 0, $allowed) as $rec) {
            $nfup[(int) $rec->userid] = ($nfup[(int) $rec->userid] ?? 0) + 1;
        }

        // Summary by status (last status of each student).
        $counts = array_fill_keys(followups::STATUSES, 0);
        foreach ($latest as $uid => $rec) {
            if (isset($users[$uid])) {
                $counts[$rec->status]++;
            }
        }
        $summary = [];
        foreach (followups::STATUSES as $st) {
            // The "pending" status is no longer offered: it only appears where old records have it.
            if ($st === 'pending' && !$counts[$st]) {
                continue;
            }
            $summary[] = [
                'name' => helper::status_name($st),
                'n' => $counts[$st],
                'class' => 'lat-st-' . $st,
                'url' => helper::url($cid, 'followup', ['status' => $st])->out(false),
                'active' => $status === $st,
            ];
        }

        // Scheduled reviews due in the next 7 days (or already overdue) and overdue risk file measures.
        $now = time();
        $dismissed = dismissals::active($cid);
        $due = [];
        foreach (followups::reviews($cid, $now + 7 * DAYSECS) as $uid => $rec) {
            if (!isset($users[$uid])) {
                continue;
            }
            $overdue = (int) $rec->nextreview < usergetmidnight($now);
            $due[] = [
                'name' => fullname($data['students'][$uid]),
                'url' => helper::url($cid, 'student', ['userid' => $uid])->out(false),
                'what' => get_string('review_kind_followup', 'local_alertatemprana'),
                'detail' => helper::status_name($rec->status),
                'date' => userdate((int) $rec->nextreview, get_string('strftimedatefullshort', 'langconfig')),
                'sort' => (int) $rec->nextreview,
                'overdue' => $overdue,
                'actionurl' => (new \moodle_url('/local/alertatemprana/followup.php', ['id' => $cid, 'userid' =>
                    $uid]))->out(false),
                'actionlabel' => get_string('fup_add', 'local_alertatemprana'),
                'canact' => $canedit,
            ];
        }
        foreach (reviews::overdue_measures($cid) as $m) {
            $uid = (int) $m->userid;
            if (!isset($users[$uid])) {
                continue;
            }
            $due[] = [
                'name' => fullname($data['students'][$uid]),
                'url' => helper::url($cid, 'student', ['userid' => $uid])->out(false),
                'what' => get_string('review_kind_measure', 'local_alertatemprana'),
                'detail' => shorten_text((string) $m->measure, 80),
                'date' => userdate((int) $m->duedate, get_string('strftimedatefullshort', 'langconfig')),
                'sort' => (int) $m->duedate,
                'overdue' => true,
                'actionurl' => (new \moodle_url('/local/alertatemprana/expediente.php', ['id' => $cid, 'userid' => $uid,
                    'action' => 'measure', 'mid' => $m->id]))->out(false),
                'actionlabel' => get_string('review_update_measure', 'local_alertatemprana'),
                'canact' => $canedit,
            ];
        }
        usort($due, fn($a, $b) => $a['sort'] <=> $b['sort']);

        // To attend: students in yellow or red whom nobody has acted on since their risk started (without the dismissed
        // ones). Someone who had a case closed and is at risk again comes back here. Without snapshots, the start is
        // unknown: only those never attended.
        $pending = [];
        $starts = guideviews::risk_starts($cid, usergetmidnight($now));
        $cand = array_filter($users, fn($r, $uid) => $r['level'] >= calculator::LEVEL_MEDIUM && !isset($dismissed[$uid]) &&
            (empty($latest[$uid]->acted) || $latest[$uid]->acted < ($starts[$uid] ?? 0)), ARRAY_FILTER_USE_BOTH);
        uasort($cand, fn($a, $b) => ($b['level'] <=> $a['level']) ?: (($b['score'] ?? 0) <=> ($a['score'] ?? 0)));
        $pendingtotal = count($cand);
        foreach (array_slice($cand, 0, 30, true) as $uid => $r) {
            $user = $data['students'][$uid];
            $pending[] = [
                'picture' => helper::picture($user, $cid, 36),
                'name' => fullname($user),
                'url' => helper::url($cid, 'student', ['userid' => $uid])->out(false),
                'score' => round($r['score'] ?? 0),
                'levelclass' => helper::level_class($r['level']),
                'levelname' => helper::level_name($r['level']),
                'levelnote' => helper::level_note($r),
                'factors' => array_map(fn($t) => ['text' => $t], helper::factors($r, 2)),
                'followurl' => (new \moodle_url('/local/alertatemprana/followup.php', ['id' => $cid, 'userid' =>
                    $uid]))->out(false),
                'canfollow' => $canedit,
            ] + self::exp_link($cid, $uid, $expoverview, $canedit);
        }

        // Students in follow-up (last status of each), with access to their risk file. Closed cases only with the
        // "Resolved" filter: the list is the work in progress.
        $tracked = [];
        $trackedall = array_filter($latest, fn($rec, $uid) => isset($users[$uid]) && ($status !== '' ||
            $rec->status !== 'resolved'), ARRAY_FILTER_USE_BOTH);
        uasort($trackedall, fn($a, $b) => ((int) $b->timecreated <=> (int) $a->timecreated) ?: ((int) $b->id <=> (int) $a->id));
        $withexp = 0;
        $open = 0;
        $completed = casehistory::plan_completed($cid);
        foreach ($trackedall as $uid => $rec) {
            $uid = (int) $uid;
            $link = self::exp_link($cid, $uid, $expoverview, $canedit);
            if ($rec->status !== 'resolved') {
                $open++;
                $withexp += $link['hasexp'] ? 1 : 0;
            }
            if ($status !== '' && $rec->status !== $status) {
                continue;
            }
            $r = $users[$uid];
            $user = $data['students'][$uid];
            // Low risk (not "without data") or alert dismissed.
            $norisk = (int) $r['level'] === calculator::LEVEL_LOW || isset($dismissed[$uid]);
            $tracked[] = [
                'picture' => helper::picture($user, $cid, 36),
                'name' => fullname($user),
                'url' => helper::url($cid, 'student', ['userid' => $uid])->out(false),
                'groups' => implode(', ', helper::user_groups($cid)[$uid] ?? []),
                'score' => $r['score'] !== null ? round($r['score']) : '-',
                'levelclass' => helper::level_class($r['level']),
                'levelname' => helper::level_name($r['level']),
                'levelnote' => helper::level_note($r),
                'status' => helper::status_name($rec->status),
                'statusclass' => 'lat-st-' . $rec->status,
                'fromexp' => !empty($rec->fromexp),
                // An open case can be closed when the risk file plan ended with progress or the student is no longer
                // at risk. It is only suggested: the teacher decides.
                'suggestclose' => $canedit && $rec->status !== 'resolved' && (isset($completed[$uid]) || $norisk),
                'closereason' => get_string(isset($completed[$uid]) ? 'case_plan_done' : 'case_norisk', 'local_alertatemprana'),
                'closeurl' => (new \moodle_url('/local/alertatemprana/followup.php', ['id' => $cid, 'userid' => $uid,
                    'status' => 'resolved']))->out(false),
                'date' => helper::date((int) $rec->timecreated),
                'hasreview' => (int) $rec->nextreview > 0,
                'review' => (int) $rec->nextreview > 0 ? userdate((int) $rec->nextreview, get_string(
                    'strftimedatefullshort',
                    'langconfig'
                )) : '',
                'reviewdue' => (int) $rec->nextreview > 0 && (int) $rec->nextreview < usergetmidnight($now),
                'count' => $nfup[$uid] ?? 0,
                'followurl' => (new \moodle_url('/local/alertatemprana/followup.php', ['id' => $cid, 'userid' =>
                    $uid]))->out(false),
                'canfollow' => $canedit,
            ] + $link;
        }

        // History of the cases of the course; with a chosen status, only the follow-ups with that status.
        $events = casehistory::events($cid, $allowed);
        $tutornotes = array_map(
            fn($n) => $n + ['canfollow' => $canedit],
            self::tutor_notes($cid, $events, $data['students'])
        );
        if ($status !== '') {
            $events = array_values(array_filter($events, fn($e) => $e['type'] === 'followup' && $e['status'] === $status));
        }
        $history = casehistory::rows($cid, array_slice($events, 0, 200), $data['students']);

        return [
            'due' => $due,
            'hasdue' => !empty($due),
            'ndue' => count(array_filter($due, fn($d) => $d['overdue'])),
            'tutornotes' => $tutornotes,
            'hastutornotes' => !empty($tutornotes),
            'summary' => $summary,
            'tracked' => $tracked,
            'hastracked' => !empty($tracked),
            'trackedtext' => get_string('tracked_summary', 'local_alertatemprana', (object) [
                'total' => $open,
                'withexp' => $withexp,
                'without' => $open - $withexp,
            ]),
            'pending' => $pending,
            'haspending' => !empty($pending),
            'pendingmore' => max(0, $pendingtotal - 30),
            'hasmore' => $pendingtotal > 30,
            'studentsurl' => helper::url($cid, 'students', ['level' => calculator::LEVEL_HIGH])->out(false),
            'history' => $history,
            'hashistory' => !empty($history),
            'filtered' => $status !== '',
            'clearurl' => helper::url($cid, 'followup')->out(false),
            'xlsxurl' => (new \moodle_url('/local/alertatemprana/xlsx.php', ['id' => $cid, 'type' => 'followup']))->out(false),
            'banner' => self::banner($data['meta']['timeline'], $cfg),
            'help' => helper::helps(['tnotes', 'followup_summary', 'tracked', 'pending', 'history_all', 'due']),
        ];
    }

    /**
     * Recent notes of the class tutors nobody has acted on yet: they wait on the follow-up page until something is recorded
     * about the student.
     *
     * @param int $courseid
     * @param array[] $events Result of casehistory::events().
     * @param \stdClass[] $students userid => user
     * @return array[]
     */
    private static function tutor_notes(int $courseid, array $events, array $students): array {
        global $USER;
        $since = time() - guidenotes::RECENTDAYS * DAYSECS;
        $acted = [];
        foreach ($events as $e) {
            if ($e['type'] !== 'tutornote') {
                $acted[$e['userid']] = max($acted[$e['userid']] ?? 0, $e['created']);
            }
        }
        $notes = array_values(array_filter($events, fn($e) => $e['type'] === 'tutornote' && $e['time'] >= $since
            && $e['authorid'] !== (int) $USER->id && $e['time'] > ($acted[$e['userid']] ?? 0)));
        $rows = casehistory::rows($courseid, $notes, $students);
        foreach ($rows as $i => $row) {
            $rows[$i]['followurl'] = (new \moodle_url('/local/alertatemprana/followup.php', ['id' => $courseid,
                'userid' => $notes[$i]['userid']]))->out(false);
        }
        return $rows;
    }

    /**
     * View of the model validation against a real assessment.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $cfg
     * @param array $params item, cutoff (YYYY-MM-DD), threshold
     * @return array
     */
    public static function validation(\stdClass $course, \context_course $context, array $cfg, array $params): array {
        $cid = (int) $course->id;
        $items = validation::counted_items($cid);
        $itemid = (int) $params['item'];
        $ctx = [
            'hasitems' => !empty($items),
            'action' => (new \moodle_url('/local/alertatemprana/index.php'))->out(false),
            'courseid' => $cid,
            'computed' => false,
            'excludejust' => !array_key_exists('excludejust', $params) || !empty($params['excludejust']),
            'help' => helper::helps(['val_item', 'val_cutoff', 'val_threshold', 'val_kpis', 'val_roc', 'val_confusion', 'val_dist',
                'val_text']),
        ];
        $options = [['value' => 0, 'name' => get_string('val_chooseitem', 'local_alertatemprana'), 'selected' => $itemid === 0]];
        foreach ($items as $item) {
            $options[] = ['value' => (int) $item->id, 'name' => $item->label, 'selected' => (int) $item->id === $itemid];
        }
        $ctx['items'] = $options;
        if (!$itemid || !isset($items[$itemid])) {
            $ctx['threshold'] = $cfg['amber'];
            $ctx['cutoff'] = '';
            return $ctx;
        }

        $item = $items[$itemid];
        $out = validation::outcomes($item, (int) $cfg['passpercent'], config::minstart((int) $course->id));
        $allowed = helper::allowed_userids($course, $context);
        $fail = $allowed === null ? $out['fail'] : array_intersect_key($out['fail'], array_flip($allowed));

        $cutoffts = null;
        if (
            preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $params['cutoff'], $m) && checkdate(
                (int) $m[2],
                (int) $m[3],
                (int) $m[1]
            )
        ) {
            $cutoffts = make_timestamp((int) $m[1], (int) $m[2], (int) $m[3], 23, 59, 59);
        }
        $suggested = validation::suggested_cutoff($item, $out['first']);
        if ($cutoffts === null) {
            $cutoffts = $suggested;
        }
        $threshold = $params['threshold'] !== '' ? (float) $params['threshold'] : (float) $cfg['amber'];
        $ctx['threshold'] = $threshold;
        $ctx['cutoff'] = userdate($cutoffts, '%Y-%m-%d', 99, false);
        $ctx['suggested'] = userdate($suggested, '%Y-%m-%d', 99, false);
        $tlcut = calculator::timeline($course, $cfg, $cutoffts);
        $ctx['cutoffweek'] = $tlcut['use'] && $tlcut['week'] >= 1 ? get_string(
            'val_cutoff_week',
            'local_alertatemprana',
            $tlcut['week']
        ) : '';
        $ctx['passpct'] = round($out['passpct']);
        $ctx['failrule'] = $out['scale']
            ? get_string('val_failrule_scale', 'local_alertatemprana', $out['passlabel'])
            : get_string('val_failrule', 'local_alertatemprana', (object) [
                'grade' => round($out['passgrade'], 2),
                'pct' => round($out['passpct']),
            ]);

        // Risks justified by the teacher (sick leave, rotation...) between the cut-off and the assessment: by default
        // they are excluded, because their outcome does not depend on what the alert measures.
        $excludejust = !array_key_exists('excludejust', $params) || !empty($params['excludejust']);
        $justified = array_intersect_key(
            dismissals::justified_between($cid, $cutoffts, max($cutoffts, (int) ($out['first'] ?? time()))),
            $fail
        );
        $ctx['excludejust'] = $excludejust;
        $ctx['njustified'] = count($justified);
        $ctx['hasjustified'] = !empty($justified);
        if ($excludejust && $justified) {
            $fail = array_diff_key($fail, $justified);
        }

        if (count($fail) < 4) {
            $ctx['toofew'] = true;
            return $ctx;
        }
        $calc = calculator::compute($course, $cfg, $cutoffts, array_keys($fail));
        $scores = [];
        foreach ($calc['users'] as $uid => $r) {
            if ($r['score'] !== null && isset($fail[$uid])) {
                $scores[$uid] = $r['score'];
            }
        }
        $fail = array_intersect_key($fail, $scores);
        $roc = validation::roc($scores, $fail);
        if ($roc === null) {
            $ctx['onegroup'] = true;
            $ctx['n'] = count($scores);
            return $ctx;
        }

        $c = validation::confusion($scores, $fail, $threshold);
        $m = validation::metrics($c);

        // Alerts the teacher marked as false alarm: did they really pass?
        $fa = array_intersect_key(dismissals::false_alarms($cid), array_filter($scores, fn($s) => $s >= $threshold));
        $fapassed = count(array_filter(array_keys($fa), fn($uid) => isset($fail[$uid]) && !$fail[$uid]));
        $ctx['hasfa'] = !empty($fa);
        $ctx['fatext'] = $fa ? get_string('val_falsealarms', 'local_alertatemprana', (object) [
            'n' => count($fa), 'passed' => $fapassed, 'failed' => count($fa) - $fapassed,
        ]) : '';
        $pct = fn($v) => $v === null ? '-' : round(100 * $v, 1) . ' %';
        $ci = fn(array $w) => $w[0] === null ? '-' : get_string('val_ci', 'local_alertatemprana', (object) ['lo' =>
            round(100 * $w[1], 1), 'hi' => round(100 * $w[2], 1)]);
        $rows = [];
        foreach (['sens', 'spec', 'ppv', 'npv', 'acc'] as $k) {
            $rows[] = [
                'name' => get_string('val_' . $k, 'local_alertatemprana'),
                'hint' => get_string('val_' . $k . '_hint', 'local_alertatemprana'),
                'value' => $pct($m[$k][0]),
                'ci' => $ci($m[$k]),
            ];
        }
        $rows[] = [
            'name' => get_string('val_lrp', 'local_alertatemprana'),
            'hint' => get_string('val_lrp_hint', 'local_alertatemprana'),
            'value' => $m['lrp'] === null ? '∞' : round($m['lrp'], 2),
            'ci' => '',
        ];
        $rows[] = [
            'name' => get_string('val_lrn', 'local_alertatemprana'),
            'hint' => get_string('val_lrn_hint', 'local_alertatemprana'),
            'value' => $m['lrn'] === null ? '-' : round($m['lrn'], 2),
            'ci' => '',
        ];

        $dist = validation::distribution($scores, $fail);
        $bar = new chart_bar();
        $bar->set_stacked(true);
        $s1 = new chart_series(get_string('val_passed', 'local_alertatemprana'), $dist['pass']);
        $s1->set_color(self::LEVEL_COLORS[1]);
        $s2 = new chart_series(get_string('val_failed', 'local_alertatemprana'), $dist['fail']);
        $s2->set_color(self::LEVEL_COLORS[3]);
        $bar->add_series($s1);
        $bar->add_series($s2);
        $bar->set_labels($dist['labels']);
        $bar->get_yaxis(0, true)->set_min(0);
        $bar->get_yaxis(0, true)->set_stepsize(1);

        $a = (object) [
            'item' => $item->label,
            'pass' => $out['passlabel'],
            'cutoff' => userdate($cutoffts, get_string('strftimedaydate', 'langconfig')),
            'n' => $m['n'],
            'nfail' => $c['tp'] + $c['fn'],
            'prev' => round(100 * $m['prev'][0], 1),
            'threshold' => $threshold,
            'sens' => round(100 * $m['sens'][0], 1),
            'sens_lo' => round(100 * $m['sens'][1], 1),
            'sens_hi' => round(100 * $m['sens'][2], 1),
            'spec' => round(100 * $m['spec'][0], 1),
            'spec_lo' => round(100 * $m['spec'][1], 1),
            'spec_hi' => round(100 * $m['spec'][2], 1),
            'ppv' => $pct($m['ppv'][0]),
            'npv' => $pct($m['npv'][0]),
            'auc' => round($roc['auc'], 2),
            'auc_lo' => round($roc['auc_lo'], 2),
            'auc_hi' => round($roc['auc_hi'], 2),
        ];
        $best = $roc['best'];
        $ctx = array_merge($ctx, [
            'computed' => true,
            'n' => $m['n'],
            'nfail' => $a->nfail,
            'npass' => $m['n'] - $a->nfail,
            'prevalence' => $a->prev,
            'tp' => $c['tp'], 'fp' => $c['fp'], 'fn' => $c['fn'], 'tn' => $c['tn'],
            'rows' => $rows,
            'auc' => round($roc['auc'], 3),
            'auc_lo' => round($roc['auc_lo'], 3),
            'auc_hi' => round($roc['auc_hi'], 3),
            'aucclass' => $roc['auc'] >= 0.8 ? 'lat-lv1' : ($roc['auc'] >= 0.7 ? 'lat-lv2' : 'lat-lv3'),
            'roc' => validation::roc_svg($roc, $threshold, [
                'title' => get_string('val_roc', 'local_alertatemprana'),
                'x' => get_string('val_roc_x', 'local_alertatemprana'),
                'y' => get_string('val_roc_y', 'local_alertatemprana'),
            ]),
            'distribution' => self::chart($bar),
            'besthreshold' => round($best['threshold'], 1),
            'bestsens' => round(100 * $best['sens'], 1),
            'bestspec' => round(100 * $best['spec'], 1),
            'text' => get_string('val_text', 'local_alertatemprana', $a),
            'exporturl' => (new \moodle_url('/local/alertatemprana/export.php', [
                'id' => $cid, 'type' => 'validation', 'item' => $itemid, 'cutoff' => $ctx['cutoff'], 'threshold' => $threshold,
                'excludejust' => (int) $excludejust,
            ]))->out(false),
            'xlsxurl' => (new \moodle_url('/local/alertatemprana/xlsx.php', [
                'id' => $cid, 'type' => 'validation', 'item' => $itemid, 'cutoff' => $ctx['cutoff'], 'threshold' => $threshold,
                'excludejust' => (int) $excludejust,
            ]))->out(false),
            'xl' => [
                'itemlabel' => $item->label,
                'cutoffts' => $cutoffts,
                'threshold' => $threshold,
                'confusion' => $c,
                'metrics' => $m,
                'rows' => $rows,
                'roc' => $roc,
                'dist' => $dist,
                'scores' => $scores,
                'fail' => $fail,
                'pct' => $out['pct'],
                'best' => $best,
                'text' => get_string('val_text', 'local_alertatemprana', $a),
                'passpct' => $out['passpct'],
                'passgrade' => $out['passgrade'],
            ],
            'cfgurl' => helper::url($cid, 'settings')->out(false),
            'cancfg' => has_capability('local/alertatemprana:configure', $context),
        ]);
        return $ctx;
    }

    /**
     * Analysis of the results of an assessment item (table per group, charts and highlights).
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $data Result of the calculator (current risk level of each student).
     * @param array $cfg
     * @param int $itemid
     * @param int $qgroup Group of the question analysis (0 = all).
     * @return array
     */
    public static function item(
        \stdClass $course,
        \context_course $context,
        array $data,
        array $cfg,
        int $itemid,
        int $qgroup = 0
    ): array {
        $cid = (int) $course->id;
        $items = itemanalysis::items($cid);
        $ctx = [
            'hasitems' => !empty($items),
            'action' => (new \moodle_url('/local/alertatemprana/index.php'))->out(false),
            'courseid' => $cid,
            'computed' => false,
            'help' => helper::helps(['item_select', 'item_table', 'item_kpis', 'item_chart_cats', 'item_chart_rates',
                'item_chart_hist',
                'item_highlights', 'item_questions', 'item_students']),
        ];
        $options = [['value' => 0, 'name' => get_string('item_choose', 'local_alertatemprana'), 'selected' => $itemid === 0]];
        foreach ($items as $it) {
            $options[] = ['value' => (int) $it->id, 'name' => $it->label, 'selected' => (int) $it->id === $itemid];
        }
        $ctx['items'] = $options;
        $ctx['banner'] = self::banner($data['meta']['timeline'], $cfg);
        if (!$itemid || !isset($items[$itemid])) {
            return $ctx;
        }

        $a = itemanalysis::analyze($course, $context, $cfg, $items[$itemid]);
        $item = $a['item'];
        $total = $a['total'];
        $max = round((float) $item->grademax, 2);
        $fmt = fn($v) => $v === null ? '-' : format_float($v, 2) . ' %';
        $grades = $a['mode'] === itemanalysis::MODE_GRADES;
        $isscale = $a['options'] !== null;
        $rows = [];
        foreach (array_merge($a['rows'], [$total]) as $i => $r) {
            $rows[] = $r + [
                'istotal' => $i === count($a['rows']),
                'promo_enrolled_text' => $fmt($r['promo_enrolled']),
                'promo_present_text' => $fmt($r['promo_present']),
                'quality_text' => $fmt($r['quality']),
                'bandcells' => array_values($r['counts']),
            ];
        }

        // Colour of each band: with 5/4/3/2, the usual one; otherwise, one of its own from its percentage.
        if ($grades) {
            $catcolors = [5 => '#14633f', 4 => self::LEVEL_COLORS[1], 3 => self::LEVEL_COLORS[2], 2 => self::LEVEL_COLORS[3]];
        } else {
            $n = $isscale ? count($a['options']) : 0;
            $bandpcts = [];
            foreach (array_keys($a['labels']) as $key) {
                $bandpcts[$key] = (float) ($isscale ? ($n > 1 ? 100 * ($key - 1) / ($n - 1) : 100) : $a['bounds'][$key]);
            }
            $catcolors = self::band_colors($bandpcts, (float) $a['passpct']);
        }

        // Chart: students per band in each group.
        $labels = array_map(fn($r) => $r['name'], $rows);
        $chartcats = '';
        $chartrates = '';
        if ($total['present'] > 0) {
            $bar = new chart_bar();
            $bar->set_stacked(true);
            foreach ($a['labels'] as $key => $label) {
                $name = $grades && !$isscale ? get_string('item_grade_n', 'local_alertatemprana', $key) : $label;
                $series = new chart_series($name, array_map(fn($r) => $r['counts'][$key], $rows));
                $series->set_color($catcolors[$key]);
                $bar->add_series($series);
            }
            $bar->set_labels($labels);
            $bar->get_yaxis(0, true)->set_min(0);
            $bar->get_yaxis(0, true)->set_stepsize(1);
            $chartcats = self::chart($bar, 15);

            $bar2 = new chart_bar();
            $rates = ['promo_enrolled' => '#5b7fa6', 'promo_present' => '#2f8f5b'];
            $rates += $a['quality'] ? ['quality' => '#14633f'] : [];
            foreach ($rates as $key => $color) {
                $series = new chart_series(get_string('item_' . $key, 'local_alertatemprana'), array_map(fn($r) =>
                    (float) ($r[$key] ?? 0), $rows));
                $series->set_color($color);
                $bar2->add_series($series);
            }
            $bar2->set_labels($labels);
            $bar2->get_yaxis(0, true)->set_min(0);
            $bar2->get_yaxis(0, true)->set_max(100);
            $chartrates = self::chart($bar2, 15);
        }
        // Histogram by ranges of 10 %: it makes no sense with a scale of few options.
        $charthist = '';
        if ($a['stats'] && !$isscale) {
            $hist = new chart_bar();
            $series = new chart_series(get_string('students'), $a['bins']);
            $colors = [];
            foreach (range(0, 9) as $bin) {
                $mid = $bin * 10 + 5;
                $colors[] = $grades ? $catcolors[itemanalysis::category((float) $mid, $a['passpct'], $cfg)]
                    : ($mid >= $a['passpct'] ? self::LEVEL_COLORS[1] : self::LEVEL_COLORS[3]);
            }
            $series->set_colors($colors);
            $hist->add_series($series);
            $hist->set_labels(array_map(fn($b) => ($b * 10) . '-' . ($b * 10 + 10) . '%', range(0, 9)));
            $hist->set_legend_options(['display' => false]);
            $hist->get_yaxis(0, true)->set_min(0);
            $hist->get_yaxis(0, true)->set_stepsize(1);
            $charthist = self::chart($hist, 15);
        }

        // Elementos destacados.
        $kpis = [
            ['label' => get_string('item_enrolled', 'local_alertatemprana'), 'value' => $total['enrolled'], 'class' =>
                'lat-kpi-total'],
            [
                'label' => get_string('item_present', 'local_alertatemprana'),
                'value' => $total['present'] . ($total['enrolled'] ? ' (' . round(100 * $total['present'] / $total['enrolled']) .
                    '%)' : ''),
                'class' => 'lat-kpi-total',
            ],
            ['label' => get_string('item_promo_present', 'local_alertatemprana'), 'value' => $fmt($total['promo_present']),
                'class' => 'lat-lv1'],
        ];
        if ($a['quality']) {
            $kpis[] = ['label' => get_string('item_quality', 'local_alertatemprana'), 'value' => $fmt($total['quality']), 'class' =>
                'lat-lv1'];
        }
        $kpis[] = ['label' => get_string($grades ? 'item_c2' : 'item_failed', 'local_alertatemprana'), 'value' => $total['failed'],
            'class' => $total['failed'] ? 'lat-lv3' : 'lat-lv1'];
        if ($a['stats'] && !$isscale) {
            $st = $a['stats'];
            $kpis[] = ['label' => get_string('item_mean', 'local_alertatemprana'), 'value' => $st['mean'] . ' / ' . $max,
                'class' => 'lat-kpi-total'];
            $kpis[] = ['label' => get_string('item_median', 'local_alertatemprana'), 'value' => $st['median'], 'class' =>
                'lat-kpi-total'];
            $kpis[] = ['label' => get_string('item_range', 'local_alertatemprana'), 'value' => $st['min'] . ' - ' . $st['max'],
                'class' => 'lat-kpi-total'];
        }
        $highlights = [];
        // Best and worst group: by quality with 5/4/3/2; otherwise, by those who passed among those who sat it.
        $rank = $a['quality'] ? 'quality' : 'promo_present';
        $named = array_filter($a['rows'], fn($r) => $r['present'] > 0 && $r[$rank] !== null);
        if (count($named) > 1) {
            usort($named, fn($x, $y) => ($y[$rank] <=> $x[$rank]) ?: ($y['promo_present'] <=> $x['promo_present']));
            $best = $named[0];
            $worst = $named[count($named) - 1];
            if ($best['name'] !== $worst['name']) {
                $suffix = $a['quality'] ? '' : '_pass';
                $highlights[] = get_string('item_hl_best' . $suffix, 'local_alertatemprana', (object) ['name' => $best['name'],
                    'q' => $fmt($best[$rank])]);
                $highlights[] = get_string('item_hl_worst' . $suffix, 'local_alertatemprana', (object) ['name' => $worst['name'],
                    'q' => $fmt($worst[$rank])]);
            }
        }
        $absent = $total['enrolled'] - $total['present'];
        if ($absent > 0) {
            $highlights[] = get_string('item_hl_absent', 'local_alertatemprana', $absent);
        }
        $failed = array_filter($a['passed'], fn($p) => !$p);
        if ($failed) {
            $scoped = self::scope($course, $context, $data, 0);
            $atrisk = 0;
            foreach (array_keys($failed) as $uid) {
                if (isset($scoped[$uid]) && $scoped[$uid]['level'] >= calculator::LEVEL_MEDIUM) {
                    $atrisk++;
                }
            }
            $highlights[] = get_string('item_hl_risk', 'local_alertatemprana', (object) ['risk' => $atrisk, 'failed' =>
                count($failed)]);
        }
        $questions = $a['extra']['questions'] ?? [];
        $hard = [];
        $easy = [];
        if (count($questions) >= 2) {
            $ranked = array_filter($questions, fn($q) => $q['n'] >= qstats::MIN_N);
            usort($ranked, fn($x, $y) => $x['pct'] <=> $y['pct']);
            $qrow = fn(array $q): array => ['slot' => $q['slot'], 'name' => $q['name'], 'text' => $q['text'],
                'pct' => $q['pct'], 'random' => $q['random']];
            foreach (array_slice($ranked, 0, 3) as $q) {
                $hard[] = $qrow($q);
            }
            foreach (array_slice(array_reverse($ranked), 0, 3) as $q) {
                $easy[] = $qrow($q);
            }
        }
        if (!empty($a['extra']['assign']) && $a['extra']['assign']['hasdue']) {
            $as = $a['extra']['assign'];
            $highlights[] = get_string('item_hl_assign', 'local_alertatemprana', (object) [
                'ontime' => $as['ontime'], 'late' => $as['late'], 'missing' => $as['missing'],
            ]);
        }

        // List of students: first the lowest band, then the others, at the end those who did not sit it.
        $levelof = self::scope($course, $context, $data, 0);
        $list = $a['list'];
        $order = array_flip(array_keys($a['labels']));
        uasort($list, function ($x, $y) use ($order) {
            $rx = $x['cat'] === null ? -1 : $order[$x['cat']];
            $ry = $y['cat'] === null ? -1 : $order[$y['cat']];
            return ($ry <=> $rx) ?: strcasecmp($x['user']->lastname . $x['user']->firstname, $y['user']->lastname .
                $y['user']->firstname);
        });
        $students = [];
        foreach ($list as $uid => $row) {
            $cat = $row['cat'];
            $r = $levelof[$uid] ?? null;
            if ($row['value'] === null) {
                $value = '-';
            } else if ($isscale) {
                $value = $a['options'][max(1, min(count($a['options']), (int) round($row['value'])))];
            } else {
                $value = format_float($row['value'], 2) . ' / ' . $max;
            }
            if ($cat === null) {
                $catclass = 'lat-lv0';
            } else if ($grades) {
                $catclass = $cat >= 4 ? 'lat-lv1' : ($cat === 3 ? 'lat-lv2' : 'lat-lv3');
            } else {
                $catclass = !empty($a['passed'][$uid]) ? 'lat-lv1' : 'lat-lv3';
            }
            $students[] = [
                'name' => fullname($row['user']),
                'url' => helper::url($cid, 'student', ['userid' => $uid])->out(false),
                'groups' => $row['groups'],
                'value' => $value,
                'pct' => $row['pct'] !== null ? round($row['pct']) . ' %' : '-',
                'cat' => $cat !== null ? ($grades && !$isscale ? $cat : $a['labels'][$cat]) : '-',
                'catclass' => $catclass,
                'state' => $cat === null ? get_string('item_notpresent', 'local_alertatemprana') : '',
                'levelname' => $r ? helper::level_name($r['level']) : '-',
                'levelclass' => $r ? helper::level_class($r['level']) : 'lat-lv0',
            ];
        }

        $ctx = array_merge($ctx, [
            'computed' => true,
            'itemname' => $item->label,
            'rule' => self::item_rule($a, $cfg, $max),
            'rows' => $rows,
            'bandheaders' => array_values($a['labels']),
            'nbands' => count($a['labels']),
            'hasquality' => $a['quality'],
            'kpis' => $kpis,
            'highlights' => array_map(fn($t) => ['text' => $t], $highlights),
            'hashighlights' => !empty($highlights),
            'chartcats' => $chartcats,
            'chartrates' => $chartrates,
            'charthist' => $charthist,
            'haschart' => $chartcats !== '',
            'hard' => $hard,
            'easy' => $easy,
            'hasquestions' => !empty($hard),
            'students' => $students,
            'empty' => $total['present'] === 0,
            'xlsxurl' => (new \moodle_url('/local/alertatemprana/xlsx.php', ['id' => $cid, 'type' => 'item', 'item' =>
                $itemid]))->out(false),
            'xl' => ['analysis' => $a, 'catcolors' => $catcolors],
            'qa' => qviews::section($course, $context, $a, $qgroup),
        ]);
        return $ctx;
    }

    /**
     * A different colour for each band of the item analysis: the passing ones, from dark green (the best) to amber (the one
     * that just passes); the failing ones, from light to dark red.
     *
     * @param float[] $bandpcts Band => its percentage of the maximum grade.
     * @param float $passpct Percentage to pass.
     * @return string[] Band => colour (#rrggbb), in the same order
     */
    public static function band_colors(array $bandpcts, float $passpct): array {
        $sorted = $bandpcts;
        arsort($sorted);
        $pass = array_keys(array_filter($sorted, fn($pct) => $pct >= $passpct - 1e-6));
        $fail = array_keys(array_filter($sorted, fn($pct) => $pct < $passpct - 1e-6));
        $colors = [];
        $scales = [
            [$pass, ['#14633f', self::LEVEL_COLORS[1], '#a9c64a', self::LEVEL_COLORS[2]], self::LEVEL_COLORS[1]],
            [$fail, ['#e8857b', self::LEVEL_COLORS[3], '#7d1a13'], self::LEVEL_COLORS[3]],
        ];
        foreach ($scales as [$keys, $stops, $single]) {
            $last = count($keys) - 1;
            foreach ($keys as $i => $key) {
                if (!$last) {
                    $colors[$key] = $single;
                    continue;
                }
                // Position among the reference colours, and mixture of the two around it.
                $pos = $i / $last * (count($stops) - 1);
                $from = min((int) floor($pos), count($stops) - 2);
                $rgb = array_map(
                    fn($x, $y) => (int) round($x + ($y - $x) * ($pos - $from)),
                    sscanf($stops[$from], '#%02x%02x%02x'),
                    sscanf($stops[$from + 1], '#%02x%02x%02x')
                );
                $colors[$key] = vsprintf('#%02x%02x%02x', $rgb);
            }
        }
        return array_replace($bandpcts, $colors);
    }

    /**
     * Rule of the bands of the item analysis, in one sentence.
     *
     * @param array $a From itemanalysis::analyze().
     * @param array $cfg
     * @param float $max Maximum grade of the item.
     * @return string
     */
    private static function item_rule(array $a, array $cfg, float $max): string {
        if ($a['options'] !== null) {
            // First option that passes.
            $n = count($a['options']);
            $pass = end($a['options']);
            foreach ($a['options'] as $i => $option) {
                if (($n > 1 ? 100 * ($i - 1) / ($n - 1) : 100) >= $a['passpct'] - 1e-6) {
                    $pass = $option;
                    break;
                }
            }
            $key = $a['mode'] === itemanalysis::MODE_GRADES ? 'item_rule_scale4' : 'item_rule_scale';
            return get_string($key, 'local_alertatemprana', (object) ['options' => implode(', ', array_reverse(
                $a['mode'] === itemanalysis::MODE_GRADES ? $a['labels'] : $a['options']
            )), 'pass' => $pass]);
        }
        if ($a['mode'] === itemanalysis::MODE_LETTERS) {
            $parts = [];
            foreach ($a['labels'] as $i => $letter) {
                $parts[] = get_string('item_rule_letter', 'local_alertatemprana', (object) ['letter' => $letter,
                    'pct' => format_float($a['bounds'][$i], 2, true, true)]);
            }
            return get_string('item_rule_letters', 'local_alertatemprana', (object) ['letters' => implode(', ', $parts),
                'pass' => round($a['passgrade'], 2), 'pct' => round($a['passpct']), 'max' => $max]);
        }
        return get_string('item_rule', 'local_alertatemprana', (object) [
            'max' => $max,
            'pass' => round($a['passgrade'], 2),
            'pct3' => round($a['passpct']),
            'pct4' => round(max($a['passpct'] + 1, (float) $cfg['cut4'])),
            'pct5' => round(max($a['passpct'] + 2, (float) $cfg['cut5'])),
        ]);
    }

    /**
     * Risk file of a student.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $cfg
     * @param \stdClass $student
     * @param array $result Risk result of the student.
     * @param array $doc Document of expedientes::document().
     * @param bool $canedit
     * @return array
     */
    public static function expediente(
        \stdClass $course,
        \context_course $context,
        array $cfg,
        \stdClass $student,
        array $result,
        array $doc,
        bool $canedit
    ): array {
        $cid = (int) $course->id;
        $uid = (int) $student->id;
        $base = ['id' => $cid, 'userid' => $uid];
        $url = fn(array $extra) => (new \moodle_url('/local/alertatemprana/expediente.php', $base + $extra))->out(false);
        $measures = [];
        foreach ($doc['measures'] as $m) {
            $measures[] = $m + [
                'editurl' => $url(['action' => 'measure', 'mid' => $m['id']]),
                'deleteurl' => $url(['action' => 'delmeasure', 'mid' => $m['id']]),
                'outcomeclass' => $m['outcome'] === 'passed' ? 'lat-lv1' : ($m['outcome'] === 'failed' ? 'lat-lv3' : 'lat-lv0'),
                'progressclass' =>
                    $m['progress'] === 'advance' ? 'lat-lv1' : ($m['progress'] === 'setback' ? 'lat-lv3' : 'lat-lv2'),
                'hasoutcome' => $m['outcome'] !== 'pending',
                'hasprogress' => $m['progress'] !== '',
                'hasresult' => $m['result'] !== '',
            ];
        }
        // For the continuation sheet, the last measure added comes already ticked.
        $lastid = $measures ? max(array_column($measures, 'id')) : 0;
        foreach ($measures as $i => $m) {
            $measures[$i]['islast'] = $m['id'] === $lastid;
        }
        $doc['measures'] = $measures;
        $running = !(int) $course->enddate || (int) $course->enddate > time();
        $fup = casehistory::latest($cid)[$uid] ?? null;
        return $doc + [
            'hasfup' => (bool) $fup,
            'fupstatus' => $fup ? helper::status_name($fup->status) : '',
            'fupclass' => $fup ? 'lat-st-' . $fup->status : '',
            'fupdate' => $fup ? helper::date((int) $fup->timecreated) : '',
            'fupurl' => (new \moodle_url('/local/alertatemprana/followup.php', $base))->out(false),
            'canfollow' => $canedit,
            'followupsurl' => helper::url($cid, 'followup')->out(false),
            'hasmeasures' => !empty($measures),
            'cancontinue' => $running && $measures,
            'exporturl' => (new \moodle_url('/local/alertatemprana/expediente_export.php'))->out(false),
            'courseid' => $cid,
            'userid' => $uid,
            'canedit' => $canedit,
            'picture' => helper::picture($student, $cid, 56),
            'levelname' => helper::level_name($result['level']),
            'levelnote' => helper::level_note($result),
            'levelclass' => helper::level_class($result['level']),
            'score' => $result['score'] !== null ? round($result['score']) : '-',
            'factors' => array_map(fn($t) => ['text' => $t], helper::factors($result, 3)),
            'hasfactors' => (bool) helper::factors($result, 1),
            'editurl' => $url(['action' => 'edit']),
            'addurl' => $url(['action' => 'measure']),
            'docxurl' => (new \moodle_url('/local/alertatemprana/expediente_export.php', $base + ['format' => 'docx']))->out(false),
            'pdfurl' => (new \moodle_url('/local/alertatemprana/expediente_export.php', $base + ['format' => 'pdf']))->out(false),
            'studenturl' => helper::url($cid, 'student', ['userid' => $uid])->out(false),
            'listurl' => helper::url($cid, 'expedientes')->out(false),
            'updatedtext' => $doc['updated'] ? userdate($doc['updated'], get_string('strftimedatetimeshort', 'langconfig')) : '',
            'hasdatemade' => $doc['datemade'] > 0,
            'help' => helper::helps(['exp_data', 'exp_plan', 'exp_export']),
        ];
    }

    /**
     * List of risk files of the course.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $data Result of the calculator.
     * @param array $cfg
     * @return array
     */
    public static function expedientes(\stdClass $course, \context_course $context, array $data, array $cfg): array {
        $cid = (int) $course->id;
        $users = self::scope($course, $context, $data, 0);
        $overview = expedientes::overview($cid);
        $groups = helper::user_groups($cid);
        $hours = (float) $cfg['exp_hours'];
        $latest = casehistory::latest($cid);
        $canedit = has_capability('local/alertatemprana:followup', $context);
        $fupcell = function (int $uid) use ($latest, $cid): array {
            $rec = $latest[$uid] ?? null;
            return [
                'hasfup' => (bool) $rec,
                'fupstatus' => $rec ? helper::status_name($rec->status) : '',
                'fupclass' => $rec ? 'lat-st-' . $rec->status : '',
                'fupdate' => $rec ? helper::date((int) $rec->timecreated) : '',
                'fupurl' => (new \moodle_url('/local/alertatemprana/followup.php', ['id' => $cid, 'userid' => $uid]))->out(false),
            ];
        };
        $rows = [];
        foreach ($overview as $uid => $o) {
            if (!isset($users[$uid]) || $o['exp'] === null) {
                continue;
            }
            $r = $users[$uid];
            $exp = $o['exp'];
            $over = $exp && $hours > 0 && $exp->abs_total !== null && (float) $exp->abs_total > $hours * 0.2;
            $rows[] = [
                'name' => fullname($data['students'][$uid]),
                'sort' => \core_text::strtolower($data['students'][$uid]->lastname . ' ' . $data['students'][$uid]->firstname),
                'groups' => implode(', ', $groups[$uid] ?? []),
                'levelname' => helper::level_name($r['level']),
                'levelnote' => helper::level_note($r),
                'levelclass' => helper::level_class($r['level']),
                'abs' => $exp && $exp->abs_total !== null ? rtrim(
                    rtrim(number_format((float) $exp->abs_total, 1, '.', ''), '0'),
                    '.'
                ) : '-',
                'over20' => $over,
                'fail' => $exp && $exp->eval_fail !== null ? (int) $exp->eval_fail : '-',
                'measures' => $o['measures'],
                'pending' => $o['pending'],
                'last' => helper::date($o['last']),
                'url' => (new \moodle_url('/local/alertatemprana/expediente.php', ['id' => $cid, 'userid' => $uid]))->out(false),
            ] + $fupcell((int) $uid);
        }
        usort($rows, fn($a, $b) => strcmp($a['sort'], $b['sort']));

        // Students at medium or high risk who do not have a risk file yet.
        $candidates = [];
        $dismissed = dismissals::active($cid);
        $cand = array_filter($users, fn($r, $uid) => $r['level'] >= calculator::LEVEL_MEDIUM && !isset($dismissed[$uid])
            && (!isset($overview[$uid]) || $overview[$uid]['exp'] === null), ARRAY_FILTER_USE_BOTH);
        uasort($cand, fn($a, $b) => ($b['level'] <=> $a['level']) ?: (($b['score'] ?? 0) <=> ($a['score'] ?? 0)));
        $candtotal = count($cand);
        foreach (array_slice($cand, 0, 30, true) as $uid => $r) {
            $candidates[] = [
                'name' => fullname($data['students'][$uid]),
                'studenturl' => helper::url($cid, 'student', ['userid' => $uid])->out(false),
                'groups' => implode(', ', $groups[$uid] ?? []),
                'score' => round($r['score'] ?? 0),
                'levelname' => helper::level_name($r['level']),
                'levelnote' => helper::level_note($r),
                'levelclass' => helper::level_class($r['level']),
                'createurl' => (new \moodle_url('/local/alertatemprana/expediente.php', ['id' => $cid, 'userid' => $uid,
                    'action' => 'edit']))->out(false),
                'openurl' => (new \moodle_url('/local/alertatemprana/expediente.php', ['id' => $cid, 'userid' =>
                    $uid]))->out(false),
            ] + $fupcell((int) $uid);
        }
        $options = [['value' => 0, 'name' => get_string('exp_open_choose', 'local_alertatemprana')]];
        $byname = [];
        foreach ($users as $uid => $r) {
            $byname[$uid] = fullname($data['students'][$uid]) . ' (' . helper::level_name($r['level']) . ')';
        }
        asort($byname);
        foreach ($byname as $uid => $label) {
            $options[] = ['value' => $uid, 'name' => $label];
        }
        return [
            'rows' => $rows,
            'hasrows' => !empty($rows),
            'candidates' => $candidates,
            'hascandidates' => !empty($candidates),
            'candmore' => max(0, $candtotal - 30),
            'hascandmore' => $candtotal > 30,
            'options' => $options,
            'action' => (new \moodle_url('/local/alertatemprana/expediente.php'))->out(false),
            'courseid' => $cid,
            'canedit' => $canedit,
            'xlsxurl' => (new \moodle_url('/local/alertatemprana/xlsx.php', ['id' => $cid, 'type' => 'expedientes']))->out(false),
            'banner' => self::banner($data['meta']['timeline'], $cfg),
            'help' => helper::helps(['exp_list', 'exp_open', 'exp_candidates']),
        ];
    }

    /**
     * Last snapshot of each running course with Early warning enabled (from the last three weeks): one row per
     * student and course. Shared by the global list and its overview.
     *
     * @return \stdClass[] Rows with id, userid, courseid, level, score, failedevals, totalfailing, snapdate, shortname,
     *     fullname, category.
     */
    public static function latest_snapshots(): array {
        $since = usergetmidnight(time()) - 21 * DAYSECS;
        $sql = "SELECT s.id, s.userid, s.courseid, s.level, s.score, s.failedevals, s.totalfailing, s.snapdate, c.shortname,
                       c.fullname, c.category
                  FROM {local_alertatemprana_snap} s
                  JOIN (SELECT courseid, MAX(snapdate) AS d
                          FROM {local_alertatemprana_snap}
                         WHERE snapdate >= :since
                      GROUP BY courseid) l ON l.courseid = s.courseid AND l.d = s.snapdate
                  JOIN {course} c ON c.id = s.courseid
                  JOIN {user} u ON u.id = s.userid AND u.deleted = 0
                 WHERE c.visible = 1 AND (c.enddate = 0 OR c.enddate <= c.startdate OR c.enddate > :now)";
        // Hidden courses do not count (students cannot enter them).
        // Ended courses do not count (their risk is no longer actionable), nor one where Early warning was disabled
        // even if it has recent snapshots, nor one without assessments in Moodle (its last snapshot is older and
        // would give a risk that is no longer calculated).
        $noevals = calculator::noevals_courses();
        $snaps = array_values(array_filter(
            helper::fetch($sql, ['since' => $since, 'now' => time()]),
            fn($s) => config::is_enabled((int) $s->courseid) && !isset($noevals[(int) $s->courseid])
        ));
        // An alert dismissed by the teacher (leave, rotation, false alarm...) counts as low risk, as in My year: that
        // course is neither shown nor counted as risk (one query for all courses).
        $dismissed = dismissals::active_pairs(array_unique(array_map(fn($s) => (int) $s->courseid, $snaps)));
        foreach ($snaps as $s) {
            $s->dismissed = isset($dismissed[(int) $s->courseid . '-' . (int) $s->userid]);
            if ($s->dismissed) {
                $s->level = min((int) $s->level, calculator::LEVEL_LOW);
            }
        }
        return $snaps;
    }

    /**
     * Global list: students at risk in one or several courses, according to the last snapshot of each course.
     *
     * @param string $q Search by name (searches among all, at risk or not).
     * @param string $filter One of GLOBAL_FILTERS: 'risk' (medium or high in some course), 'high' (high in some course),
     *     'medium' (medium and not high in any), 'unattended' (without follow-up in some course), 'multi' (at risk in 2 or
     *     more), 'failing' (some course with the total failing), 'failing2' (2 or more), 'failed' (some failed assessment)
     *     or 'history' (with a background in the history).
     * @param bool[]|null $only Only these students (userid => true), for example those of a year or a group; null, all.
     * @param \stdClass[]|null $snaps From latest_snapshots(), if already read (so as not to repeat the query).
     * @return array Students sorted from most to least compromised, with the detail of each course.
     */
    public static function global_data(string $q, string $filter, ?array $only = null, ?array $snaps = null): array {
        global $DB;
        $byuser = [];
        $snaps ??= self::latest_snapshots();
        $unattended = $filter === 'unattended' ? sitestats::unattended($snaps) : [];
        foreach ($snaps as $s) {
            $byuser[(int) $s->userid][] = $s;
        }
        if ($only !== null) {
            $byuser = array_intersect_key($byuser, $only);
        }
        $q = trim($q);
        // Filter "With background": failed courses or risk files in the history. One query, only with it.
        $antecedents = $filter === 'history' ? history::antecedents(array_keys($byuser)) : [];
        $users = [];
        foreach (array_chunk(array_keys($byuser), 1000) as $chunk) {
            $users += $DB->get_records_list('user', 'id', $chunk);
        }
        $list = [];
        foreach ($byuser as $uid => $snaps) {
            if (!isset($users[$uid]) || !empty($users[$uid]->deleted)) {
                continue;
            }
            // The score of a course with a dismissed alert does not count either (as in My year).
            $scores = array_map(
                fn($s) => (float) $s->score,
                array_filter($snaps, fn($s) => $s->score !== null && empty($s->dismissed))
            );
            $nhigh = count(array_filter($snaps, fn($s) => (int) $s->level === 3));
            $nmed = count(array_filter($snaps, fn($s) => (int) $s->level === 2));
            $atrisk = $nhigh + $nmed;
            $failing = array_values(array_filter($snaps, fn($s) => (int) $s->totalfailing === 1));
            $ante = $filter === 'history' ? isset($antecedents[$uid]) : false;
            $nfailing = count($failing);
            $nfailedevals = array_sum(array_map(fn($s) => (int) $s->failedevals, $snaps));
            $keep = match ($filter) {
                'high' => $nhigh >= 1,
                'multi' => $atrisk >= 2,
                'failing' => $nfailing >= 1,
                'failing2' => $nfailing >= 2,
                'medium' => $nhigh === 0 && $nmed >= 1,
                'unattended' => isset($unattended[$uid]),
                'failed' => $nfailedevals > 0,
                'history' => $ante,
                default => $atrisk >= 1,
            };
            if ($q !== '') {
                if (!helper::matches(fullname($users[$uid]) . ' ' . $users[$uid]->idnumber, $q)) {
                    continue;
                }
            } else if (!$keep) {
                continue;
            }
            // Courses from most to least compromised.
            usort($snaps, fn($a, $b) => ((int) $b->level <=> (int) $a->level) ?: ((float) $b->score <=> (float) $a->score));
            $list[] = [
                'u' => $users[$uid],
                'snaps' => $snaps,
                'courses' => count($snaps),
                'nhigh' => $nhigh,
                'nmed' => $nmed,
                'atrisk' => $atrisk,
                'maxscore' => $scores ? max($scores) : null,
                'avgscore' => $scores ? array_sum($scores) / count($scores) : null,
                'failing' => $failing,
                'nfailing' => $nfailing,
                'failedevals' => $nfailedevals,
                'unattended' => $unattended[$uid] ?? [],
            ];
        }
        $byrisk = fn($a, $b) => ($b['nhigh'] <=> $a['nhigh']) ?: ($b['atrisk'] <=> $a['atrisk'])
            ?: ((float) $b['maxscore'] <=> (float) $a['maxscore']);
        // With the failing filters, first whoever has more failed courses and more failed assessments.
        if (in_array($filter, ['failing', 'failing2', 'failed'], true)) {
            usort($list, fn($a, $b) => ($b['nfailing'] <=> $a['nfailing']) ?: ($b['failedevals'] <=> $a['failedevals'])
                ?: $byrisk($a, $b));
        } else {
            usort($list, $byrisk);
        }
        return $list;
    }

    /**
     * "Site overview" block of the global list: risk per year, courses with most risk and evolution.
     *
     * @param array $p From sitestats::panorama().
     * @param \moodle_url $page0 Page of the list (to filter by a year).
     * @param bool $open Whether it is shown open.
     * @param string $current Filter of the list, to mark its card ('' if the list is of a year, a group or a search).
     * @return array With "pending" if there is no summary yet (until the first nightly task).
     */
    private static function site_panorama(array $p, \moodle_url $page0, bool $open, string $current = ''): array {
        if (!$p['date']) {
            return ['pending' => true];
        }
        // Risk bar inside the row (instead of a separate chart): all the rows are read, whether 3 years or 10
        // courses, and it does not depend on the theme.
        $bar = fn(int $high, int $medium, int $total): array => helper::risk_bar($high, $medium, $total);
        $years = [];
        $brigades = 0;
        $noguide = 0;
        $riskiest = sitestats::riskiest_years($p['years']);
        foreach ($p['years'] as $y) {
            $years[] = [
                'name' => $y['name'],
                'riskiest' => in_array((int) $y['id'], $riskiest, true),
                // Nobody analysed: it is not a year without risk.
                'nobar' => $y['nodata'],
                'nobartitle' => get_string('site_year_nodata', 'local_alertatemprana'),
                // The percentage at risk opens the list below filtered by the year.
                'riskurl' => (new \moodle_url($page0, ['brigade' => 'y' . $y['id']], 'lat-glist'))->out(false),
                'showtitle' => get_string('pan_brigade_show', 'local_alertatemprana', $y['name']),
                // The view of the year, the same one its year coordinator sees (with what was failed by course).
                'yearurl' => (new \moodle_url('/local/alertatemprana/mybrigades.php', ['year' => $y['id']]))->out(false),
                'yeartitle' => get_string('site_openyear_title', 'local_alertatemprana', $y['name']),
                'coordinator' => $y['coordinator'],
                'nocoordinator' => $y['coordinator'] === '',
                'students' => $y['students'],
                'unattended' => $y['unattended'] >= 0 && !$y['nodata'] ? $y['unattended'] : '—',
                // The view of the year with the students with pending follow-up.
                'unattendedurl' => $y['unattended'] > 0 ? (new \moodle_url(
                    '/local/alertatemprana/mybrigades.php',
                    ['year' => $y['id'], 's' => 'unattended'],
                    'lat-gstudents'
                ))->out(false) : '',
                'unattendedtitle' => get_string('site_unattended_title', 'local_alertatemprana', $y['name']),
                'brigades' => $y['brigades'],
                'noguide' => $y['noguide'],
                'hasnoguide' => $y['noguide'] > 0,
            ] + $bar($y['high'], $y['medium'], $y['students']) + self::year_failed($y);
            $brigades += $y['brigades'];
            $noguide += $y['noguide'];
        }
        $subjects = array_map(fn($c) => [
            'short' => $c['short'],
            'name' => $c['name'],
            'year' => $c['year'],
            'url' => helper::url($c['id'], 'overview')->out(false),
            'students' => $c['students'],
            // Whether its teachers act: red with students left without follow-up, a grey 0 when all are attended and a
            // dash without students at high risk (nothing to attend).
            'unattended' => $c['unattended'] ?? '—',
            'hasunattended' => ($c['unattended'] ?? 0) > 0,
        ] + $bar($c['high'], $c['medium'], $c['students']), $p['subjects']);
        $evolution = panorama::evolution_chart($p['evolution']);
        $failevolution = panorama::failing_chart(array_column($p['years'], 'evolution', 'name'));
        $failsubjects = array_map(fn($c) => [
            'short' => $c['short'],
            'name' => $c['name'],
            'year' => $c['year'],
            'url' => helper::url($c['id'], 'overview')->out(false),
            'students' => $c['students'],
            'failing' => $c['failing'],
            'failingpct' => (int) round(100 * $c['failing'] / $c['students']),
            'withfailed' => $c['withfailed'],
            'withfailedpct' => (int) round(100 * $c['withfailed'] / $c['students']),
            'failed3' => $c['failed3'],
        ], $p['failsubjects']);
        $site = $p['site'];
        $showfailed = $site && ($site['failing'] ?? -1) >= 0;
        // Site figure cards: with colour only those that have something.
        $kpis = [];
        if ($site) {
            $unattended = max(0, $site['unattended']);
            // Label => [value shown, figure that decides the colour, class with value, note, filter of the list it opens].
            $cards = [
                'guide_kpi_high' => [$site['high'], $site['high'], 'lat-lv3', '', 'high'],
                'guide_kpi_medium' => [$site['medium'], $site['medium'], 'lat-lv2', '', 'medium'],
                'guide_kpi_unattended' => [$unattended, $unattended, 'lat-lv3', '', 'unattended'],
            ];
            if ($showfailed) {
                $note = get_string('site_failing2', 'local_alertatemprana', $site['failing2']);
                $cards['guide_kpi_failing'] = [$site['failing'], $site['failing'], 'lat-lv3', $note, 'failing'];
                $cards['guide_kpi_failed'] = [$site['failed'], $site['failed'], 'lat-lv2', '', 'failed'];
            }
            if ($brigades) {
                $cards['site_col_noguide'] = [$noguide . ' / ' . $brigades, $noguide, 'lat-lv3', '', ''];
            }
            // The groups without a class tutor are not a list of students: they open the appointments.
            $guidesurl = guides::can_manage_all() ? (new \moodle_url(
                '/local/alertatemprana/guides.php',
                ['returnurl' => $page0->out_as_local_url(false)]
            ))->out(false) : '';
            foreach ($cards as $label => [$value, $n, $class, $note, $filter]) {
                $kpis[] = [
                    'label' => get_string($label, 'local_alertatemprana'),
                    'value' => $value,
                    'class' => helper::kpi_class((int) $n, $class),
                    'note' => $note,
                    // The figures are of the whole site: the list opens without year, group or search.
                    'url' => $filter !== '' ? (new \moodle_url($page0, ['filter' => $filter], 'lat-glist'))->out(false)
                        : $guidesurl,
                    'title' => get_string($filter !== '' ? 'guide_kpi_filter' : 'guides_title', 'local_alertatemprana'),
                    'active' => $filter !== '' && $filter === $current,
                ];
            }
        }
        return [
            'open' => $open,
            'asof' => sitereport::asof($p),
            'analyzed' => $site ? get_string('site_analyzed', 'local_alertatemprana', $site['students']) : '',
            'kpis' => $kpis,
            'haskpis' => !empty($kpis),
            'years' => $years,
            'hasyears' => !empty($years),
            'subjects' => $subjects,
            'hassubjects' => !empty($subjects),
            'minnote' => get_string('site_min_note', 'local_alertatemprana', sitestats::MINSTUDENTS),
            'evolution' => $evolution,
            'noevolution' => $evolution === '',
            // What was failed: only when the snapshot already carries it (since the first night with 0.19.0).
            'showfailed' => $showfailed,
            'failsubjects' => $failsubjects,
            'hasfailsubjects' => !empty($failsubjects),
            'failevolution' => $failevolution,
            'nofailevolution' => $failevolution === '',
            'failstudentsurl' => (new \moodle_url($page0, ['filter' => 'failing2'], 'lat-glist'))->out(false),
            'failstudents' => count($p['failstudents']),
        ] + self::noevals_list();
    }

    /**
     * Running courses without assessments in Moodle (their risk is not calculated): the work list of the management.
     *
     * @return array ['noevals' => [...], 'hasnoevals' => bool]
     */
    private static function noevals_list(): array {
        global $DB;
        $ids = array_keys(calculator::noevals_courses());
        $out = [];
        if ($ids) {
            $years = guides::cohort_categories();
            $fields = 'id, shortname, fullname, category, enddate, visible';
            $courses = $DB->get_records_list('course', 'id', $ids, 'shortname', $fields);
            foreach ($courses as $c) {
                // Those hidden, already ended or with the plugin disabled leave the list.
                $ended = (int) $c->enddate > 0 && (int) $c->enddate < time();
                if (!$c->visible || $ended || !config::get((int) $c->id)['enabled']) {
                    continue;
                }
                $context = \context_course::instance((int) $c->id);
                $out[] = [
                    'short' => format_string($c->shortname, true, ['context' => $context]),
                    'name' => format_string($c->fullname, true, ['context' => $context]),
                    'year' => sitestats::course_year((int) $c->category, $years),
                    'url' => helper::url((int) $c->id, 'overview')->out(false),
                ];
            }
        }
        return ['noevals' => $out, 'hasnoevals' => !empty($out)];
    }

    /**
     * What was failed in a year in the "Risk per year" table, with links to the view of the year already filtered.
     *
     * @param array $y Row of sitestats::panorama()['years'].
     * @return array
     */
    private static function year_failed(array $y): array {
        if ($y['failing'] < 0 || $y['nodata']) {
            return ['hasfailed' => false];
        }
        $pct = fn($n) => $y['students'] ? (int) round(100 * $n / $y['students']) : 0;
        $page = '/local/alertatemprana/mybrigades.php';
        $url = fn($status) => (new \moodle_url($page, ['year' => $y['id'], 's' => $status], 'lat-gstudents'))->out(false);
        return [
            'hasfailed' => true,
            'failing' => $y['failing'],
            'failingpct' => $pct($y['failing']),
            'failing2' => $y['failing2'],
            'failed' => $y['failed'],
            'failedpct' => $pct($y['failed']),
            'failingurl' => $url('failing'),
            'failedurl' => $url('failed'),
        ];
    }

    /**
     * "Year or group" filter of the global list: the groups grouped by year (category with cohorts) and the students
     * covered by the chosen option.
     *
     * @param string $value 'y<categoryid>' (the whole year), 'c<cohortid>' (a group) or '' (no filter).
     * @return array [groups (for the drop-down), userids (userid => true, or null without filter), label, value (valid or '')]
     */
    public static function brigade_filter(string $value): array {
        global $DB;
        $out = ['groups' => [], 'userids' => null, 'label' => '', 'value' => ''];
        $brigades = guides::all_brigade_cohorts();
        foreach (guides::cohort_categories() as $catid => $cat) {
            $cohorts = $brigades[$catid] ?? [];
            if (!$cohorts) {
                continue;
            }
            $catname = $cat->get_formatted_name();
            $year = 'y' . $catid;
            $options = [['value' => $year, 'label' => get_string('global_brigade_year', 'local_alertatemprana', $catname),
                'selected' => $value === $year]];
            if ($value === $year) {
                $students = guides::students((object) ['role' => guides::ROLE_COORDINATOR, 'categoryid' => $catid]);
                $out = ['userids' => array_fill_keys(array_keys($students), true), 'label' => $catname, 'value' => $year]
                    + $out;
            }
            $names = array_map(fn($c) => format_string($c->name), $cohorts);
            natcasesort($names);
            foreach ($names as $cid => $name) {
                $v = 'c' . $cid;
                $options[] = ['value' => $v, 'label' => $name, 'selected' => $value === $v];
                if ($value === $v) {
                    $members = $DB->get_fieldset_select('cohort_members', 'userid', 'cohortid = ?', [$cid]);
                    $out = ['userids' => array_fill_keys(array_map('intval', $members), true),
                        'label' => $catname . ' · ' . $name, 'value' => $v] + $out;
                }
            }
            $out['groups'][] = ['label' => $catname, 'options' => $options];
        }
        return $out;
    }

    /**
     * Global list: students at risk in one or several courses (view).
     *
     * @param string $q
     * @param string $filter
     * @param int $page
     * @param \moodle_url|null $base Page where it is shown (by default, the site report).
     * @param string $brigade Chosen year or group (see brigade_filter()).
     * @return array
     */
    public static function global_list(
        string $q,
        string $filter,
        int $page,
        ?\moodle_url $base = null,
        string $brigade = ''
    ): array {
        global $DB, $OUTPUT;
        $q = trim($q);
        $page0 = $base ?? new \moodle_url('/local/alertatemprana/global.php');
        $bf = self::brigade_filter($brigade);
        $keep = $bf['value'] !== '' ? ['brigade' => $bf['value']] : [];
        // The last snapshot is read once and used by the list and the overview.
        $snaps = self::latest_snapshots();
        $list = self::global_data($q, $filter, $bf['userids'], $snaps);
        $perpage = 50;
        $total = count($list);
        $page = max(0, min($page, max(0, (int) ceil($total / $perpage) - 1)));
        // Each student carries the exact address of this list (tab, filters, search and page) to return to it.
        $params = array_filter(['q' => $q, 'filter' => $filter === 'risk' ? '' : $filter, 'page' => $page ?: ''] + $keep);
        $here = (new \moodle_url($page0, $params))->out_as_local_url(false);
        $out = [];
        $pagelist = array_slice($list, $page * $perpage, $perpage);
        // Background of the students of this page (one query).
        $pageante = history::antecedents(array_map(fn($item) => (int) $item['u']->id, $pagelist));
        foreach ($pagelist as $item) {
            $u = $item['u'];
            $riskcourses = [];
            foreach ($item['snaps'] as $s) {
                if ((int) $s->level < calculator::LEVEL_MEDIUM) {
                    continue;
                }
                $riskcourses[] = [
                    'shortname' => format_string($s->shortname),
                    'fullname' => format_string($s->fullname),
                    'url' => helper::url((int) $s->courseid, 'student', ['userid' => $u->id])->out(false),
                    'score' => $s->score !== null ? round((float) $s->score) : '-',
                    'level' => helper::level_name((int) $s->level),
                    'class' => helper::level_class((int) $s->level),
                ];
            }
            $failingcourses = array_map(fn($s) => [
                'shortname' => format_string($s->shortname),
                'fullname' => format_string($s->fullname),
                'url' => helper::url((int) $s->courseid, 'student', ['userid' => $u->id])->out(false),
            ], $item['failing']);
            $maxscore = $item['maxscore'];
            $out[] = [
                'picture' => $OUTPUT->user_picture($u, ['size' => 36, 'link' => false, 'class' => 'lat-avatar']),
                'name' => fullname($u),
                'idnumber' => $u->idnumber,
                'url' => (new \moodle_url('/local/alertatemprana/global.php', ['userid' => $u->id, 'returnurl' => $here]))
                    ->out(false),
                'courses' => $item['courses'],
                'riskcourses' => $riskcourses,
                'hasriskcourses' => !empty($riskcourses),
                'failingcourses' => $failingcourses,
                'hasfailing' => !empty($failingcourses),
                // Why the student is in the list, with the filters that the rest of the row does not explain.
                'reason' => match (true) {
                    $q !== '' => '',
                    $filter === 'unattended' => get_string('global_reason_unattended', 'local_alertatemprana',
                        implode(', ', $item['unattended'])),
                    $filter === 'failed' => get_string('global_reason_failed', 'local_alertatemprana', $item['failedevals']),
                    default => '',
                },
                'hashistory' => isset($pageante[(int) $u->id]),
                'historytext' => isset($pageante[(int) $u->id]) ? history::antecedents_text($pageante[(int) $u->id]) : '',
                'maxscore' => $maxscore !== null ? round($maxscore) : '-',
                'avgscore' => $item['avgscore'] !== null ? round($item['avgscore']) : '-',
                'maxclass' => helper::level_class($maxscore === null ? 0 : ($maxscore >= 60 ? 3 : ($maxscore >= 35 ? 2 : 1))),
            ];
        }
        $base = new \moodle_url($page0, ['q' => $q] + $keep);
        $chips = [];
        // Open on arrival; collapsed while working with the list (another page, search or year filter).
        $panorama = self::site_panorama(
            sitestats::panorama($snaps),
            $page0,
            $page === 0 && $q === '' && !$keep,
            $q === '' && !$keep ? $filter : ''
        );
        $chipclass = ['risk' => 'lat-chip-all', 'high' => 'lat-lv3', 'multi' => 'lat-lv2'];
        // The filters that are reached from the cards only have a button while they are on, to know what the list shows.
        $cardclass = ['medium' => 'lat-lv2', 'unattended' => 'lat-lv3', 'failed' => 'lat-chip-fail'];
        if ($q === '' && isset($cardclass[$filter])) {
            $chipclass[$filter] = $cardclass[$filter];
        }
        // The failing filters, since the snapshot carries it (the first night with 0.19.0).
        if (!empty($panorama['showfailed']) || in_array($filter, ['failing', 'failing2'], true)) {
            $chipclass += ['failing' => 'lat-chip-fail', 'failing2' => 'lat-chip-fail'];
        }
        // Filter "With background", since there is history (the first night with 0.20.0).
        if ($filter === 'history' || $DB->record_exists_select(history::TABLE, '1 = 1')) {
            $chipclass['history'] = 'lat-lv2';
        }
        foreach ($chipclass as $f => $class) {
            $chips[] = [
                'label' => get_string('global_filter_' . $f, 'local_alertatemprana'),
                'url' => (new \moodle_url($page0, ['filter' => $f] + $keep))->out(false),
                'active' => $q === '' && $filter === $f,
                'class' => $class,
            ];
        }
        return [
            'rows' => $out,
            'hasrows' => !empty($out),
            'total' => $total,
            'q' => $q,
            'chips' => $chips,
            'action' => $page0->out_omit_querystring(),
            'hidden' => array_map(
                fn($k, $v) => ['name' => $k, 'value' => $v],
                array_keys($page0->params()),
                array_values($page0->params())
            ),
            'filter' => $filter,
            'recesses' => recess::notices(),
            'panorama' => $panorama,
            'highdays' => guideviews::HIGHDAYS,
            'pdfurl' => (new \moodle_url('/local/alertatemprana/global.php', ['export' => 'pdf']))->out(false),
            'brigadegroups' => $bf['groups'],
            'hasbrigades' => !empty($bf['groups']),
            'brigadelabel' => $bf['label'],
            'clearurl' => $bf['value'] !== '' ? (new \moodle_url($page0, ['filter' => $filter, 'q' => $q]))->out(false) : '',
            'xlsxurl' => (new \moodle_url('/local/alertatemprana/global.php', ['filter' => $filter, 'q' => $q, 'export' =>
                'xlsx'] + $keep))->out(false),
            'paging' => $total > $perpage ? $OUTPUT->paging_bar($total, $page, $perpage, new \moodle_url($base, ['filter' =>
                $filter])) : '',
            'help' => helper::helps(['global_list', 'site_panorama']),
        ];
    }

    /**
     * A student in all their courses (those the current user can see).
     *
     * @param int $userid
     * @param bool $canglobal Whether they can see all the courses (viewglobal permission, class tutor or year coordinator).
     * @param string $grades Assessments listed per course: '' (none), 'failed' (failed ones) or 'all'.
     * @param bool $history Show the history (already closed cycles of all their courses).
     * @param bool $historyresults With the result and the failed assessments (not if the viewer only sees levels).
     * @return array
     */
    public static function global_student(
        int $userid,
        bool $canglobal,
        string $grades = '',
        bool $history = false,
        bool $historyresults = true
    ): array {
        global $CFG, $DB, $OUTPUT;
        $user = \core_user::get_user($userid, '*', MUST_EXIST);
        $hist = $history ? history::for_user($userid) : [];
        // Cycles already stored in the history: the ended course is seen there, not also in "Ended courses".
        $histkeys = [];
        foreach ($hist as $h) {
            $histkeys[(int) $h->courseid . '-' . (int) $h->cyclestart] = true;
        }
        $now = time();
        require_once($CFG->dirroot . '/course/lib.php');
        $rows = [];
        $endedrows = [];
        $nfactorcourses = 0;
        $courseids = [];
        $allids = [];
        $casecourses = [];
        $factorcount = array_fill_keys(config::COMPONENTS, 0);
        $levels = [0 => 0, 1 => 0, 2 => 0, 3 => 0];
        $sum = 0;
        $scored = 0;
        // In which courses the student has follow-ups, risk files, measures or dismissed alerts (4 queries): only in
        // those is the detail queried, instead of asking course by course.
        $mine = [];
        foreach (['fup', 'exp', 'med', 'dis'] as $t) {
            $mine[$t] = array_flip(array_map('intval', $DB->get_fieldset_select(
                'local_alertatemprana_' . $t,
                'DISTINCT courseid',
                'userid = :u',
                ['u' => $userid]
            )));
        }
        $enrolled = enrol_get_all_users_courses($userid, true);
        $fullcourses = $enrolled ? $DB->get_records_list('course', 'id', array_keys($enrolled)) : [];
        foreach ($enrolled as $course) {
            $context = \context_course::instance($course->id);
            $cfg = config::get((int) $course->id);
            if (!$cfg['enabled']) {
                continue;
            }
            $canview = has_capability('local/alertatemprana:view', $context);
            if (!$canglobal && !$canview) {
                continue;
            }
            $course = $fullcourses[$course->id] ?? get_course($course->id);
            // The result of the whole course, cached and shared: whoever reviews several students of a
            // group (or "My group") does not recalculate the same course for each one.
            $data = calculator::get_course_result($course);
            if (!isset($data['users'][$userid])) {
                continue;
            }
            if (!$canglobal && !isset(self::scope($course, $context, $data, 0)[$userid])) {
                continue;
            }
            $r = $data['users'][$userid];
            $cid = (int) $course->id;
            // Same criterion as "My courses" of Moodle: past courses (end date passed or course completed)
            // go apart and do not count; those that have not started yet are not shown.
            $timeline = course_classify_for_timeline($course, $user);
            if ($timeline === COURSE_TIMELINE_FUTURE) {
                continue;
            }
            $past = $timeline === COURSE_TIMELINE_PAST;
            // A hidden running course does not count: the student cannot enter it.
            if (!$past && !$course->visible) {
                continue;
            }
            // An alert dismissed by the teacher counts as low risk, as in My year.
            $dis = isset($mine['dis'][$cid]) ? (dismissals::active($cid)[$userid] ?? null) : null;
            $level = $dis ? min((int) $r['level'], calculator::LEVEL_LOW) : (int) $r['level'];
            $allids[] = $cid;
            if (!$past) {
                $courseids[] = $cid;
                $levels[$level]++;
                if ($r['score'] !== null) {
                    $sum += $r['score'];
                    $scored++;
                }
                // Without assessments the risk is not calculated: its indicators are not factors either.
                $noevals = !empty($data['meta']['noevals']);
                $nfactorcourses += $noevals ? 0 : 1;
                foreach ($dis || $noevals ? [] : config::COMPONENTS as $key) {
                    if (($r['components'][$key]['risk'] ?? null) !== null && $r['components'][$key]['risk'] >= 0.5) {
                        $factorcount[$key]++;
                    }
                }
            }
            $fup = isset($mine['fup'][$cid]) || isset($mine['exp'][$cid]) ? (casehistory::latest($cid)[$userid] ?? null) : null;
            $casecourses[$cid] = [
                'name' => format_string($course->fullname, true, ['context' => $context]),
                'shortname' => format_string($course->shortname, true, ['context' => $context]),
                'past' => $past,
                'active' => $level >= calculator::LEVEL_MEDIUM || ($fup && $fup->status !== 'resolved'),
                'hasdata' => isset(($mine['fup'] + $mine['exp'] + $mine['med'] + $mine['dis'])[$cid]),
                'levelclass' => helper::level_class($level),
                'levelname' => helper::level_name($level),
            ];
            $taskdata = $r['components']['assign']['data'] ?? [];
            $tl = $data['meta']['timeline'];
            // Reasons of the rules met (label with the colour of the level) and up to two more indicators that add points
            // without being the reason of a rule (grey label with the name of the indicator).
            $reasons = helper::reason_items($r);
            $extra = helper::extra_factor_items($r, 2);
            $row = dismissals::badge($dis) + [
                'enddate' => (int) $course->enddate > 0 ? userdate((int) $course->enddate, get_string(
                    'strftimedatefullshort',
                    'langconfig'
                )) : '',
                'course' => format_string($course->fullname, true, ['context' => $context]),
                'shortname' => format_string($course->shortname, true, ['context' => $context]),
                'url' => $canview ? helper::url($cid, 'student', ['userid' => $userid])->out(false) : '',
                'hasurl' => $canview,
                'week' => $tl['use'] && $tl['week'] >= 1 ? get_string('tl_wk_short', 'local_alertatemprana', $tl['week'])
                    . ($tl['weeks'] ? ' / ' . $tl['weeks'] : '') : '',
                'ended' => $tl['phase'] === 'ended',
                'score' => $r['score'] !== null ? round($r['score']) : '-',
                'sortscore' => $r['score'] ?? -1,
                'level' => $level,
                'levelclass' => helper::level_class($level),
                'levelname' => helper::level_name($level),
                'levelnote' => $dis ? '' : helper::level_note($r),
                'reasons' => $reasons,
                'factors' => $extra,
                'last' => self::last_access_text($r),
                'gradeavg' => $r['gradeavg'] !== null ? round($r['gradeavg']) . ' %' : '-',
                'tasks' => !empty($taskdata) ? ($taskdata['total'] - $taskdata['missing']) . '/' . $taskdata['total'] : '-',
                'hasstatus' => (bool) $fup,
                'status' => $fup ? helper::status_name($fup->status) : get_string('status_none', 'local_alertatemprana'),
                'statusclass' => $fup ? 'lat-st-' . $fup->status : 'lat-st-none',
                'hasexp' => isset($mine['exp'][$cid]),
            ];
            if ($grades !== '' && !$past) {
                $evals = gradeview::evaluations($cid, $data, $userid, $grades === 'failed');
                $row['evals'] = $evals;
                $row['hasevals'] = !empty($evals);
                $row['showevals'] = true;
                $row['nfailed'] = count(array_filter($evals, fn($e) => $e['failed']));
            }
            if ($past) {
                if (!isset($histkeys[$cid . '-' . (int) $course->startdate])) {
                    $endedrows[] = $row;
                }
            } else {
                $rows[] = $row;
            }
        }
        if (!$rows && !$endedrows && !$hist) {
            throw new \moodle_exception('global_nocourses', 'local_alertatemprana');
        }
        $order = fn($a, $b) => ($b['level'] <=> $a['level']) ?: ($b['sortscore'] <=> $a['sortscore']);
        usort($rows, $order);
        usort($endedrows, $order);
        $ncourses = count($rows);

        $factors = [];
        foreach ($factorcount as $key => $n) {
            if ($n > 0) {
                $factors[] = [
                    'name' => helper::component_name($key),
                    'n' => $n,
                    'total' => $nfactorcourses,
                    'pct' => round(100 * $n / $nfactorcourses),
                    'class' => $n >= 2 ? 'lat-lv3' : 'lat-lv2',
                ];
            }
        }
        usort($factors, fn($a, $b) => $b['n'] <=> $a['n']);

        // Weekly evolution in each running course (last snapshot of each week, 12 weeks).
        $chart = '';
        $weekstart = usergetmidnight($now) - 11 * WEEKSECS;
        $snaps = [];
        if ($courseids) {
            [$cin, $cparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'gc');
            $snaps = $DB->get_records_select(
                'local_alertatemprana_snap',
                "userid = :u AND courseid $cin AND snapdate >= :since",
                $cparams + ['u' => $userid, 'since' => $weekstart - WEEKSECS],
                'snapdate ASC',
                'id, courseid, snapdate, score'
            );
        }
        if ($snaps) {
            $byweek = [];
            foreach ($snaps as $s) {
                $w = max(0, min(11, (int) floor(((int) $s->snapdate - $weekstart) / WEEKSECS) + 1));
                $byweek[(int) $s->courseid][$w] = $s->score !== null ? round((float) $s->score, 1) : null;
            }
            $labels = [];
            for ($w = 0; $w < 12; $w++) {
                $labels[] = helper::chart_date($weekstart + ($w - 1) * WEEKSECS + 6 * DAYSECS);
            }
            $line = new chart_line();
            $names = $DB->get_records_list('course', 'id', array_keys($byweek), '', 'id, shortname');
            foreach ($byweek as $cid => $points) {
                $values = [];
                for ($w = 0; $w < 12; $w++) {
                    $values[] = $points[$w] ?? null;
                }
                if (count(array_filter($values, fn($v) => $v !== null)) >= 1) {
                    $line->add_series(new chart_series(format_string($names[$cid]->shortname ?? (string) $cid), $values));
                }
            }
            if ($line->get_series()) {
                $line->set_labels($labels);
                $line->get_yaxis(0, true)->set_min(0);
                $line->get_yaxis(0, true)->set_max(100);
                $chart = self::chart($line);
            }
        }

        // The last actions in any of their courses (also the ended ones: it is history). Whoever tutors the student sees all of
        // them by course instead (casefile).
        $events = [];
        foreach ($canglobal ? [] : $allids as $acid) {
            if ($casecourses[$acid]['hasdata']) {
                $events = array_merge($events, casehistory::events((int) $acid, [$userid]));
            }
        }
        usort($events, fn($a, $b) => $b['time'] <=> $a['time']);
        $events = array_slice($events, 0, 10);
        $recent = [];
        if ($events) {
            $cnames = $DB->get_records_list('course', 'id', array_unique(array_column($events, 'courseid')), '', 'id, shortname');
            foreach ($events as $ev) {
                $row = casehistory::rows((int) $ev['courseid'], [$ev])[0];
                $recent[] = $row + ['course' => format_string($cnames[$ev['courseid']]->shortname ?? '')];
            }
        }
        $worst = $rows[0] ?? null;
        return [
            'picture' => $OUTPUT->user_picture($user, ['size' => 72, 'link' => false, 'class' => 'lat-avatar']),
            'name' => fullname($user),
            'idnumber' => $user->idnumber,
            'profileurl' => (new \moodle_url('/user/profile.php', ['id' => $userid]))->out(false),
            'levelclass' => $worst ? $worst['levelclass'] : 'lat-lv0',
            'hasrows' => !empty($rows),
            'endedrows' => $endedrows,
            'hasended' => !empty($endedrows),
            'nended' => count($endedrows),
            'kpis' => [
                ['label' => get_string('global_kpi_courses', 'local_alertatemprana'), 'value' => $ncourses, 'class' =>
                    'lat-kpi-total'],
                ['label' => helper::level_name(3), 'value' => $levels[3], 'class' => 'lat-lv3'],
                ['label' => helper::level_name(2), 'value' => $levels[2], 'class' => 'lat-lv2'],
                ['label' => helper::level_name(1), 'value' => $levels[1], 'class' => 'lat-lv1'],
                ['label' => get_string('kpi_avg', 'local_alertatemprana'), 'value' => $scored ? round($sum / $scored) : '-',
                    'class' => 'lat-kpi-total'],
            ],
            'summary' => $worst ? get_string('global_summary', 'local_alertatemprana', (object) [
                'n' => $ncourses, 'risk' => $levels[3] + $levels[2], 'worst' => $worst['course'],
            ]) : get_string('global_noactive', 'local_alertatemprana'),
            'rows' => $rows,
            'factors' => $factors,
            'hasfactors' => !empty($factors),
            'chart' => $chart,
            'haschart' => $chart !== '',
            'showrecent' => !$canglobal,
            'casecourses' => $casecourses,
            'recent' => $recent,
            'hasrecent' => !empty($recent),
            'canglobal' => $canglobal,
            'evalsall' => $grades === 'all',
            'listurl' => (new \moodle_url('/local/alertatemprana/global.php'))->out(false),
            'help' => helper::helps(['global_courses', 'global_factors', 'global_evolution', 'global_recent', 'global_history']),
        ] + self::history_view($userid, $hist, $history, $historyresults);
    }

    /**
     * "History" section of the student view: their already closed courses, grouped by academic year.
     *
     * @param int $userid
     * @param \stdClass[] $hist From history::for_user().
     * @param bool $show Whether the viewer can see the history.
     * @param bool $results With the result and the failed assessments.
     * @return array
     */
    private static function history_view(int $userid, array $hist, bool $show, bool $results): array {
        if (!$show) {
            return ['showhistory' => false];
        }
        $groups = [];
        $nfailed = 0;
        $nexp = 0;
        foreach ($hist as $h) {
            $key = (string) $h->period . '|' . (string) $h->yearname;
            if (!isset($groups[$key])) {
                $groups[$key] = ['period' => (string) $h->period, 'year' => (string) $h->yearname, 'rows' => [], 'passed' => 0,
                    'failed' => 0];
            }
            $passed = $h->passed === null ? null : (int) $h->passed;
            $groups[$key]['passed'] += $passed === 1 ? 1 : 0;
            $groups[$key]['failed'] += $passed === 0 ? 1 : 0;
            $nfailed += $results && $passed === 0 ? 1 : 0;
            $nexp += $h->expcode !== null ? 1 : 0;
            $measures = $h->measures ? json_decode($h->measures, true) : null;
            $levelmax = $h->levelmax !== null ? (int) $h->levelmax : 0;
            $weeks = (int) round((int) $h->highdays / 7);
            $weekskey = $weeks === 1 ? 'hist_highweeks_one' : 'hist_highweeks';
            $resultkey = $passed === 1 ? 'hist_passed' : ($passed === 0 ? 'hist_failed' : 'hist_nototal');
            $docurl = fn($format) => (new \moodle_url('/local/alertatemprana/global.php', ['userid' => $userid,
                'histexp' => $h->id, 'format' => $format]))->out(false);
            $groups[$key]['rows'][] = [
                'course' => (string) $h->fullname,
                'shortname' => (string) $h->shortname,
                'enddate' => userdate((int) $h->cycleend, get_string('strftimedatefullshort', 'langconfig')),
                'brigade' => (string) $h->brigade,
                'guide' => (string) $h->guide,
                'results' => $results,
                'resultclass' => $passed === 1 ? 'lat-lv1' : ($passed === 0 ? 'lat-lv3' : 'lat-lv0'),
                'result' => get_string($resultkey, 'local_alertatemprana'),
                'total' => $h->totaltext !== null ? get_string(
                    $h->isfinal ? 'guide_total_final' : 'guide_total',
                    'local_alertatemprana',
                    (string) $h->totaltext
                ) : '',
                'evals' => (int) $h->evalstotal ? get_string('hist_evals', 'local_alertatemprana', (object) [
                    'failed' => (int) $h->evalsfailed, 'total' => (int) $h->evalstotal]) : '',
                'hasfailedevals' => (int) $h->evalsfailed > 0,
                'levelclass' => helper::level_class($levelmax),
                'levelname' => helper::level_name($levelmax),
                'highweeks' => $weeks > 0 ? get_string($weekskey, 'local_alertatemprana', $weeks) : '',
                'followups' => (int) $h->followups ? get_string(
                    (int) $h->followups === 1 ? 'hist_followups_one' : 'hist_followups',
                    'local_alertatemprana',
                    (int) $h->followups
                ) : '',
                'status' => $h->laststatus !== null ? helper::status_name((string) $h->laststatus) : '',
                'statusclass' => $h->laststatus !== null ? 'lat-st-' . $h->laststatus : '',
                'hasexp' => $h->expcode !== null,
                'expcode' => (string) $h->expcode,
                'expmeasures' => $measures && $measures['total'] ? get_string('hist_measures', 'local_alertatemprana', (object) [
                    'total' => $measures['total'], 'passed' => $measures['passed'], 'failed' => $measures['failed'],
                    'pending' => $measures['pending']]) : '',
                'exppdf' => $h->expdoc ? $docurl('pdf') : '',
                'expdocx' => $h->expdoc ? $docurl('docx') : '',
                'dismissed' => $h->dismissed !== null ? dismissals::reason_name((string) $h->dismissed) : '',
            ];
        }
        $out = [];
        foreach ($groups as $g) {
            $g['summary'] = $results ? get_string('hist_group_summary', 'local_alertatemprana', (object) [
                'n' => count($g['rows']), 'passed' => $g['passed'], 'failed' => $g['failed']]) : get_string(
                    count($g['rows']) === 1 ? 'hist_group_n_one' : 'hist_group_n',
                    'local_alertatemprana',
                    count($g['rows'])
                );
            $out[] = $g;
        }
        return [
            'showhistory' => true,
            'historygroups' => $out,
            'hashistory' => !empty($out),
            'historysummary' => $out ? history::antecedents_text(['failed' => $nfailed, 'exp' => $nexp]) : '',
            'hasantecedents' => $nfailed + $nexp > 0,
            'historyresults' => $results,
        ];
    }

    /**
     * Diagnostics of the course.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $cfg
     * @return array
     */
    public static function diagnostics(\stdClass $course, \context_course $context, array $cfg): array {
        $cid = (int) $course->id;
        $run = diagnostics::run($course, $cfg);
        $canconfigure = has_capability('local/alertatemprana:configure', $context);
        $action = helper::url($cid, 'diagnostics')->out(false);
        $statusclass = ['error' => 'lat-lv3', 'warning' => 'lat-lv2', 'info' => 'lat-diag-info', 'ok' => 'lat-lv1'];
        $sections = [];
        foreach (diagnostics::STATUSES as $status) {
            $checks = [];
            foreach ($run['results'] as $key => $r) {
                if ($r['status'] !== $status) {
                    continue;
                }
                $items = array_map(fn($t) => ['text' => $t], array_slice($r['items'], 0, 25));
                $checks[] = [
                    'key' => $key,
                    'title' => get_string('diag_' . $key . '_title', 'local_alertatemprana'),
                    'text' => $r['text'] ?? get_string(
                        'diag_' . $key . '_' . ($status === 'ok' ? 'ok' : 'problem'),
                        'local_alertatemprana',
                        $r['a']
                    ),
                    'why' => $status === 'ok' ? '' :
                        ($r['why'] ?? get_string('diag_' . $key . '_why', 'local_alertatemprana', $r['a'])),
                    'items' => $items,
                    'hasitems' => !empty($items),
                    'manyitems' => count($r['items']) > 5,
                    'nitems' => count($r['items']),
                    'moreitems' => max(0, count($r['items']) - 25),
                    'hasmore' => count($r['items']) > 25,
                    'fixurl' => $r['fixurl'],
                    'hasfix' => $r['fixurl'] !== '' && $status !== 'ok',
                    'statusname' => get_string('diag_status_' . $status, 'local_alertatemprana'),
                    'statusclass' => $statusclass[$status],
                    'isok' => $status === 'ok',
                ];
            }
            if ($checks) {
                $sections[] = [
                    'status' => $status,
                    'title' => get_string('diag_section_' . $status, 'local_alertatemprana', count($checks)),
                    'checks' => $checks,
                    'collapsed' => $status === 'ok',
                ];
            }
        }
        $disabled = array_map(fn($k) => [
            'key' => $k,
            'title' => get_string('diag_' . $k . '_title', 'local_alertatemprana'),
        ], $run['disabled']);
        $kpis = [];
        foreach (diagnostics::STATUSES as $status) {
            $kpis[] = [
                'value' => $run['counts'][$status],
                'label' => get_string('diag_status_' . $status, 'local_alertatemprana'),
                'class' => $statusclass[$status],
            ];
        }
        return [
            'kpis' => $kpis,
            'sections' => $sections,
            'allok' => $run['counts']['error'] + $run['counts']['warning'] === 0,
            'disabled' => $disabled,
            'hasdisabled' => !empty($disabled),
            'canconfigure' => $canconfigure,
            'action' => $action,
            'sesskey' => sesskey(),
            'settingsurl' => helper::url($cid, 'settings')->out(false),
            'help' => helper::helps(['diag']),
        ];
    }

    /**
     * Help manual: links to each view and real values of the course configuration.
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @param array $cfg
     * @return array
     */
    public static function help(\stdClass $course, \context_course $context, array $cfg): array {
        $cid = (int) $course->id;
        $canconfigure = has_capability('local/alertatemprana:configure', $context);
        $urls = [];
        foreach (helper::VIEWS as $view) {
            $urls[$view] = helper::url($cid, $view)->out(false);
        }

        $keys = ['inactivity', 'frequency', 'trend', 'gradeperf', 'gradefail', 'missed', 'assign', 'forum'];
        $total = 0;
        foreach ($keys as $k) {
            $total += (int) $cfg['w_' . $k];
        }
        $weights = [];
        foreach ($keys as $k) {
            $w = (int) $cfg['w_' . $k];
            $weights[] = [
                'key' => $k,
                'name' => get_string('comp_' . $k, 'local_alertatemprana'),
                'weight' => $w,
                'share' => $total > 0 ? round(100 * $w / $total) : 0,
                'unused' => $w === 0,
            ];
        }

        $values = [];
        foreach (
            ['amber', 'red', 'window', 'activedays', 'inactive_amber', 'inactive_red', 'passpercent', 'perf_red',
                'fail_amber', 'fail_red', 'fail_min', 'grace_weeks', 'appliedpct', 'forumposts', 'exp_hours'] as $k
        ) {
            $values[$k] = (int) $cfg[$k];
        }
        $values['inactive_long'] = 2 * $values['inactive_red'];
        $values['amberlast'] = max(0, $values['red'] - 1);
        $values['greenlast'] = max(0, $values['amber'] - 1);
        $values['diagpass'] = (int) $cfg['diag_passmark'];
        $values['diagmax'] = (int) $cfg['diag_scalemax'];
        $values['amberwidth'] = max(0, $values['red'] - $values['amber']);
        $values['redwidth'] = max(0, 100 - $values['red']);

        return [
            'urls' => $urls,
            'canconfigure' => $canconfigure,
            'cfg' => $values,
            'weights' => $weights,
            'rules' => [
                'inactivity' => !empty($cfg['forcelevels']),
                'inactivecap' => !empty($cfg['inactivecap']),
                'performance' => !empty($cfg['forceperf']),
                'failures' => !empty($cfg['forcefail']),
                'useweights' => !empty($cfg['useweights']),
            ],
            'enabled' => !empty($cfg['enabled']),
            'notifyteachers' => !empty($cfg['notify_teachers']),
            'notifystudents' => !empty($cfg['notify_students']),
            'notifyreviews' => !empty($cfg['notify_reviews']),
            'coursename' => format_string($course->fullname),
        ] + helpviews::roles('teacher', $cid) + helpviews::common();
    }
}
