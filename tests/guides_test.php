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
use local_alertatemprana\local\gradeview;
use local_alertatemprana\local\guides;

/**
 * Class tutors and year coordinators: whom they see, for how long and which grades.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\guides
 * @covers     \local_alertatemprana\local\gradeview
 */
#[\PHPUnit\Framework\Attributes\CoversClass(guides::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(gradeview::class)]
final class guides_test extends \advanced_testcase {
    /** @var \stdClass Category of the year. */
    private $year;
    /** @var int Cohorte Brigada 1.1. */
    private $b11;
    /** @var int Cohorte Brigada 1.2. */
    private $b12;
    /** @var \stdClass Student of 1.1. */
    private $s1;
    /** @var \stdClass Student of 1.2. */
    private $s2;
    /** @var \stdClass Class tutor. */
    private $guide;

    /**
     * Year with two cohorts, a student in each one and a teacher.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $this->year = $gen->create_category(['name' => 'Primer Año']);
        $ctx = \context_coursecat::instance($this->year->id);
        $this->b11 = (int) $gen->create_cohort(['name' => 'Brigada 1.1', 'contextid' => $ctx->id])->id;
        $this->b12 = (int) $gen->create_cohort(['name' => 'Brigada 1.2', 'contextid' => $ctx->id])->id;
        $this->s1 = $gen->create_user();
        $this->s2 = $gen->create_user();
        cohort_add_member($this->b11, $this->s1->id);
        cohort_add_member($this->b12, $this->s2->id);
        $this->guide = $gen->create_user();
    }

    /**
     * The tutor sees only their cohort; the year coordinator, all those of their category.
     */
    public function test_guide_sees_cohort_and_coordinator_sees_category(): void {
        $now = time();
        guides::assign(guides::ROLE_GUIDE, $this->b11, (int) $this->guide->id, $now - DAYSECS, 0, false);
        $this->assertTrue(guides::can_view_student((int) $this->guide->id, (int) $this->s1->id));
        $this->assertFalse(guides::can_view_student((int) $this->guide->id, (int) $this->s2->id));

        $coord = $this->getDataGenerator()->create_user();
        guides::assign(guides::ROLE_COORDINATOR, (int) $this->year->id, (int) $coord->id, $now - DAYSECS, 0, false);
        $this->assertTrue(guides::can_view_student((int) $coord->id, (int) $this->s1->id));
        $this->assertTrue(guides::can_view_student((int) $coord->id, (int) $this->s2->id));
    }

    /**
     * Access starts at its date and ends after the margin of days; managing ends the same day.
     */
    public function test_period_and_grace(): void {
        set_config('guidegrace', 15, 'local_alertatemprana');
        $now = time();
        $uid = (int) $this->guide->id;
        $future = guides::assign(guides::ROLE_GUIDE, $this->b11, $uid, $now + DAYSECS, 0, false);
        $this->assertFalse(guides::can_view_student($uid, (int) $this->s1->id));
        guides::finish($future, $now + 2 * DAYSECS);

        $id = guides::assign(guides::ROLE_GUIDE, $this->b11, $uid, $now - 30 * DAYSECS, $now - 5 * DAYSECS, false);
        $this->assertTrue(guides::can_view_student($uid, (int) $this->s1->id));
        $this->assertCount(0, guides::active($uid, false));

        global $DB;
        $DB->set_field('local_alertatemprana_guide', 'timeend', $now - 20 * DAYSECS, ['id' => $id]);
        $this->assertFalse(guides::can_view_student($uid, (int) $this->s1->id));
    }

    /**
     * Appointing a new tutor with "Replace" ends the appointment of the previous one, which stays in the history.
     */
    public function test_replace_keeps_history(): void {
        $now = time();
        $old = guides::assign(guides::ROLE_GUIDE, $this->b11, (int) $this->guide->id, $now - 90 * DAYSECS, 0, false);
        $new = $this->getDataGenerator()->create_user();
        guides::assign(guides::ROLE_GUIDE, $this->b11, (int) $new->id, $now, 0, true);
        $all = guides::for_category((int) $this->year->id);
        $this->assertCount(2, $all);
        $this->assertGreaterThan(0, (int) $all[$old]->timeend);
        $this->assertSame(fullname($new), guides::guides_of([(int) $this->s1->id])[(int) $this->s1->id]);
    }

    /**
     * Appointing again whoever is already the current tutor of the cohort does not duplicate them (nor their tab): the end
     * date is updated. Duplicates from previous versions count only once.
     */
    public function test_assigning_same_person_twice_does_not_duplicate(): void {
        global $DB;
        $now = time();
        $uid = (int) $this->guide->id;
        $first = guides::assign(guides::ROLE_GUIDE, $this->b11, $uid, $now - DAYSECS, 0, false);
        $again = guides::assign(guides::ROLE_GUIDE, $this->b11, $uid, $now, $now + 30 * DAYSECS, false);
        $this->assertSame($first, $again);
        $this->assertSame(1, $DB->count_records(guides::TABLE, ['userid' => $uid]));
        $this->assertSame($now + 30 * DAYSECS, (int) $DB->get_field(guides::TABLE, 'timeend', ['id' => $first]));
        // Duplicate created directly (as previous versions did): a single active appointment.
        $dup = $DB->get_record(guides::TABLE, ['id' => $first]);
        unset($dup->id);
        $DB->insert_record(guides::TABLE, $dup);
        $this->assertCount(1, guides::active($uid));
    }

    /**
     * The year coordinator manages the tutors of their category and of no other.
     */
    public function test_coordinator_manages_only_own_category(): void {
        $now = time();
        $coord = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_category();
        guides::assign(guides::ROLE_COORDINATOR, (int) $this->year->id, (int) $coord->id, $now - DAYSECS, 0, false);
        $this->setUser($coord);
        $this->assertTrue(guides::can_manage_category((int) $this->year->id));
        $this->assertFalse(guides::can_manage_category((int) $other->id));
        $this->assertFalse(guides::can_manage_all());
    }

    /**
     * The search box finds any active user for whoever can appoint, and refuses the others.
     */
    public function test_user_search_only_for_who_can_assign(): void {
        $gen = $this->getDataGenerator();
        $target = $gen->create_user(['firstname' => 'Zoraida', 'lastname' => 'Buscable']);
        $result = \local_alertatemprana\external\search_users::execute('Zorai');
        $this->assertSame([(int) $target->id], array_column($result['users'], 'id'));
        $this->assertSame([], \local_alertatemprana\external\search_users::execute('Z')['users']);

        $coord = $gen->create_user();
        guides::assign(guides::ROLE_COORDINATOR, (int) $this->year->id, (int) $coord->id, time() - DAYSECS, 0, false);
        $this->setUser($coord);
        $this->assertCount(1, \local_alertatemprana\external\search_users::execute('Buscable')['users']);

        guides::assign(guides::ROLE_GUIDE, $this->b11, (int) $this->guide->id, time() - DAYSECS, 0, false);
        $this->setUser($this->guide);
        $this->expectException(\required_capability_exception::class);
        \local_alertatemprana\external\search_users::execute('Buscable');
    }

    /**
     * With "the tutor only sees the level", whoever sees all the courses (the management) still sees what was failed;
     * the tutor does not.
     */
    public function test_grades_mode_for_user(): void {
        set_config('guidegrades', 'levels', 'local_alertatemprana');
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame('levels', guides::grades_mode_for_user());
        $this->setAdminUser();
        $this->assertSame('failed', guides::grades_mode_for_user());
        $this->assertSame('levels', guides::grades_mode());
        set_config('guidegrades', 'all', 'local_alertatemprana');
        $this->assertSame('all', guides::grades_mode_for_user());
    }

    /**
     * The tutor only sees the assessments the student can already see: a hidden grade does not appear.
     */
    public function test_hidden_grades_are_not_shown(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $gen = $this->getDataGenerator();
        $now = time();
        $course = $gen->create_course(['category' => $this->year->id, 'startdate' => $now - 60 * DAYSECS,
            'enddate' => $now + 60 * DAYSECS]);
        $gen->enrol_user($this->s1->id, $course->id, 'student');
        $items = [];
        foreach (['Seminario 1', 'Seminario 2'] as $name) {
            $gi = $gen->create_grade_item(['courseid' => $course->id, 'itemtype' => 'manual', 'itemname' => $name,
                'grademax' => 100, 'gradepass' => 60]);
            $items[$name] = \grade_item::fetch(['id' => $gi->id]);
            $items[$name]->update_final_grade($this->s1->id, 20, 'test');
        }
        $items['Seminario 2']->set_hidden(1);
        $data = calculator::compute($course, \local_alertatemprana\local\config::get((int) $course->id));
        $names = array_column(gradeview::evaluations((int) $course->id, $data, (int) $this->s1->id, true), 'name');
        $this->assertSame(['Seminario 1'], $names);
    }
}
