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
use local_alertatemprana\local\deadlines;
use local_alertatemprana\local\itemanalysis;
use local_alertatemprana\local\sitestats;

/**
 * Tests of the deadline of each student: user and group overrides and extensions.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\deadlines
 * @covers     \local_alertatemprana\local\sitestats
 */
#[\PHPUnit\Framework\Attributes\CoversClass(deadlines::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sitestats::class)]
final class deadlines_test extends \advanced_testcase {
    /** @var \stdClass Course that started 60 days ago and ends in 60. */
    private \stdClass $course;

    /** @var \stdClass[] Students. */
    private array $users = [];

    /** @var int[] Groups. */
    private array $groups = [];

    /**
     * Course with five students and two groups: 1 in the first, 2 in the second, 3 in both; 0 and 4 in none.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->dirroot . '/mod/quiz/lib.php');
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->forget();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['startdate' => time() - 60 * DAYSECS, 'enddate' => time() + 60 * DAYSECS]);
        $this->course = get_course($course->id);
        for ($i = 0; $i < 5; $i++) {
            $this->users[$i] = $gen->create_user();
            $gen->enrol_user($this->users[$i]->id, $course->id, 'student', 'manual', $course->startdate);
        }
        foreach ([[1, 3], [2, 3]] as $k => $members) {
            $this->groups[$k] = (int) $gen->create_group(['courseid' => $course->id])->id;
            foreach ($members as $i) {
                $gen->create_group_member(['groupid' => $this->groups[$k], 'userid' => $this->users[$i]->id]);
            }
        }
    }

    /**
     * Empties what is kept in memory by course id: ids are repeated between tests.
     */
    private function forget(): void {
        (new \ReflectionProperty(config::class, 'loaded'))->setValue(null, []);
        foreach ([local\brigades::class, local\gradeweights::class] as $class) {
            (new \ReflectionProperty($class, 'cache'))->setValue(null, []);
        }
        local\scales::reset();
    }

    /**
     * Result of the course, without cache.
     *
     * @return array userid => result
     */
    private function compute(): array {
        return calculator::compute($this->course, config::get((int) $this->course->id))['users'];
    }

    /**
     * Overdue assignment or closed quiz (5 days ago) with overrides.
     *
     * @param string $modname
     * @param array[] $overrides List of [field (userid or groupid), id, date].
     * @param int|null $date General date; null, 5 days ago.
     * @return int Instance.
     */
    private function activity(string $modname, array $overrides = [], ?int $date = null): int {
        global $DB;
        $date ??= time() - 5 * DAYSECS;
        $quiz = $modname === 'quiz';
        $id = (int) $this->getDataGenerator()->create_module($modname, ['course' => $this->course->id, 'grade' => 100]
            + ($quiz ? ['timeclose' => $date] : ['duedate' => $date, 'assignsubmission_onlinetext_enabled' => 1]))->id;
        if ($quiz) {
            $DB->set_field('quiz', 'sumgrades', 10, ['id' => $id]);
        }
        foreach ($overrides as $i => [$field, $target, $own]) {
            $DB->insert_record($modname . '_overrides', (object) ([$field => $target]
                + ($quiz ? ['quiz' => $id, 'timeclose' => $own] : ['assignid' => $id, 'duedate' => $own, 'sortorder' => $i + 1])));
        }
        return $id;
    }

    /**
     * The date of each student is the one Moodle gives them, with any combination of overrides.
     */
    public function test_same_date_as_moodle(): void {
        global $DB;
        $day = fn(int $n) => time() + $n * DAYSECS;
        $uid = fn(int $i) => (int) $this->users[$i]->id;
        [$a, $b] = $this->groups;
        $cases = [
            [],
            [['userid', $uid(0), $day(3)]],
            [['groupid', $a, $day(3)], ['groupid', $b, $day(7)]],
            [['groupid', $a, $day(7)], ['groupid', $b, $day(3)]],
            [['groupid', $a, $day(3)], ['groupid', $b, 0]],
            [['groupid', $a, null], ['groupid', $b, $day(7)]],
            [['userid', $uid(3), $day(1)], ['groupid', $a, $day(3)], ['groupid', $b, $day(7)]],
            [['userid', $uid(3), null], ['groupid', $a, $day(3)]],
            [['userid', $uid(1), 0], ['groupid', $a, $day(-9)]],
        ];
        $ids = array_map(fn($u) => (int) $u->id, $this->users);
        foreach ($cases as $n => $overrides) {
            foreach ([null, 0] as $general) {
                $quizid = $this->activity('quiz', $overrides, $general);
                $assignid = $this->activity('assign', $overrides, $general);
                $quiz = $DB->get_record('quiz', ['id' => $quizid]);
                $row = $DB->get_record('assign', ['id' => $assignid]);
                $cm = get_coursemodule_from_instance('assign', $assignid);
                $assign = new \assign(\context_module::instance($cm->id), $cm, $this->course);
                $quizdates = new deadlines('quiz', [$quizid], $ids);
                $assigndates = new deadlines('assign', [$assignid], $ids);
                foreach ($ids as $i => $id) {
                    $this->assertSame(
                        (int) quiz_update_effective_access(clone $quiz, $id)->timeclose,
                        $quizdates->date($quizid, $id, (int) $quiz->timeclose),
                        "Quiz, case $n, student $i"
                    );
                    $this->assertSame(
                        (int) ($assign->override_exists($id)->duedate ?? $row->duedate),
                        $assigndates->date($assignid, $id, (int) $row->duedate),
                        "Assign, case $n, student $i"
                    );
                }
            }
        }
    }

    /**
     * Whoever still has time has nothing missing; whoever hands in within their time is not late.
     */
    public function test_risk_with_own_dates(): void {
        global $DB;
        $uid = fn(int $i) => (int) $this->users[$i]->id;
        $overrides = [['userid', $uid(0), time() + 5 * DAYSECS], ['userid', $uid(1), time() - DAYSECS]];
        $quiz = $this->activity('quiz', $overrides);
        $assign = $this->activity('assign', $overrides);
        foreach ([1, 2] as $i) {
            $DB->insert_record('assign_submission', (object) ['assignment' => $assign, 'userid' => $uid($i), 'latest' => 1,
                'status' => 'submitted', 'timecreated' => time() - 2 * DAYSECS, 'timemodified' => time() - 2 * DAYSECS,
                'attemptnumber' => 0]);
        }
        $DB->insert_record('assign_user_flags', (object) ['assignment' => $assign, 'userid' => $uid(3),
            'extensionduedate' => time() + DAYSECS]);
        $r = $this->compute();
        $states = array_map(fn($u) => $r[$u->id]['assignstate'][$assign], $this->users);
        $this->assertSame(['notdue', 'submitted', 'late', 'notdue', 'missing'], $states);
        $states = array_map(fn($u) => $r[$u->id]['items']['q' . $quiz]['state'], $this->users);
        $this->assertSame(['pending', 'missing', 'missing', 'missing', 'missing'], $states);
        $this->assertNull($r[$uid(0)]['components']['missed']['risk']);
        $this->assertNull($r[$uid(0)]['components']['assign']['risk']);
        $this->assertSame(['q' . $quiz, 'a' . $assign], array_keys($r[$uid(0)]['owndates']));
        $this->assertSame(['a' . $assign], array_keys($r[$uid(3)]['owndates']));
        $this->assertSame([], $r[$uid(4)]['owndates']);
    }

    /**
     * Without a general date, or with one of an earlier cycle, it only counts for whoever has their own.
     */
    public function test_dates_only_by_group(): void {
        foreach ([0, time() - 200 * DAYSECS] as $general) {
            $overrides = [['groupid', $this->groups[0], time() - DAYSECS], ['groupid', $this->groups[1], time() + DAYSECS]];
            $quiz = $this->activity('quiz', $overrides, $general);
            $assign = $this->activity('assign', $overrides, $general);
            $r = $this->compute();
            $this->assertSame(
                ['notdue', 'missing', 'notdue'],
                array_map(fn($i) => $r[$this->users[$i]->id]['assignstate'][$assign], [0, 1, 2])
            );
            $this->assertSame(
                ['pending', 'missing', 'pending'],
                array_map(fn($i) => $r[$this->users[$i]->id]['items']['q' . $quiz]['state'], [0, 1, 2])
            );
        }
        // Without any date it is still not followed.
        $assign = $this->activity('assign', [], 0);
        $this->assertArrayNotHasKey($assign, $this->compute()[$this->users[0]->id]['assignstate']);
    }

    /**
     * The analysis of an assignment only counts as not submitted whoever has it missing.
     */
    public function test_item_analysis_missing(): void {
        global $DB;
        $uid = fn(int $i) => (int) $this->users[$i]->id;
        $assign = $this->activity('assign', [['userid', $uid(3), time() + DAYSECS]]);
        $item = \grade_item::fetch(['itemmodule' => 'assign', 'iteminstance' => $assign]);
        $item->update_final_grade($uid(4), 80, 'test');
        $item->update_final_grade($uid(0), 0, 'test');
        $stats = fn() => itemanalysis::analyze(
            $this->course,
            \context_course::instance($this->course->id),
            config::get((int) $this->course->id),
            $DB->get_record('grade_items', ['id' => $item->id])
        )['extra']['assign'];
        // Without a submission: 0 (with a 0), 1 and 2; 3 has time and 4 was graded on paper.
        $this->assertSame(3, $stats()['missing']);
        $DB->set_field('course_modules', 'availability', json_encode(['op' => '&', 'showc' => [false],
            'c' => [['type' => 'group', 'id' => $this->groups[0]]]]), ['instance' => $assign,
            'module' => $DB->get_field('modules', 'id', ['name' => 'assign'])]);
        rebuild_course_cache($this->course->id, true);
        $this->assertSame(1, $stats()['missing']);
    }

    /**
     * What the student page says about each date.
     */
    public function test_label(): void {
        $get = fn($key) => get_string($key, 'local_alertatemprana');
        $this->assertSame('', deadlines::label(50, 50));
        $this->assertSame($get('deadline_extended'), deadlines::label(60, 50));
        $this->assertSame($get('deadline_own'), deadlines::label(40, 50));
        $this->assertSame($get('deadline_own'), deadlines::label(40, 0));
        $this->assertSame($get('deadline_none'), deadlines::label(0, 50));
    }

    /**
     * The stored result is recalculated when an override or a group changes.
     */
    public function test_events_recalculate(): void {
        // The observers wait for the transaction, and with PostgreSQL PHPUnit runs each test inside one.
        $this->preventResetByRollback();
        $assign = $this->activity('assign');
        $uid = (int) $this->users[1]->id;
        $state = fn() => calculator::get_course_result($this->course)['users'][$uid]['assignstate'][$assign];
        $this->assertSame('missing', $state());
        $cm = get_coursemodule_from_instance('assign', $assign);
        $this->activity('assign');
        global $DB;
        $id = $DB->insert_record('assign_overrides', (object) ['assignid' => $assign, 'groupid' => $this->groups[1],
            'duedate' => time() + DAYSECS, 'sortorder' => 1]);
        \mod_assign\event\group_override_created::create(['objectid' => $id, 'context' => \context_module::instance($cm->id),
            'other' => ['assignid' => $assign, 'groupid' => $this->groups[1]]])->trigger();
        $this->assertSame('missing', $state());
        groups_add_member($this->groups[1], $uid);
        $this->assertSame('notdue', $state());
        groups_remove_member($this->groups[1], $uid);
        $this->assertSame('missing', $state());
    }

    /**
     * A category with cohorts whose courses are not monitored is not a year without data; a monitored one is.
     */
    public function test_years_not_monitored(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $gen = $this->getDataGenerator();
        $years = [];
        $courses = [];
        foreach (['A', 'B'] as $k => $name) {
            $years[$k] = (int) $gen->create_category(['name' => $name])->id;
            $sub = $gen->create_category(['parent' => $years[$k]]);
            $cohort = $gen->create_cohort(['contextid' => \context_coursecat::instance($years[$k])->id]);
            cohort_add_member($cohort->id, $gen->create_user()->id);
            $courses[$k] = (int) $gen->create_course(['category' => $sub->id])->id;
        }
        $rows = array_fill_keys($years, ['students' => 1, 'high' => 0, 'medium' => 0]);
        $nodata = array_fill_keys($years, true);
        $shown = fn() => array_keys(sitestats::shown_years($rows, $nodata));
        $this->assertSame($years, $shown());
        set_config('enabledbydefault', 0, 'local_alertatemprana');
        set_config('enabledcategories', $years[0], 'local_alertatemprana');
        $this->assertSame([$years[0]], $shown());
        // A course enabled by hand makes it a monitored one, and with data it is always shown.
        config::save($courses[1], ['enabled' => true]);
        $this->assertSame($years, $shown());
        config::save($courses[1], ['enabled' => false]);
        $nodata = [];
        $this->assertSame($years, array_keys(sitestats::shown_years($rows, $nodata)));
    }
}
