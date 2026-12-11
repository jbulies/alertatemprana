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

namespace local_alertatemprana\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_alertatemprana\local\dismissals;

/**
 * Pruebas de la API de privacidad: localizar, exportar y borrar los datos personales.
 *
 * @package    local_alertatemprana
 * @category   test
 * @covers     \local_alertatemprana\privacy\provider
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass Curso. */
    private \stdClass $course;

    /** @var \stdClass Estudiante con datos. */
    private \stdClass $student;

    /** @var \stdClass Otro estudiante con datos. */
    private \stdClass $other;

    /**
     * Dos estudiantes con instantáneas y una alerta descartada en el mismo curso.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course();
        $this->student = $gen->create_user();
        $this->other = $gen->create_user();
        foreach ([$this->student, $this->other] as $user) {
            $gen->enrol_user($user->id, $this->course->id, 'student');
            $this->add_snapshot((int) $user->id);
            dismissals::add((int) $this->course->id, (int) $user->id, 'medical', 'Baja médica', 0, 70.0, 3);
        }
    }

    /**
     * Guarda una instantánea del estudiante.
     *
     * @param int $userid
     */
    private function add_snapshot(int $userid): void {
        global $DB;
        $DB->insert_record('local_alertatemprana_snap', (object) [
            'courseid' => $this->course->id, 'userid' => $userid, 'snapdate' => usergetmidnight(time()),
            'score' => 70, 'level' => 3, 'components' => '{}', 'timecreated' => time(),
        ]);
    }

    /**
     * Cuántos registros del estudiante quedan en las tablas del plugin.
     *
     * @param int $userid
     * @return int
     */
    private function rows(int $userid): int {
        global $DB;
        return $DB->count_records('local_alertatemprana_snap', ['userid' => $userid])
            + $DB->count_records('local_alertatemprana_dis', ['userid' => $userid]);
    }

    /**
     * Las tablas del plugin están declaradas.
     */
    public function test_get_metadata(): void {
        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('local_alertatemprana'));
        $tables = array_map(fn($item) => $item->get_name(), $collection->get_collection());
        foreach (
            ['local_alertatemprana_snap', 'local_alertatemprana_fup', 'local_alertatemprana_exp',
                'local_alertatemprana_med', 'local_alertatemprana_dis', 'local_alertatemprana_usage'] as $table
        ) {
            $this->assertContains($table, $tables);
        }
    }

    /**
     * El curso aparece entre los contextos del estudiante y el estudiante entre los usuarios del curso.
     */
    public function test_contexts_and_users(): void {
        $context = \context_course::instance($this->course->id);
        $contextids = provider::get_contexts_for_userid((int) $this->student->id)->get_contextids();
        $this->assertContains((int) $context->id, array_map('intval', $contextids));
        $userlist = new userlist($context, 'local_alertatemprana');
        provider::get_users_in_context($userlist);
        // También el profesor que registró los descartes, como autor.
        $expected = [(int) $this->student->id, (int) $this->other->id, (int) get_admin()->id];
        $this->assertEqualsCanonicalizing($expected, array_map('intval', $userlist->get_userids()));
    }

    /**
     * Los datos del estudiante se exportan.
     */
    public function test_export_user_data(): void {
        $context = \context_course::instance($this->course->id);
        $this->export_context_data_for_user((int) $this->student->id, $context, 'local_alertatemprana');
        $this->assertTrue(writer::with_context($context)->has_any_data());
    }

    /**
     * Borrar los datos de un estudiante no toca los de los demás.
     */
    public function test_delete_data_for_user(): void {
        $context = \context_course::instance($this->course->id);
        provider::delete_data_for_user(new approved_contextlist($this->student, 'local_alertatemprana', [$context->id]));
        $this->assertSame(0, $this->rows((int) $this->student->id));
        $this->assertSame(2, $this->rows((int) $this->other->id));
    }

    /**
     * Notas por pregunta: el curso es contexto del estudiante y del profesor que las introdujo; se exportan y se borran
     * solo las del estudiante.
     */
    public function test_question_grades(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);
        $item = new \grade_item(['courseid' => $this->course->id, 'itemtype' => 'manual', 'itemname' => 'Examen',
            'gradetype' => GRADE_TYPE_VALUE, 'grademax' => 5, 'grademin' => 0], false);
        $item->insert('manual');
        $exam = \local_alertatemprana\local\qexam::configure($this->course->id, $item->id, 'grades', 3, [], []);
        \local_alertatemprana\local\qexam::save_scores($exam, [
            ['userid' => $this->student->id, 'qnum' => 1, 'value' => '5'],
            ['userid' => $this->other->id, 'qnum' => 1, 'value' => '3'],
        ], [$this->student->id => true, $this->other->id => true]);
        $context = \context_course::instance($this->course->id);
        foreach ([$this->student, $teacher] as $user) {
            $ids = provider::get_contexts_for_userid((int) $user->id)->get_contextids();
            $this->assertContains((int) $context->id, array_map('intval', $ids));
        }
        $userlist = new userlist($context, 'local_alertatemprana');
        provider::get_users_in_context($userlist);
        $this->assertContains((int) $teacher->id, array_map('intval', $userlist->get_userids()));

        $this->export_context_data_for_user((int) $this->student->id, $context, 'local_alertatemprana');
        $data = writer::with_context($context)->get_data([get_string('privacy:path:qscores', 'local_alertatemprana')]);
        $this->assertCount(1, $data->scores);
        $this->assertEquals(5, $data->scores[0]['score']);

        provider::delete_data_for_user(new approved_contextlist($this->student, 'local_alertatemprana', [$context->id]));
        $this->assertSame(0, $DB->count_records('local_alertatemprana_qscore', ['userid' => $this->student->id]));
        $this->assertSame(1, $DB->count_records('local_alertatemprana_qscore', ['userid' => $this->other->id]));
        provider::delete_data_for_users(new approved_userlist($context, 'local_alertatemprana', [(int) $teacher->id]));
        $this->assertSame(0, $DB->count_records('local_alertatemprana_qscore', ['usermodified' => $teacher->id]));
        $this->assertSame(1, $DB->count_records('local_alertatemprana_qscore'));
    }

    /**
     * Borrar los datos de una lista de usuarios y los de todo el contexto.
     */
    public function test_delete_users_and_context(): void {
        $context = \context_course::instance($this->course->id);
        provider::delete_data_for_users(new approved_userlist($context, 'local_alertatemprana', [(int) $this->other->id]));
        $this->assertSame(0, $this->rows((int) $this->other->id));
        $this->assertSame(2, $this->rows((int) $this->student->id));

        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $this->rows((int) $this->student->id));
    }
}
