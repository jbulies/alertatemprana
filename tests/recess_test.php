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

use local_alertatemprana\local\brigades;
use local_alertatemprana\local\calculator;
use local_alertatemprana\local\config;
use local_alertatemprana\local\gradeweights;
use local_alertatemprana\local\guideviews;
use local_alertatemprana\local\recess;
use local_alertatemprana\local\sitedigest;
use local_alertatemprana\local\snapshots;

/**
 * Tests of the recesses: the days without classes do not count.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\recess
 */
final class recess_test extends \advanced_testcase {
    /** @var \stdClass Course running for 60 days. */
    private \stdClass $course;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /** @var int Start of today. */
    private int $today;

    /**
     * A course with one assessment and a student.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        (new \ReflectionProperty(config::class, 'loaded'))->setValue(null, []);
        foreach ([brigades::class, gradeweights::class] as $class) {
            (new \ReflectionProperty($class, 'cache'))->setValue(null, []);
        }
        $this->today = usergetmidnight(time());
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['startdate' => $this->day(60), 'enddate' => $this->day(-60)]);
        $this->student = $gen->create_user();
        $gen->enrol_user($this->student->id, $this->course->id, 'student', 'manual', $this->day(60));
        $gen->create_grade_item(['courseid' => $this->course->id, 'itemtype' => 'manual', 'itemname' => 'Test']);
    }

    /**
     * Start of the day a number of days ago.
     *
     * @param int $ago
     * @return int
     */
    private function day(int $ago): int {
        return $this->today - $ago * DAYSECS;
    }

    /**
     * The student enters the course some days ago (at noon).
     *
     * @param int[] $days
     */
    private function enter(array $days): void {
        global $DB;
        $context = \context_course::instance($this->course->id);
        foreach ($days as $ago) {
            $DB->insert_record('logstore_standard_log', (object) [
                'eventname' => '\\core\\event\\course_viewed', 'component' => 'core', 'action' => 'viewed',
                'target' => 'course', 'objecttable' => null, 'objectid' => null, 'crud' => 'r', 'edulevel' => 2,
                'contextid' => $context->id, 'contextlevel' => CONTEXT_COURSE, 'contextinstanceid' => $this->course->id,
                'userid' => $this->student->id, 'courseid' => $this->course->id, 'relateduserid' => null, 'anonymous' => 0,
                'other' => 'N;', 'timecreated' => $this->day($ago) + 12 * HOURSECS, 'origin' => 'web', 'ip' => '127.0.0.1',
                'realuserid' => null,
            ]);
        }
    }

    /**
     * Result of the student at noon today.
     *
     * @return array
     */
    private function student_result(): array {
        $cfg = config::get((int) $this->course->id);
        $data = calculator::compute($this->course, $cfg, $this->today + 13 * HOURSECS);
        return $data['users'][$this->student->id];
    }

    /**
     * Arithmetic of the days with classes.
     */
    public function test_class_time(): void {
        $periods = [[100, 200], [300, 400]];
        $this->assertSame(300, recess::class_time($periods, 0, 500));
        $this->assertSame(0, recess::class_time($periods, 120, 180));
        $this->assertSame(50, recess::class_time($periods, 150, 250));
        $this->assertSame(0, recess::class_time($periods, 500, 400));
        $this->assertSame(100, recess::class_time([[100, PHP_INT_MAX]], 0, 5000));
        // Going back is the inverse: that much time with classes fits in between.
        foreach ([0, 50, 100, 150, 200, 250] as $seconds) {
            foreach ([500, 350, 400, 300] as $until) {
                $from = recess::back($periods, $until, $seconds);
                $this->assertSame($seconds, recess::class_time($periods, $from, $until), "$seconds until $until");
            }
        }
        $this->assertSame(50, recess::back([[100, PHP_INT_MAX]], 5000, 50));
        $this->assertSame(40, recess::back([], 50, 10));
        $this->assertSame(100, recess::since($periods, 100));
        $this->assertSame(0, recess::since($periods, 200));
    }

    /**
     * Saving, correcting, joining and deleting; where each one applies.
     */
    public function test_periods_by_category(): void {
        $gen = $this->getDataGenerator();
        $year = $gen->create_category();
        $semester = $gen->create_category(['parent' => $year->id]);
        $other = $gen->create_category();
        $course = $gen->create_course(['category' => $semester->id]);

        $this->assertSame([], recess::periods((int) $semester->id));
        $id = recess::save(0, $this->day(20), 0, [$year->id]);
        $this->assertSame([[$this->day(20), PHP_INT_MAX]], recess::periods((int) $semester->id));
        $this->assertSame([], recess::periods((int) $other->id));
        $this->assertSame([], recess::periods(0));

        recess::save($id, $this->day(20), $this->day(10), [$year->id]);
        $site = recess::save(0, $this->day(12), $this->day(5));
        $this->assertSame([[$this->day(20), $this->day(5)]], recess::periods((int) $semester->id));
        $this->assertSame([[$this->day(12), $this->day(5)]], recess::periods((int) $other->id));
        $map = recess::course_periods([(int) $course->id, (int) $this->course->id]);
        $this->assertSame([[$this->day(20), $this->day(5)]], $map[$course->id]);
        $this->assertSame([[$this->day(12), $this->day(5)]], $map[$this->course->id]);

        recess::delete($id);
        recess::delete($site);
        $this->assertSame([], recess::all());
        $this->expectException(\coding_exception::class);
        recess::save(0, $this->day(5), $this->day(5));
    }

    /**
     * A student who entered until the recess is not inactive during it nor on the first day back.
     */
    public function test_inactivity_and_windows(): void {
        // They entered every day until the classes stopped, 20 days ago, and before.
        $this->enter(range(21, 50));
        $before = $this->student_result();
        $this->assertSame(21, $before['components']['inactivity']['data']['days']);
        $this->assertGreaterThanOrEqual(calculator::LEVEL_MEDIUM, $before['level']);

        $id = recess::save(0, $this->day(20));
        $during = $this->student_result();
        $this->assertSame(0, $during['components']['inactivity']['data']['days']);
        $this->assertSame(21, $during['components']['inactivity']['data']['recess']);
        $this->assertEqualsWithDelta(0, $during['components']['frequency']['risk'], 0.001);
        $this->assertEqualsWithDelta(0, $during['components']['trend']['risk'], 0.1);
        $this->assertSame(calculator::LEVEL_LOW, $during['level']);

        // The classes resumed 3 days ago and they have not come back: 3 days, not 21.
        recess::save($id, $this->day(20), $this->day(3));
        $after = $this->student_result();
        $this->assertSame(4, $after['components']['inactivity']['data']['days']);
        $this->assertSame(calculator::LEVEL_LOW, $after['level']);

        // Someone who had already stopped entering before the recess is still detected.
        recess::save($id, $this->day(10), $this->day(3));
        $this->assertSame(14, $this->student_result()['components']['inactivity']['data']['days']);
    }

    /**
     * Entering during the recess never counts against the student afterwards.
     */
    public function test_entering_in_recess_is_not_against(): void {
        recess::save(0, $this->day(30), $this->day(14));
        $this->enter([1, 3, 5, 31, 33, 35]);
        $without = $this->student_result();
        $this->enter(range(15, 29));
        $with = $this->student_result();
        $this->assertLessThanOrEqual($without['score'], $with['score']);
    }

    /**
     * The preliminary weeks are weeks with classes.
     */
    public function test_preliminary_weeks(): void {
        $course = clone $this->course;
        $course->startdate = $this->day(20);
        $cfg = config::get((int) $course->id);
        $this->assertSame('running', calculator::timeline($course, $cfg, time())['phase']);
        recess::save(0, $this->day(18), $this->day(4));
        $tl = calculator::timeline($course, $cfg, time());
        $this->assertSame('initial', $tl['phase']);
        $this->assertSame(1, $tl['classweek']);
    }

    /**
     * "No follow-up" does not add the days without classes.
     */
    public function test_without_followup(): void {
        global $DB;
        $cid = (int) $this->course->id;
        $uid = (int) $this->student->id;
        for ($d = 10; $d >= 0; $d--) {
            $DB->insert_record('local_alertatemprana_snap', (object) ['courseid' => $cid, 'userid' => $uid,
                'snapdate' => $this->day($d), 'score' => 80, 'level' => calculator::LEVEL_HIGH, 'timecreated' => time()]);
        }
        $list = [$cid => [$uid => ['short' => 'C', 'fup' => 0, 'snapshots' => true]]];
        $this->assertArrayHasKey($uid, guideviews::without_followup($list, $this->today));
        recess::save(0, $this->day(8), $this->day(1));
        $this->assertSame([], guideviews::without_followup($list, $this->today));
    }

    /**
     * No notices in a recess; what happened meanwhile is notified on the first night with classes, only once.
     */
    public function test_alerts_wait(): void {
        global $DB;
        $this->preventResetByRollback();
        $gen = $this->getDataGenerator();
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $this->course->id, 'editingteacher');
        config::save((int) $this->course->id, ['notify_teachers' => true, 'inactive_red' => 14]);
        $this->enter(range(5, 40));
        // Before the recess, low risk; then, failed assessments during it.
        $DB->insert_record('local_alertatemprana_snap', (object) ['courseid' => $this->course->id,
            'userid' => $this->student->id, 'snapdate' => $this->day(5), 'score' => 5,
            'level' => calculator::LEVEL_LOW, 'timecreated' => time()]);
        $DB->insert_record('local_alertatemprana_snap', (object) ['courseid' => $this->course->id,
            'userid' => $this->student->id, 'snapdate' => $this->day(1), 'score' => 90,
            'level' => calculator::LEVEL_HIGH, 'timecreated' => time()]);
        for ($i = 0; $i < 3; $i++) {
            $gi = $gen->create_grade_item(['courseid' => $this->course->id, 'itemtype' => 'manual', 'gradepass' => 60]);
            \grade_item::fetch(['id' => $gi->id])->update_final_grade($this->student->id, 5, 'test');
        }
        $sink = $this->redirectMessages();
        $id = recess::save(0, $this->day(4));
        snapshots::take($this->course, true);
        $this->assertSame(calculator::LEVEL_HIGH, (int) $DB->get_field('local_alertatemprana_snap', 'level', [
            'courseid' => $this->course->id, 'userid' => $this->student->id, 'snapdate' => $this->today]));
        $this->assertCount(0, $sink->get_messages());
        $this->assertSame(0, sitedigest::run());

        recess::save($id, $this->day(4), $this->today);
        snapshots::take($this->course, true);
        $this->assertCount(1, $sink->get_messages());
        // The next night the comparison is with a snapshot with classes: it is not repeated.
        $this->assertSame(
            calculator::LEVEL_HIGH,
            snapshots::previous_levels(
                (int) $this->course->id,
                $this->today + DAYSECS,
                recess::periods((int) $this->course->category)
            )[$this->student->id]
        );
    }

    /**
     * Only whoever has the permission can suspend the classes.
     */
    public function test_permission(): void {
        $this->assertTrue(recess::can_manage());
        $this->setUser($this->student);
        $this->assertFalse(recess::can_manage());
    }
}
