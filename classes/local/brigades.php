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
 * Groups of students (class groups) of a course.
 *
 * They are taken from the cohorts of the course category: from the course category up to the first one that has
 * cohorts defined (site cohorts do not count). If there are none, or the site says so, the course groups are used.
 * Everything is read on the fly, so changes in the names or members of the cohorts show at once.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class brigades {
    /** @var string Category cohorts and, if there are none, course groups. */
    public const SOURCE_AUTO = 'auto';
    /** @var string Category cohorts only. */
    public const SOURCE_COHORTS = 'cohorts';
    /** @var string Course groups only. */
    public const SOURCE_GROUPS = 'groups';

    /** @var array Data already resolved in this request, per course. */
    private static $cache = [];

    /**
     * Forgets what was resolved in this request (tests or cohort changes within the same request).
     */
    public static function reset(): void {
        self::$cache = [];
    }

    /**
     * Source configured on the site.
     *
     * @return string
     */
    public static function setting(): string {
        $value = (string) get_config('local_alertatemprana', 'groupsource');
        return in_array($value, [self::SOURCE_COHORTS, self::SOURCE_GROUPS], true) ? $value : self::SOURCE_AUTO;
    }

    /**
     * Cohorts valid for a course: those of the nearest category (going up from the course one) that has any.
     *
     * @param int $categoryid
     * @return string[] cohortid => name
     */
    public static function category_cohorts(int $categoryid): array {
        global $DB;
        $category = $categoryid > 0 ? \core_course_category::get($categoryid, IGNORE_MISSING, true) : null;
        if (!$category) {
            return [];
        }
        $path = array_reverse(array_map('intval', explode('/', trim((string) $category->path, '/'))));
        $contexts = [];
        foreach ($path as $catid) {
            $ctx = \context_coursecat::instance($catid, IGNORE_MISSING);
            if ($ctx) {
                $contexts[(int) $ctx->id] = $catid;
            }
        }
        if (!$contexts) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($contexts), SQL_PARAMS_NAMED, 'cx');
        $bycontext = [];
        foreach ($DB->get_records_select('cohort', "contextid $in", $params, 'name', 'id, contextid, name') as $c) {
            $bycontext[(int) $c->contextid][(int) $c->id] = format_string($c->name);
        }
        foreach (array_keys($contexts) as $ctxid) {
            if (!empty($bycontext[$ctxid])) {
                return $bycontext[$ctxid];
            }
        }
        return [];
    }

    /**
     * Resolved groups of the course.
     *
     * @param int $courseid
     * @return array source (cohorts|groups), names (id => name), members (id => userids), byuser (userid => ids)
     */
    public static function resolve(int $courseid): array {
        if (isset(self::$cache[$courseid])) {
            return self::$cache[$courseid];
        }
        $setting = self::setting();
        $data = null;
        if ($setting !== self::SOURCE_GROUPS) {
            $data = self::from_cohorts($courseid);
            if ($setting === self::SOURCE_AUTO && !$data['names']) {
                $data = null;
            }
        }
        if ($data === null) {
            $data = self::from_groups($courseid);
        }
        return self::$cache[$courseid] = $data;
    }

    /**
     * Groups from the category cohorts (only those with students enrolled in the course).
     *
     * @param int $courseid
     * @return array
     */
    private static function from_cohorts(int $courseid): array {
        global $DB;
        $data = ['source' => self::SOURCE_COHORTS, 'names' => [], 'members' => [], 'byuser' => []];
        $categoryid = (int) $DB->get_field('course', 'category', ['id' => $courseid]);
        $cohorts = self::category_cohorts($categoryid);
        if (!$cohorts) {
            return $data;
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($cohorts), SQL_PARAMS_NAMED, 'co');
        $sql = "SELECT DISTINCT cm.cohortid, cm.userid
                  FROM {cohort_members} cm
                  JOIN {user_enrolments} ue ON ue.userid = cm.userid
                  JOIN {enrol} e ON e.id = ue.enrolid AND e.courseid = :courseid
                 WHERE cm.cohortid $in";
        $rs = $DB->get_recordset_sql($sql, $params + ['courseid' => $courseid]);
        foreach ($rs as $row) {
            $data['members'][(int) $row->cohortid][] = (int) $row->userid;
        }
        $rs->close();
        foreach ($cohorts as $id => $name) {
            if (!empty($data['members'][$id])) {
                $data['names'][$id] = $name;
            }
        }
        $data['members'] = array_intersect_key($data['members'], $data['names']);
        // Group of each student: the smallest cohort they belong to (if the year cohort is there too, the group wins).
        $sizes = $DB->get_records_sql_menu(
            "SELECT cohortid, COUNT(1) FROM {cohort_members} WHERE cohortid $in GROUP BY cohortid",
            $params
        );
        foreach ($data['members'] as $id => $uids) {
            foreach ($uids as $uid) {
                $data['byuser'][$uid][] = $id;
            }
        }
        foreach ($data['byuser'] as $uid => $ids) {
            usort($ids, fn($a, $b) => ((int) ($sizes[$a] ?? 0) <=> (int) ($sizes[$b] ?? 0)) ?: strcmp(
                $data['names'][$a],
                $data['names'][$b]
            ));
            $data['byuser'][$uid] = $ids;
        }
        return $data;
    }

    /**
     * Groups from the course groups.
     *
     * @param int $courseid
     * @return array
     */
    private static function from_groups(int $courseid): array {
        $data = ['source' => self::SOURCE_GROUPS, 'names' => [], 'members' => [], 'byuser' => []];
        foreach (groups_get_all_groups($courseid, 0, 0, 'g.id, g.name') as $g) {
            $data['names'][(int) $g->id] = format_string($g->name);
        }
        $sql = "SELECT gm.id, gm.userid, gm.groupid
                  FROM {groups_members} gm
                  JOIN {groups} g ON g.id = gm.groupid
                 WHERE g.courseid = :courseid";
        foreach (helper::fetch($sql, ['courseid' => $courseid]) as $row) {
            $data['members'][(int) $row->groupid][] = (int) $row->userid;
        }
        foreach ($data['names'] as $id => $name) {
            foreach ($data['members'][$id] ?? [] as $uid) {
                $data['byuser'][$uid][] = $id;
            }
        }
        foreach ($data['byuser'] as $uid => $ids) {
            usort($ids, fn($a, $b) => strcmp($data['names'][$a], $data['names'][$b]));
            $data['byuser'][$uid] = $ids;
        }
        return $data;
    }

    /**
     * The groups come from cohorts.
     *
     * @param int $courseid
     * @return bool
     */
    public static function uses_cohorts(int $courseid): bool {
        return self::resolve($courseid)['source'] === self::SOURCE_COHORTS;
    }

    /**
     * Groups the current user can choose in the filter (with separate groups, only their own).
     *
     * @param \stdClass $course
     * @param \context_course $context
     * @return \stdClass[] id => (id, name)
     */
    public static function visible(\stdClass $course, \context_course $context): array {
        $data = self::resolve((int) $course->id);
        $allowed = helper::allowed_userids($course, $context);
        $out = [];
        foreach ($data['names'] as $id => $name) {
            $members = $data['members'][$id] ?? [];
            if ($allowed !== null && !array_intersect($members, $allowed)) {
                continue;
            }
            $out[$id] = (object) ['id' => $id, 'name' => $name];
        }
        return $out;
    }

    /**
     * Students of a group of the course.
     *
     * @param int $courseid
     * @param int $id
     * @return int[]
     */
    public static function members(int $courseid, int $id): array {
        return self::resolve($courseid)['members'][$id] ?? [];
    }

    /**
     * Group of each student. With cohorts, only the smallest one (their group); with groups, all their groups.
     *
     * @param int $courseid
     * @return string[][] userid => [names]
     */
    public static function labels(int $courseid): array {
        $data = self::resolve($courseid);
        $out = [];
        foreach ($data['byuser'] as $uid => $ids) {
            $ids = $data['source'] === self::SOURCE_COHORTS ? array_slice($ids, 0, 1) : $ids;
            $out[$uid] = array_map(fn($id) => $data['names'][$id], $ids);
        }
        return $out;
    }

    /**
     * Group of a student as text.
     *
     * @param int $courseid
     * @param int $userid
     * @return string
     */
    public static function label(int $courseid, int $userid): string {
        return implode(', ', self::labels($courseid)[$userid] ?? []);
    }

    /**
     * Students who are in more than one group of the category (with cohorts).
     *
     * @param int $courseid
     * @return int[]
     */
    public static function in_several(int $courseid): array {
        $data = self::resolve($courseid);
        if ($data['source'] !== self::SOURCE_COHORTS) {
            return [];
        }
        // Being in a cohort and in another that contains it (the year and its group) is normal; a warning is shown only if the
        // two cohorts are not one inside the other.
        $sets = array_map('array_flip', $data['members']);
        $inside = fn(int $a, int $b) => !array_diff_key($sets[$a], $sets[$b]);
        $out = [];
        foreach ($data['byuser'] as $uid => $ids) {
            foreach ($ids as $i => $a) {
                foreach (array_slice($ids, $i + 1) as $b) {
                    if (!$inside($a, $b) && !$inside($b, $a)) {
                        $out[] = $uid;
                        continue 3;
                    }
                }
            }
        }
        return $out;
    }
}
