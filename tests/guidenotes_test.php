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

use local_alertatemprana\local\digest;
use local_alertatemprana\local\guidenotes;
use local_alertatemprana\local\guides;

/**
 * Notices to the class tutor, tutor notes and weekly summary.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\guidenotes
 * @covers     \local_alertatemprana\local\digest
 */
#[\PHPUnit\Framework\Attributes\CoversClass(guidenotes::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(digest::class)]
final class guidenotes_test extends \advanced_testcase {
    /** @var \stdClass Category of the year. */
    private $year;
    /** @var int Cohorte Brigada 1.1. */
    private $b11;
    /** @var \stdClass Student of 1.1. */
    private $student;
    /** @var \stdClass Class tutor of 1.1. */
    private $guide;
    /** @var \stdClass Course of the year. */
    private $course;
    /** @var \stdClass Teacher of the course. */
    private $teacher;
    /** @var int Appointment of the tutor. */
    private $aid;

    /**
     * Year with a group, its tutor, a course and its teacher.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->year = $gen->create_category(['name' => 'Primer Año']);
        $ctx = \context_coursecat::instance($this->year->id);
        $this->b11 = (int) $gen->create_cohort(['name' => 'Brigada 1.1', 'contextid' => $ctx->id])->id;
        $this->student = $gen->create_user();
        cohort_add_member($this->b11, $this->student->id);
        $this->guide = $gen->create_user();
        $this->setAdminUser();
        $this->aid = guides::assign(guides::ROLE_GUIDE, $this->b11, (int) $this->guide->id, time() - DAYSECS, 0, false);
        $this->course = $gen->create_course(['category' => $this->year->id]);
        $gen->enrol_user($this->student->id, $this->course->id, 'student');
        $this->teacher = $gen->create_user();
        $gen->enrol_user($this->teacher->id, $this->course->id, 'editingteacher');
    }

    /**
     * The notice goes to the tutor; without a tutor, to the year coordinator; without either, to nobody.
     */
    public function test_recipients_guide_then_coordinator(): void {
        $sid = (int) $this->student->id;
        $r = guidenotes::recipients($sid);
        $this->assertSame(guides::ROLE_GUIDE, $r['role']);
        $this->assertSame([(int) $this->guide->id], array_map('intval', array_keys($r['users'])));

        guides::finish($this->aid, time() - 1);
        $this->assertSame([], guidenotes::recipients($sid)['users']);

        $coord = $this->getDataGenerator()->create_user();
        guides::assign(guides::ROLE_COORDINATOR, (int) $this->year->id, (int) $coord->id, time() - DAYSECS, 0, false);
        $r = guidenotes::recipients($sid);
        $this->assertSame(guides::ROLE_COORDINATOR, $r['role']);
        $this->assertSame([(int) $coord->id], array_map('intval', array_keys($r['users'])));
    }

    /**
     * The teacher notifies: the tutor receives the message and the notice stays in the history of the student.
     */
    public function test_notify_sends_message_and_keeps_history(): void {
        $this->preventResetByRollback();
        $sink = $this->redirectMessages();
        $this->setUser($this->teacher);
        $to = guidenotes::notify($this->course, $this->student, 'No asiste desde hace dos semanas.');
        $this->assertStringContainsString(fullname($this->guide), $to);
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame((int) $this->guide->id, (int) $messages[0]->useridto);
        $this->assertSame('guidenotice', $messages[0]->eventtype);
        $sink->close();

        $timeline = guidenotes::timeline((int) $this->student->id);
        $this->assertCount(1, $timeline);
        $this->assertTrue($timeline[0]['notice']);
        $this->assertSame(fullname($this->teacher), $timeline[0]['author']);
    }

    /**
     * The tutor and the coordinator see the history; another teacher does not. After ending, the tutor sees it for some
     * days but does not write.
     */
    public function test_who_sees_and_writes_notes(): void {
        $sid = (int) $this->student->id;
        $this->setUser($this->guide);
        $this->assertTrue(guidenotes::can_view($sid));
        $this->assertTrue(guidenotes::can_write($sid));
        guidenotes::add_note($sid, 'Hablé con él.');

        $this->setUser($this->teacher);
        $this->assertFalse(guidenotes::can_view($sid));

        $this->setAdminUser();
        guides::finish($this->aid, time() - 1);
        $this->setUser($this->guide);
        $this->assertTrue(guidenotes::can_view($sid));
        $this->assertFalse(guidenotes::can_write($sid));
        $this->assertFalse(guidenotes::timeline($sid)[0]['notice']);
    }

    /**
     * The management (only "see all courses") reads the notes but does not write; with the permission to write them, it does.
     */
    public function test_viewing_everything_does_not_allow_writing(): void {
        $sid = (int) $this->student->id;
        $syscontext = \context_system::instance();
        $roleid = $this->getDataGenerator()->create_role(['shortname' => 'direccion']);
        assign_capability('local/alertatemprana:viewglobal', CAP_ALLOW, $roleid, $syscontext->id);
        $boss = $this->getDataGenerator()->create_user();
        role_assign($roleid, $boss->id, $syscontext->id);
        $this->setUser($boss);
        $this->assertTrue(guidenotes::can_view($sid));
        $this->assertFalse(guidenotes::can_write($sid));

        assign_capability('local/alertatemprana:writenotes', CAP_ALLOW, $roleid, $syscontext->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($boss);
        $this->assertTrue(guidenotes::can_write($sid));
    }

    /**
     * The weekly summary is sent if there is something to tell (here, a notice) and not sent if there is nothing.
     */
    public function test_digest_only_when_there_is_something(): void {
        $this->preventResetByRollback();
        $sink = $this->redirectMessages();
        $this->assertSame(0, digest::run());

        $this->setUser($this->teacher);
        guidenotes::notify($this->course, $this->student, 'Aviso de prueba.');
        $sink->clear();
        $this->setAdminUser();
        $this->assertSame(1, digest::run());
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('guidedigest', $messages[0]->eventtype);
        $this->assertStringContainsString('Brigada 1.1', $messages[0]->fullmessage);
        $sink->close();
    }

    /**
     * The author corrects or deletes their note during 24 hours; afterwards not. Another user and the notices, never.
     */
    public function test_note_can_be_corrected_for_24_hours(): void {
        global $DB;
        $sid = (int) $this->student->id;
        $this->setUser($this->guide);
        $id = guidenotes::add_note($sid, 'Primera versión');
        guidenotes::update_note($id, 'Versión corregida');
        $this->assertSame('Versión corregida', $DB->get_field(guidenotes::TABLE, 'message', ['id' => $id]));
        $this->assertNotEmpty(guidenotes::timeline($sid)[0]['edited']);

        $coord = $this->getDataGenerator()->create_user();
        $this->setAdminUser();
        guides::assign(guides::ROLE_COORDINATOR, (int) $this->year->id, (int) $coord->id, time() - DAYSECS, 0, false);
        $this->setUser($coord);
        $this->assertFalse(guidenotes::can_edit($DB->get_record(guidenotes::TABLE, ['id' => $id])));

        $this->setUser($this->guide);
        $DB->set_field(guidenotes::TABLE, 'timecreated', time() - DAYSECS - 60, ['id' => $id]);
        $this->assertFalse(guidenotes::can_edit($DB->get_record(guidenotes::TABLE, ['id' => $id])));
        $this->expectException(\moodle_exception::class);
        guidenotes::delete_note($id);
    }

    /**
     * Whoever notifies does not notify themselves: if they are the only tutor of the student, there are no recipients.
     */
    public function test_guide_does_not_notify_himself(): void {
        $r = guidenotes::recipients((int) $this->student->id, (int) $this->guide->id);
        $this->assertSame([], $r['users']);
        $this->assertTrue($r['self']);
    }

    /**
     * From a course, the notice goes to the tutor of the group of that course, not to that of a cohort of another year.
     */
    public function test_notice_goes_to_guide_of_course_brigade(): void {
        $gen = $this->getDataGenerator();
        $fourth = $gen->create_category(['name' => 'Cuarto Año']);
        $g1 = (int) $gen->create_cohort(['name' => '4to - G1', 'contextid' => \context_coursecat::instance($fourth->id)->id])->id;
        cohort_add_member($g1, $this->student->id);
        $other = $gen->create_user();
        guides::assign(guides::ROLE_GUIDE, $g1, (int) $other->id, time() - DAYSECS, 0, false);
        $course4 = $gen->create_course(['category' => $fourth->id]);
        $gen->enrol_user($this->student->id, $course4->id, 'student');
        \local_alertatemprana\local\brigades::reset();
        $sid = (int) $this->student->id;
        $this->assertSame(
            [(int) $other->id],
            array_map('intval', array_keys(guidenotes::recipients($sid, 0, (int) $course4->id)['users']))
        );
        $this->assertSame(
            [(int) $this->guide->id],
            array_map('intval', array_keys(guidenotes::recipients($sid, 0, (int) $this->course->id)['users']))
        );
        // The tutor of 4th - G1 does not notify themselves from their course.
        $this->assertTrue(guidenotes::recipients($sid, (int) $other->id, (int) $course4->id)['self']);
    }

    /**
     * When the tutor is deleted in Moodle their appointments are deleted; what they wrote is left without author.
     */
    public function test_deleting_guide_removes_assignments(): void {
        global $DB;
        $this->preventResetByRollback();
        $this->setUser($this->guide);
        $id = guidenotes::add_note((int) $this->student->id, 'Nota');
        $this->setAdminUser();
        delete_user($this->guide);
        $this->assertFalse($DB->record_exists(guides::TABLE, ['userid' => $this->guide->id]));
        $this->assertSame(0, (int) $DB->get_field(guidenotes::TABLE, 'authorid', ['id' => $id]));
    }

    /**
     * The diagnostics warn about the course groups without tutor only when tutors are already appointed in the category.
     */
    public function test_diagnostic_brigades_without_guide(): void {
        $gen = $this->getDataGenerator();
        $b12 = (int) $gen->create_cohort(['name' => 'Brigada 1.2',
            'contextid' => \context_coursecat::instance($this->year->id)->id])->id;
        $other = $gen->create_user();
        cohort_add_member($b12, $other->id);
        $gen->enrol_user($other->id, $this->course->id, 'student');
        \local_alertatemprana\local\brigades::reset();
        $cfg = \local_alertatemprana\local\config::get((int) $this->course->id);
        $result = \local_alertatemprana\local\diagnostics::run($this->course, $cfg)['results']['guides'];
        $this->assertSame('warning', $result['status']);
        $this->assertCount(2, $result['items']);
        $this->assertStringContainsString('Brigada 1.2', $result['items'][0]);
    }

    /**
     * Without any appointment in the category the check informs (it is not "correct") and links to the appointments.
     */
    public function test_diagnostic_without_appointments_is_info(): void {
        global $DB;
        $DB->delete_records(guides::TABLE);
        $this->setAdminUser();
        $cfg = \local_alertatemprana\local\config::get((int) $this->course->id);
        $result = \local_alertatemprana\local\diagnostics::run($this->course, $cfg)['results']['guides'];
        $this->assertSame('info', $result['status']);
        $this->assertStringContainsString('guides.php', $result['fixurl']);
        $this->assertSame(get_string('diag_guides_unused', 'local_alertatemprana'), $result['text']);
    }

    /**
     * A note about a course reaches the teacher who carries the case, and without one, those who receive the alerts. It
     * cannot be changed and does not count as a follow-up.
     */
    public function test_note_about_a_course_reaches_its_teacher(): void {
        global $DB;
        $this->preventResetByRollback();
        $sid = (int) $this->student->id;
        $cid = (int) $this->course->id;
        $other = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($other->id, $cid, 'editingteacher');
        // Nobody carries the case yet: both teachers.
        $this->assertEqualsCanonicalizing(
            [(int) $this->teacher->id, (int) $other->id],
            array_map('intval', array_keys(guidenotes::teachers($this->course, $sid)))
        );
        $this->setUser($this->teacher);
        \local_alertatemprana\local\followups::add($cid, $sid, 'contacted', 'Hablé con él.', null, null);
        $before = \local_alertatemprana\local\casehistory::latest($cid)[$sid];

        $sink = $this->redirectMessages();
        $this->setUser($this->guide);
        $id = guidenotes::add_note($sid, 'La familia está avisada.', $this->course);
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(1, $messages);
        $this->assertSame((int) $this->teacher->id, (int) $messages[0]->useridto);
        $this->assertSame('tutornote', $messages[0]->eventtype);
        $this->assertStringContainsString('La familia está avisada.', $messages[0]->fullmessage);
        $note = $DB->get_record(guidenotes::TABLE, ['id' => $id]);
        $this->assertSame($cid, (int) $note->courseid);
        $this->assertFalse(guidenotes::can_edit($note));
        $this->assertEquals($before, \local_alertatemprana\local\casehistory::latest($cid)[$sid]);
        $this->assertSame([], guidenotes::recent_notices([$sid], 0));

        // If the author carries the case, there is nobody else to notify.
        $this->assertSame([], guidenotes::teachers($this->course, $sid, (int) $this->teacher->id));

        // If the account of whoever carried the case is suspended, the note reaches the other teachers.
        $DB->set_field('user', 'suspended', 1, ['id' => $this->teacher->id]);
        $this->assertSame(
            [(int) $other->id],
            array_map('intval', array_keys(guidenotes::teachers($this->course, $sid)))
        );
    }

    /**
     * The teachers of the course read the note about it, never a private one nor that of another course. The text of a notice
     * is only for whoever sent it.
     */
    public function test_what_the_teachers_of_the_course_read(): void {
        $this->preventResetByRollback();
        $this->redirectMessages();
        $sid = (int) $this->student->id;
        $cid = (int) $this->course->id;
        $second = $this->getDataGenerator()->create_course(['category' => $this->year->id]);
        $this->setUser($this->guide);
        guidenotes::add_note($sid, 'Privada');
        guidenotes::add_note($sid, 'De esta', $this->course);
        guidenotes::add_note($sid, 'De la otra', $second);
        $this->setUser($this->teacher);
        guidenotes::notify($this->course, $this->student, 'Mi aviso');
        $texts = fn() => array_column(\local_alertatemprana\local\casehistory::events($cid, [$sid]), 'text', 'type');
        $this->assertEquals(['notice' => 'Mi aviso', 'tutornote' => 'De esta'], $texts());
        $colleague = $this->getDataGenerator()->create_user();
        $this->setUser($colleague);
        $this->assertEquals(['notice' => '', 'tutornote' => 'De esta'], $texts());
        // Without the notes, for the record of the case itself.
        $this->assertSame([], \local_alertatemprana\local\casehistory::events($cid, [$sid], false));
    }

    /**
     * With separate groups, only a teacher who sees the student receives the note.
     */
    public function test_note_honours_separate_groups(): void {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['category' => $this->year->id, 'groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $gen->enrol_user($this->student->id, $course->id, 'student');
        $in = $gen->create_user();
        $out = $gen->create_user();
        $gen->enrol_user($in->id, $course->id, 'teacher');
        $gen->enrol_user($out->id, $course->id, 'teacher');
        $g1 = $gen->create_group(['courseid' => $course->id]);
        $g2 = $gen->create_group(['courseid' => $course->id]);
        groups_add_member($g1->id, $this->student->id);
        groups_add_member($g1->id, $in->id);
        groups_add_member($g2->id, $out->id);
        $this->assertSame(
            [(int) $in->id],
            array_map('intval', array_keys(guidenotes::teachers($course, (int) $this->student->id)))
        );
    }

    /**
     * A new cycle: the follow-ups stay in the history with their text; the note leaves the course, but not the tutor's page.
     */
    public function test_new_cycle_keeps_what_was_written(): void {
        global $DB;
        $this->preventResetByRollback();
        $this->redirectMessages();
        $sid = (int) $this->student->id;
        $cid = (int) $this->course->id;
        $this->setUser($this->teacher);
        \local_alertatemprana\local\followups::add($cid, $sid, 'contacted', 'Faltó por enfermedad.', null, null);
        $this->setUser($this->guide);
        guidenotes::add_note($sid, 'Hablé con la familia.', $this->course);
        $this->setAdminUser();
        $DB->set_field('course', 'startdate', time() - 90 * DAYSECS, ['id' => $cid]);
        rebuild_course_cache($cid, true);
        get_fast_modinfo(0, 0, true);
        \local_alertatemprana\local\cycle::purge($cid);
        $this->assertFalse($DB->record_exists('local_alertatemprana_fup', ['courseid' => $cid]));
        $this->assertSame([], \local_alertatemprana\local\casehistory::events($cid, [$sid]));

        $page = new \moodle_url('/local/alertatemprana/global.php', ['userid' => $sid]);
        $courses = [$cid => ['name' => 'C', 'shortname' => 'c', 'past' => false, 'active' => false, 'hasdata' => true,
            'levelclass' => '', 'levelname' => '']];
        $file = \local_alertatemprana\local\casefile::build($sid, $courses, $page, true);
        $this->assertSame([], $file['casegroups']);
        $this->assertCount(1, $file['endedcases']);
        $notes = array_column($file['endedcases'][0]['items'], 'note');
        $this->assertEqualsCanonicalizing(['Faltó por enfermedad.', 'Hablé con la familia.'], $notes);
        // The person who recorded it is deleted: their name is not kept.
        delete_user($this->teacher);
        $file = \local_alertatemprana\local\casefile::build($sid, $courses, $page, true);
        $authors = array_column($file['endedcases'][0]['items'], 'author', 'note');
        $this->assertSame('', $authors['Faltó por enfermedad.']);
    }
}
