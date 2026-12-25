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
 * Overview of a group or of a year: where the risk concentrates (by course and by group) and how it evolves.
 *
 * Used by the "My year / My group" tab and the Excel and PDF reports, so they show the same figures. The
 * aggregations come from the data the tab already calculates (guideviews::brigade_data); only the evolution makes
 * its own query, grouped in the database.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class panorama {
    /** @var int Weeks of the evolution. */
    public const WEEKS = 12;

    /** @var string[] Colours of high, medium and the rest (those of the plugin levels). */
    public const COLORS = ['#c8372d', '#e8a317', '#2f8f5b'];

    /**
     * Students of the group or of the year in each running course, by level. With the alert dismissed the
     * course does not count as risk. First those with more students at risk.
     *
     * @param array $data From guideviews::brigade_data().
     * @return array[] List of [id, name, short, students, high, medium, failed, bybrigade (cohortid => at risk)]
     */
    public static function subjects(array $data): array {
        $subjects = [];
        foreach ($data as $d) {
            $bid = (int) $d['cohortid'];
            foreach ($d['courses'] as $c) {
                $atrisk = $c['level'] >= calculator::LEVEL_MEDIUM && $c['dismissed'] === '';
                $s = &$subjects[$c['id']];
                $s = $s ?? ['id' => (int) $c['id'], 'name' => $c['fullname'], 'short' => $c['shortname'], 'students' => 0,
                    'high' => 0, 'medium' => 0, 'failed' => 0, 'bybrigade' => []];
                $s['students']++;
                $s['high'] += $atrisk && $c['level'] === calculator::LEVEL_HIGH ? 1 : 0;
                $s['medium'] += $atrisk && $c['level'] === calculator::LEVEL_MEDIUM ? 1 : 0;
                $s['failed'] += $c['failed'];
                if ($atrisk) {
                    $s['bybrigade'][$bid] = ($s['bybrigade'][$bid] ?? 0) + 1;
                }
                unset($s);
            }
        }
        uasort($subjects, fn($x, $y) => ($y['high'] + $y['medium']) <=> ($x['high'] + $x['medium'])
            ?: $y['high'] <=> $x['high'] ?: strcmp($x['short'], $y['short']));
        return array_values($subjects);
    }

    /**
     * Figures of each group (all those of the list, even without students).
     *
     * @param array $data From guideviews::brigade_data().
     * @param string[] $cohortnames cohortid => name.
     * @param string[] $guidenames cohortid => current tutors.
     * @param int[] $notices userid => recent notices.
     * @return array[] cohortid => [name, guide, students, high, medium, exp, overdue, unattended, failed, notices]
     */
    public static function brigades(array $data, array $cohortnames, array $guidenames, array $notices): array {
        $brig = [];
        foreach ($cohortnames as $cid => $name) {
            $brig[$cid] = ['name' => $name, 'guide' => $guidenames[$cid] ?? '', 'students' => 0, 'high' => 0,
                'medium' => 0, 'exp' => 0, 'overdue' => 0, 'unattended' => 0, 'failed' => 0, 'notices' => 0];
        }
        foreach ($data as $uid => $d) {
            $bid = (int) $d['cohortid'];
            if (!isset($brig[$bid])) {
                continue;
            }
            $b = &$brig[$bid];
            $b['students']++;
            $b['high'] += $d['maxlevel'] === calculator::LEVEL_HIGH ? 1 : 0;
            $b['medium'] += $d['maxlevel'] === calculator::LEVEL_MEDIUM ? 1 : 0;
            $b['exp'] += $d['exp'] > 0 ? 1 : 0;
            $b['overdue'] += $d['overdue'] > 0 ? 1 : 0;
            $b['unattended'] += $d['unattended'] ? 1 : 0;
            $b['failed'] += $d['failed'];
            $b['notices'] += (int) ($notices[$uid] ?? 0);
            unset($b);
        }
        return $brig;
    }

    /**
     * Weekly evolution: how many students were at high and medium risk (their highest level among the courses
     * with snapshots that day). One query, grouped in the database.
     *
     * @param int[] $userids
     * @param int $weeks
     * @return array[] List of [date, high, medium, other], from the oldest to the most recent (one date per week).
     */
    public static function evolution(array $userids, int $weeks = self::WEEKS): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        $since = usergetmidnight(time()) - ($weeks * 7) * DAYSECS;
        $byday = [];
        foreach (array_chunk(array_values($userids), 1000) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'ev');
            $sql = "SELECT t.snapdate, t.lvl, COUNT(1) AS n
                      FROM (SELECT snapdate, userid, MAX(level) AS lvl
                              FROM {local_alertatemprana_snap}
                             WHERE userid $in AND snapdate >= :since
                          GROUP BY snapdate, userid) t
                  GROUP BY t.snapdate, t.lvl";
            foreach (helper::fetch($sql, $params + ['since' => $since]) as $row) {
                $byday[(int) $row->snapdate][(int) $row->lvl] = ($byday[(int) $row->snapdate][(int) $row->lvl] ?? 0)
                    + (int) $row->n;
            }
        }
        return self::weekly(array_map(fn($levels) => [
            'high' => $levels[calculator::LEVEL_HIGH] ?? 0,
            'medium' => $levels[calculator::LEVEL_MEDIUM] ?? 0,
            'other' => ($levels[calculator::LEVEL_LOW] ?? 0) + ($levels[calculator::LEVEL_NONE] ?? 0),
        ], $byday));
    }

    /**
     * One date per week: the most recent of each 7-day range, counting back from the last one.
     *
     * @param array[] $byday day => [high, medium, other]
     * @return array[] List of [date, high, medium, other], from the oldest to the most recent.
     */
    public static function weekly(array $byday): array {
        krsort($byday);
        $points = [];
        $limit = null;
        foreach ($byday as $day => $counts) {
            if ($limit !== null && $day > $limit) {
                continue;
            }
            $points[] = ['date' => (int) $day] + $counts;
            $limit = $day - 7 * DAYSECS;
        }
        return array_reverse($points);
    }

    /**
     * Line chart of the evolution (high and medium risk).
     *
     * @param array[] $points From evolution().
     * @return string HTML of the chart ('' if there are fewer than two weeks).
     */
    public static function evolution_chart(array $points): string {
        if (count($points) < 2) {
            return '';
        }
        $chart = new \core\chart_line();
        $periods = recess::periods(0);
        $labels = array_map(fn($p) => helper::chart_date($p['date']) . recess::mark($periods, (int) $p['date']), $points);
        foreach (['high' => calculator::LEVEL_HIGH, 'medium' => calculator::LEVEL_MEDIUM] as $key => $level) {
            $s = new \core\chart_series(helper::level_name($level), array_column($points, $key));
            $s->set_color(self::COLORS[$key === 'high' ? 0 : 1]);
            $chart->add_series($s);
        }
        $chart->set_labels($labels);
        $chart->get_yaxis(0, true)->set_min(0);
        $chart->set_legend_options(['position' => 'bottom']);
        return helper::chart($chart);
    }

    /** @var string[] Colours of the lines of each year (also distinguishable for colour-blind people and in grey). */
    public const YEARCOLORS = ['#0e6f74', '#c8372d', '#6a4c93', '#e8a317', '#1f78b4', '#5f6b7a', '#2f8f5b', '#b15928'];

    /**
     * Line chart of the percentage of students with failed courses, one line per year.
     *
     * @param array[] $byyear Year name => weekly evolution (from sitestats::evolution(), with students and failing).
     * @return string HTML of the chart ('' if there are not yet two weeks with the data).
     */
    public static function failing_chart(array $byyear): string {
        $dates = [];
        $values = [];
        foreach ($byyear as $name => $points) {
            foreach ($points as $pt) {
                if (($pt['failing'] ?? -1) < 0 || empty($pt['students'])) {
                    continue;
                }
                $dates[$pt['date']] = true;
                $values[$name][$pt['date']] = round(100 * $pt['failing'] / $pt['students'], 1);
            }
        }
        if (count($dates) < 2) {
            return '';
        }
        ksort($dates);
        $chart = new \core\chart_line();
        $i = 0;
        foreach ($values as $name => $byday) {
            $series = array_map(fn($d) => $byday[$d] ?? null, array_keys($dates));
            $line = new \core\chart_series((string) $name, $series);
            $line->set_color(self::YEARCOLORS[$i++ % count(self::YEARCOLORS)]);
            $chart->add_series($line);
        }
        $chart->set_labels(array_map(fn($d) => helper::chart_date($d), array_keys($dates)));
        $axis = $chart->get_yaxis(0, true);
        $axis->set_min(0);
        $axis->set_label(get_string('site_failevolution_axis', 'local_alertatemprana'));
        $chart->set_legend_options(['position' => 'bottom']);
        return helper::chart($chart);
    }

    /**
     * Minimum students of the group or of the year in a course to show it in the chart: with 1 or 2
     * students (for example, someone repeating a course of another year) the percentage is misleading.
     *
     * @param int $total Students of the group or of the year.
     * @return int
     */
    public static function min_students(int $total): int {
        return max(1, min(5, (int) ceil($total / 4)));
    }
}
