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
use local_alertatemprana\local\guides;
use local_alertatemprana\local\snapshots;

/**
 * Rules that depend on the group: assessment "applied" per group, exempt grades, tutor of the course group,
 * container cohorts and optional daily notification to the tutor.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\calculator
 * @covers     \local_alertatemprana\local\guides
 * @covers     \local_alertatemprana\local\snapshots
 */
#[\PHPUnit\Framework\Attributes\CoversClass(calculator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(guides::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(snapshots::class)]
final class brigade_rules_test extends \advanced_testcase {
    /** @var \stdClass Category of the year. */
    private $year;
    /** @var \stdClass Course of the year. */
    private $course;
    /** @var int Cohorte Brigada A. */
    private $ba;
    /** @var int Cohorte Brigada B. */
    private $bb;
    /** @var \stdClass[] Estudiantes: a1, a2, a3 (brigada A) y b1, b2 (brigada B). */
    private $s = [];

    /**
     * Running course with two groups (3 and 2 students).
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/cohort/lib.php');
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $prop = new \ReflectionProperty(config::class, 'loaded');
        $prop->setValue(null, []);
        brigades::reset();
        $this->setAdminUser();
        $now = time();
        $gen = $this->getDataGenerator();
        $this->year = $gen->create_category(['name' => 'Primer Año']);
        $ctx = \context_coursecat::instance($this->year->id);
        $this->ba = (int) $gen->create_cohort(['name' => 'Brigada A', 'contextid' => $ctx->id])->id;
        $this->bb = (int) $gen->create_cohort(['name' => 'Brigada B', 'contextid' => $ctx->id])->id;
        $this->course = $gen->create_course(['category' => $this->year->id, 'startdate' => $now - 60 * DAYSECS,
            'enddate' => $now + 60 * DAYSECS]);
        foreach (['a1' => $this->ba, 'a2' => $this->ba, 'a3' => $this->ba, 'b1' => $this->bb, 'b2' => $this->bb] as $k => $c) {
            $this->s[$k] = $gen->create_user(['firstname' => 'Student', 'lastname' => strtoupper($k)]);
            cohort_add_member($c, $this->s[$k]->id);
            $gen->enrol_user($this->s[$k]->id, $this->course->id, 'student', 'manual', $now - 60 * DAYSECS);
        }
    }

    /**
     * Status of an assessment for a student.
     *
     * @param \grade_item $item
     * @param string $key
     * @return string
     */
    private function state(\grade_item $item, string $key): string {
        $data = calculator::compute($this->course, config::get((int) $this->course->id));
        return $data['users'][(int) $this->s[$key]->id]['items']['g' . $item->id]['state'];
    }

    /**
     * Grading one group first does not leave the other "without result"; inside the group it does count.
     * An exempt grade does not count as "without result".
     */
    public function test_applied_by_brigade_and_exempt(): void {
        global $DB;
        $gi = $this->getDataGenerator()->create_grade_item(['courseid' => $this->course->id, 'itemtype' => 'manual',
            'itemname' => 'Seminario', 'grademax' => 100, 'gradepass' => 60]);
        $item = \grade_item::fetch(['id' => $gi->id]);
        // 2 of 3 in group A (67 %), 0 in B; in the whole course, 2 of 5 (40 %).
        $item->update_final_grade($this->s['a1']->id, 80, 'test');
        $item->update_final_grade($this->s['a2']->id, 70, 'test');
        $this->assertSame('missing', $this->state($item, 'a3'));
        $this->assertSame('pending', $this->state($item, 'b1'));

        // Exempt grade of a3: it no longer counts as "without result".
        $item->update_final_grade($this->s['a3']->id, 50, 'test');
        $DB->set_field('grade_grades', 'excluded', time(), ['itemid' => $item->id, 'userid' => $this->s['a3']->id]);
        $this->assertSame('pending', $this->state($item, 'a3'));
    }

    /**
     * The tutor shown is the one of the student's group in that course, not the one of a cohort of another year.
     */
    public function test_guide_of_course_brigade(): void {
        $gen = $this->getDataGenerator();
        $now = time();
        $ga = $gen->create_user(['firstname' => 'Guía', 'lastname' => 'A']);
        guides::assign(guides::ROLE_GUIDE, $this->ba, (int) $ga->id, $now - DAYSECS, 0, false);
        $fourth = $gen->create_category(['name' => 'Cuarto Año']);
        $g1 = (int) $gen->create_cohort(['name' => '4to - G1', 'contextid' => \context_coursecat::instance($fourth->id)->id])->id;
        $uid = (int) $this->s['a1']->id;
        cohort_add_member($g1, $uid);
        $g4 = $gen->create_user(['firstname' => 'Guía', 'lastname' => 'Cuarto']);
        guides::assign(guides::ROLE_GUIDE, $g1, (int) $g4->id, $now - DAYSECS, 0, false);
        brigades::reset();
        $this->assertSame(fullname($ga), guides::guides_in_course((int) $this->course->id, [$uid])[$uid]);
        $this->assertStringContainsString(fullname($g4), guides::guides_of([$uid])[$uid]);
    }

    /**
     * A cohort with the whole year (all its members are in a smaller one) is not a group.
     */
    public function test_container_cohort_is_not_a_brigade(): void {
        $all = (int) $this->getDataGenerator()->create_cohort(['name' => 'Primer Año completo',
            'contextid' => \context_coursecat::instance($this->year->id)->id])->id;
        foreach ($this->s as $user) {
            cohort_add_member($all, $user->id);
        }
        $this->assertSame([$all => true], guides::container_cohorts((int) $this->year->id));
        $this->assertEqualsCanonicalizing([$this->ba, $this->bb], array_keys(guides::brigade_cohorts((int) $this->year->id)));
    }

    /**
     * Daily notification to the tutor: only the students of their group who move to high risk.
     */
    public function test_daily_notice_to_guide(): void {
        $this->preventResetByRollback();
        $ga = $this->getDataGenerator()->create_user();
        guides::assign(guides::ROLE_GUIDE, $this->ba, (int) $ga->id, time() - DAYSECS, 0, false);
        $data = calculator::compute($this->course, config::get((int) $this->course->id));
        $newreds = [(int) $this->s['a1']->id => $data['users'][(int) $this->s['a1']->id],
            (int) $this->s['b1']->id => $data['users'][(int) $this->s['b1']->id]];
        $sink = $this->redirectMessages();
        $sent = snapshots::notify_guides($this->course, config::get((int) $this->course->id), $newreds, $data['students']);
        $this->assertSame(1, $sent);
        $messages = $sink->get_messages();
        $this->assertSame((int) $ga->id, (int) $messages[0]->useridto);
        $this->assertSame('guiderisk', $messages[0]->eventtype);
        $this->assertStringContainsString(fullname($this->s['a1']), $messages[0]->fullmessage);
        $this->assertStringNotContainsString(fullname($this->s['b1']), $messages[0]->fullmessage);
        $sink->close();
    }
}
