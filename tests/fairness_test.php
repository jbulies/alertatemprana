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
use local_alertatemprana\local\followups;
use local_alertatemprana\local\history;
use local_alertatemprana\local\reviews;
use local_alertatemprana\local\snapshots;

/**
 * Tests of data that must not be read as risk, and of what is shown or sent to whom.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\calculator
 * @covers     \local_alertatemprana\local\history
 * @covers     \local_alertatemprana\local\snapshots
 * @covers     \local_alertatemprana\local\reviews
 */
#[\PHPUnit\Framework\Attributes\CoversClass(calculator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(history::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(snapshots::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reviews::class)]
final class fairness_test extends \advanced_testcase {
    /**
     * Libraries and memory shared between tests.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->libdir . '/formslib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        self::forget();
    }

    /**
     * Empties what is kept in memory by course id: ids are repeated between tests.
     */
    private static function forget(): void {
        (new \ReflectionProperty(config::class, 'loaded'))->setValue(null, []);
        foreach ([local\brigades::class, local\gradeweights::class] as $class) {
            (new \ReflectionProperty($class, 'cache'))->setValue(null, []);
        }
        local\scales::reset();
    }

    /**
     * Course with students enrolled since its start.
     *
     * @param int $start Days from today.
     * @param int $end Days from today.
     * @param int $students
     * @param array $extra More fields of the course.
     * @return array [course, students]
     */
    private function setup_course(int $start, int $end, int $students, array $extra = []): array {
        $gen = $this->getDataGenerator();
        $now = time();
        $course = $gen->create_course(['startdate' => $now + $start * DAYSECS, 'enddate' => $now + $end * DAYSECS] + $extra);
        $users = [];
        for ($i = 0; $i < $students; $i++) {
            $users[$i] = $gen->create_user();
            $gen->enrol_user($users[$i]->id, $course->id, 'student', 'manual', $now + $start * DAYSECS);
        }
        return [get_course($course->id), $users];
    }

    /**
     * Manual assessments with the same grade in all of them for each student.
     *
     * @param \stdClass $course
     * @param \stdClass[] $users
     * @param float[] $grades One per student.
     * @param array $item Fields of the item.
     */
    private function grade(\stdClass $course, array $users, array $grades, array $item = []): void {
        for ($i = 0; $i < 3; $i++) {
            $gi = $this->getDataGenerator()->create_grade_item($item + ['courseid' => $course->id, 'itemtype' => 'manual',
                'itemname' => 'E' . $i, 'gradepass' => 60]);
            foreach ($users as $k => $user) {
                \grade_item::fetch(['id' => $gi->id])->update_final_grade($user->id, $grades[$k], 'test');
            }
        }
    }

    /**
     * An attempt still to be graded is neither a 0 nor "without result", also with the quiz closed.
     */
    public function test_ungraded_quiz_is_not_zero(): void {
        global $DB;
        [$course, $users] = $this->setup_course(-60, 60, 5);
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'timeclose' => time() - 600]);
        $DB->set_field('quiz', 'sumgrades', 10, ['id' => $quiz->id]);
        $attempts = [[0, 1, 'finished', 9], [1, 1, 'finished', null], [2, 1, 'submitted', null], [3, 1, 'finished', 7],
            [3, 2, 'finished', null]];
        foreach ($attempts as $i => [$u, $n, $state, $marks]) {
            $DB->insert_record('quiz_attempts', (object) ['quiz' => $quiz->id, 'userid' => $users[$u]->id, 'attempt' => $n,
                'uniqueid' => 9000 + $i, 'layout' => '1,0', 'currentpage' => 0, 'preview' => 0, 'state' => $state,
                'timestart' => time() - 7200, 'timefinish' => time() - 3600, 'timemodified' => time() - 3600,
                'sumgrades' => $marks]);
        }
        $result = calculator::compute($course, config::get((int) $course->id))['users'];
        $key = 'q' . $quiz->id;
        $this->assertSame('passed', $result[$users[0]->id]['items'][$key]['state']);
        foreach ([1, 2] as $u) {
            $r = $result[$users[$u]->id];
            $this->assertSame('pending', $r['items'][$key]['state']);
            $this->assertNull($r['gradeavg']);
            $this->assertSame(0, $r['failed']);
            $this->assertNull($r['components']['missed']['risk']);
        }
        // With another attempt already graded, that one counts.
        $this->assertEqualsWithDelta(70, $result[$users[3]->id]['gradeavg'], 0.01);
        $this->assertSame('missing', $result[$users[4]->id]['items'][$key]['state']);
    }

    /**
     * In the history, an assessment passed with a scale is passed.
     */
    public function test_history_with_scale(): void {
        [$course, $users] = $this->setup_course(-120, -10, 2);
        $scale = $this->getDataGenerator()->create_scale(['scale' => 'Mal,Regular,Bien,Excelente']);
        $this->grade($course, $users, [2, 1], ['gradetype' => GRADE_TYPE_SCALE, 'scaleid' => $scale->id, 'gradepass' => 2]);
        history::nightly($course);
        $this->assertSame([3, 0], $this->closing((int) $users[0]->id));
        $this->assertSame([3, 3], $this->closing((int) $users[1]->id));
    }

    /**
     * Assessments stored in the history of a student.
     *
     * @param int $userid
     * @return int[] [total, failed]
     */
    private function closing(int $userid): array {
        $h = history::for_user($userid)[0];
        return [(int) $h->evalstotal, (int) $h->evalsfailed];
    }

    /**
     * Ended course without logs: the last access of Moodle is used; if it is later than the end, access has no data, and
     * only whoever never entered appears as such.
     */
    public function test_ended_course_without_logs(): void {
        global $DB;
        [$course, $users] = $this->setup_course(-300, -150, 3);
        $this->grade($course, $users, [95, 95, 95]);
        $DB->set_field('grade_grades', 'timemodified', time() - 160 * DAYSECS);
        foreach ([0 => 151, 1 => 20] as $k => $days) {
            $DB->insert_record('user_lastaccess', (object) ['userid' => $users[$k]->id, 'courseid' => $course->id,
                'timeaccess' => time() - $days * DAYSECS]);
        }
        $result = calculator::compute($course, config::get((int) $course->id))['users'];
        $known = $result[$users[0]->id];
        $this->assertSame(calculator::LEVEL_LOW, $known['level']);
        $this->assertLessThanOrEqual(1, $known['daysinactive']);
        $unknown = $result[$users[1]->id];
        $this->assertSame(calculator::LEVEL_LOW, $unknown['level']);
        $this->assertNull($unknown['daysinactive']);
        $this->assertFalse($unknown['neverseen']);
        $this->assertNull($unknown['components']['frequency']['risk']);
        $this->assertSame(get_string('comp_nodata', 'local_alertatemprana'), local\views::last_access_text($unknown));
        $this->assertTrue($result[$users[2]->id]['neverseen']);

        // The same with only part of the period deleted.
        set_config('loglifetime', 152, 'logstore_standard');
        $DB->insert_record('logstore_standard_log', (object) ['eventname' => '\\core\\event\\course_viewed',
            'component' => 'core', 'action' => 'viewed', 'target' => 'course', 'crud' => 'r', 'edulevel' => 2,
            'contextid' => \context_course::instance($course->id)->id, 'contextlevel' => CONTEXT_COURSE,
            'contextinstanceid' => $course->id, 'userid' => $users[0]->id, 'courseid' => $course->id, 'anonymous' => 0,
            'timecreated' => time() - 151 * DAYSECS]);
        $result = calculator::compute($course, config::get((int) $course->id))['users'];
        $this->assertSame(calculator::LEVEL_LOW, $result[$users[0]->id]['level']);
        $this->assertNull($result[$users[1]->id]['daysinactive']);
        // With all the logs, whoever does not appear in them did not enter during the course.
        set_config('loglifetime', 0, 'logstore_standard');
        $result = calculator::compute($course, config::get((int) $course->id))['users'];
        $this->assertTrue($result[$users[1]->id]['neverseen']);
    }

    /**
     * With separate groups each teacher is only notified about the students they see.
     */
    public function test_notices_respect_separate_groups(): void {
        global $DB;
        [$course, $users] = $this->setup_course(-60, 60, 4, ['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $gen = $this->getDataGenerator();
        $teachers = [];
        foreach ([0, 1] as $k) {
            $group = $gen->create_group(['courseid' => $course->id]);
            $teachers[$k] = $gen->create_and_enrol($course, 'teacher');
            $gen->create_group_member(['groupid' => $group->id, 'userid' => $users[$k]->id]);
            $gen->create_group_member(['groupid' => $group->id, 'userid' => $teachers[$k]->id]);
        }
        $all = $gen->create_and_enrol($course, 'editingteacher');
        $this->grade($course, $users, [5, 5, 95, 95]);
        foreach ($users as $user) {
            $DB->insert_record('local_alertatemprana_snap', (object) ['courseid' => $course->id, 'userid' => $user->id,
                'snapdate' => usergetmidnight(time()) - DAYSECS, 'score' => 5, 'level' => calculator::LEVEL_LOW,
                'timecreated' => time() - DAYSECS]);
            // They all entered today: the risk comes only from the grades.
            $DB->insert_record('user_lastaccess', (object) ['userid' => $user->id, 'courseid' => $course->id,
                'timeaccess' => time()]);
        }
        config::save((int) $course->id, ['notify_teachers' => true]);
        self::forget();
        $sink = $this->redirectMessages();
        snapshots::take($course, true);
        $this->assert_told($sink->get_messages(), $users, [$teachers[0]->id => [0], $teachers[1]->id => [1], $all->id => [0, 1]]);

        // Overdue review whose author is no longer in the course: only whoever sees the student.
        $sink->clear();
        followups::add((int) $course->id, (int) $users[0]->id, 'contacted', '', 80.0, 3, false, time() - 2 * DAYSECS);
        $this->assertSame(2, reviews::notify_due($course, config::get((int) $course->id)));
        $this->assert_told($sink->get_messages(), $users, [$teachers[0]->id => [0], $all->id => [0]]);
        // Already notified: not repeated. If nobody can be notified, it waits.
        $this->assertSame(0, reviews::notify_due($course, config::get((int) $course->id)));
        followups::add((int) $course->id, (int) $users[2]->id, 'contacted', '', 80.0, 3, false, time() - 2 * DAYSECS);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $all->id]);
        $this->assertSame(0, reviews::notify_due($course, config::get((int) $course->id)));
        $DB->set_field('user_enrolments', 'status', ENROL_USER_ACTIVE, ['userid' => $all->id]);
        $this->assertSame(1, reviews::notify_due($course, config::get((int) $course->id)));
    }

    /**
     * Who was told about whom.
     *
     * @param \stdClass[] $messages
     * @param \stdClass[] $users
     * @param array $expected recipient => positions of the students
     */
    private function assert_told(array $messages, array $users, array $expected): void {
        $told = [];
        foreach ($messages as $m) {
            $told[$m->useridto] = array_keys(array_filter(
                $users,
                fn($u) => str_contains($m->fullmessage, fullname($u))
            ));
        }
        ksort($told);
        ksort($expected);
        $this->assertSame($expected, $told);
    }

    /**
     * Without the Cuban profile its hidden fields do not prevent saving; with it, they are still checked.
     */
    public function test_settings_with_hidden_fields(): void {
        [$course] = $this->setup_course(-10, 60, 1);
        $data = ['passpercent' => 80] + config::get((int) $course->id);
        $form = new form\settings_form(null, ['course' => $course]);
        set_config('profile', 'general', 'local_alertatemprana');
        $this->assertSame([], $form->validation($data, []));
        config::save((int) $course->id, $data);
        self::forget();
        $cfg = config::get((int) $course->id);
        $this->assertSame(80, $cfg['passpercent']);
        $this->assertGreaterThan(80, $cfg['cut4']);
        $this->assertGreaterThan($cfg['cut4'], $cfg['cut5']);
        set_config('profile', 'cuba', 'local_alertatemprana');
        $this->assertArrayHasKey('cut4', $form->validation($data, []));
    }

    /**
     * Dismissing in bulk does not accept a date in the past.
     */
    public function test_bulk_dismissal_date(): void {
        $form = new form\bulk_form(null, ['courseid' => 1, 'action' => 'dismiss', 'userlist' => '2', 'n' => 1]);
        $data = ['bulkaction' => 'dismiss', 'reason' => 'medical', 'note' => ''];
        $this->assertArrayHasKey('timeuntil', $form->validation($data + ['timeuntil' => time() - 2 * DAYSECS], []));
        $this->assertSame([], $form->validation($data + ['timeuntil' => usergetmidnight(time())], []));
        $this->assertSame([], $form->validation($data + ['timeuntil' => 0], []));
    }

    /**
     * The usage records of a deleted user are deleted, and only theirs.
     */
    public function test_deleted_user_usage(): void {
        global $DB;
        $users = [$this->getDataGenerator()->create_user(), $this->getDataGenerator()->create_user()];
        foreach ($users as $user) {
            $DB->insert_record('local_alertatemprana_usage', (object) ['userid' => $user->id, 'courseid' => 0,
                'page' => 'overview', 'day' => 1, 'hits' => 1, 'timemodified' => 1]);
        }
        delete_user($users[0]);
        $this->assertSame([(int) $users[1]->id], array_map('intval', $DB->get_fieldset('local_alertatemprana_usage', 'userid')));
    }
}
