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
use local_alertatemprana\local\sitereport;
use local_alertatemprana\local\sitestats;
use local_alertatemprana\local\views;

/**
 * Site overview: daily summary per year, filling of previous days, reading and documents; going back to the list.
 *
 * @package    local_alertatemprana
 * @category   test
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_alertatemprana\local\sitestats
 * @covers     \local_alertatemprana\local\sitereport
 * @covers     \local_alertatemprana\local\views
 */
#[\PHPUnit\Framework\Attributes\CoversClass(sitestats::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sitereport::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(views::class)]
final class sitestats_test extends \advanced_testcase {
    /**
     * Stores a snapshot.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $day
     * @param int $level
     */
    private function snap(int $courseid, int $userid, int $day, int $level): void {
        global $DB;
        $DB->insert_record('local_alertatemprana_snap', (object) ['courseid' => $courseid, 'userid' => $userid,
            'snapdate' => $day, 'score' => 50, 'level' => $level, 'components' => '{}', 'timecreated' => $day]);
    }

    /**
     * A year with two groups and a course with snapshots of 10 days: returns [category, course, students, today].
     *
     * Students: 0 high for 10 days without follow-up; 1 high 10 days with recent follow-up; 2 medium;
     * 3 high but with the alert dismissed; 4 without analysed course; 5 outside any year (only in the site).
     *
     * @return array
     */
    private function setup_year(): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $gen = $this->getDataGenerator();
        $year = $gen->create_category(['name' => 'Primer año']);
        $ctx = \context_coursecat::instance($year->id)->id;
        $b1 = (int) $gen->create_cohort(['contextid' => $ctx, 'name' => 'Brigada 1'])->id;
        $b2 = (int) $gen->create_cohort(['contextid' => $ctx, 'name' => 'Brigada 2'])->id;
        $course = (int) $gen->create_course()->id;
        $today = usergetmidnight(time());
        $levels = [calculator::LEVEL_HIGH, calculator::LEVEL_HIGH, calculator::LEVEL_MEDIUM, calculator::LEVEL_HIGH, null,
            calculator::LEVEL_HIGH];
        $users = [];
        foreach ($levels as $i => $level) {
            $users[$i] = (int) $gen->create_user()->id;
            if ($i < 5) {
                cohort_add_member($i % 2 ? $b2 : $b1, $users[$i]);
            }
            if ($level !== null) {
                for ($d = 10; $d >= 0; $d--) {
                    $this->snap($course, $users[$i], $today - $d * DAYSECS, $level);
                }
            }
        }
        $DB->insert_record('local_alertatemprana_fup', (object) ['courseid' => $course, 'userid' => $users[1],
            'authorid' => 2, 'status' => 'contacted', 'note' => '', 'timecreated' => $today - DAYSECS]);
        $DB->insert_record('local_alertatemprana_dis', (object) ['courseid' => $course, 'userid' => $users[3],
            'reason' => 'medical', 'note' => '', 'active' => 1, 'timeuntil' => 0, 'authorid' => 2, 'timecreated' => $today]);
        return [(int) $year->id, $course, $users, $today];
    }

    /**
     * Without follow-up by course: high risk for 7 days without any follow-up; a dismissed alert does not count and a
     * course without students at high risk is not listed.
     */
    public function test_unattended_by_course(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $today = usergetmidnight(time());
        // Course 4: student 1 high for 10 days without follow-up, 2 the same with a recent follow-up, 3 dismissed.
        foreach ([1, 2, 3] as $uid) {
            for ($d = 10; $d >= 0; $d--) {
                $this->snap(4, $uid, $today - $d * DAYSECS, calculator::LEVEL_HIGH);
            }
        }
        $DB->insert_record('local_alertatemprana_fup', (object) ['courseid' => 4, 'userid' => 2, 'authorid' => 2,
            'status' => 'contacted', 'note' => '', 'messagesent' => 0, 'timecreated' => $today - DAYSECS, 'nextreview' => 0,
            'reviewnotified' => 0]);
        $DB->insert_record('local_alertatemprana_dis', (object) ['courseid' => 4, 'userid' => 3, 'reason' => 'medical',
            'note' => '', 'timeuntil' => 0, 'active' => 1, 'authorid' => 2, 'revokedby' => 0, 'timecreated' => $today,
            'timerevoked' => 0]);
        // Course 5: only medium risk.
        $this->snap(5, 1, $today, calculator::LEVEL_MEDIUM);
        $snaps = array_map(fn($r) => (object) $r, [
            ['courseid' => 4, 'userid' => 1, 'level' => calculator::LEVEL_HIGH, 'snapdate' => $today],
            ['courseid' => 4, 'userid' => 2, 'level' => calculator::LEVEL_HIGH, 'snapdate' => $today],
            ['courseid' => 4, 'userid' => 3, 'level' => calculator::LEVEL_HIGH, 'snapdate' => $today],
            ['courseid' => 5, 'userid' => 1, 'level' => calculator::LEVEL_MEDIUM, 'snapdate' => $today],
        ]);
        $this->assertSame([4 => 1], sitestats::unattended_by_course($snaps, [4, 5]));
    }

    /**
     * A dismissed alert counts as low risk in the list of the management and in the courses with most risk, and its
     * score does not count either, as in My year.
     */
    public function test_dismissed_alert_is_not_risk_for_the_management(): void {
        $this->resetAfterTest();
        (new \ReflectionProperty(\local_alertatemprana\local\config::class, 'loaded'))->setValue(null, []);
        $this->setAdminUser();
        [, $course, $users, $today] = $this->setup_year();
        // Enough students for the course to enter the courses with most risk.
        for ($i = 0; $i < sitestats::MINSTUDENTS; $i++) {
            $this->snap($course, (int) $this->getDataGenerator()->create_user()->id, $today, calculator::LEVEL_LOW);
        }
        $snaps = views::latest_snapshots();
        $mine = array_values(array_filter($snaps, fn($s) => (int) $s->userid === $users[3]));
        $this->assertTrue($mine[0]->dismissed);
        $this->assertSame(calculator::LEVEL_LOW, (int) $mine[0]->level);
        $ids = array_map(fn($i) => (int) $i['u']->id, views::global_data('', 'risk', null, $snaps));
        $this->assertNotContains($users[3], $ids);
        $this->assertContains($users[0], $ids);
        // Found by name (the search lists everyone), they have no score: their only course is dismissed.
        $found = array_values(array_filter(
            views::global_data(fullname(\core_user::get_user($users[3])), 'risk', null, $snaps),
            fn($i) => (int) $i['u']->id === $users[3]
        ));
        $this->assertNull($found[0]['maxscore']);
        $subject = array_values(array_filter(sitestats::subjects($snaps), fn($c) => $c['id'] === $course))[0];
        // Students 0, 1 and 5 at high risk; 3 (dismissed) does not count.
        $this->assertSame(3, $subject['high']);
    }

    /**
     * Last action on each student: "pending" does not count and a later risk file prevails over the follow-up.
     */
    public function test_last_followups_ignore_pending(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $fup = fn($uid, $status, $t) => $DB->insert_record('local_alertatemprana_fup', (object) ['courseid' => 3,
            'userid' => $uid, 'authorid' => 2, 'status' => $status, 'note' => '', 'messagesent' => 0, 'timecreated' => $t,
            'nextreview' => 0, 'reviewnotified' => 0]);
        $fup(10, 'pending', 500);
        $fup(11, 'contacted', 500);
        $fup(11, 'pending', 900);
        $fup(12, 'contacted', 500);
        $DB->insert_record('local_alertatemprana_exp', (object) ['courseid' => 3, 'userid' => 12, 'seq' => 1,
            'timecreated' => 800, 'timemodified' => 800, 'usermodified' => 2]);
        $last = sitestats::last_followups([10, 11, 12]);
        $this->assertArrayNotHasKey(10, $last[3]);
        $this->assertSame(500, $last[3][11]);
        $this->assertSame(800, $last[3][12]);
    }

    /**
     * The summary of the day counts per year (all the students of its cohorts) and in the site, with the dismissed
     * alerts as low risk and "without follow-up" with the rule of My year.
     */
    public function test_store_day_counts_by_year_and_site(): void {
        global $DB;
        $this->resetAfterTest();
        [$catid, , , $today] = $this->setup_year();
        $this->assertTrue(sitestats::store_day($today));
        $rows = $DB->get_records('local_alertatemprana_daystat', ['snapdate' => $today], '', 'categoryid, students, high,
            medium, unattended');
        $this->assertEquals(
            ['students' => 5, 'high' => 2, 'medium' => 1, 'unattended' => 1],
            array_diff_key((array) $rows[$catid], ['categoryid' => 1])
        );
        // The site: the 5 students with snapshots (also the one who is not in any year).
        $this->assertEquals(
            ['students' => 5, 'high' => 3, 'medium' => 1, 'unattended' => 2],
            array_diff_key((array) $rows[0], ['categoryid' => 1])
        );
        // Recalculating the same day does not duplicate.
        sitestats::store_day($today);
        $this->assertSame(2, $DB->count_records('local_alertatemprana_daystat', ['snapdate' => $today]));
    }

    /**
     * The task fills the previous days (without "without follow-up") and the evolution comes from the summary, one date per week.
     */
    public function test_run_backfills_and_evolution_reads_summary(): void {
        global $DB;
        $this->resetAfterTest();
        [$catid, , , $today] = $this->setup_year();
        $this->assertSame(11, sitestats::run());
        $this->assertSame(22, $DB->count_records('local_alertatemprana_daystat'));
        $this->assertSame(-1, (int) $DB->get_field(
            'local_alertatemprana_daystat',
            'unattended',
            ['snapdate' => $today - 3 * DAYSECS, 'categoryid' => 0]
        ));
        // A second pass does not repeat days already calculated (only the last one, which is recalculated).
        $this->assertSame(1, sitestats::run());
        $points = sitestats::evolution();
        $this->assertSame([$today - 7 * DAYSECS, $today], array_column($points, 'date'));
        $this->assertSame(3, $points[1]['high']);
        $this->assertSame(1, $points[1]['other']);
        $this->assertSame([$today - 7 * DAYSECS, $today], array_column(sitestats::evolution($catid), 'date'));
    }

    /**
     * What was failed in the snapshot: per year and in the site (with and without 2 or more courses), "no data" in the
     * earlier days, the filtered global list and the students with 2 or more failed courses in the overview and its documents.
     */
    public function test_failed_by_year_site_and_list(): void {
        global $DB;
        $this->resetAfterTest();
        // The configuration of the courses stays in memory by id, and ids are repeated between tests.
        (new \ReflectionProperty(\local_alertatemprana\local\config::class, 'loaded'))->setValue(null, []);
        $this->setAdminUser();
        [$catid, $course, $users, $today] = $this->setup_year();
        // Another course of student 0, also with the failing total: they have 2.
        $course2 = (int) $this->getDataGenerator()->create_course()->id;
        $this->snap($course2, $users[0], $today, calculator::LEVEL_LOW);
        $set = function (int $cid, int $uid, ?int $evals, ?int $failing) use ($DB, $today): void {
            $id = $DB->get_field('local_alertatemprana_snap', 'id', ['courseid' => $cid, 'userid' => $uid, 'snapdate' => $today]);
            $DB->update_record('local_alertatemprana_snap', (object) ['id' => $id, 'failedevals' => $evals,
                'totalfailing' => $failing]);
        };
        $set($course, $users[0], 3, 1);
        $set($course2, $users[0], 1, 1);
        $set($course, $users[1], 1, 0);
        $set($course, $users[2], 0, null);
        $set($course, $users[5], 2, 1);
        $this->assertSame(11, sitestats::run());
        $fields = 'categoryid, failing, failing2, failed';
        $rows = $DB->get_records('local_alertatemprana_daystat', ['snapdate' => $today], '', $fields);
        $nocat = ['categoryid' => 1];
        $this->assertEquals(['failing' => 1, 'failing2' => 1, 'failed' => 2], array_diff_key((array) $rows[$catid], $nocat));
        $this->assertEquals(['failing' => 2, 'failing2' => 1, 'failed' => 3], array_diff_key((array) $rows[0], $nocat));
        // The earlier days do not have the data.
        $before = ['snapdate' => $today - DAYSECS, 'categoryid' => 0];
        $this->assertSame(-1, (int) $DB->get_field('local_alertatemprana_daystat', 'failing', $before));

        $snaps = views::latest_snapshots();
        $ids = fn(array $list) => array_map(fn($i) => (int) $i['u']->id, $list);
        $this->assertSame([$users[0], $users[5]], $ids(views::global_data('', 'failing', null, $snaps)));
        $this->assertSame([$users[0]], $ids(views::global_data('', 'failing2', null, $snaps)));

        $p = sitestats::panorama($snaps);
        $this->assertSame(1, $p['years'][0]['failing']);
        $this->assertCount(1, $p['failstudents']);
        $this->assertSame($users[0], $p['failstudents'][0]['userid']);
        $this->assertSame('Primer año', $p['failstudents'][0]['year']);
        $this->assertSame(2, $p['failstudents'][0]['n']);
        // Fewer than 10 students per course: none enters "with most failing".
        $this->assertSame([], $p['failsubjects']);
        $this->assertStringStartsWith('%PDF', sitereport::pdf($p));
        $x = new \local_alertatemprana\local\xlsx('t');
        sitereport::xlsx_sheets($x, $p);
        $this->assertStringStartsWith('PK', $x->content());
        $view = views::global_list('', 'failing2', 0);
        $this->assertSame(1, $view['total']);
        $this->assertTrue($view['panorama']['showfailed']);
        $this->assertTrue($view['rows'][0]['hasfailing']);
    }

    /**
     * Overview: years with their coordinator and groups without tutor, courses with at least 10 students; PDF and Excel
     * are generated.
     */
    public function test_panorama_and_documents(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$catid, , , $today] = $this->setup_year();
        $empty = sitestats::panorama([]);
        $this->assertSame(0, $empty['date']);
        sitestats::run();
        $p = sitestats::panorama(views::latest_snapshots());
        $this->assertSame($today, $p['date']);
        $this->assertCount(1, $p['years']);
        $this->assertSame($catid, $p['years'][0]['id']);
        $this->assertSame('', $p['years'][0]['coordinator']);
        $this->assertSame(2, $p['years'][0]['noguide']);
        // The course has 5 students, fewer than the minimum 10: it does not enter "with most risk".
        $this->assertSame([], $p['subjects']);
        $this->assertStringStartsWith('%PDF', sitereport::pdf($p));
        $this->assertStringStartsWith('%PDF', sitereport::pdf($empty));
    }

    /**
     * The year of a course is the year category that contains it (even if it is in a subcategory); outside a year,
     * its own category. The year with the highest percentage at risk is highlighted only if there are at least two to compare.
     */
    public function test_course_year_and_riskiest_years(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $year = $gen->create_category(['name' => 'Primer Año']);
        $semester = $gen->create_category(['name' => 'Semestre 1', 'parent' => $year->id]);
        $other = $gen->create_category(['name' => 'Posgrado']);
        $gen->create_cohort(['contextid' => \context_coursecat::instance($year->id)->id, 'name' => 'Brigada 1']);
        $years = \local_alertatemprana\local\guides::cohort_categories();
        $this->assertSame('Primer Año', sitestats::course_year((int) $semester->id, $years));
        $this->assertSame('Primer Año', sitestats::course_year((int) $year->id, $years));
        $this->assertSame('Posgrado', sitestats::course_year((int) $other->id, $years));
        $this->assertSame('', sitestats::course_year(0, $years));

        $rows = [
            ['id' => 7, 'students' => 30, 'high' => 3, 'medium' => 3],
            ['id' => 8, 'students' => 10, 'high' => 2, 'medium' => 2],
            ['id' => 9, 'students' => 0, 'high' => 0, 'medium' => 0],
        ];
        $this->assertSame([8], sitestats::riskiest_years($rows));
        $this->assertSame([], sitestats::riskiest_years([$rows[0], $rows[2]]));
        // Tied: all of them, unless there is nothing to tell apart. A year without data does not compare.
        $tied = ['id' => 10, 'students' => 5, 'high' => 2, 'medium' => 0];
        $this->assertSame([8, 10], sitestats::riskiest_years([...$rows, $tied]));
        $this->assertSame([], sitestats::riskiest_years([$rows[1], $tied]));
        $this->assertSame([], sitestats::riskiest_years([$tied, ['id' => 11, 'students' => 5, 'high' => 0, 'medium' => 0,
            'nodata' => true]]));
        $this->assertSame([], sitestats::riskiest_years([
            ['id' => 7, 'students' => 5, 'high' => 0, 'medium' => 0],
            ['id' => 8, 'students' => 5, 'high' => 0, 'medium' => 0],
        ]));
    }

    /**
     * Each student of the global list carries the exact address of the list (filters and page) to go back to it.
     */
    public function test_global_list_rows_carry_return_url(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$catid, , $users] = $this->setup_year();
        $base = new \moodle_url('/local/alertatemprana/mybrigades.php', ['tab' => 'all']);
        $ctx = views::global_list('', 'high', 0, $base, 'y' . $catid);
        $this->assertNotEmpty($ctx['rows']);
        $url = new \moodle_url($ctx['rows'][0]['url']);
        $back = new \moodle_url($url->get_param('returnurl'));
        $this->assertStringEndsWith('/local/alertatemprana/mybrigades.php', $back->get_path(false));
        $this->assertSame(['tab' => 'all', 'filter' => 'high', 'brigade' => 'y' . $catid], $back->params());
        $this->assertNotContains((string) $users[5], array_map(
            fn($r) => (new \moodle_url($r['url']))->get_param('userid'),
            $ctx['rows']
        ));
    }

    /**
     * Each card of the overview says the number of students of the list it opens, whatever happens after the night: a
     * course without a snapshot, a follow-up, a dismissal, a hidden course or a deleted user. So does the table per year.
     */
    public function test_cards_match_the_list(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$catid, $course, $users, $today] = $this->setup_year();
        // Another course: student 0 fails it, student 2 is at high risk in it and student 4 only has this one.
        $other = (int) $this->getDataGenerator()->create_course()->id;
        foreach ([[0, calculator::LEVEL_LOW], [2, calculator::LEVEL_HIGH], [4, calculator::LEVEL_MEDIUM]] as [$i, $level]) {
            for ($d = 10; $d >= 0; $d--) {
                $this->snap($other, $users[$i], $today - $d * DAYSECS, $level);
            }
        }
        $DB->set_field('local_alertatemprana_snap', 'failedevals', 0, []);
        $DB->set_field('local_alertatemprana_snap', 'failedevals', 2, ['courseid' => $other, 'userid' => $users[0]]);
        $DB->set_field('local_alertatemprana_snap', 'totalfailing', 1, ['courseid' => $other, 'userid' => $users[0]]);
        sitestats::run();

        $check = function (string $case, array $expected) use ($catid): void {
            $snaps = views::latest_snapshots();
            $p = sitestats::panorama($snaps);
            $year = views::brigade_filter('y' . $catid)['userids'];
            foreach (['high', 'medium', 'unattended', 'failing', 'failing2', 'failed'] as $i => $filter) {
                $this->assertCount($p['site'][$filter], views::global_data('', $filter, null, $snaps), "$case: $filter");
                $this->assertCount(
                    $p['years'][0][$filter],
                    views::global_data('', $filter, $year, $snaps),
                    "$case: $filter in the year"
                );
                $this->assertSame($expected[$i], $p['site'][$filter], "$case: figure of $filter");
            }
        };
        // High: 0, 1, 2 and 5 (3 is dismissed). Medium: 4. Without follow-up: 0, 2 and 5.
        $check('after the night', [4, 1, 3, 1, 0, 1]);

        $DB->insert_record('local_alertatemprana_fup', (object) ['courseid' => $course, 'userid' => $users[0],
            'authorid' => 2, 'status' => 'contacted', 'note' => '', 'timecreated' => time()]);
        $check('follow-up in the morning', [4, 1, 2, 1, 0, 1]);

        $DB->insert_record('local_alertatemprana_dis', (object) ['courseid' => $other, 'userid' => $users[2],
            'reason' => 'medical', 'note' => '', 'active' => 1, 'timeuntil' => 0, 'authorid' => 2, 'timecreated' => time()]);
        $check('dismissal in the morning', [3, 2, 1, 1, 0, 1]);

        // The course has no snapshot of the last night: its previous one counts, in the cards and in the list.
        $DB->delete_records('local_alertatemprana_snap', ['courseid' => $other, 'snapdate' => $today]);
        sitestats::store_day($today);
        $check('course without a snapshot that night', [3, 2, 1, 1, 0, 1]);

        $DB->set_field('user', 'deleted', 1, ['id' => $users[5]]);
        $check('deleted user', [2, 2, 0, 1, 0, 1]);

        $DB->set_field('course', 'visible', 0, ['id' => $other]);
        $check('hidden course', [2, 1, 0, 0, 0, 0]);
    }

    /**
     * The cards open the list of the whole site, the one in use is marked and the filters of the cards only have a button
     * while they are on.
     */
    public function test_cards_open_their_list(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$catid] = $this->setup_year();
        sitestats::run();
        $filters = fn(array $ctx) => array_map(
            fn($c) => (new \moodle_url($c['url']))->get_param('filter'),
            $ctx['chips']
        );
        $active = fn(array $ctx) => array_values(array_filter($ctx['panorama']['kpis'], fn($k) => $k['active']));
        $ctx = views::global_list('', 'risk', 0);
        $this->assertNotContains('medium', $filters($ctx));
        $this->assertSame([], $active($ctx));

        $ctx = views::global_list('', 'medium', 0);
        $this->assertContains('medium', $filters($ctx));
        $this->assertCount(1, $active($ctx));
        $this->assertSame(1, $active($ctx)[0]['value']);
        $this->assertSame('medium', (new \moodle_url($active($ctx)[0]['url']))->get_param('filter'));

        // With a year chosen, the list is no longer that of the card.
        $this->assertSame([], $active(views::global_list('', 'medium', 0, null, 'y' . $catid)));

        // Whoever cannot appoint tutors has no link in the card of the groups without one.
        $urls = array_column($ctx['panorama']['kpis'], 'url');
        $this->assertStringContainsString('guides.php', end($urls));
        $this->setUser($this->getDataGenerator()->create_user());
        $urls = array_column(views::global_list('', 'risk', 0)['panorama']['kpis'], 'url');
        $this->assertSame('', end($urls));
    }
}
