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
use local_alertatemprana\local\expedientes;

/**
 * Groups taken from the cohorts of the course category or from the course groups.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\brigades
 */
#[\PHPUnit\Framework\Attributes\CoversClass(brigades::class)]
final class brigades_test extends \advanced_testcase {
    /** @var \stdClass Category of the year (it has the cohorts). */
    private $year;
    /** @var \stdClass Course inside a subcategory (semester) of the year. */
    private $course;
    /** @var \stdClass[] Estudiantes. */
    private $students = [];

    /**
     * Year with two groups and a course in the semester subcategory.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        brigades::reset();
        $gen = $this->getDataGenerator();
        $this->year = $gen->create_category(['name' => 'Primer Año']);
        $semester = $gen->create_category(['name' => 'Primer semestre', 'parent' => $this->year->id]);
        $this->course = $gen->create_course(['category' => $semester->id]);
        for ($i = 0; $i < 4; $i++) {
            $this->students[$i] = $gen->create_user();
            $gen->enrol_user($this->students[$i]->id, $this->course->id, 'student');
        }
        $b11 = $this->cohort('Brigada 1.1', $this->year->id);
        $b12 = $this->cohort('Brigada 1.2', $this->year->id);
        cohort_add_member($b11, $this->students[0]->id);
        cohort_add_member($b11, $this->students[1]->id);
        cohort_add_member($b12, $this->students[2]->id);
        // A site cohort never counts.
        $site = $this->cohort('Becados', 0);
        cohort_add_member($site, $this->students[0]->id);
    }

    /**
     * Creates a cohort in a category (0 = site).
     *
     * @param string $name
     * @param int $categoryid
     * @return int
     */
    private function cohort(string $name, int $categoryid): int {
        $context = $categoryid ? \context_coursecat::instance($categoryid) : \context_system::instance();
        return (int) $this->getDataGenerator()->create_cohort(['name' => $name, 'contextid' => $context->id])->id;
    }

    /**
     * The semester course uses the cohorts of the year; the site ones do not count; whoever is in none is left without group.
     */
    public function test_course_in_subcategory_uses_year_cohorts(): void {
        $this->assertTrue(brigades::uses_cohorts((int) $this->course->id));
        $labels = brigades::labels((int) $this->course->id);
        $this->assertSame(['Brigada 1.1'], $labels[$this->students[0]->id]);
        $this->assertSame(['Brigada 1.2'], $labels[$this->students[2]->id]);
        $this->assertArrayNotHasKey($this->students[3]->id, $labels);
        $data = brigades::resolve((int) $this->course->id);
        $this->assertSame(['Brigada 1.1', 'Brigada 1.2'], array_values($data['names']));
        $this->assertEqualsCanonicalizing(
            [(int) $this->students[0]->id, (int) $this->students[1]->id],
            brigades::members((int) $this->course->id, (int) array_search('Brigada 1.1', $data['names']))
        );
    }

    /**
     * A cohort of the whole year in the same category does not hide the group: the smallest wins and no error is reported.
     */
    public function test_year_cohort_in_same_category(): void {
        $all = $this->cohort('Primer Año', $this->year->id);
        foreach ($this->students as $s) {
            cohort_add_member($all, $s->id);
        }
        brigades::reset();
        $labels = brigades::labels((int) $this->course->id);
        $this->assertSame(['Brigada 1.1'], $labels[$this->students[0]->id]);
        $this->assertSame(['Primer Año'], $labels[$this->students[3]->id]);
        $this->assertSame([], brigades::in_several((int) $this->course->id));
    }

    /**
     * A student in two groups that do not contain each other is reported.
     */
    public function test_student_in_two_brigades_is_reported(): void {
        $b12 = (int) array_search('Brigada 1.2', brigades::resolve((int) $this->course->id)['names']);
        cohort_add_member($b12, $this->students[0]->id);
        brigades::reset();
        $this->assertSame([(int) $this->students[0]->id], brigades::in_several((int) $this->course->id));
    }

    /**
     * Renaming the cohort is seen at once, but the risk file keeps the group it had when opened.
     */
    public function test_rename_is_live_and_expediente_keeps_name(): void {
        global $DB;
        $this->setAdminUser();
        $uid = (int) $this->students[0]->id;
        expedientes::save((int) $this->course->id, $uid, []);
        $cohortid = (int) array_search('Brigada 1.1', brigades::resolve((int) $this->course->id)['names']);
        $DB->set_field('cohort', 'name', 'Brigada 2.1', ['id' => $cohortid]);
        brigades::reset();
        $this->assertSame('Brigada 2.1', brigades::label((int) $this->course->id, $uid));
        $this->assertSame('Brigada 1.1', expedientes::get((int) $this->course->id, $uid)->brigade);
    }

    /**
     * Without cohorts in the category the course groups are used; with the "only groups" setting, even if there are cohorts.
     */
    public function test_falls_back_to_course_groups(): void {
        $gen = $this->getDataGenerator();
        $other = $gen->create_course(['category' => $gen->create_category()->id]);
        $gen->enrol_user($this->students[0]->id, $other->id, 'student');
        $group = $gen->create_group(['courseid' => $other->id, 'name' => 'Grupo A']);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $this->students[0]->id]);
        $this->assertFalse(brigades::uses_cohorts((int) $other->id));
        $this->assertSame('Grupo A', brigades::label((int) $other->id, (int) $this->students[0]->id));

        $cgroup = $gen->create_group(['courseid' => $this->course->id, 'name' => 'Grupo B']);
        $gen->create_group_member(['groupid' => $cgroup->id, 'userid' => $this->students[0]->id]);
        set_config('groupsource', 'groups', 'local_alertatemprana');
        brigades::reset();
        $this->assertFalse(brigades::uses_cohorts((int) $this->course->id));
        $this->assertSame('Grupo B', brigades::label((int) $this->course->id, (int) $this->students[0]->id));
    }
}
