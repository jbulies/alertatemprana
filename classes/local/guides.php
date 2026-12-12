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

namespace local_alertatemprana\local;

/**
 * Class tutors (of a cohort) and year coordinators (of a category with cohorts).
 *
 * Access comes from the appointment and lasts as long as its period (plus a few days of grace to consult): nobody
 * is enrolled and no Moodle roles are assigned. Appointments are never deleted: they remain as history.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guides {
    /** @var string Class tutor of a cohort. */
    public const ROLE_GUIDE = 'guide';
    /** @var string Year coordinator of a category. */
    public const ROLE_COORDINATOR = 'coordinator';

    /** @var string Appointments table. */
    public const TABLE = 'local_alertatemprana_guide';
    /** @var int Days after which an appointment without end date is flagged for review. */
    public const OLDDAYS = 300;

    /**
     * Days the tutor keeps access after their period ends.
     *
     * @return int
     */
    public static function grace_days(): int {
        $days = get_config('local_alertatemprana', 'guidegrace');
        return $days === false || $days === '' ? 15 : max(0, (int) $days);
    }

    /**
     * Which grades the tutor sees: levels (only level and reasons), failed (also the failed assessments) or all.
     *
     * @return string
     */
    public static function grades_mode(): string {
        $mode = (string) get_config('local_alertatemprana', 'guidegrades');
        return in_array($mode, ['levels', 'all'], true) ? $mode : 'failed';
    }

    /**
     * Which grades the current user sees in My year, My group, the view of a year, their reports and the global view of the
     * student: the site setting, except that whoever sees everything (management) always sees at least what was failed, as
     * on the global page.
     *
     * @return string levels, failed or all
     */
    public static function grades_mode_for_user(): string {
        $mode = self::grades_mode();
        return $mode === 'levels' && self::can_view_all() ? 'failed' : $mode;
    }

    /**
     * The appointment is current (with grace to consult or without it, to manage).
     *
     * @param \stdClass $a
     * @param bool $grace
     * @param int|null $now
     * @return bool
     */
    public static function is_live(\stdClass $a, bool $grace = true, ?int $now = null): bool {
        $now = $now ?? time();
        if ((int) $a->timestart > $now) {
            return false;
        }
        $end = (int) $a->timeend;
        return $end === 0 || $now <= $end + ($grace ? self::grace_days() * DAYSECS : 0);
    }

    /**
     * Current appointments of a user.
     *
     * @param int $userid
     * @param bool $grace Count the grace days after the end of the period.
     * @return \stdClass[]
     */
    public static function active(int $userid, bool $grace = true): array {
        global $DB;
        // First the year coordinator ones and, within each role, the most recent first.
        $records = $DB->get_records(self::TABLE, ['userid' => $userid], 'role ASC, timestart DESC, id DESC');
        // The same role in the same cohort or category counts once, even if appointed twice.
        $seen = [];
        $live = [];
        foreach ($records as $id => $a) {
            $key = $a->role . ':' . ($a->role === self::ROLE_GUIDE ? (int) $a->cohortid : (int) $a->categoryid);
            if (!isset($seen[$key]) && self::is_live($a, $grace) && self::target_exists($a)) {
                $seen[$key] = true;
                $live[$id] = $a;
            }
        }
        return $live;
    }

    /**
     * The current user sees the students of all courses (manager or administrator).
     *
     * @return bool
     */
    public static function can_view_all(): bool {
        return has_capability('local/alertatemprana:viewglobal', \context_system::instance());
    }

    /**
     * Name of the entry in the top bar according to the highest role of the current user ('' = no access).
     *
     * @return string
     */
    public static function nav_label(): string {
        global $USER;
        if (self::can_view_all() || self::can_manage_all()) {
            return get_string('pluginname', 'local_alertatemprana');
        }
        $roles = array_map(fn($a) => $a->role, self::active((int) $USER->id));
        if (in_array(self::ROLE_COORDINATOR, $roles, true)) {
            return get_string('nav_myyear', 'local_alertatemprana');
        }
        return $roles ? get_string('nav_mybrigade', 'local_alertatemprana') : '';
    }

    /**
     * The cohort or category of the appointment still exists.
     *
     * @param \stdClass $a
     * @return bool
     */
    private static function target_exists(\stdClass $a): bool {
        global $DB;
        if ($a->role === self::ROLE_GUIDE) {
            return $DB->record_exists('cohort', ['id' => $a->cohortid]);
        }
        return $DB->record_exists('course_categories', ['id' => $a->categoryid]);
    }

    /**
     * The user can appoint year coordinators and tutors in all categories.
     *
     * @return bool
     */
    public static function can_manage_all(): bool {
        return has_capability('local/alertatemprana:manageguides', \context_system::instance());
    }

    /**
     * The current user can appoint tutors in the category (administrator or current year coordinator of that category).
     *
     * @param int $categoryid
     * @return bool
     */
    public static function can_manage_category(int $categoryid): bool {
        global $USER;
        if (self::can_manage_all()) {
            return true;
        }
        foreach (self::active((int) $USER->id, false) as $a) {
            if ($a->role === self::ROLE_COORDINATOR && (int) $a->categoryid === $categoryid) {
                return true;
            }
        }
        return false;
    }

    /**
     * Categories with cohorts defined (those managed here), sorted as in Moodle.
     *
     * @return \core_course_category[] id => category
     */
    public static function cohort_categories(): array {
        global $DB;
        $sql = "SELECT DISTINCT ctx.instanceid
                  FROM {cohort} c
                  JOIN {context} ctx ON ctx.id = c.contextid AND ctx.contextlevel = :level";
        $ids = $DB->get_fieldset_sql($sql, ['level' => CONTEXT_COURSECAT]);
        $out = [];
        foreach ($ids as $id) {
            $cat = \core_course_category::get((int) $id, IGNORE_MISSING, true);
            if ($cat) {
                $out[(int) $id] = $cat;
            }
        }
        uasort($out, fn($a, $b) => (int) $a->sortorder <=> (int) $b->sortorder);
        return $out;
    }

    /**
     * Categories the current user can manage.
     *
     * @return \core_course_category[]
     */
    public static function manageable_categories(): array {
        $all = self::cohort_categories();
        if (self::can_manage_all()) {
            return $all;
        }
        return array_filter($all, fn($cat) => self::can_manage_category((int) $cat->id));
    }

    /**
     * Cohorts defined in a category.
     *
     * @param int $categoryid
     * @return \stdClass[] id => cohort (id, name, idnumber)
     */
    public static function category_cohorts(int $categoryid): array {
        global $DB;
        $context = \context_coursecat::instance($categoryid, IGNORE_MISSING);
        if (!$context) {
            return [];
        }
        return $DB->get_records('cohort', ['contextid' => $context->id], 'name', 'id, name, idnumber');
    }

    /**
     * Category where a cohort is defined (0 if it is a site cohort).
     *
     * @param int $cohortid
     * @return int
     */
    public static function cohort_category(int $cohortid): int {
        global $DB;
        $sql = "SELECT ctx.instanceid
                  FROM {cohort} c
                  JOIN {context} ctx ON ctx.id = c.contextid AND ctx.contextlevel = :level
                 WHERE c.id = :id";
        return (int) $DB->get_field_sql($sql, ['level' => CONTEXT_COURSECAT, 'id' => $cohortid]);
    }

    /**
     * Students covered by an appointment: those of its cohort or those of all the cohorts of its category.
     *
     * @param \stdClass $a
     * @return int[] userid => cohortid (the smallest if they are in several)
     */
    public static function students(\stdClass $a): array {
        global $DB;
        $cohortids = $a->role === self::ROLE_GUIDE ? [(int) $a->cohortid]
            : array_map('intval', array_keys(self::category_cohorts((int) $a->categoryid)));
        if (!$cohortids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($cohortids, SQL_PARAMS_NAMED, 'co');
        $sizes = $DB->get_records_sql_menu(
            "SELECT cohortid, COUNT(1) FROM {cohort_members} WHERE cohortid $in GROUP BY cohortid",
            $params
        );
        $sql = "SELECT cm.id, cm.cohortid, cm.userid
                  FROM {cohort_members} cm
                  JOIN {user} u ON u.id = cm.userid AND u.deleted = 0
                 WHERE cm.cohortid $in";
        $out = [];
        foreach (helper::fetch($sql, $params) as $m) {
            $uid = (int) $m->userid;
            $cid = (int) $m->cohortid;
            if (!isset($out[$uid]) || (int) ($sizes[$cid] ?? 0) < (int) ($sizes[$out[$uid]] ?? 0)) {
                $out[$uid] = $cid;
            }
        }
        return $out;
    }

    /**
     * The user can see that student as tutor or year coordinator.
     *
     * @param int $viewerid
     * @param int $studentid
     * @param bool $grace Count the consultation days after finishing (false: only current appointments).
     * @return bool
     */
    public static function can_view_student(int $viewerid, int $studentid, bool $grace = true): bool {
        foreach (self::active($viewerid, $grace) as $a) {
            if (isset(self::students($a)[$studentid])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Group (cohort) of each student in a course: the smallest cohort of the course category.
     *
     * @param int $courseid
     * @param int[] $uids
     * @return int[] userid => cohortid (only those with a cohort group in that course)
     */
    public static function course_cohorts(int $courseid, array $uids): array {
        if (!brigades::uses_cohorts($courseid)) {
            return [];
        }
        $byuser = brigades::resolve($courseid)['byuser'];
        $out = [];
        foreach ($uids as $uid) {
            $ids = (array) ($byuser[(int) $uid] ?? []);
            if ($ids) {
                $out[(int) $uid] = (int) reset($ids);
            }
        }
        return $out;
    }

    /**
     * Current class tutors of each cohort.
     *
     * @param int[] $cohortids
     * @return \stdClass[][] cohortid => [userid => user]
     */
    public static function cohort_guide_users(array $cohortids): array {
        global $DB;
        $cohortids = array_values(array_unique(array_map('intval', $cohortids)));
        if (!$cohortids) {
            return [];
        }
        $now = time();
        [$in, $params] = $DB->get_in_or_equal($cohortids, SQL_PARAMS_NAMED, 'co');
        $records = $DB->get_records_select(
            self::TABLE,
            "role = :role AND cohortid $in AND timestart <= :now1 AND (timeend = 0 OR timeend >= :now2)",
            $params + ['role' => self::ROLE_GUIDE, 'now1' => $now, 'now2' => $now],
            'timestart ASC, id ASC'
        );
        if (!$records) {
            return [];
        }
        [$uin, $uparams] = $DB->get_in_or_equal(array_unique(array_column($records, 'userid')), SQL_PARAMS_NAMED, 'us');
        $users = $DB->get_records_select('user', "deleted = 0 AND id $uin", $uparams);
        $out = [];
        foreach ($records as $r) {
            if (isset($users[$r->userid])) {
                $out[(int) $r->cohortid][(int) $r->userid] = $users[$r->userid];
            }
        }
        return $out;
    }

    /**
     * Class tutors of each student in a course: those of their group in that course. If the course groups do not come
     * from cohorts, those of any of their cohorts.
     *
     * @param int $courseid
     * @param int[] $uids
     * @return string[] userid => names
     */
    public static function guides_in_course(int $courseid, array $uids): array {
        if (!brigades::uses_cohorts($courseid)) {
            return self::guides_of($uids);
        }
        $cohorts = self::course_cohorts($courseid, $uids);
        $guides = self::cohort_guide_users(array_values($cohorts));
        $out = [];
        foreach ($cohorts as $uid => $cid) {
            if (!empty($guides[$cid])) {
                $out[$uid] = implode(', ', array_map(fn($u) => fullname($u), $guides[$cid]));
            }
        }
        return $out;
    }

    /**
     * "Container" cohorts of a category: they have members, but all of them are also in another smaller cohort of the
     * category (for example, a cohort with the whole year). They are not groups: they are not listed to appoint tutors nor
     * in the reports. Empty cohorts are listed (a new group still without students).
     *
     * @param int $categoryid
     * @return bool[] cohortid => true
     */
    public static function container_cohorts(int $categoryid): array {
        $cohorts = self::category_cohorts($categoryid);
        if (count($cohorts) < 2) {
            return [];
        }
        $primary = self::students((object) ['role' => self::ROLE_COORDINATOR, 'categoryid' => $categoryid]);
        $withprimary = array_flip(array_values($primary));
        global $DB;
        [$in, $params] = $DB->get_in_or_equal(array_keys($cohorts), SQL_PARAMS_NAMED, 'co');
        $sizes = $DB->get_records_sql_menu(
            "SELECT cohortid, COUNT(1) FROM {cohort_members} WHERE cohortid $in GROUP BY cohortid",
            $params
        );
        $out = [];
        foreach ($cohorts as $id => $c) {
            if (!empty($sizes[$id]) && !isset($withprimary[(int) $id])) {
                $out[(int) $id] = true;
            }
        }
        return $out;
    }

    /**
     * Cohorts of the category that are groups (without the "container" ones).
     *
     * @param int $categoryid
     * @return \stdClass[] cohortid => cohort
     */
    public static function brigade_cohorts(int $categoryid): array {
        return array_diff_key(self::category_cohorts($categoryid), self::container_cohorts($categoryid));
    }

    /**
     * Groups of all categories at once, with the same rule as brigade_cohorts() but in two queries in
     * total (for the filter of the global list, shown on every visit).
     *
     * @return \stdClass[][] categoryid => (cohortid => cohort with id, name), without the categories without groups
     */
    public static function all_brigade_cohorts(): array {
        global $DB;
        $level = ['level' => CONTEXT_COURSECAT];
        $cohorts = $DB->get_records_sql(
            "SELECT c.id, c.name, ctx.instanceid AS categoryid
               FROM {cohort} c
               JOIN {context} ctx ON ctx.id = c.contextid AND ctx.contextlevel = :level
           ORDER BY c.name",
            $level
        );
        if (!$cohorts) {
            return [];
        }
        // Size of each cohort and main cohort (the smallest) of each student within each category.
        $members = helper::fetch(
            "SELECT cm.id, cm.cohortid, cm.userid, u.deleted
               FROM {cohort_members} cm
               JOIN {cohort} c ON c.id = cm.cohortid
               JOIN {context} ctx ON ctx.id = c.contextid AND ctx.contextlevel = :level
               JOIN {user} u ON u.id = cm.userid",
            $level
        );
        $sizes = [];
        foreach ($members as $m) {
            $sizes[(int) $m->cohortid] = ($sizes[(int) $m->cohortid] ?? 0) + 1;
        }
        $primary = [];
        foreach ($members as $m) {
            if ((int) $m->deleted) {
                continue;
            }
            $cid = (int) $m->cohortid;
            $key = (int) $cohorts[$cid]->categoryid . ':' . (int) $m->userid;
            if (!isset($primary[$key]) || $sizes[$cid] < $sizes[$primary[$key]]) {
                $primary[$key] = $cid;
            }
        }
        $isprimary = array_flip(array_values($primary));
        $bycat = [];
        foreach ($cohorts as $id => $c) {
            $bycat[(int) $c->categoryid][(int) $id] = $c;
        }
        $out = [];
        foreach ($bycat as $catid => $list) {
            // As container_cohorts(): with a single cohort there is no container; with several, it is the one that has
            // students and is the main one of none.
            if (count($list) > 1) {
                $list = array_filter($list, fn($c) => empty($sizes[(int) $c->id]) || isset($isprimary[(int) $c->id]));
            }
            if ($list) {
                $out[$catid] = $list;
            }
        }
        return $out;
    }

    /**
     * Current class tutors of a student (to show them in the courses).
     *
     * @param int[] $studentids
     * @return string[] studentid => names of their tutors
     */
    public static function guides_of(array $studentids): array {
        global $DB;
        if (!$studentids) {
            return [];
        }
        $now = time();
        $sql = "SELECT g.id, g.userid AS guideid, g.timestart, g.timeend, cm.userid AS studentid
                  FROM {local_alertatemprana_guide} g
                  JOIN {cohort_members} cm ON cm.cohortid = g.cohortid
                 WHERE g.role = :role AND g.timestart <= :now1 AND (g.timeend = 0 OR g.timeend >= :now2)";
        $byid = [];
        $guideids = [];
        $wanted = array_flip(array_map('intval', $studentids));
        foreach (helper::fetch($sql, ['role' => self::ROLE_GUIDE, 'now1' => $now, 'now2' => $now]) as $r) {
            if (isset($wanted[(int) $r->studentid])) {
                $byid[(int) $r->studentid][(int) $r->guideid] = true;
                $guideids[(int) $r->guideid] = true;
            }
        }
        if (!$byid) {
            return [];
        }
        $users = $DB->get_records_list('user', 'id', array_keys($guideids));
        $out = [];
        foreach ($byid as $sid => $gids) {
            $names = [];
            foreach (array_keys($gids) as $gid) {
                if (isset($users[$gid])) {
                    $names[] = fullname($users[$gid]);
                }
            }
            $out[$sid] = implode(', ', $names);
        }
        return $out;
    }

    /**
     * Students of a course the current user tutors (to mark them as "Your group"). Only the role of
     * class tutor counts: the year coordinator would get all the students of their year, and a mark on all tells nothing.
     *
     * @param int[] $studentids
     * @return bool[] userid => true
     */
    public static function mine(array $studentids): array {
        global $USER;
        $out = [];
        $wanted = array_flip(array_map('intval', $studentids));
        foreach (self::active((int) $USER->id, false) as $a) {
            if ($a->role !== self::ROLE_GUIDE) {
                continue;
            }
            foreach (array_keys(self::students($a)) as $uid) {
                if (isset($wanted[$uid])) {
                    $out[$uid] = true;
                }
            }
        }
        return $out;
    }

    /**
     * Appoints a tutor (cohort) or a year coordinator (category).
     *
     * @param string $role
     * @param int $targetid Cohort (tutor) or category (year coordinator).
     * @param int $userid
     * @param int $timestart
     * @param int $timeend 0 = no end date.
     * @param bool $replace Close today the current appointments of the same role on that target.
     * @return int Appointment id.
     */
    public static function assign(string $role, int $targetid, int $userid, int $timestart, int $timeend, bool $replace): int {
        global $DB, $USER;
        $now = time();
        if ($role === self::ROLE_GUIDE) {
            $cohort = $DB->get_record('cohort', ['id' => $targetid], 'id, name', MUST_EXIST);
            $categoryid = self::cohort_category($targetid);
            $name = $cohort->name;
            $where = ['role' => $role, 'cohortid' => $targetid];
        } else {
            $category = \core_course_category::get($targetid, MUST_EXIST, true);
            $categoryid = $targetid;
            $name = $category->name;
            $where = ['role' => $role, 'categoryid' => $targetid];
        }
        if ($replace) {
            foreach ($DB->get_records(self::TABLE, $where) as $old) {
                if (self::is_live($old, false) && (int) $old->userid !== $userid) {
                    self::finish((int) $old->id, max((int) $old->timestart, $timestart - 1));
                }
            }
        }
        // If the person is already appointed there (current), it is not duplicated: the end date is updated.
        foreach ($DB->get_records(self::TABLE, $where + ['userid' => $userid]) as $same) {
            if (self::is_live($same, false)) {
                $DB->update_record(self::TABLE, (object) ['id' => $same->id, 'timeend' => $timeend,
                    'usermodified' => (int) $USER->id, 'timemodified' => $now]);
                return (int) $same->id;
            }
        }
        $id = (int) $DB->insert_record(self::TABLE, (object) [
            'role' => $role,
            'cohortid' => $role === self::ROLE_GUIDE ? $targetid : 0,
            'categoryid' => $categoryid,
            'userid' => $userid,
            'name' => \core_text::substr(format_string($name), 0, 255),
            'timestart' => $timestart,
            'timeend' => $timeend,
            'usermodified' => (int) $USER->id,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        \local_alertatemprana\event\guide_assigned::create([
            'context' => \context_system::instance(),
            'objectid' => $id,
            'relateduserid' => $userid,
            'other' => ['role' => $role],
        ])->trigger();
        return $id;
    }

    /**
     * Ends an appointment (it stays in the history).
     *
     * @param int $id
     * @param int|null $when End date (default, now).
     */
    public static function finish(int $id, ?int $when = null): void {
        global $DB, $USER;
        $a = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        $DB->update_record(self::TABLE, (object) [
            'id' => $id,
            'timeend' => $when ?? time(),
            'usermodified' => (int) $USER->id,
            'timemodified' => time(),
        ]);
        \local_alertatemprana\event\guide_unassigned::create([
            'context' => \context_system::instance(),
            'objectid' => $id,
            'relateduserid' => (int) $a->userid,
            'other' => ['role' => $a->role],
        ])->trigger();
    }

    /**
     * Appointments of a category (year coordinators of the category and tutors of its cohorts), current first.
     *
     * @param int $categoryid
     * @return \stdClass[]
     */
    public static function for_category(int $categoryid): array {
        global $DB;
        return $DB->get_records(self::TABLE, ['categoryid' => $categoryid], 'timeend ASC, timestart DESC, id DESC');
    }
}
