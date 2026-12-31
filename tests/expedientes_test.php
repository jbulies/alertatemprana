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

use local_alertatemprana\local\config;
use local_alertatemprana\local\expediente_export;
use local_alertatemprana\local\expedientes;

/**
 * Tests of the numbering of the risk files.
 *
 * @package    local_alertatemprana
 * @category   test
 * @covers     \local_alertatemprana\local\expedientes
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(expedientes::class)]
final class expedientes_test extends \advanced_testcase {
    /**
     * The code combines the course and a three-digit consecutive number; without a consecutive number there is no code.
     */
    public function test_code_format(): void {
        $this->assertSame('2-001', expedientes::code(2, 1));
        $this->assertSame('15-042', expedientes::code(15, 42));
        $this->assertSame('3-1234', expedientes::code(3, 1234));
        $this->assertSame('', expedientes::code(2, 0));
    }

    /**
     * Each risk file receives the next number; a deleted number is not reused and each course counts separately.
     */
    public function test_numbers_are_never_reused(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $other = $gen->create_course();
        $users = [];
        for ($i = 0; $i < 3; $i++) {
            $users[$i] = $gen->create_user();
            $gen->enrol_user($users[$i]->id, $course->id, 'student');
        }
        expedientes::save((int) $course->id, (int) $users[0]->id, ['number' => '1']);
        expedientes::save((int) $course->id, (int) $users[1]->id, ['number' => '2']);
        $this->assertSame(1, (int) expedientes::get((int) $course->id, (int) $users[0]->id)->seq);
        $this->assertSame(2, (int) expedientes::get((int) $course->id, (int) $users[1]->id)->seq);

        // The last one is deleted: the next one does not reuse its number.
        $DB->delete_records('local_alertatemprana_exp', ['courseid' => $course->id, 'userid' => $users[1]->id]);
        expedientes::save((int) $course->id, (int) $users[2]->id, ['number' => '3']);
        $this->assertSame(3, (int) expedientes::get((int) $course->id, (int) $users[2]->id)->seq);

        // Another course starts at 1.
        $this->assertSame(1, expedientes::next_seq((int) $other->id));

        // When a new cycle starts (without risk files), the counter starts again.
        $DB->delete_records('local_alertatemprana_exp', ['courseid' => $course->id]);
        expedientes::reset_seq((int) $course->id);
        $this->assertSame(1, expedientes::next_seq((int) $course->id));
    }

    /**
     * The printed plan always leaves blank rows, and the continuation sheet has only the chosen measures.
     */
    public function test_blank_rows_and_continuation_sheet(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cid = (int) $course->id;
        $uid = (int) $student->id;
        expedientes::save($cid, $uid, ['notes' => 'Observaciones']);
        $table = function (array $doc): array {
            $blocks = expediente_export::layout($doc);
            return array_values(array_filter($blocks, fn($b) => !empty($b['header'])))[0]['rows'];
        };
        $blank = fn(array $rows): int => count(array_filter($rows, fn($r) => ($r[0]['t'] ?? null) === ''));
        $cfg = config::get($cid);
        $ids = [];
        foreach ([0 => 5, 1 => 4, 2 => 3, 5 => 3, 6 => 3] as $n => $expected) {
            while (count($ids) < $n) {
                $ids[] = expedientes::save_measure($cid, $uid, ['measure' => 'Medida ' . count($ids), 'duedate' => time()]);
            }
            $this->assertSame($expected, $blank($table(expedientes::document($course, $student, $cfg))), "$n measures");
        }
        $doc = expediente_export::continuation(expedientes::document($course, $student, $cfg), [$ids[5]]);
        $this->assertSame([$ids[5]], array_column($doc['measures'], 'id'));
        $this->assertSame(4, $blank($table($doc)));
        $text = json_encode(expediente_export::layout($doc), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Medida 5', $text);
        $this->assertStringNotContainsString('Medida 4', $text);
        $this->assertStringNotContainsString('Observaciones', $text);
        $this->assertStringStartsWith('%PDF', expediente_export::pdf($doc));
        // A measure of another student is ignored.
        $this->assertSame([], expediente_export::continuation($doc, [0])['measures']);
    }
}
