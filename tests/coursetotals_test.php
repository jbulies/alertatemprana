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

use local_alertatemprana\local\coursetotals;

/**
 * Course total: read as the gradebook shows it (over what has been graded until today).
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\coursetotals
 */
#[\PHPUnit\Framework\Attributes\CoversClass(coursetotals::class)]
final class coursetotals_test extends \advanced_testcase {
    /**
     * Course with "Natural" aggregation (the default) and two assessments of 10 points.
     *
     * @return array [course, a (only the first graded, 4 of 10), b (9 and 8)]
     */
    private function setup_course(): array {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $a = $gen->create_and_enrol($course, 'student');
        $b = $gen->create_and_enrol($course, 'student');
        $i1 = new \grade_item($gen->create_grade_item(['courseid' => $course->id, 'grademax' => 10]), false);
        $i2 = new \grade_item($gen->create_grade_item(['courseid' => $course->id, 'grademax' => 10]), false);
        $i1->update_final_grade($a->id, 4, 'test');
        $i1->update_final_grade($b->id, 9, 'test');
        $i2->update_final_grade($b->id, 8, 'test');
        grade_regrade_final_grades($course->id);
        return [$course, $a, $b];
    }

    /**
     * The percentage is over what has been graded for each student, not over the maximum of the course.
     */
    public function test_natural_over_graded(): void {
        $this->resetAfterTest();
        [$course, $a, $b] = $this->setup_course();
        $t = coursetotals::bulk($course->id, [$a->id, $b->id], 60);
        // Over the maximum of the course (20) it would be 20 %; over what was graded (10), 40 %.
        $this->assertEqualsWithDelta(40, $t[$a->id]['pct'], 0.01);
        $this->assertTrue($t[$a->id]['failing']);
        $this->assertFalse($t[$a->id]['final']);
        $this->assertEqualsWithDelta(85, $t[$b->id]['pct'], 0.01);
        $this->assertFalse($t[$b->id]['failing']);
        $this->assertSame(get_string('total_pct', 'local_alertatemprana', 40), $t[$a->id]['text']);
    }

    /**
     * The "grade to pass" of the total prevails over the percentage of the plugin.
     */
    public function test_gradepass(): void {
        $this->resetAfterTest();
        [$course, $a] = $this->setup_course();
        $item = \grade_item::fetch_course_item($course->id);
        $item->gradepass = 7;
        $item->update();
        // 7 of 20 = 35 %: the 40 % of student A already passes, even if the plugin asks for 60 %.
        $t = coursetotals::bulk($course->id, [$a->id], 60);
        $this->assertEqualsWithDelta(35, $t[$a->id]['passpct'], 0.01);
        $this->assertFalse($t[$a->id]['failing']);
    }

    /**
     * A hidden total is not taken into account (the student cannot see it yet).
     */
    public function test_hidden_total(): void {
        $this->resetAfterTest();
        [$course, $a] = $this->setup_course();
        $item = \grade_item::fetch_course_item($course->id);
        $item->set_hidden(1);
        $this->assertSame([], coursetotals::bulk($course->id, [$a->id], 60));
    }

    /**
     * A total pending recalculation is not used: the stored one may be old.
     */
    public function test_needsupdate(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $a] = $this->setup_course();
        $item = \grade_item::fetch_course_item($course->id);
        $DB->set_field('grade_items', 'needsupdate', 1, ['id' => $item->id]);
        $this->assertSame([], coursetotals::bulk($course->id, [$a->id], 60));
    }

    /**
     * Whoever has a hidden grade has no total (they do not see it as stored), except for the teacher's final grade.
     */
    public function test_hidden_grade(): void {
        $this->resetAfterTest();
        [$course, $a, $b] = $this->setup_course();
        $items = \grade_item::fetch_all(['courseid' => $course->id, 'itemtype' => 'manual']);
        $first = reset($items);
        $grade = \grade_grade::fetch(['itemid' => $first->id, 'userid' => $a->id]);
        $grade->set_hidden(1);
        $info = null;
        $t = coursetotals::bulk($course->id, [$a->id, $b->id], 60, $info);
        $this->assertArrayNotHasKey($a->id, $t);
        $this->assertArrayHasKey($b->id, $t);
        // It says how many were left without total.
        $this->assertSame(['pending' => '', 'hidden' => 1, 'nopass' => false], $info);
        // If the course shows the real total (with the hidden grades), that is the one the student sees: it counts.
        grade_set_setting($course->id, 'report_user_showtotalsifcontainhidden', GRADE_REPORT_SHOW_REAL_TOTAL_IF_CONTAINS_HIDDEN);
        $this->assertArrayHasKey($a->id, coursetotals::bulk($course->id, [$a->id], 60));
        grade_set_setting($course->id, 'report_user_showtotalsifcontainhidden', GRADE_REPORT_HIDE_TOTAL_IF_CONTAINS_HIDDEN);
        \grade_item::fetch_course_item($course->id)->update_final_grade($a->id, 5, 'test');
        $this->assertTrue(coursetotals::bulk($course->id, [$a->id], 60)[$a->id]['final']);
    }

    /**
     * A gradebook Moodle cannot recalculate (formula with an item that does not exist): the task remembers it, the screen
     * says "error" instead of "pending", and it is forgotten when the gradebook is fine again.
     */
    public function test_regrade_error(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $a] = $this->setup_course();
        $this->assertSame(['done' => false, 'errors' => []], coursetotals::regrade_if_needed($course->id));
        $calc = new \grade_item($this->getDataGenerator()->create_grade_item(['courseid' => $course->id]), false);
        $DB->set_field('grade_items', 'calculation', '=##gi999999##', ['id' => $calc->id]);
        $DB->set_field('grade_items', 'needsupdate', 1, ['courseid' => $course->id]);
        $r = coursetotals::regrade_if_needed($course->id);
        $this->assertTrue($r['done']);
        $this->assertNotEmpty($r['errors']);
        $this->assertTrue(coursetotals::regrade_failed($course->id));
        $info = null;
        $this->assertSame([], coursetotals::bulk($course->id, [$a->id], 60, $info));
        $this->assertSame('error', $info['pending']);
        // With the gradebook corrected, the next night recalculates it and the error is forgotten.
        $DB->set_field('grade_items', 'calculation', null, ['id' => $calc->id]);
        $DB->set_field('grade_items', 'needsupdate', 1, ['courseid' => $course->id]);
        $this->assertSame([], coursetotals::regrade_if_needed($course->id)['errors']);
        $this->assertFalse(coursetotals::regrade_failed($course->id));
    }

    /**
     * The final grade the teacher sets by hand in the total is marked as final.
     */
    public function test_final_grade(): void {
        $this->resetAfterTest();
        [$course, , $b] = $this->setup_course();
        $item = \grade_item::fetch_course_item($course->id);
        $item->update_final_grade($b->id, 5, 'test');
        $t = coursetotals::bulk($course->id, [$b->id], 60);
        $this->assertTrue($t[$b->id]['final']);
        $this->assertTrue($t[$b->id]['failing']);
    }

    /**
     * Summary for the snapshot: failed assessments and failing total (only with 2 graded assessments).
     */
    public function test_failed_summary(): void {
        $this->resetAfterTest();
        [$course, $a, $b] = $this->setup_course();
        $data = \local_alertatemprana\local\calculator::get_course_result(get_course($course->id), true);
        $s = coursetotals::failed_summary($course->id, $data, [$a->id, $b->id], 60);
        // The whole final grade is shown without decimals.
        $five = (object) ['grademin' => 0, 'grademax' => 5];
        $this->assertStringContainsString(format_float(3, 0) . ' ', coursetotals::text(60, $five, true));
        $this->assertStringContainsString(format_float(3, 1), coursetotals::text(60, $five));
        // A: one assessment (4 of 10) failed; with only one, no total.
        $this->assertSame(['failedevals' => 1, 'totalfailing' => null], $s[$a->id]);
        // B: 9 y 8, aprobado.
        $this->assertSame(['failedevals' => 0, 'totalfailing' => 0], $s[$b->id]);
    }

    /**
     * With a short total (such as 0 to 5) it is shown in its scale; otherwise, as a percentage.
     */
    public function test_text(): void {
        $this->resetAfterTest();
        $five = (object) ['grademin' => 0, 'grademax' => 5];
        $expected = get_string('total_scale', 'local_alertatemprana', (object) ['value' => format_float(2.6, 1),
            'max' => format_float(5, 0)]);
        $this->assertSame($expected, coursetotals::text(52, $five));
        $hundred = (object) ['grademin' => 0, 'grademax' => 100];
        $this->assertSame(get_string('total_pct', 'local_alertatemprana', 52), coursetotals::text(52, $hundred));
    }

    /**
     * 2 to 5 scale without "Grade to pass" in the total: that of the assessments (3) is taken, not 60 % of the
     * range (3.8). If the assessments do not match, the total is not used; if the total has it, its own prevails.
     */
    public function test_pass_on_two_to_five_scale(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $a = $gen->create_and_enrol($course, 'student');
        $b = $gen->create_and_enrol($course, 'student');
        $cat = \grade_category::fetch_course_category($course->id);
        $cat->aggregation = GRADE_AGGREGATE_MEAN;
        $cat->update();
        $items = [];
        foreach ([1, 2] as $n) {
            $items[] = new \grade_item($gen->create_grade_item(['courseid' => $course->id, 'itemname' => 'Seminario ' . $n,
                'grademin' => 2, 'grademax' => 5, 'gradepass' => 3]), false);
        }
        $total = \grade_item::fetch_course_item($course->id);
        $total->grademin = 2;
        $total->grademax = 5;
        $total->update();
        // A: 3 and 3 (passes with 3.0); B: 2 and 3 (2.5, fails).
        $items[0]->update_final_grade($a->id, 3, 'test');
        $items[1]->update_final_grade($a->id, 3, 'test');
        $items[0]->update_final_grade($b->id, 2, 'test');
        $items[1]->update_final_grade($b->id, 3, 'test');
        grade_regrade_final_grades($course->id);

        $t = coursetotals::bulk($course->id, [$a->id, $b->id], 60, $info);
        $this->assertFalse($info['nopass']);
        $this->assertFalse($t[$a->id]['failing']);
        $this->assertTrue($t[$b->id]['failing']);
        $this->assertSame(format_float(3, 1), $t[$a->id]['passtext']);

        // The assessments do not match in the pass mark: it is not known, and the total is not used (neither passed nor failed).
        $items[1]->gradepass = 4;
        $items[1]->update();
        grade_regrade_final_grades($course->id);
        $this->assertNull(coursetotals::deduced_pass($course->id, 2, 5));
        $this->assertSame([], coursetotals::bulk($course->id, [$a->id, $b->id], 60, $info));
        $this->assertTrue($info['nopass']);

        // With "Grade to pass" in the total, its own prevails.
        $total = \grade_item::fetch_course_item($course->id);
        $total->gradepass = 3;
        $total->update();
        $t = coursetotals::bulk($course->id, [$a->id, $b->id], 60, $info);
        $this->assertFalse($t[$a->id]['failing']);
        $this->assertTrue($t[$b->id]['failing']);
    }
}
