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

use local_alertatemprana\local\casehistory;
use local_alertatemprana\local\dismissals;
use local_alertatemprana\local\expedientes;
use local_alertatemprana\local\followups;

/**
 * Tests of the case history: case status, timeline and closing of the measures plan.
 *
 * @package    local_alertatemprana
 * @category   test
 * @covers     \local_alertatemprana\local\casehistory
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(casehistory::class)]
final class casehistory_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass[] Estudiantes. */
    private array $students = [];

    /**
     * Course with three students.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course();
        for ($i = 0; $i < 3; $i++) {
            $this->students[$i] = $gen->create_user();
            $gen->enrol_user($this->students[$i]->id, $this->course->id, 'student');
        }
    }

    /**
     * A student with a risk file and without own follow-ups counts as "in follow-up"; the last follow-up prevails.
     */
    public function test_case_status_counts_expediente(): void {
        $cid = (int) $this->course->id;
        [$a, $b, $c] = array_map(fn($u) => (int) $u->id, $this->students);
        followups::add($cid, $a, 'contacted', 'Llamada.', 70.0, 3);
        expedientes::save($cid, $b, ['number' => '5']);
        followups::add($cid, $a, 'resolved', 'Superado.', 20.0, 1);
        expedientes::save($cid, $a, ['number' => '6']);

        $latest = casehistory::latest($cid);
        $this->assertSame('resolved', $latest[$a]->status);
        $this->assertTrue(empty($latest[$a]->fromexp));
        $this->assertSame('monitoring', $latest[$b]->status);
        $this->assertTrue($latest[$b]->fromexp);
        $this->assertStringContainsString($cid . '-001', $latest[$b]->note);
        $this->assertArrayNotHasKey($c, $latest);
        // The reviews keep reading only real follow-ups.
        $this->assertArrayNotHasKey($b, followups::latest($cid));
    }

    /**
     * "Acted" is the last follow-up other than "pending" or the opening of the risk file, whichever is later.
     */
    public function test_acted_ignores_pending_and_takes_latest_risk_file(): void {
        global $DB;
        $cid = (int) $this->course->id;
        [$a, $b, $c] = array_map(fn($u) => (int) $u->id, $this->students);
        // A: only an old "pending" record: nobody acted.
        followups::add($cid, $a, 'pending', 'Anotado.', 70.0, 3);
        // B: a contact and, later, a risk file.
        $fid = followups::add($cid, $b, 'contacted', 'Llamada.', 70.0, 3);
        $DB->set_field('local_alertatemprana_fup', 'timecreated', 1000, ['id' => $fid]);
        expedientes::save($cid, $b, ['number' => '7']);
        // C: could not talk to the student: it is acting.
        followups::add($cid, $c, 'noreply', 'No asiste.', 70.0, 3);

        $latest = casehistory::latest($cid);
        $this->assertSame(0, $latest[$a]->acted);
        $this->assertGreaterThan(1000, $latest[$b]->acted);
        $this->assertGreaterThan(0, $latest[$c]->acted);
    }

    /**
     * The form proposes two weeks to the next review, one if the student could not be reached, none for a closed case.
     */
    public function test_proposed_review(): void {
        $now = make_timestamp(2026, 3, 2, 10);
        $this->assertSame(usergetmidnight($now + 14 * DAYSECS), followups::proposed_review('contacted', $now));
        $this->assertSame(usergetmidnight($now + 7 * DAYSECS), followups::proposed_review('noreply', $now));
        $this->assertSame(0, followups::proposed_review('resolved', $now));
        $this->assertNotContains('pending', followups::CHOICES);
    }

    /**
     * The timeline gathers follow-ups, risk file, measures and dismissals, from the most recent to the oldest.
     */
    public function test_timeline(): void {
        global $DB;
        $cid = (int) $this->course->id;
        $uid = (int) $this->students[0]->id;
        $now = time();
        followups::add($cid, $uid, 'contacted', 'Primera llamada.', 70.0, 3);
        expedientes::save($cid, $uid, ['number' => '7']);
        expedientes::save_measure($cid, $uid, ['mtype' => 'consult', 'measure' => 'Consulta de dudas', 'duedate' => $now - DAYSECS,
            'outcome' => 'passed', 'result' => 'Asistió', 'progress' => 'advance', 'assessment' => 'Mejora clara']);
        expedientes::save_measure($cid, $uid, ['mtype' => 'retest', 'measure' => 'Encuentro', 'duedate' => $now - 3 * DAYSECS]);
        dismissals::add($cid, $uid, 'falsealarm', 'Prueba', 0, 70.0, 3);
        dismissals::revoke_all($cid, $uid);
        // Different dates to check the order.
        $DB->set_field('local_alertatemprana_fup', 'timecreated', $now - 10 * DAYSECS, ['userid' => $uid]);
        $DB->set_field('local_alertatemprana_exp', 'timecreated', $now - 8 * DAYSECS, ['userid' => $uid]);

        $events = casehistory::events($cid, [$uid]);
        $types = array_column($events, 'type');
        $this->assertEqualsCanonicalizing(['followup', 'expediente', 'measure', 'measure', 'dismissal', 'reactivated'], $types);
        $times = array_column($events, 'time');
        $sorted = $times;
        rsort($sorted);
        $this->assertSame($sorted, $times);
        $this->assertSame('followup', end($events)['type']);

        $done = array_values(array_filter($events, fn($e) => $e['type'] === 'measure' && $e['status'] === 'measure'))[0];
        $this->assertStringContainsString('Asistió', $done['text']);
        $this->assertStringContainsString('Mejora clara', $done['text']);
        $pending = array_values(array_filter($events, fn($e) => $e['status'] === 'measure-pending'))[0];
        $this->assertTrue($pending['overdue']);

        $rows = casehistory::rows($cid, $events);
        $this->assertCount(6, $rows);
        $this->assertSame(1, casehistory::pending_measures($cid, $uid));
        $this->assertCount(6, casehistory::records($cid, [$uid]));
    }

    /**
     * The plan counts as completed with progress only if there are no pending measures and the last assessment was of progress.
     */
    public function test_plan_completed(): void {
        $cid = (int) $this->course->id;
        $uid = (int) $this->students[1]->id;
        $now = time();
        expedientes::save($cid, $uid, ['number' => '8']);
        expedientes::save_measure($cid, $uid, ['mtype' => 'consult', 'measure' => 'Consulta', 'duedate' => $now - 5 * DAYSECS,
            'outcome' => 'failed', 'progress' => 'same']);
        $mid = expedientes::save_measure($cid, $uid, ['mtype' => 'retest', 'measure' => 'Encuentro',
            'duedate' => $now - DAYSECS]);
        $this->assertArrayNotHasKey($uid, casehistory::plan_completed($cid));

        expedientes::save_measure($cid, $uid, ['mtype' => 'retest', 'measure' => 'Encuentro', 'duedate' => $now - DAYSECS,
            'outcome' => 'passed', 'progress' => 'setback'], $mid);
        $this->assertArrayNotHasKey($uid, casehistory::plan_completed($cid));

        expedientes::save_measure($cid, $uid, ['mtype' => 'retest', 'measure' => 'Encuentro', 'duedate' => $now - DAYSECS,
            'outcome' => 'passed', 'progress' => 'advance'], $mid);
        $this->assertArrayHasKey($uid, casehistory::plan_completed($cid));
        $this->assertSame(0, casehistory::pending_measures($cid, $uid));
    }
}
