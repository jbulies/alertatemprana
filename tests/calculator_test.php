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
use local_alertatemprana\local\config;
use local_alertatemprana\local\helper;
use local_alertatemprana\local\snapshots;

/**
 * Tests of the risk calculation and of its cache.
 *
 * @package    local_alertatemprana
 * @category   test
 * @covers     \local_alertatemprana\local\calculator
 * @covers     \local_alertatemprana\observer
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(calculator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
final class calculator_test extends \advanced_testcase {
    /** @var \stdClass Test course. */
    private \stdClass $course;

    /** @var \stdClass Active student with good grades. */
    private \stdClass $good;

    /** @var \stdClass Student who does not log in and fails. */
    private \stdClass $bad;

    /** @var \grade_item[] Manual assessments of the course. */
    private array $items = [];

    /**
     * Running course (week 9 of 17) with two opposite students and four graded assessments.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        self::reset_config_cache();
        $now = time();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['startdate' => $now - 60 * DAYSECS, 'enddate' => $now + 60 * DAYSECS]);
        $this->good = $gen->create_user();
        $this->bad = $gen->create_user();
        foreach ([$this->good, $this->bad] as $user) {
            $gen->enrol_user($user->id, $this->course->id, 'student', 'manual', $now - 60 * DAYSECS);
        }
        for ($i = 1; $i <= 4; $i++) {
            $gi = $gen->create_grade_item(['courseid' => $this->course->id, 'itemtype' => 'manual',
                'itemname' => 'Evaluación ' . $i, 'grademax' => 100, 'gradepass' => 60]);
            $item = \grade_item::fetch(['id' => $gi->id]);
            $item->update_final_grade($this->good->id, 90, 'test');
            $item->update_final_grade($this->bad->id, 20, 'test');
            $this->items[] = $item;
        }
        // The good one logs in every day of the last 40; the bad one, for the last time 30 days ago.
        for ($d = 0; $d < 40; $d++) {
            $this->log_access($this->good->id, $now - $d * DAYSECS - 600);
        }
        $this->log_access($this->bad->id, $now - 30 * DAYSECS);
        $this->set_lastaccess($this->good->id, $now - 600);
        $this->set_lastaccess($this->bad->id, $now - 30 * DAYSECS);
    }

    /**
     * Empties the configuration kept in memory between tests.
     */
    private static function reset_config_cache(): void {
        $prop = new \ReflectionProperty(config::class, 'loaded');
        $prop->setValue(null, []);
        // Groups and weights kept in memory: other tests reuse the same course ids.
        foreach ([local\brigades::class, local\gradeweights::class] as $class) {
            (new \ReflectionProperty($class, 'cache'))->setValue(null, []);
        }
    }

    /**
     * Records an access of the student to the course in the standard log.
     *
     * @param int $userid
     * @param int $time
     */
    private function log_access(int $userid, int $time): void {
        global $DB;
        $context = \context_course::instance($this->course->id);
        $DB->insert_record('logstore_standard_log', (object) [
            'eventname' => '\\core\\event\\course_viewed', 'component' => 'core', 'action' => 'viewed', 'target' => 'course',
            'objecttable' => null, 'objectid' => null, 'crud' => 'r', 'edulevel' => 2, 'contextid' => $context->id,
            'contextlevel' => CONTEXT_COURSE, 'contextinstanceid' => $this->course->id, 'userid' => $userid,
            'courseid' => $this->course->id, 'relateduserid' => null, 'anonymous' => 0, 'other' => 'N;',
            'timecreated' => $time, 'origin' => 'web', 'ip' => '127.0.0.1', 'realuserid' => null,
        ]);
    }

    /**
     * Sets the last access of the student to the course.
     *
     * @param int $userid
     * @param int $time
     */
    private function set_lastaccess(int $userid, int $time): void {
        global $DB;
        $row = ['userid' => $userid, 'courseid' => $this->course->id, 'timeaccess' => $time];
        $DB->insert_record('user_lastaccess', (object) $row);
    }

    /**
     * The active student with good grades comes out at low risk; the inactive one who fails, at high risk and with their reasons.
     */
    public function test_levels_and_reasons(): void {
        $result = calculator::compute($this->course, config::get($this->course->id));
        $good = $result['users'][$this->good->id];
        $bad = $result['users'][$this->bad->id];

        $this->assertSame(calculator::LEVEL_LOW, (int) $good['level']);
        $this->assertSame(calculator::LEVEL_HIGH, (int) $bad['level']);
        $this->assertGreaterThan($good['score'], $bad['score']);
        $this->assertEqualsWithDelta(90, $good['gradeavg'], 0.01);
        $this->assertEqualsWithDelta(20, $bad['gradeavg'], 0.01);
        $this->assertArrayHasKey('inactivity', $bad['reasons']);
        $this->assertArrayHasKey('failures', $bad['reasons']);
        $this->assertArrayHasKey('performance', $bad['reasons']);
        $this->assertEmpty($good['reasons']);
    }

    /**
     * "Without result" is counted over all the applied assessments, also those with a grade: one without grade among
     * five is 20 %, not 100 %.
     */
    public function test_missed_counts_graded_items(): void {
        $gen = $this->getDataGenerator();
        $gi = $gen->create_grade_item(['courseid' => $this->course->id, 'itemtype' => 'manual',
            'itemname' => 'Evaluación 5', 'grademax' => 100, 'gradepass' => 60]);
        \grade_item::fetch(['id' => $gi->id])->update_final_grade($this->bad->id, 20, 'test');
        $result = calculator::compute($this->course, config::get($this->course->id));
        $missed = $result['users'][$this->good->id]['components']['missed'];
        $this->assertSame(1, $missed['data']['missed']);
        $this->assertSame(5, $missed['data']['total']);
        $this->assertLessThan(0.5, $missed['risk']);
    }

    /**
     * The signals add up: the high risk days without logging in and an academic rule at once raise to high; with fewer
     * days, or the two academic ones together, not.
     */
    public function test_combined_rules(): void {
        $cfg = config::get($this->course->id);
        $amberdays = (int) $cfg['inactive_amber'];
        $reddays = (int) $cfg['inactive_red'];
        $this->assertSame([7, 14], [$amberdays, $reddays]);
        // Only failed (30 %): medium.
        [$score, $why] = calculator::apply_rules(10.0, 0, 70.0, 10, $cfg, 'running', 0.30, 3);
        $this->assertSame((float) $cfg['amber'], $score);
        $this->assertSame('failures', $why);
        // Failed and days without logging in, from the medium risk days to the day before the high risk ones: medium.
        foreach ([$amberdays, $reddays - 1] as $days) {
            [$score, $why] = calculator::apply_rules(10.0, $days, 70.0, 10, $cfg, 'running', 0.30, 3);
            $this->assertSame((float) $cfg['amber'], $score, "$days days");
            $this->assertNotSame('combined', $why, "$days days");
        }
        // From the high risk days: high, by several signals.
        [$score, $why] = calculator::apply_rules(10.0, $reddays, 70.0, 10, $cfg, 'running', 0.30, 3);
        $this->assertSame((float) $cfg['red'], $score);
        $this->assertSame('combined', $why);
        // Fewer days, but grades that are high risk on their own: high because of the grades.
        [$score, $why] = calculator::apply_rules(10.0, $amberdays, 70.0, 10, $cfg, 'running', 0.60, 6);
        $this->assertSame((float) $cfg['red'], $score);
        $this->assertSame('failures', $why);
        // Low average and failed (same signal): still medium.
        [$score, $why] = calculator::apply_rules(10.0, 0, 50.0, 10, $cfg, 'running', 0.30, 3);
        $this->assertSame((float) $cfg['amber'], $score);
        // Only days without logging in (in medium): medium.
        [$score, $why] = calculator::apply_rules(10.0, $amberdays, 90.0, 10, $cfg, 'running', 0.0, 0);
        $this->assertSame((float) $cfg['amber'], $score);
        $this->assertSame('inactivity', $why);
        // With an own score already high it is not touched.
        [$score, $why] = calculator::apply_rules(80.0, $amberdays, 70.0, 10, $cfg, 'running', 0.30, 3);
        $this->assertSame(80.0, $score);
        $this->assertNull($why);
        // Where inactivity alone can reach high risk (online courses), the medium risk days are enough to add up.
        $cfg['inactivecap'] = false;
        [$score, $why] = calculator::apply_rules(10.0, $amberdays, 70.0, 10, $cfg, 'running', 0.30, 3);
        $this->assertSame((float) $cfg['red'], $score);
        $this->assertSame('combined', $why);
        [$score, $why] = calculator::apply_rules(10.0, $amberdays - 1, 70.0, 10, $cfg, 'running', 0.30, 3);
        $this->assertSame((float) $cfg['amber'], $score);
        $this->assertSame('failures', $why);
    }

    /**
     * Calculating a single student gives the same as their result inside the calculation of the whole course.
     */
    public function test_single_user_matches_course(): void {
        $cfg = config::get($this->course->id);
        $full = calculator::compute($this->course, $cfg);
        foreach ([$this->good->id, $this->bad->id] as $uid) {
            $one = calculator::compute($this->course, $cfg, null, [$uid]);
            $this->assertSame($full['users'][$uid]['score'], $one['users'][$uid]['score']);
            $this->assertSame($full['users'][$uid]['level'], $one['users'][$uid]['level']);
            $this->assertSame(json_encode($full['users'][$uid]['components']), json_encode($one['users'][$uid]['components']));
        }
    }

    /**
     * A change of grade in the gradebook is reflected at once, without waiting for the cache to expire.
     */
    public function test_grade_change_invalidates_cache(): void {
        // In PostgreSQL each test runs inside a transaction and the external observers would wait for its end.
        $this->preventResetByRollback();
        $before = calculator::get_course_result($this->course);
        $this->assertEqualsWithDelta(20, $before['users'][$this->bad->id]['gradeavg'], 0.01);

        $version = calculator::data_version((int) $this->course->id);

        $this->items[0]->update_final_grade($this->bad->id, 100, 'test');

        $fresh = calculator::compute($this->course, config::get($this->course->id));
        $this->assertEqualsWithDelta(40, $fresh['users'][$this->bad->id]['gradeavg'], 0.01, 'Direct calculation');
        $this->assertNotSame($version, calculator::data_version((int) $this->course->id), 'The grade did not change the version');
        $after = calculator::get_course_result($this->course);
        $this->assertEqualsWithDelta(40, $after['users'][$this->bad->id]['gradeavg'], 0.01, 'Resultado guardado');
        $this->assertSame($fresh['users'][$this->bad->id]['score'], $after['users'][$this->bad->id]['score']);
    }

    /**
     * Without data changes, the second query reuses the stored calculation.
     */
    public function test_result_is_reused_while_data_does_not_change(): void {
        $first = calculator::get_course_result($this->course);
        $second = calculator::get_course_result($this->course);
        $this->assertSame($first['computed'], $second['computed']);
        $this->assertSame(json_encode($first['users']), json_encode($second['users']));
    }

    /**
     * In a course with the plugin disabled, a change of grade does no plugin work.
     */
    public function test_disabled_course_is_left_alone(): void {
        $this->setAdminUser();
        config::set_enabled((int) $this->course->id, false);
        self::reset_config_cache();
        $version = calculator::data_version((int) $this->course->id);

        $this->items[1]->update_final_grade($this->bad->id, 55, 'test');

        $this->assertSame($version, calculator::data_version((int) $this->course->id));
    }

    /**
     * The score of a past date matches the direct recalculation and is reused.
     */
    public function test_past_score_matches_direct_computation(): void {
        $cfg = config::get($this->course->id);
        $asof = usergetmidnight(time() - 14 * DAYSECS) + DAYSECS - 1;
        $direct = calculator::compute($this->course, $cfg, $asof, [$this->bad->id])['users'][$this->bad->id]['score'];
        $this->assertSame($direct, calculator::past_score($this->course, $cfg, $this->bad->id, $asof));
        $this->assertSame($direct, calculator::past_score($this->course, $cfg, $this->bad->id, $asof));
    }

    /**
     * Ended course whose classes finished a month before the end date: it is calculated when the activity ended (the
     * median of the last access), so whoever stopped logging in with the end of classes does not come out red for inactivity;
     * whoever stopped logging in long before their classmates, does. With little difference or few students, it does not move.
     */
    public function test_activity_end_of_ended_course(): void {
        $now = time();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['startdate' => $now - 150 * DAYSECS, 'enddate' => $now - 10 * DAYSECS]);
        $context = \context_course::instance($course->id);
        $classesend = $now - 40 * DAYSECS;
        $users = [];
        for ($i = 0; $i < 6; $i++) {
            $u = $gen->create_user();
            $gen->enrol_user($u->id, $course->id, 'student', 'manual', $now - 150 * DAYSECS);
            $users[] = $u;
            // Everyone logs in almost daily until the end of classes, except the last one, who stops 30 days before.
            $last = $i === 5 ? $classesend - 30 * DAYSECS : $classesend;
            for ($d = 0; $d < 60; $d++) {
                $this->log_course_access((int) $course->id, $context->id, (int) $u->id, $last - $d * DAYSECS);
            }
        }
        $cfg = config::get($course->id);
        $ids = array_column($users, 'id');
        $timeline = calculator::timeline($course, $cfg, $now);
        $end = calculator::activity_end(get_course($course->id), $timeline, $ids);
        $this->assertSame(usergetmidnight($classesend) + DAYSECS - 1, $end);

        $result = calculator::compute(get_course($course->id), $cfg);
        $this->assertSame($end, $result['meta']['timeline']['activityend']);
        $this->assertSame($end, $result['meta']['asof']);
        $this->assertSame(0, $result['users'][$users[0]->id]['components']['inactivity']['data']['days']);
        $this->assertSame(30, $result['users'][$users[5]->id]['components']['inactivity']['data']['days']);

        // Few students with access: it does not move.
        $this->assertNull(calculator::activity_end(get_course($course->id), $timeline, [$users[0]->id, $users[1]->id]));
        // The classes reach almost the end (less than 7 days): it does not move.
        $near = clone $course;
        $near->enddate = $classesend + 3 * DAYSECS;
        $this->assertNull(calculator::activity_end($near, calculator::timeline($near, $cfg, $now), $ids));
    }

    /**
     * Records an access to another course.
     *
     * @param int $courseid
     * @param int $contextid
     * @param int $userid
     * @param int $time
     */
    private function log_course_access(int $courseid, int $contextid, int $userid, int $time): void {
        global $DB;
        $DB->insert_record('logstore_standard_log', (object) [
            'eventname' => '\core\event\course_viewed', 'component' => 'core', 'action' => 'viewed', 'target' => 'course',
            'objecttable' => null, 'objectid' => null, 'crud' => 'r', 'edulevel' => 2, 'contextid' => $contextid,
            'contextlevel' => CONTEXT_COURSE, 'contextinstanceid' => $courseid, 'userid' => $userid,
            'courseid' => $courseid, 'relateduserid' => null, 'anonymous' => 0, 'other' => 'N;',
            'timecreated' => $time, 'origin' => 'web', 'ip' => '127.0.0.1', 'realuserid' => null,
        ]);
    }

    /**
     * Inactivity alone reaches at most medium risk (with the default setting): it reaches high risk with an academic
     * signal at the same time (combined rule) or with double the days; without the setting, with the high risk days.
     */
    public function test_inactivity_alone_caps_at_medium(): void {
        $cfg = config::get($this->course->id);
        $this->assertTrue((bool) $cfg['inactivecap']);
        $red = (int) $cfg['inactive_red'];
        // Doing well in the grades: the days without logging in give medium; double, high.
        $this->assertSame(['inactivity' => (int) $cfg['amber']], calculator::triggered_rules($red + 1, 90.0, 4, $cfg));
        $this->assertSame(['inactivity' => (int) $cfg['red']], calculator::triggered_rules(2 * $red, 90.0, 4, $cfg));
        [$score, $why] = calculator::apply_rules(10.0, $red + 1, 90.0, 4, $cfg);
        $this->assertSame((float) $cfg['amber'], $score);
        $this->assertSame('inactivity', $why);
        // With grades below the pass mark, the combined rule raises it to high.
        [$score, $why] = calculator::apply_rules(10.0, $red + 1, 40.0, 4, $cfg);
        $this->assertSame((float) $cfg['red'], $score);
        $this->assertSame('combined', $why);
        // Without the setting (online courses), the high risk days are enough.
        $cfg['inactivecap'] = false;
        $this->assertSame(['inactivity' => (int) $cfg['red']], calculator::triggered_rules($red + 1, 90.0, 4, $cfg));
    }

    /**
     * Without grades nor overdue assignments in the course, the score (which only measures activity) does not go beyond
     * medium risk, unless the inactivity rule raises it to high (double the days). With some academic signal, or without
     * the setting, it does not change.
     */
    public function test_activity_only_caps_score(): void {
        $cfg = config::get($this->course->id);
        $red = (int) $cfg['red'];
        $none = ['risk' => null, 'data' => []];
        $activity = ['inactivity' => ['risk' => 1.0], 'gradeperf' => $none, 'gradefail' => $none, 'missed' => $none,
            'assign' => $none];
        $amber = ['inactivity' => (int) $cfg['amber']];
        $this->assertSame([(float) ($red - 1), 'activityonly'], calculator::cap_activity_only(
            100.0,
            'inactivity',
            $activity,
            $amber,
            $cfg
        ));
        // Ya en riesgo medio o bajo: no cambia.
        $this->assertSame([40.0, null], calculator::cap_activity_only(40.0, null, $activity, [], $cfg));
        // Double the days without logging in: the rule raises it to high.
        $this->assertSame([(float) $red, 'inactivity'], calculator::cap_activity_only(
            (float) $red,
            'inactivity',
            $activity,
            ['inactivity' => $red],
            $cfg
        ));
        // With a grade: the score measures something more than activity.
        $graded = ['gradeperf' => ['risk' => 0.2]] + $activity;
        $this->assertSame([100.0, null], calculator::cap_activity_only(100.0, null, $graded, [], $cfg));
        // Without the setting (online courses): it is not limited.
        $cfg['inactivecap'] = false;
        $this->assertSame([100.0, null], calculator::cap_activity_only(100.0, null, $activity, [], $cfg));
    }

    /**
     * Course without assessments in Moodle (empty gradebook, without assignments with a date): the risk is not calculated,
     * even if nobody logs in, and it stays in the management list; as soon as it has an assessment, it is calculated
     * and leaves the list.
     */
    public function test_course_without_assessments_is_not_scored(): void {
        $now = time();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['startdate' => $now - 90 * DAYSECS, 'enddate' => $now + 60 * DAYSECS]);
        $users = [];
        for ($i = 0; $i < 3; $i++) {
            $u = $gen->create_user();
            $gen->enrol_user($u->id, $course->id, 'student', 'manual', $now - 90 * DAYSECS);
            $users[] = $u;
        }
        $course = get_course($course->id);
        $result = calculator::get_course_result($course, true);
        $this->assertTrue($result['meta']['noevals']);
        $this->assertTrue($result['meta']['timeline']['noevals']);
        foreach ($users as $u) {
            $r = $result['users'][$u->id];
            $this->assertNull($r['score']);
            $this->assertSame(calculator::LEVEL_NONE, $r['level']);
            $this->assertSame([], $r['reasons']);
            $this->assertNotEmpty(helper::level_note($r));
        }
        $this->assertArrayHasKey((int) $course->id, calculator::noevals_courses());
        // Nor is it stored in the snapshot of the day (it does not count in the management overview).
        $this->assertSame(0, snapshots::take($course));

        // With an assessment (still without grades) it is calculated: whoever has gone 20 days without logging in (more than the
        // high risk days, less than double) stays at medium risk, by activity alone.
        $this->log_course_access(
            (int) $course->id,
            \context_course::instance($course->id)->id,
            (int) $users[0]->id,
            $now - 20 * DAYSECS
        );
        $gen->create_grade_item(['courseid' => $course->id, 'itemtype' => 'manual', 'itemname' => 'Seminario 1',
            'grademax' => 5, 'grademin' => 0]);
        $result = calculator::get_course_result($course, true);
        $this->assertFalse($result['meta']['noevals']);
        $r = $result['users'][$users[0]->id];
        $this->assertSame(calculator::LEVEL_MEDIUM, $r['level']);
        $this->assertSame('activityonly', $r['forced']);
        $this->assertArrayNotHasKey((int) $course->id, calculator::noevals_courses());
    }
}
