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
use local_alertatemprana\local\cycle;
use local_alertatemprana\local\dismissals;
use local_alertatemprana\local\followups;
use local_alertatemprana\local\restrictions;
use local_alertatemprana\local\snapshots;
use local_alertatemprana\local\views;

/**
 * Tests of what counts and what does not: restricted activities, assignments on paper, hidden courses, dismissed alerts,
 * notices after a silence and changes of the start date.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\restrictions
 * @covers     \local_alertatemprana\local\cycle
 * @covers     \local_alertatemprana\local\snapshots
 */
#[\PHPUnit\Framework\Attributes\CoversClass(restrictions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(cycle::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(snapshots::class)]
final class scope_test extends \advanced_testcase {
    /** @var \stdClass Course that started 60 days ago and ends in 60. */
    private \stdClass $course;

    /** @var \stdClass[] Students. */
    private array $users = [];

    /**
     * Course with four students who entered today.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->forget();
        set_config('enableavailability', 1);
        $this->course = $this->make_course();
        for ($i = 0; $i < 4; $i++) {
            $this->users[$i] = $this->getDataGenerator()->create_user();
            $this->enrol($this->users[$i], $this->course);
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
     * Running course.
     *
     * @param array $extra
     * @return \stdClass
     */
    private function make_course(array $extra = []): \stdClass {
        $course = $this->getDataGenerator()->create_course($extra + ['startdate' => time() - 60 * DAYSECS,
            'enddate' => time() + 60 * DAYSECS]);
        return get_course($course->id);
    }

    /**
     * Enrols a student since the start of the course, with an access today.
     *
     * @param \stdClass $user
     * @param \stdClass $course
     */
    private function enrol(\stdClass $user, \stdClass $course): void {
        global $DB;
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student', 'manual', $course->startdate);
        $DB->insert_record('user_lastaccess', (object) ['userid' => $user->id, 'courseid' => $course->id, 'timeaccess' => time()]);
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
     * Grades three manual assessments.
     *
     * @param \stdClass $course
     * @param float[] $grades userid => grade
     */
    private function grade(\stdClass $course, array $grades): void {
        for ($i = 0; $i < 3; $i++) {
            $gi = $this->getDataGenerator()->create_grade_item(['courseid' => $course->id, 'itemtype' => 'manual',
                'itemname' => 'E' . $i, 'gradepass' => 60]);
            foreach ($grades as $uid => $grade) {
                \grade_item::fetch(['id' => $gi->id])->update_final_grade($uid, $grade, 'test');
            }
        }
    }

    /**
     * Overdue assignment with online submission.
     *
     * @param array $conditions Conditions of the restriction.
     * @param string $op
     * @return \stdClass
     */
    private function assignment(array $conditions = [], string $op = '&'): \stdClass {
        $json = null;
        if ($conditions) {
            $json = ['op' => $op, 'c' => $conditions];
            $json += in_array($op, ['&', '!|'], true) ? ['showc' => array_fill(0, count($conditions), false)] : ['show' => false];
            $json = json_encode($json);
        }
        return $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id, 'grade' => 100,
            'duedate' => time() - 5 * DAYSECS, 'assignsubmission_onlinetext_enabled' => 1, 'availability' => $json]);
    }

    /**
     * An activity restricted to a group only counts for that group; the section restriction works the same.
     */
    public function test_restricted_by_group(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $group = $gen->create_group(['courseid' => $this->course->id]);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $this->users[0]->id]);
        $condition = ['type' => 'group', 'id' => (int) $group->id];
        $assign = $this->assignment([$condition]);
        $quiz = $gen->create_module('quiz', ['course' => $this->course->id, 'timeclose' => time() - 600, 'section' => 1]);
        $DB->set_field('quiz', 'sumgrades', 10, ['id' => $quiz->id]);
        $DB->set_field('course_sections', 'availability', json_encode(['op' => '&', 'c' => [$condition], 'showc' => [false]]), [
            'course' => $this->course->id, 'section' => 1]);
        rebuild_course_cache($this->course->id, true);
        $r = $this->compute();
        $mine = $r[$this->users[0]->id];
        $this->assertSame('missing', $mine['assignstate'][$assign->id]);
        $this->assertSame('missing', $mine['items']['q' . $quiz->id]['state']);
        $other = $r[$this->users[1]->id];
        $this->assertSame('notapplicable', $other['assignstate'][$assign->id]);
        $this->assertSame('notapplicable', $other['items']['q' . $quiz->id]['state']);
        $this->assertNull($other['components']['assign']['risk']);
        $this->assertNull($other['components']['missed']['risk']);
        // Whoever did it anyway keeps the result.
        \grade_item::fetch(['itemmodule' => 'assign', 'iteminstance' => $assign->id])
            ->update_final_grade($this->users[1]->id, 90, 'test');
        $this->assertSame('graded', $this->compute()[$this->users[1]->id]['assignstate'][$assign->id]);
    }

    /**
     * A resit only for those who failed does not count for the rest. Dates and completion do not exempt.
     */
    public function test_restricted_by_grade(): void {
        $exam = $this->getDataGenerator()->create_grade_item(['courseid' => $this->course->id, 'itemtype' => 'manual',
            'gradepass' => 60]);
        foreach ([0 => 40, 1 => 90] as $k => $grade) {
            \grade_item::fetch(['id' => $exam->id])->update_final_grade($this->users[$k]->id, $grade, 'test');
        }
        $failed = ['type' => 'grade', 'id' => (int) $exam->id, 'max' => 60];
        $date = ['type' => 'date', 'd' => '<', 't' => time() - DAYSECS];
        $resit = $this->assignment([$failed]);
        $closed = $this->assignment([$date, $failed]);
        $onlydate = $this->assignment([$date]);
        $either = $this->assignment([$date, $failed], '|');
        $notpassed = $this->assignment([['type' => 'grade', 'id' => (int) $exam->id, 'min' => 60]], '!&');
        $r = $this->compute();
        $states = fn($k) => array_map(fn($a) => $r[$this->users[$k]->id]['assignstate'][$a->id], [$resit, $closed, $onlydate,
            $either, $notpassed]);
        $this->assertSame(['missing', 'missing', 'missing', 'missing', 'missing'], $states(0));
        $this->assertSame(['notapplicable', 'notapplicable', 'missing', 'missing', 'notapplicable'], $states(1));
    }

    /**
     * An assignment graded without an online submission counts as submitted, except with a 0.
     */
    public function test_assignment_graded_on_paper(): void {
        $assign = $this->assignment();
        foreach ([0 => 95, 1 => 0] as $k => $grade) {
            \grade_item::fetch(['itemmodule' => 'assign', 'iteminstance' => $assign->id])
                ->update_final_grade($this->users[$k]->id, $grade, 'test');
        }
        $r = $this->compute();
        $this->assertSame('graded', $r[$this->users[0]->id]['assignstate'][$assign->id]);
        $this->assertEqualsWithDelta(0, $r[$this->users[0]->id]['components']['assign']['risk'], 0.001);
        foreach ([1, 2] as $k) {
            $this->assertSame('missing', $r[$this->users[$k]->id]['assignstate'][$assign->id]);
        }
    }

    /**
     * Takes the snapshot of a night and returns how many notices were sent.
     *
     * @param array $cfg Course settings.
     * @param bool $alerts
     * @return int
     */
    private function night(array $cfg = [], bool $alerts = true): int {
        global $DB;
        config::save((int) $this->course->id, $cfg + ['notify_teachers' => true]);
        $this->forget();
        // What was stored until now belongs to the previous day. Oldest first: each day has to be free when the next one moves
        // to it (PostgreSQL checks the unique key row by row).
        foreach ($DB->get_fieldset_sql('SELECT DISTINCT snapdate FROM {local_alertatemprana_snap} ORDER BY snapdate') as $day) {
            $DB->execute(
                'UPDATE {local_alertatemprana_snap} SET snapdate = snapdate - ?, timecreated = timecreated - ? WHERE snapdate = ?',
                [DAYSECS, DAYSECS, $day]
            );
        }
        $DB->execute('UPDATE {local_alertatemprana_dis} SET timeuntil = timeuntil - ? WHERE timeuntil > 0', [DAYSECS]);
        $sink = $this->redirectMessages();
        snapshots::take($this->course, $alerts);
        $n = count($sink->get_messages());
        $sink->close();
        return $n;
    }

    /**
     * The red cases of the preliminary weeks are notified once, on the first night after them.
     */
    public function test_notice_after_preliminary_weeks(): void {
        $this->course = $this->make_course(['startdate' => time() - 10 * DAYSECS, 'enddate' => time() + 110 * DAYSECS]);
        $this->enrol($this->users[0], $this->course);
        $this->enrol($this->users[1], $this->course);
        $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->grade($this->course, [$this->users[0]->id => 5, $this->users[1]->id => 95]);
        $this->assertSame(0, $this->night(['grace_weeks' => 12]));
        $this->assertSame(0, $this->night(['grace_weeks' => 12]));
        // A snapshot by hand does not use up the notice.
        $this->assertSame(0, $this->night(['grace_weeks' => 0], false));
        $this->assertSame(1, $this->night(['grace_weeks' => 0]));
        $this->assertSame(0, $this->night(['grace_weeks' => 0]));
    }

    /**
     * When a dismissal expires, whoever is still in red is notified once; not while it is in force.
     */
    public function test_notice_after_dismissal(): void {
        global $DB;
        $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $uid = (int) $this->users[0]->id;
        $this->grade($this->course, [$uid => 5, $this->users[1]->id => 95]);
        $this->night(['grace_weeks' => 0], false);
        dismissals::add((int) $this->course->id, $uid, 'medical', 'x', time() + 3 * DAYSECS, 80.0, 3);
        $this->assertSame(0, $this->night(['grace_weeks' => 0]));
        $DB->set_field('local_alertatemprana_dis', 'timeuntil', time() + DAYSECS - 3600, ['userid' => $uid]);
        $this->assertSame(1, $this->night(['grace_weeks' => 0]));
        $this->assertSame(0, $this->night(['grace_weeks' => 0]));
    }

    /**
     * Moving the start date only deletes when the previous cycle was over; otherwise the course asks.
     */
    public function test_start_date_moved(): void {
        global $DB;
        $cid = (int) $this->course->id;
        $add = fn() => followups::add($cid, (int) $this->users[0]->id, 'contacted', 'x', 70.0, 3, false, 0);
        $count = fn() => $DB->count_records('local_alertatemprana_fup', ['courseid' => $cid]);
        $add();
        // Running: nothing is deleted and the question is pending until someone answers.
        $start = (int) $this->course->startdate + 31 * DAYSECS;
        update_course((object) ['id' => $cid, 'startdate' => $start]);
        $this->assertSame(1, $count());
        $this->assertTrue(cycle::check($cid)['newcycle']);
        cycle::remember($cid);
        $this->assertFalse(cycle::check($cid)['changed']);
        // Over: a new cycle.
        update_course((object) ['id' => $cid, 'startdate' => $start, 'enddate' => time() - DAYSECS]);
        $this->assertSame(1, $count());
        update_course((object) ['id' => $cid, 'startdate' => time() + 40 * DAYSECS, 'enddate' => time() + 150 * DAYSECS]);
        $this->assertSame(0, $count());
        $this->assertFalse(cycle::check($cid)['changed']);
        // Without anything stored there is nothing to ask.
        update_course((object) ['id' => $cid, 'startdate' => time() + 80 * DAYSECS]);
        $this->assertFalse(cycle::check($cid)['changed']);
    }

    /**
     * While nobody answers the question nothing is deleted: neither when the end of the previous cycle has passed and
     * something else is edited nor when the start moves again.
     */
    public function test_unanswered_question_deletes_nothing(): void {
        global $DB;
        $cid = (int) $this->course->id;
        followups::add($cid, (int) $this->users[0]->id, 'contacted', 'x', 70.0, 3, false, 0);
        $start = (int) $this->course->startdate;
        update_course((object) ['id' => $cid, 'startdate' => $start + 31 * DAYSECS]);
        // As stored by a version that kept the end date, now in the past.
        set_config('cycleend_' . $cid, time() - DAYSECS, 'local_alertatemprana');
        update_course((object) ['id' => $cid, 'fullname' => 'Another name']);
        $this->assertSame(1, $DB->count_records('local_alertatemprana_fup', ['courseid' => $cid]));
        $this->assertTrue(cycle::check($cid)['newcycle']);
        update_course((object) ['id' => $cid, 'startdate' => $start + 40 * DAYSECS]);
        $this->assertSame(1, $DB->count_records('local_alertatemprana_fup', ['courseid' => $cid]));
        // Once answered, the end of the cycle counts again.
        cycle::remember($cid);
        $end = (int) $DB->get_field('course', 'enddate', ['id' => $cid]);
        $this->assertSame($end, (int) get_config('local_alertatemprana', 'cycleend_' . $cid));
    }

    /**
     * With the "Reset course" tool of Moodle there is nothing to ask, even with the cycle still running: whether the
     * enrolments are removed or only the start date is moved.
     */
    public function test_moodle_reset_does_not_ask(): void {
        global $DB;
        $cid = (int) $this->course->id;
        $start = (int) $this->course->startdate;
        foreach ([['unenrol_users' => [(int) $DB->get_field('role', 'id', ['shortname' => 'student'])]], []] as $i => $options) {
            followups::add($cid, (int) $this->users[0]->id, 'contacted', 'x', 70.0, 3, false, 0);
            $new = $start + 100 * DAYSECS;
            reset_course_userdata((object) ($options + ['id' => $cid, 'courseid' => $cid, 'reset_start_date' => $new,
                'reset_start_date_old' => $start, 'reset_end_date_old' => (int) $this->course->enddate]));
            $this->assertSame($new, (int) $DB->get_field('course', 'startdate', ['id' => $cid]));
            $this->assertSame(0, $DB->count_records('local_alertatemprana_fup', ['courseid' => $cid]), "Caso $i");
            $this->assertFalse(cycle::check($cid)['changed']);
            $start = $new;
        }
    }

    /**
     * Whoever reached high risk in a snapshot by hand between two nights is notified that night, once.
     */
    public function test_snapshot_by_hand_keeps_the_notice(): void {
        $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $cfg = ['grace_weeks' => 0];
        $this->grade($this->course, [$this->users[0]->id => 95, $this->users[1]->id => 95]);
        $this->night($cfg);
        $this->grade($this->course, [$this->users[0]->id => 0, $this->users[1]->id => 95]);
        $this->grade($this->course, [$this->users[0]->id => 0, $this->users[1]->id => 95]);
        snapshots::take($this->course);
        snapshots::take($this->course);
        $this->assertSame(1, $this->night($cfg));
        $this->assertSame(0, $this->night($cfg));
    }

    /**
     * In the list of assessments, an assignment without a grade has the same state as in the list of assignments.
     */
    public function test_same_state_in_both_lists(): void {
        $assign = $this->assignment();
        $data = calculator::compute($this->course, config::get((int) $this->course->id));
        $r = $data['users'][$this->users[0]->id];
        $iid = (int) \grade_item::fetch(['itemmodule' => 'assign', 'iteminstance' => $assign->id])->id;
        $this->assertSame('pending', $r['items']['g' . $iid]['state']);
        $this->assertSame(
            get_string('assignstate_missing', 'local_alertatemprana'),
            views::eval_state($data['meta'], $r, 'g' . $iid)[0]
        );
    }

    /**
     * In an ended course, the last moment is that of its calculation; in a running one, now.
     */
    public function test_last_moment(): void {
        $ended = $this->make_course(['startdate' => time() - 200 * DAYSECS, 'enddate' => time() - 90 * DAYSECS]);
        $moment = fn($course) => calculator::last_moment(calculator::timeline($course, config::get((int) $course->id), time()));
        $this->assertSame((int) $ended->enddate, $moment($ended));
        $this->assertEqualsWithDelta(time(), $moment($this->course), 5);
    }

    /**
     * The search of the list ignores accents, and the filters travel with the bulk action.
     */
    public function test_list_search_and_filters(): void {
        $user = $this->getDataGenerator()->create_user(['firstname' => 'José', 'lastname' => 'Pérez Núñez']);
        $this->enrol($user, $this->course);
        $cfg = config::get((int) $this->course->id);
        $list = views::students(
            $this->course,
            \context_course::instance($this->course->id),
            calculator::compute($this->course, $cfg),
            $cfg,
            ['group' => 0, 'level' => -1, 'q' => 'perez jose', 'sort' => 'name', 'dir' => 'asc', 'page' => 0, 'dis' => 0]
        );
        $this->assertSame([(int) $user->id], array_map('intval', array_column($list['rows'], 'uid')));
        $filters = array_column($list['bulkfilters'], 'value', 'name');
        $this->assertSame('perez jose', $filters['q']);
        $this->assertSame('name', $filters['sort']);
    }

    /**
     * A hidden course leaves the global views and neither stores nor notifies; an ended one keeps its history.
     */
    public function test_hidden_course(): void {
        global $DB;
        $uid = (int) $this->users[0]->id;
        $other = $this->make_course(['fullname' => 'Otra']);
        $this->enrol($this->users[0], $other);
        foreach ([$this->course, $other] as $course) {
            $this->grade($course, [$uid => 5]);
            snapshots::take($course);
        }
        $global = fn() => array_unique(array_map(fn($s) => (int) $s->courseid, views::latest_snapshots()));
        $this->assertCount(2, $global());
        $this->assertCount(2, views::global_student($uid, true)['rows']);
        course_change_visibility($this->course->id, false);
        $this->assertSame([(int) $other->id], array_values($global()));
        $this->assertCount(1, views::global_student($uid, true)['rows']);
        $DB->delete_records('local_alertatemprana_snap');
        $this->assertSame(0, snapshots::take($DB->get_record('course', ['id' => $this->course->id]), true));
        $this->assertSame(1, snapshots::take($DB->get_record('course', ['id' => $other->id]), true));
        // The teacher still sees their course.
        $this->assertArrayHasKey($uid, $this->compute());
    }

    /**
     * The global page of the student counts a dismissed alert as low risk.
     */
    public function test_global_student_with_dismissal(): void {
        $uid = (int) $this->users[0]->id;
        $this->grade($this->course, [$uid => 5]);
        $before = views::global_student($uid, true);
        $this->assertSame(calculator::LEVEL_HIGH, $before['rows'][0]['level']);
        $this->assertNotEmpty($before['factors']);
        dismissals::add((int) $this->course->id, $uid, 'medical', 'x', 0, 80.0, 3);
        $after = views::global_student($uid, true);
        $this->assertSame(calculator::LEVEL_LOW, $after['rows'][0]['level']);
        $this->assertTrue($after['rows'][0]['dismissed']);
        $this->assertEmpty($after['factors']);
    }
}
