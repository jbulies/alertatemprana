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
}
