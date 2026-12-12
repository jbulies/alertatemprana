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

use local_alertatemprana\local\expedientes;
use local_alertatemprana\local\history;

/**
 * History of the student: it is stored when the course ends and before resetting or deleting it, and survives both.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\history
 */
#[\PHPUnit\Framework\Attributes\CoversClass(history::class)]
final class history_test extends \advanced_testcase {
    /**
     * Course ended 10 days ago, with two assessments of 10 points: A with 4 in both (failed) and a risk file; B with 9
     * and 8 (passed).
     *
     * @return array [course, a, b]
     */
    private function setup_course(): array {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        // The configuration of the courses stays in memory by id, and ids are repeated between tests.
        (new \ReflectionProperty(\local_alertatemprana\local\config::class, 'loaded'))->setValue(null, []);
        $gen = $this->getDataGenerator();
        $now = time();
        $course = $gen->create_course(['startdate' => $now - 120 * DAYSECS, 'enddate' => $now - 10 * DAYSECS,
            'shortname' => 'BIO-H', 'fullname' => 'Bioestadística (historial)']);
        // Enrolled since the start of the course (in an ended course the enrolments after its end do not count).
        $a = $gen->create_user();
        $b = $gen->create_user();
        foreach ([$a, $b] as $u) {
            $gen->enrol_user($u->id, $course->id, 'student', 'manual', $now - 120 * DAYSECS);
        }
        $i1 = new \grade_item($gen->create_grade_item(['courseid' => $course->id, 'grademax' => 10]), false);
        $i2 = new \grade_item($gen->create_grade_item(['courseid' => $course->id, 'grademax' => 10]), false);
        $i1->update_final_grade($a->id, 4, 'test');
        $i2->update_final_grade($a->id, 4, 'test');
        $i1->update_final_grade($b->id, 9, 'test');
        $i2->update_final_grade($b->id, 8, 'test');
        grade_regrade_final_grades($course->id);
        // The grades are set today, after the end of the course (like a final exam graded late): the history counts them.
        expedientes::save((int) $course->id, (int) $a->id, ['notes' => 'Plan de recuperación']);
        return [get_course($course->id), $a, $b];
    }

    /**
     * The night after the end of the course the close of each student is stored, with their archived risk file.
     */
    public function test_nightly_captures_ended_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $a, $b] = $this->setup_course();
        $this->assertSame(2, history::nightly($course));
        $ha = history::for_user((int) $a->id)[0];
        $this->assertSame('BIO-H', $ha->shortname);
        $this->assertSame(0, (int) $ha->passed);
        $this->assertSame(2, (int) $ha->evalsfailed);
        $this->assertSame(2, (int) $ha->evalstotal);
        $this->assertNotNull($ha->expcode);
        $doc = history::archived_document((int) $ha->id, (int) $a->id);
        $this->assertSame('Plan de recuperación', $doc['notes']);
        // Only the owner of the row.
        $this->assertNull(history::archived_document((int) $ha->id, (int) $b->id));
        $this->assertStringStartsWith('%PDF', \local_alertatemprana\local\expediente_export::pdf($doc));
        $hb = history::for_user((int) $b->id)[0];
        $this->assertSame(1, (int) $hb->passed);
        $this->assertNull($hb->expcode);
        // Background: A has a failed course and a risk file; B, none.
        $ante = history::antecedents([(int) $a->id, (int) $b->id]);
        $this->assertSame(['failed' => 1, 'exp' => 1], $ante[(int) $a->id]);
        $this->assertArrayNotHasKey((int) $b->id, $ante);
        // Whoever does not see grades: only the risk file counts.
        $this->assertSame(['failed' => 0, 'exp' => 1], history::antecedents([(int) $a->id], false)[(int) $a->id]);
        // A second night updates, it does not duplicate.
        history::nightly($course);
        $this->assertCount(1, history::for_user((int) $a->id));
    }

    /**
     * A course that has not ended yet is not stored; one ended long ago and already stored is not calculated again.
     */
    public function test_nightly_only_when_it_applies(): void {
        global $DB;
        $this->resetAfterTest();
        [$course] = $this->setup_course();
        $running = clone $course;
        $running->enddate = time() + 30 * DAYSECS;
        $this->assertSame(0, history::nightly($running));
        $this->assertSame(2, history::nightly($course));
        $old = clone $course;
        $old->enddate = time() - (history::REFRESH_DAYS + 5) * DAYSECS;
        $DB->update_record('course', (object) ['id' => $course->id, 'enddate' => $old->enddate]);
        $this->assertSame(0, history::nightly($old));
    }

    /**
     * When the course is reset (with grade deletion) the close is stored before Moodle deletes the grades, and
     * it no longer changes even if the task runs again.
     */
    public function test_reset_keeps_history(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $a] = $this->setup_course();
        reset_course_userdata((object) ['id' => $course->id, 'reset_gradebook_grades' => 1, 'reset_start_date' => 0]);
        $ha = history::for_user((int) $a->id);
        $this->assertCount(1, $ha);
        $this->assertSame(1, (int) $ha[0]->closed);
        $this->assertSame(2, (int) $ha[0]->evalsfailed);
        // The risk file of the course was deleted with the new cycle, but it is still archived in the history.
        $this->assertFalse($DB->record_exists('local_alertatemprana_exp', ['courseid' => $course->id]));
        $this->assertNotNull(history::archived_document((int) $ha[0]->id, (int) $a->id));
        // The next night does not overwrite it with the grades already deleted.
        history::nightly(get_course($course->id));
        $this->assertSame(2, (int) history::for_user((int) $a->id)[0]->evalsfailed);
    }

    /**
     * When the course is deleted, the history of its students is kept; when the user is deleted, theirs is deleted.
     */
    public function test_course_and_user_deletion(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $a, $b] = $this->setup_course();
        delete_course($course, false);
        $this->assertCount(1, history::for_user((int) $a->id));
        $this->assertSame('Bioestadística (historial)', history::for_user((int) $a->id)[0]->fullname);
        delete_user($a);
        $this->assertCount(0, history::for_user((int) $a->id));
        $this->assertCount(1, history::for_user((int) $b->id));
    }

    /**
     * The "Keep history" period deletes the oldest; 0 keeps everything.
     */
    public function test_purge_old(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $a] = $this->setup_course();
        history::nightly($course);
        $DB->set_field('local_alertatemprana_hist', 'cycleend', time() - 3 * 365 * DAYSECS, ['userid' => $a->id]);
        history::purge_old();
        $this->assertCount(1, history::for_user((int) $a->id));
        set_config('historyyears', 2, 'local_alertatemprana');
        history::purge_old();
        $this->assertCount(0, history::for_user((int) $a->id));
    }

    /**
     * Moving the start date by a month or more in the course settings starts a new cycle: before deleting the data of the
     * plugin, the ending cycle goes to the history with its own start date and its risk file.
     */
    public function test_new_cycle_by_start_date_keeps_history(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $a] = $this->setup_course();
        $oldstart = (int) $course->startdate;
        \local_alertatemprana\local\cycle::recorded((int) $course->id);
        $data = (object) ['id' => $course->id, 'startdate' => time() + 30 * DAYSECS, 'enddate' => time() + 150 * DAYSECS];
        update_course($data);
        $this->assertFalse($DB->record_exists('local_alertatemprana_exp', ['courseid' => $course->id]));
        $ha = history::for_user((int) $a->id);
        $this->assertCount(1, $ha);
        $this->assertSame($oldstart, (int) $ha[0]->cyclestart);
        $this->assertSame(1, (int) $ha[0]->closed);
        $this->assertSame(0, (int) $ha[0]->passed);
        $this->assertNotNull(history::archived_document((int) $ha[0]->id, (int) $a->id));
    }

    /**
     * The "New cycle" button (when the automatic reset is off) also stores the close before deleting.
     */
    public function test_new_cycle_button_keeps_history(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $a, $b] = $this->setup_course();
        \local_alertatemprana\local\cycle::recorded((int) $course->id);
        $DB->update_record('course', (object) ['id' => $course->id, 'startdate' => time() + 30 * DAYSECS,
            'enddate' => time() + 150 * DAYSECS]);
        \local_alertatemprana\local\cycle::purge((int) $course->id);
        $this->assertCount(1, history::for_user((int) $a->id));
        $this->assertSame(1, (int) history::for_user((int) $b->id)[0]->passed);
    }

    /**
     * "Repeats the course": whoever failed it in a previous cycle of the same reused course, of a course with the same
     * ID number or with the same name in the same year; not whoever passed it, nor because of a current cycle.
     */
    public function test_repeats(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $a, $b] = $this->setup_course();
        update_course((object) ['id' => $course->id, 'idnumber' => 'MED-BIO']);
        history::nightly(get_course($course->id));
        // The current cycle does not count as repeating.
        $this->assertSame([], history::repeats(get_course($course->id), [(int) $a->id]));
        // Same course, new cycle.
        \local_alertatemprana\local\cycle::recorded((int) $course->id);
        update_course((object) ['id' => $course->id, 'startdate' => time() + 30 * DAYSECS, 'enddate' => time() + 150 * DAYSECS]);
        $reused = get_course($course->id);
        $r = history::repeats($reused, [(int) $a->id, (int) $b->id]);
        $this->assertArrayHasKey((int) $a->id, $r);
        $this->assertArrayNotHasKey((int) $b->id, $r);
        $this->assertStringContainsString(history::for_user((int) $a->id)[0]->period, $r[(int) $a->id]);
        // The old course is retired and a new one is created with the same ID number (Moodle does not allow two at
        // once) and another name.
        delete_course($course, false);
        $gen = $this->getDataGenerator();
        $next = $gen->create_course(['idnumber' => 'MED-BIO-2', 'shortname' => 'BIO-H2', 'fullname' => 'Otra',
            'startdate' => time() + 200 * DAYSECS]);
        $this->assertSame([], history::repeats(get_course($next->id), [(int) $a->id]));
        update_course((object) ['id' => $next->id, 'idnumber' => 'MED-BIO']);
        $this->assertArrayHasKey((int) $a->id, history::repeats(get_course($next->id), [(int) $a->id]));
        // Without ID number: same full name (in the same year).
        $byname = $gen->create_course(['shortname' => 'BIO-H3', 'fullname' => 'Bioestadística (historial)',
            'startdate' => time() + 200 * DAYSECS]);
        $this->assertArrayHasKey((int) $a->id, history::repeats(get_course($byname->id), [(int) $a->id]));
    }
}
