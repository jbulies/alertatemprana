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

use local_alertatemprana\external\save_item_scores;
use local_alertatemprana\local\qexam;

/**
 * Grades per question: configuration, validation, saving, permissions, analysis and cleanup.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\qexam
 * @covers     \local_alertatemprana\external\save_item_scores
 */
#[\PHPUnit\Framework\Attributes\CoversClass(qexam::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(save_item_scores::class)]
final class qexam_test extends \advanced_testcase {
    /**
     * Course with a teacher, a non-editing teacher, six students and a manual grade item from 0 to 5.
     *
     * @return array [course, item, teacher, noeditor, students]
     */
    private function setup_course(): array {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $noeditor = $gen->create_and_enrol($course, 'teacher');
        $students = [];
        foreach (range(1, 6) as $i) {
            $students[] = $gen->create_and_enrol($course, 'student');
        }
        $item = new \grade_item(['courseid' => $course->id, 'itemtype' => 'manual', 'itemname' => 'Examen final',
            'gradetype' => GRADE_TYPE_VALUE, 'grademax' => 5, 'grademin' => 0, 'gradepass' => 3], false);
        $item->insert('manual');
        return [$course, $item, $teacher, $noeditor, $students];
    }

    /**
     * Configure, change scale and reduce questions.
     */
    public function test_configure(): void {
        $this->resetAfterTest();
        [$course, $item, $teacher, , $students] = $this->setup_course();
        $this->setUser($teacher);
        $exam = qexam::configure($course->id, $item->id, qexam::POINTS, 3, [1 => 10, 2 => 10, 3 => 5], [1 => 'Uno']);
        $this->assertSame(3, count($exam->questions));
        $this->assertSame('Uno', $exam->questions[1]->name);
        $this->assertSame([0.0, 5.0], qexam::range($exam, 3));
        $allowed = [$students[0]->id => true];
        qexam::save_scores($exam, [
            ['userid' => $students[0]->id, 'qnum' => 1, 'value' => '8'],
            ['userid' => $students[0]->id, 'qnum' => 3, 'value' => '4,5'],
        ], $allowed);
        $this->assertSame([1 => 8.0, 3 => 4.5], qexam::scores((int) $exam->id)[$students[0]->id]);

        // With the 2 to 5 scale, out-of-range grades (8) are deleted; with 2 questions, also that of question 3.
        $exam = qexam::configure($course->id, $item->id, qexam::GRADES, 2, [], []);
        $this->assertSame(2, count($exam->questions));
        $this->assertSame([], qexam::scores((int) $exam->id));
        $this->expectException(\invalid_parameter_exception::class);
        qexam::configure($course->id, $item->id, qexam::GRADES, 1, [], []);
    }

    /**
     * What is accepted in a cell.
     */
    public function test_parse_value(): void {
        $this->resetAfterTest();
        [$course, $item, $teacher] = $this->setup_course();
        $this->setUser($teacher);
        $grades = qexam::configure($course->id, $item->id, qexam::GRADES, 3, [], []);
        $this->assertSame([true, 4.0, ''], qexam::parse_value($grades, 1, '4'));
        $this->assertSame([true, null, ''], qexam::parse_value($grades, 1, ' '));
        $this->assertFalse(qexam::parse_value($grades, 1, '4,5')[0]);
        $this->assertFalse(qexam::parse_value($grades, 1, '6')[0]);
        $this->assertFalse(qexam::parse_value($grades, 1, '1')[0]);
        $this->assertFalse(qexam::parse_value($grades, 1, 'x')[0]);
        $this->assertSame('qs_err_question', qexam::parse_value($grades, 4, '4')[2]);
        $points = qexam::configure($course->id, $item->id, qexam::POINTS, 3, [1 => 10, 2 => 10, 3 => 10], []);
        $this->assertSame([true, 7.5, ''], qexam::parse_value($points, 2, '7,5'));
        $this->assertSame([true, 0.0, ''], qexam::parse_value($points, 2, '0'));
        $this->assertSame('qs_err_range', qexam::parse_value($points, 2, '11')[2]);
        $this->assertSame('qs_err_number', qexam::parse_value($points, 2, '-1')[2]);
    }

    /**
     * The service: saves, deletes, rejects what is not valid and whoever does not edit the gradebook.
     */
    public function test_external_save(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $item, $teacher, $noeditor, $students] = $this->setup_course();
        $this->setUser($teacher);
        qexam::configure($course->id, $item->id, qexam::GRADES, 3, [], []);
        $outsider = $this->getDataGenerator()->create_user();
        $res = save_item_scores::execute($course->id, $item->id, [
            ['userid' => $students[0]->id, 'qnum' => 1, 'value' => '5'],
            ['userid' => $students[0]->id, 'qnum' => 2, 'value' => '7'],
            ['userid' => $outsider->id, 'qnum' => 1, 'value' => '5'],
        ]);
        $res = \core_external\external_api::clean_returnvalue(save_item_scores::execute_returns(), $res);
        $this->assertSame(1, $res['saved']);
        $this->assertCount(2, $res['errors']);
        $this->assertSame(1, $DB->count_records('local_alertatemprana_qscore'));
        // Corregir y borrar.
        save_item_scores::execute($course->id, $item->id, [['userid' => $students[0]->id, 'qnum' => 1, 'value' => '4']]);
        $this->assertEquals(4, $DB->get_field('local_alertatemprana_qscore', 'score', ['userid' => $students[0]->id]));
        save_item_scores::execute($course->id, $item->id, [['userid' => $students[0]->id, 'qnum' => 1, 'value' => '']]);
        $this->assertSame(0, $DB->count_records('local_alertatemprana_qscore'));

        // The non-editing teacher cannot.
        $this->setUser($noeditor);
        $this->expectException(\required_capability_exception::class);
        save_item_scores::execute($course->id, $item->id, [['userid' => $students[0]->id, 'qnum' => 1, 'value' => '4']]);
    }

    /**
     * Data for the analysis and comparison with the gradebook according to the decision table.
     */
    public function test_data_and_analysis(): void {
        $this->resetAfterTest();
        [$course, $item, $teacher, , $students] = $this->setup_course();
        $this->setUser($teacher);
        $exam = qexam::configure($course->id, $item->id, qexam::GRADES, 3, [], []);
        $combos = [[5, 5, 4], [5, 4, 3], [4, 3, 3], [3, 3, 2], [4, 2, 2], [5, 5]];
        $changes = [];
        foreach ($combos as $i => $combo) {
            foreach ($combo as $q => $g) {
                $changes[] = ['userid' => $students[$i]->id, 'qnum' => $q + 1, 'value' => (string) $g];
            }
        }
        $ids = array_map(fn($u) => (int) $u->id, $students);
        qexam::save_scores($exam, $changes, array_fill_keys($ids, true));
        $data = qexam::data(\local_alertatemprana\local\itemanalysis::items($course->id)[$item->id], $ids, 0, 60);
        $this->assertSame('manual', $data['source']);
        $this->assertCount(5, $data['rows']);
        $this->assertSame([$students[5]->id => 2], $data['partial']);
        $this->assertSame([1 => 3.0, 2 => 3.0, 3 => 3.0], $data['pass']);

        // The gradebook says 5 for the first one (right), 5 for the second (the table gives 4) and 3 for the 4-2-2 one
        // (the table gives 2).
        $book = [$students[0]->id => 5, $students[1]->id => 5, $students[2]->id => 3, $students[4]->id => 3];
        $res = qexam::analysis($data, $book);
        $this->assertTrue($res['hastable']);
        $this->assertSame([(int) $students[1]->id, (int) $students[4]->id], array_keys($res['mismatch']));
        $this->assertSame([4], $res['mismatch'][$students[1]->id]['table']);
        // 3-3-2 is assessed by the teaching board and has no grade in the gradebook yet: pending, neither passed nor failed.
        // Passed: 5-5-4, 5-4-3 and 4-3-3.
        $this->assertSame(3, $res['approved']);
        $this->assertSame(3, $res['bytable']);
        $this->assertSame(['pass' => 0, 'fail' => 0, 'pending' => 1], $res['collective']);
        // 4-2-2 fails, but with 4-3-2 it would pass: one step from passing.
        $this->assertArrayHasKey($students[4]->id, $res['frontier']);
        $this->assertSame(5, $res['stats']['n']);

        // The board passes 3-3-2 (3 in the gradebook): it counts as passed and matches the table.
        $res = qexam::analysis($data, $book + [$students[3]->id => 3]);
        $this->assertSame(4, $res['approved']);
        $this->assertSame(['pass' => 1, 'fail' => 0, 'pending' => 0], $res['collective']);
        $this->assertArrayNotHasKey($students[3]->id, $res['mismatch']);
        // The board fails it (2 in the gradebook): it does not pass, and it is not a difference with the table either.
        $res = qexam::analysis($data, $book + [$students[3]->id => 2]);
        $this->assertSame(3, $res['approved']);
        $this->assertSame(['pass' => 0, 'fail' => 1, 'pending' => 0], $res['collective']);
        $this->assertArrayNotHasKey($students[3]->id, $res['mismatch']);
        // A 4 in the gradebook is not one of the possible grades (3 or 2): it is a difference.
        $res = qexam::analysis($data, $book + [$students[3]->id => 4]);
        $this->assertSame([3], $res['mismatch'][$students[3]->id]['table']);
    }

    /**
     * When the grade item, the course or a student is deleted, their grades per question are deleted; in a new
     * cycle the grades are deleted and the configuration stays.
     */
    public function test_cleanup(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $item, $teacher, , $students] = $this->setup_course();
        $this->setUser($teacher);
        $exam = qexam::configure($course->id, $item->id, qexam::GRADES, 3, [], []);
        $ids = array_map(fn($u) => (int) $u->id, $students);
        $save = fn() => qexam::save_scores($exam, [
            ['userid' => $ids[0], 'qnum' => 1, 'value' => '5'],
            ['userid' => $ids[1], 'qnum' => 1, 'value' => '4'],
        ], array_fill_keys($ids, true));
        $save();

        delete_user($students[0]);
        $this->assertSame(0, $DB->count_records('local_alertatemprana_qscore', ['userid' => $ids[0]]));
        $this->assertSame(1, $DB->count_records('local_alertatemprana_qscore'));

        \local_alertatemprana\local\cycle::purge((int) $course->id);
        $this->assertSame(0, $DB->count_records('local_alertatemprana_qscore'));
        $this->assertNotNull(qexam::get((int) $item->id));

        $save();
        $item->delete();
        $this->assertNull(qexam::get((int) $item->id));
        $this->assertSame(0, $DB->count_records('local_alertatemprana_qscore'));

        $item2 = new \grade_item(['courseid' => $course->id, 'itemtype' => 'manual', 'itemname' => 'Otro',
            'gradetype' => GRADE_TYPE_VALUE, 'grademax' => 5, 'grademin' => 0], false);
        $item2->insert('manual');
        qexam::configure($course->id, $item2->id, qexam::GRADES, 3, [], []);
        delete_course($course, false);
        $this->assertSame(0, $DB->count_records('local_alertatemprana_qexam'));
        $this->assertSame(0, $DB->count_records('local_alertatemprana_qquest'));
    }
}
