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

use local_alertatemprana\local\calculator;
use local_alertatemprana\local\guides;
use local_alertatemprana\local\guideviews;
use local_alertatemprana\local\helper;
use local_alertatemprana\local\panorama;
use local_alertatemprana\local\views;

/**
 * Overview of the year coordinator and of the tutor, "without follow-up" rule, "Your group" mark, search and filter by group.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\panorama
 * @covers     \local_alertatemprana\local\guideviews
 * @covers     \local_alertatemprana\local\guides
 * @covers     \local_alertatemprana\local\helper
 * @covers     \local_alertatemprana\local\views
 */
#[\PHPUnit\Framework\Attributes\CoversClass(panorama::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(guideviews::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(guides::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(helper::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(views::class)]
final class panorama_test extends \advanced_testcase {
    /**
     * Stores a snapshot.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $day Start of the day.
     * @param int $level
     */
    private function snap(int $courseid, int $userid, int $day, int $level): void {
        global $DB;
        $DB->insert_record('local_alertatemprana_snap', (object) ['courseid' => $courseid, 'userid' => $userid,
            'snapdate' => $day, 'score' => 50, 'level' => $level, 'components' => '{}', 'timecreated' => $day]);
    }

    /**
     * "Without follow-up": 7 days or more at high risk and no follow-up since that high risk started.
     */
    public function test_without_followup_needs_seven_days_and_no_followup_since(): void {
        $this->resetAfterTest();
        $today = usergetmidnight(time());
        $cid = 5;
        // 1: high for 10 days (before, medium). 2: high for 3 days. 3: high 10 days, follow-up 2 days ago.
        // 4: high 10 days, follow-up from before the high risk. 5: without snapshots (just started).
        foreach ([1, 3, 4] as $uid) {
            $this->snap($cid, $uid, $today - 11 * DAYSECS, calculator::LEVEL_MEDIUM);
            for ($d = 10; $d >= 0; $d--) {
                $this->snap($cid, $uid, $today - $d * DAYSECS, calculator::LEVEL_HIGH);
            }
        }
        $this->snap($cid, 2, $today - 4 * DAYSECS, calculator::LEVEL_LOW);
        for ($d = 3; $d >= 0; $d--) {
            $this->snap($cid, 2, $today - $d * DAYSECS, calculator::LEVEL_HIGH);
        }
        $c = fn($fup) => ['short' => 'MET', 'fup' => $fup, 'snapshots' => true];
        $out = guideviews::without_followup([$cid => [1 => $c(0), 2 => $c(0), 3 => $c($today - 2 * DAYSECS),
            4 => $c($today - 30 * DAYSECS), 5 => $c(0)]], $today);
        $this->assertSame([1, 4], array_keys($out));
        $this->assertStringContainsString('10', $out[1][0]);
        // Course without snapshots: high risk without any follow-up counts.
        $plain = guideviews::without_followup([9 => [7 => ['short' => 'BIO', 'fup' => 0, 'snapshots' => false],
            8 => ['short' => 'BIO', 'fup' => $today - DAYSECS, 'snapshots' => false]]], $today);
        $this->assertSame([7 => ['BIO']], $plain);
    }

    /**
     * Start of the current risk episode (medium or high), for the teacher's "To attend" list: a relapse starts a new one.
     */
    public function test_risk_starts_new_episode_after_low(): void {
        $this->resetAfterTest();
        $today = usergetmidnight(time());
        $cid = 6;
        // 1: medium and high for 10 days, low before. 2: at risk in the whole window. 3: low this morning.
        // 4: at risk, low 20 days ago (relapse after a closed case).
        $this->snap($cid, 1, $today - 11 * DAYSECS, calculator::LEVEL_LOW);
        $this->snap($cid, 1, $today - 10 * DAYSECS, calculator::LEVEL_MEDIUM);
        $this->snap($cid, 1, $today - 2 * DAYSECS, calculator::LEVEL_HIGH);
        $this->snap($cid, 2, $today - 30 * DAYSECS, calculator::LEVEL_MEDIUM);
        $this->snap($cid, 2, $today, calculator::LEVEL_HIGH);
        $this->snap($cid, 3, $today - DAYSECS, calculator::LEVEL_HIGH);
        $this->snap($cid, 3, $today, calculator::LEVEL_LOW);
        $this->snap($cid, 4, $today - 40 * DAYSECS, calculator::LEVEL_HIGH);
        $this->snap($cid, 4, $today - 20 * DAYSECS, calculator::LEVEL_LOW);
        $this->snap($cid, 4, $today - 19 * DAYSECS, calculator::LEVEL_HIGH);
        $starts = guideviews::risk_starts($cid, $today);
        $this->assertSame($today - 10 * DAYSECS, $starts[1]);
        $this->assertSame($today - 30 * DAYSECS, $starts[2]);
        $this->assertSame($today, $starts[3]);
        $this->assertSame($today - 19 * DAYSECS, $starts[4]);
    }

    /**
     * Evolution: one point per week with the students at high and medium risk (highest level of the day).
     */
    public function test_evolution_one_point_per_week_with_highest_level(): void {
        $this->resetAfterTest();
        $today = usergetmidnight(time());
        for ($d = 20; $d >= 0; $d--) {
            $day = $today - $d * DAYSECS;
            // Student 1: medium in one course and high in another (counts as high). Student 2: medium.
            $this->snap(1, 1, $day, calculator::LEVEL_MEDIUM);
            $this->snap(2, 1, $day, calculator::LEVEL_HIGH);
            $this->snap(1, 2, $day, calculator::LEVEL_MEDIUM);
        }
        $points = panorama::evolution([1, 2]);
        $this->assertCount(3, $points);
        $this->assertSame($today, end($points)['date']);
        $this->assertSame(7 * DAYSECS, $points[2]['date'] - $points[1]['date']);
        $this->assertSame(1, $points[2]['high']);
        $this->assertSame(1, $points[2]['medium']);
    }

    /**
     * Per course: with the alert dismissed it does not count as risk; first the one with the most risk.
     */
    public function test_subjects_skip_dismissed_and_sort_by_risk(): void {
        $course = fn($id, $level, $dismissed = '') => ['id' => $id, 'fullname' => 'C' . $id, 'shortname' => 'C' . $id,
            'level' => $level, 'failed' => 0, 'dismissed' => $dismissed];
        $data = [
            1 => ['cohortid' => 10, 'courses' => [$course(1, 3), $course(2, 1)]],
            2 => ['cohortid' => 10, 'courses' => [$course(1, 2), $course(2, 3, 'Baja médica')]],
        ];
        $subjects = panorama::subjects($data);
        $this->assertSame(1, $subjects[0]['id']);
        $this->assertSame([1, 1], [$subjects[0]['high'], $subjects[0]['medium']]);
        $this->assertSame(0, $subjects[1]['high']);
    }

    /**
     * "Your group" is only seen by the class tutor; not by the year coordinator (it would appear on all their students).
     */
    public function test_mine_only_for_guides(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $year = $gen->create_category();
        $cohort = (int) $gen->create_cohort(['contextid' => \context_coursecat::instance($year->id)->id])->id;
        $student = $gen->create_user();
        cohort_add_member($cohort, $student->id);
        $coordinator = $gen->create_user();
        $guide = $gen->create_user();
        $this->setAdminUser();
        guides::assign(guides::ROLE_COORDINATOR, (int) $year->id, (int) $coordinator->id, time() - DAYSECS, 0, false);
        guides::assign(guides::ROLE_GUIDE, $cohort, (int) $guide->id, time() - DAYSECS, 0, false);
        $this->setUser($coordinator);
        $this->assertSame([], guides::mine([(int) $student->id]));
        $this->setUser($guide);
        $this->assertSame([(int) $student->id => true], guides::mine([(int) $student->id]));
    }

    /**
     * The search does not distinguish capitals nor accents and accepts several words in any order.
     */
    public function test_search_ignores_case_accents_and_word_order(): void {
        $this->assertTrue(helper::matches('José Pérez García 2026001', 'perez'));
        $this->assertTrue(helper::matches('José Pérez García 2026001', 'GARCIA jose'));
        $this->assertTrue(helper::matches('José Pérez García 2026001', '2026001'));
        $this->assertTrue(helper::matches('José Pérez García', '  '));
        $this->assertFalse(helper::matches('José Pérez García', 'perez lopez'));
    }

    /**
     * Global list: the filter by group and by year limits the students; the groups are grouped by year.
     */
    public function test_global_list_filters_by_year_and_brigade(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $year = $gen->create_category(['name' => 'Primer año']);
        $ctx = \context_coursecat::instance($year->id)->id;
        $b1 = (int) $gen->create_cohort(['contextid' => $ctx, 'name' => 'Brigada 10'])->id;
        $b2 = (int) $gen->create_cohort(['contextid' => $ctx, 'name' => 'Brigada 2'])->id;
        $course = $gen->create_course();
        $today = usergetmidnight(time());
        $users = [];
        foreach ([$b1, $b1, $b2] as $i => $cohortid) {
            $users[$i] = (int) $gen->create_user()->id;
            cohort_add_member($cohortid, $users[$i]);
            $this->snap((int) $course->id, $users[$i], $today, calculator::LEVEL_HIGH);
        }
        $outside = (int) $gen->create_user()->id;
        $this->snap((int) $course->id, $outside, $today, calculator::LEVEL_HIGH);

        $all = views::brigade_filter('');
        $this->assertNull($all['userids']);
        $this->assertCount(1, $all['groups']);
        // First "the whole year" and then the groups in natural order (2 before 10).
        $this->assertSame(['y' . $year->id, 'c' . $b2, 'c' . $b1], array_column($all['groups'][0]['options'], 'value'));

        $ids = fn(array $list) => array_map(fn($item) => (int) $item['u']->id, $list);
        $this->assertCount(4, views::global_data('', 'risk'));
        $brigade = views::brigade_filter('c' . $b1);
        $this->assertEqualsCanonicalizing([$users[0], $users[1]], $ids(views::global_data('', 'risk', $brigade['userids'])));
        $whole = views::brigade_filter('y' . $year->id);
        $this->assertEqualsCanonicalizing(array_slice($users, 0, 3), $ids(views::global_data('', 'risk', $whole['userids'])));
        // A value that does not exist does not filter.
        $this->assertNull(views::brigade_filter('c999999')['userids']);
    }

    /**
     * all_brigade_cohorts() (two queries for all the categories) gives the same as brigade_cohorts() in each one:
     * without the "container" cohort with the whole year, with the empty groups and with the single cohort of a category.
     */
    public function test_all_brigade_cohorts_matches_per_category_rule(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $cohort = fn($cat, $name) => (int) $gen->create_cohort(['contextid' => \context_coursecat::instance($cat->id)->id,
            'name' => $name])->id;
        $year1 = $gen->create_category();
        $b1 = $cohort($year1, 'Brigada 1');
        $b2 = $cohort($year1, 'Brigada 2');
        $container = $cohort($year1, 'Todo el año');
        $cohort($year1, 'Brigada vacía');
        foreach ([$b1, $b1, $b2, $b2] as $bid) {
            $uid = (int) $gen->create_user()->id;
            cohort_add_member($bid, $uid);
            cohort_add_member($container, $uid);
        }
        $year2 = $gen->create_category();
        $single = $cohort($year2, 'Única');
        cohort_add_member($single, (int) $gen->create_user()->id);
        $gen->create_category();

        $all = guides::all_brigade_cohorts();
        foreach ([$year1, $year2] as $cat) {
            $this->assertEqualsCanonicalizing(
                array_keys(guides::brigade_cohorts((int) $cat->id)),
                array_keys($all[(int) $cat->id])
            );
        }
        $this->assertArrayNotHasKey($container, $all[(int) $year1->id]);
        $this->assertCount(3, $all[(int) $year1->id]);
        $this->assertSame([$single], array_keys($all[(int) $year2->id]));
    }

    /**
     * Percentages of the stacked bars: integers that add up exactly to 100 (with decimals, the floating point sum
     * could exceed 100 and the chart axis reached 120), and a part with someone does not stay at 0 %.
     */
    public function test_percentages_sum_exactly_100(): void {
        for ($total = 1; $total <= 80; $total++) {
            for ($high = 0; $high <= $total; $high++) {
                for ($medium = 0; $high + $medium <= $total; $medium++) {
                    $counts = [$high, $medium, $total - $high - $medium];
                    $pct = helper::percentages($counts);
                    $this->assertSame(100, array_sum($pct));
                    foreach ($counts as $i => $n) {
                        $this->assertIsInt($pct[$i]);
                        $this->assertSame($n > 0, $pct[$i] > 0);
                        $this->assertLessThanOrEqual(2, abs($pct[$i] - 100 * $n / $total));
                    }
                }
            }
        }
        $this->assertSame([1, 0, 99], helper::percentages([1, 0, 299]));
        // 6 and 10 of 16 (37.5 % and 62.5 %): rounded separately they gave 38 % + 63 % = 101 %.
        $this->assertSame(100, array_sum(helper::risk_pcts(6, 10, 16)));
        $this->assertSame([0, 0], helper::risk_pcts(0, 0, 0));
        $this->assertSame([0, 0, 0], helper::percentages([0, 0, 0]));
    }
}
