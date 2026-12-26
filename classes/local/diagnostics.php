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
 * Course diagnostics: detects what makes the calculation fail or drift from reality without anyone noticing
 * (logs turned off, dates, assessments without grades, pass grades, scales, assignments that do not count...).
 *
 * Each check returns a status: error (the calculation does not work properly), warning (results probably
 * distorted), info (worth knowing) or ok. Each one can be turned off in the course settings.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class diagnostics {
    /** @var string[] Checks, in display order. */
    public const CHECKS = [
        'logstore', 'loglifetime', 'logsilent', 'cron',
        'dates', 'enddate', 'nostudents', 'groups', 'guides',
        'noevals', 'nomanual', 'gaps', 'passgrade', 'scale', 'scaleitems', 'grademin', 'oldgrades', 'coursetotal',
        'assignnodue', 'assignteam',
        'snapshots', 'notify', 'exphours',
    ];

    /** @var string[] Order of severity. */
    public const STATUSES = ['error', 'warning', 'info', 'ok'];

    /** @var int Maximum items listed in each check. */
    private const MAXITEMS = 25;

    /**
     * Runs the active checks of the course.
     *
     * @param \stdClass $course
     * @param array $cfg
     * @return array ['results' => [key => result], 'disabled' => [key], 'counts' => [status => n]]
     */
    public static function run(\stdClass $course, array $cfg): array {
        // The 2 to 5 scale and its pass grade are only checked with the Cuban profile.
        $cuba = profile::is_cuba();
        if (!$cuba) {
            $cfg['diag_passmark'] = 0;
        }
        $ctx = self::context($course, $cfg);
        $results = [];
        $disabled = [];
        foreach (self::CHECKS as $key) {
            if ($key === 'scale' && !$cuba) {
                continue;
            }
            if (empty($cfg['diag_' . $key])) {
                $disabled[] = $key;
                continue;
            }
            try {
                $method = 'check_' . $key;
                $results[$key] = self::$method($course, $cfg, $ctx) + ['items' => [], 'a' => null, 'fixurl' => ''];
            } catch (\Throwable $e) {
                // A failing check must not prevent seeing the others.
                $results[$key] = ['status' => 'info', 'items' => [s($e->getMessage())], 'a' => null, 'fixurl' => '', 'failed' =>
                    true];
            }
        }
        $counts = array_fill_keys(self::STATUSES, 0);
        foreach ($results as $r) {
            $counts[$r['status']]++;
        }
        return ['results' => $results, 'disabled' => $disabled, 'counts' => $counts];
    }

    /**
     * Datos comunes a varias comprobaciones.
     *
     * @param \stdClass $course
     * @param array $cfg
     * @return array
     */
    private static function context(\stdClass $course, array $cfg): array {
        $context = \context_course::instance($course->id);
        $students = helper::get_students($context);
        $stores = array_filter(explode(',', (string) get_config('tool_log', 'enabled_stores')));
        $excludedgi = array_map('intval', $cfg['excludedgi']);
        $excludedcm = array_map('intval', $cfg['excluded']);
        $modinfo = get_fast_modinfo($course, -1);
        $items = [];
        foreach (validation::counted_items((int) $course->id) as $item) {
            if (!in_array($item->itemtype, ['manual', 'mod'], true) || in_array((int) $item->id, $excludedgi, true)) {
                continue;
            }
            if ($item->itemtype === 'mod') {
                $instances = $modinfo->get_instances_of($item->itemmodule);
                $cm = $instances[$item->iteminstance] ?? null;
                if (!$cm || $cm->deletioninprogress || in_array((int) $cm->id, $excludedcm, true)) {
                    continue;
                }
            }
            $items[(int) $item->id] = $item;
        }
        // Items with a Moodle scale that do not count in the risk (the option from which they pass is unknown).
        $uncounted = [];
        foreach (validation::outcome_items((int) $course->id, true) as $item) {
            $candidate = in_array($item->itemtype, ['manual', 'mod'], true) && $item->itemmodule !== 'quiz';
            $candidate = $candidate && !isset($items[(int) $item->id]) && !in_array((int) $item->id, $excludedgi, true);
            if ((int) $item->gradetype === 2 && $candidate) {
                $uncounted[(int) $item->id] = $item;
            }
        }
        return [
            'context' => $context,
            'students' => $students,
            'uncountedscales' => $uncounted,
            'logstandard' => in_array('logstore_standard', $stores, true),
            'items' => $items,
            'modinfo' => $modinfo,
            'minstart' => config::minstart((int) $course->id),
            'gradeurl' => (new \moodle_url('/grade/edit/tree/index.php', ['id' => $course->id]))->out(false),
            'editurl' => (new \moodle_url('/course/edit.php', ['id' => $course->id]))->out(false),
            'settingsurl' => helper::url((int) $course->id, 'settings')->out(false),
        ];
    }

    /**
     * Link to an administration page only if the user can open it.
     *
     * @param string $section
     * @return string
     */
    private static function adminurl(string $section): string {
        return has_capability('moodle/site:config', \context_system::instance())
            ? (new \moodle_url('/admin/settings.php', ['section' => $section]))->out(false) : '';
    }

    /**
     * Moodle's standard log (where accesses and activity come from) is enabled.
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_logstore(\stdClass $course, array $cfg, array $ctx): array {
        return $ctx['logstandard'] ? ['status' => 'ok'] : ['status' => 'error', 'fixurl' => self::adminurl('managelogging')];
    }

    /**
     * Logs are kept at least as long as the course lasts.
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_loglifetime(\stdClass $course, array $cfg, array $ctx): array {
        $days = (int) get_config('logstore_standard', 'loglifetime');
        if (!$ctx['logstandard'] || $days <= 0) {
            return ['status' => 'ok'];
        }
        $start = (int) $course->startdate;
        $end = (int) $course->enddate > $start ? (int) $course->enddate : time();
        $span = $start > 0 ? (int) ceil(($end - $start) / DAYSECS) : 0;
        if ($span > 0 && $days < $span) {
            return ['status' => 'warning', 'a' => (object) ['days' => $days, 'span' => $span], 'fixurl' =>
                self::adminurl('logsettingstandard')];
        }
        return ['status' => 'ok', 'a' => (object) ['days' => $days, 'span' => $span]];
    }

    /**
     * There is activity logged in the course in the last week (if the course is running).
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_logsilent(\stdClass $course, array $cfg, array $ctx): array {
        global $DB;
        $now = time();
        $running = (int) $course->startdate > 0 && (int) $course->startdate < $now - 7 * DAYSECS
            && ((int) $course->enddate <= (int) $course->startdate || (int) $course->enddate > $now);
        // In a recess, or if there was one in that week, no activity is expected.
        $recess = recess::class_time(recess::periods((int) $course->category), $now - 7 * DAYSECS, $now) < 7 * DAYSECS;
        if (!$ctx['logstandard'] || !$running || !$ctx['students'] || $recess) {
            return ['status' => 'ok'];
        }
        $any = $DB->record_exists_select('logstore_standard_log', 'courseid = :c AND timecreated > :t', ['c' => $course->id, 't' =>
            $now - 7 * DAYSECS]);
        return $any ? ['status' => 'ok'] : ['status' => 'warning'];
    }

    /**
     * The nightly task of the plugin is running.
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_cron(\stdClass $course, array $cfg, array $ctx): array {
        global $DB;
        $last = (int) $DB->get_field('task_scheduled', 'lastruntime', ['classname' =>
            '\\local_alertatemprana\\task\\snapshot_task']);
        $url = has_capability('moodle/site:config', \context_system::instance())
            ? (new \moodle_url('/admin/tool/task/scheduledtasks.php'))->out(false) : '';
        if ($last <= 0) {
            return ['status' => 'warning', 'a' => (object) ['last' => get_string('never')], 'fixurl' => $url];
        }
        $a = (object) ['last' => userdate($last, get_string('strftimedatetimeshort', 'langconfig'))];
        return $last < time() - 2 * DAYSECS ? ['status' => 'warning', 'a' => $a, 'fixurl' => $url] : ['status' => 'ok', 'a' => $a];
    }

    /**
     * Start date set and situation of the course (not started yet / ended).
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_dates(\stdClass $course, array $cfg, array $ctx): array {
        $now = time();
        $start = (int) $course->startdate;
        $end = (int) $course->enddate;
        $fmt = fn(int $t) => userdate($t, get_string('strftimedatefullshort', 'langconfig'));
        if ($start <= 0) {
            return ['status' => 'warning', 'items' => [get_string('diag_dates_nostart', 'local_alertatemprana')], 'fixurl' =>
                $ctx['editurl']];
        }
        if ($start > $now) {
            return ['status' => 'info', 'items' => [get_string('diag_dates_future', 'local_alertatemprana', $fmt($start))],
                'fixurl' => $ctx['editurl']];
        }
        if ($end > $start && $end < $now) {
            return ['status' => 'info', 'items' => [get_string('diag_dates_ended', 'local_alertatemprana', $fmt($end))],
                'fixurl' => $ctx['editurl']];
        }
        return ['status' => 'ok'];
    }

    /**
     * The course has an end date.
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_enddate(\stdClass $course, array $cfg, array $ctx): array {
        return (int) $course->enddate > (int) $course->startdate ? ['status' => 'ok'] : ['status' => 'warning', 'fixurl' =>
            $ctx['editurl']];
    }

    /**
     * There are active students enrolled.
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_nostudents(\stdClass $course, array $cfg, array $ctx): array {
        if ($ctx['students']) {
            return ['status' => 'ok', 'a' => count($ctx['students'])];
        }
        return ['status' => 'warning', 'fixurl' => (new \moodle_url('/user/index.php', ['id' => $course->id]))->out(false)];
    }

    /**
     * Groups defined and every student in one.
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_groups(\stdClass $course, array $cfg, array $ctx): array {
        $cid = (int) $course->id;
        $data = brigades::resolve($cid);
        $cohorts = $data['source'] === brigades::SOURCE_COHORTS;
        $url = $cohorts ? self::cohorts_url($cid) : (new \moodle_url('/group/index.php', ['id' => $cid]))->out(false);
        if (!$data['names']) {
            return ['status' => 'info', 'items' => [get_string('diag_groups_none', 'local_alertatemprana')], 'fixurl' => $url];
        }
        $labels = brigades::labels($cid);
        $several = array_flip(brigades::in_several($cid));
        $items = [];
        foreach ($ctx['students'] as $uid => $user) {
            if (!isset($labels[$uid])) {
                $items[] = get_string('diag_groups_without', 'local_alertatemprana', fullname($user));
            } else if (isset($several[$uid])) {
                $items[] = get_string('diag_groups_several', 'local_alertatemprana', fullname($user));
            }
        }
        if ($items) {
            return ['status' => 'warning', 'items' => $items, 'a' => count($items), 'fixurl' => $url];
        }
        return ['status' => 'ok', 'a' => (object) [
            'n' => count($data['names']),
            'source' => get_string($cohorts ? 'diag_groups_src_cohorts' : 'diag_groups_src_groups', 'local_alertatemprana'),
        ]];
    }

    /**
     * Groups of the course without a class tutor and year without a year coordinator. It only warns if someone has
     * already been appointed in the category: those who do not use class tutors get no warnings for it.
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_guides(\stdClass $course, array $cfg, array $ctx): array {
        global $DB;
        $cid = (int) $course->id;
        $data = brigades::resolve($cid);
        if ($data['source'] !== brigades::SOURCE_COHORTS || !$data['names']) {
            return ['status' => 'ok', 'a' => get_string('diag_guides_nocohorts', 'local_alertatemprana')];
        }
        $cohortids = array_map('intval', array_keys($data['names']));
        $catid = guides::cohort_category(reset($cohortids));
        [$in, $params] = $DB->get_in_or_equal($cohortids, SQL_PARAMS_NAMED, 'co');
        $inuse = $DB->record_exists_select(
            guides::TABLE,
            "categoryid = :cat OR cohortid $in",
            $params + ['cat' => $catid]
        );
        $fixurl = $catid && guides::can_manage_category($catid)
            ? (new \moodle_url('/local/alertatemprana/guides.php', ['categoryid' => $catid,
                'returnurl' => helper::url($cid, 'diagnostics')->out_as_local_url(false)]))->out(false) : '';
        if (!$inuse) {
            // It is optional, but it is not "correct": it is reported with a link to the appointments.
            return ['status' => 'info', 'items' => [], 'a' => null, 'fixurl' => $fixurl,
                'text' => get_string('diag_guides_unused', 'local_alertatemprana'),
                'why' => get_string('diag_guides_unused_why', 'local_alertatemprana')];
        }
        $guidenames = \local_alertatemprana\local\guidereports::cohort_guides($cohortids);
        $members = [];
        foreach ($data['byuser'] as $uid => $ids) {
            // The student's group is their smallest cohort (the first one).
            $ids = (array) $ids;
            if (isset($ctx['students'][$uid]) && $ids) {
                $id = (int) reset($ids);
                $members[$id] = ($members[$id] ?? 0) + 1;
            }
        }
        $items = [];
        foreach ($data['names'] as $id => $name) {
            if (!isset($guidenames[(int) $id]) && !empty($members[(int) $id])) {
                $items[] = get_string('diag_guides_noguide', 'local_alertatemprana', (object) [
                    'name' => format_string($name),
                    'n' => $members[(int) $id],
                ]);
            }
        }
        $now = time();
        $coordinator = $catid && $DB->record_exists_select(
            guides::TABLE,
            "role = :role AND categoryid = :cat AND timestart <= :now1 AND (timeend = 0 OR timeend >= :now2)",
            ['role' => guides::ROLE_COORDINATOR, 'cat' => $catid, 'now1' => $now, 'now2' => $now]
        );
        if (!$coordinator) {
            $items[] = get_string('diag_guides_nocoordinator', 'local_alertatemprana');
        }
        if ($items) {
            return ['status' => 'warning', 'items' => $items, 'a' => count($items), 'fixurl' => $fixurl];
        }
        return ['status' => 'ok', 'a' => get_string('diag_guides_all', 'local_alertatemprana', count($data['names']))];
    }

    /**
     * Link to the category cohorts from which the course groups come (if the user can manage them).
     *
     * @param int $courseid
     * @return string
     */
    private static function cohorts_url(int $courseid): string {
        global $DB;
        $categoryid = (int) $DB->get_field('course', 'category', ['id' => $courseid]);
        $category = \core_course_category::get($categoryid, IGNORE_MISSING, true);
        if (!$category) {
            return '';
        }
        $context = \context_coursecat::instance((int) $category->id);
        if (!has_capability('moodle/cohort:manage', $context)) {
            return '';
        }
        return (new \moodle_url('/cohort/index.php', ['contextid' => $context->id]))->out(false);
    }

    /**
     * The course has some assessment in Moodle (otherwise the risk is not calculated).
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_noevals(\stdClass $course, array $cfg, array $ctx): array {
        $meta = calculator::get_course_result($course)['meta'];
        return empty($meta['noevals']) ? ['status' => 'ok'] : ['status' => 'error', 'fixurl' => $ctx['gradeurl']];
    }

    /**
     * There are manual grade items (the face-to-face assessments in class).
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_nomanual(\stdClass $course, array $cfg, array $ctx): array {
        $manual = array_filter($ctx['items'], fn($i) => $i->itemtype === 'manual');
        return $manual ? ['status' => 'ok', 'a' => count($manual)] : ['status' => 'warning', 'fixurl' => $ctx['gradeurl']];
    }

    /**
     * Number of students with a grade in each assessment.
     *
     * @param array $ctx
     * @return int[] itemid => students with a grade
     */
    private static function graded_counts(array $ctx): array {
        global $DB;
        if (!$ctx['items'] || !$ctx['students']) {
            return [];
        }
        [$iin, $ip] = $DB->get_in_or_equal(array_keys($ctx['items']), SQL_PARAMS_NAMED, 'di');
        [$uin, $up] = $DB->get_in_or_equal(array_keys($ctx['students']), SQL_PARAMS_NAMED, 'du');
        $sql = "SELECT itemid, COUNT(DISTINCT userid) AS n FROM {grade_grades}
                 WHERE itemid $iin AND userid $uin AND finalgrade IS NOT NULL AND timemodified >= :since
              GROUP BY itemid";
        $out = [];
        foreach (helper::fetch($sql, $ip + $up + ['since' => $ctx['minstart']]) as $row) {
            $out[(int) $row->itemid] = (int) $row->n;
        }
        return $out;
    }

    /**
     * Assessments without grades (or with very few) when the ones after them in the gradebook are already graded.
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_gaps(\stdClass $course, array $cfg, array $ctx): array {
        $total = count($ctx['students']);
        if (!$total || count($ctx['items']) < 2) {
            return ['status' => 'ok'];
        }
        $counts = self::graded_counts($ctx);
        $min = (int) $cfg['appliedpct'];
        $ordered = array_values($ctx['items']);
        $applied = array_map(fn($i) => 100 * ($counts[(int) $i->id] ?? 0) / $total >= $min, $ordered);
        $items = [];
        foreach ($ordered as $k => $item) {
            if ($applied[$k]) {
                continue;
            }
            // It is only a gap if some later assessment has already been applied to the class.
            if (in_array(true, array_slice($applied, $k + 1), true)) {
                $items[] = get_string('diag_gaps_item', 'local_alertatemprana', (object) [
                    'name' => $item->label, 'n' => $counts[(int) $item->id] ?? 0, 'total' => $total,
                ]);
            }
        }
        $fixurl = (new \moodle_url('/grade/report/grader/index.php', ['id' => $course->id]))->out(false);
        return $items ? ['status' => 'warning', 'items' => $items, 'a' => count($items), 'fixurl' => $fixurl]
            : ['status' => 'ok'];
    }

    /**
     * Pass grade set in each assessment and, on the 2 to 5 scale, equal to the agreed one (3 out of 5).
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_passgrade(\stdClass $course, array $cfg, array $ctx): array {
        $scalemax = (float) $cfg['diag_scalemax'];
        $pass = (float) $cfg['diag_passmark'];
        $items = [];
        foreach ($ctx['items'] as $item) {
            if ((int) $item->gradetype === 2) {
                continue; // Scales have their own check.
            }
            $gp = (float) $item->gradepass;
            $max = (float) $item->grademax;
            $a = (object) ['name' => $item->label, 'pass' => format_float($gp, 2, true, true), 'expected' => format_float(
                $pass,
                2,
                true,
                true
            ),
                'pct' => (int) $cfg['passpercent']];
            if ($gp <= 0) {
                $items[] = get_string('diag_passgrade_none', 'local_alertatemprana', $a);
            } else if ($pass > 0 && abs($max - $scalemax) < 1e-6 && abs($gp - $pass) > 1e-6) {
                $items[] = get_string('diag_passgrade_diff', 'local_alertatemprana', $a);
            }
        }
        $a = (object) ['pass' => format_float($pass, 2, true, true), 'max' => format_float($scalemax, 2, true, true)];
        return $items ? ['status' => 'warning', 'items' => $items, 'a' => $a, 'fixurl' => $ctx['gradeurl']] : ['status' => 'ok',
            'a' => $a];
    }

    /**
     * Items with a Moodle scale that do not count in the risk because they have no "Grade to pass".
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_scaleitems(\stdClass $course, array $cfg, array $ctx): array {
        $items = array_values(array_map(fn($item) => $item->label, $ctx['uncountedscales']));
        return $items ? ['status' => 'warning', 'items' => $items, 'fixurl' => $ctx['gradeurl']] : ['status' => 'ok'];
    }

    /**
     * Assessments with a maximum grade different from the 2 to 5 scale.
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_scale(\stdClass $course, array $cfg, array $ctx): array {
        $scalemax = (float) $cfg['diag_scalemax'];
        $items = [];
        foreach ($ctx['items'] as $item) {
            if ((int) $item->gradetype !== 2 && abs((float) $item->grademax - $scalemax) > 1e-6) {
                $items[] = get_string('diag_scale_item', 'local_alertatemprana', (object) [
                    'name' => $item->label,
                    'min' => format_float((float) $item->grademin, 2, true, true),
                    'max' => format_float((float) $item->grademax, 2, true, true),
                ]);
            }
        }
        $a = format_float($scalemax, 2, true, true);
        return $items ? ['status' => 'info', 'items' => $items, 'a' => $a, 'fixurl' => $ctx['gradeurl']] : ['status' => 'ok',
            'a' => $a];
    }

    /**
     * Assessments whose scale does not start at 0.
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_grademin(\stdClass $course, array $cfg, array $ctx): array {
        $items = [];
        foreach ($ctx['items'] as $item) {
            if ((int) $item->gradetype !== 2 && abs((float) $item->grademin) > 1e-6) {
                $items[] = $item->label;
            }
        }
        return $items ? ['status' => 'warning', 'items' => $items, 'fixurl' => $ctx['gradeurl']] : ['status' => 'ok'];
    }

    /**
     * Grades earlier than the course start date (not taken into account).
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_oldgrades(\stdClass $course, array $cfg, array $ctx): array {
        global $DB;
        if ($ctx['minstart'] <= 0 || !$ctx['items'] || !$ctx['students']) {
            return ['status' => 'ok'];
        }
        [$iin, $ip] = $DB->get_in_or_equal(array_keys($ctx['items']), SQL_PARAMS_NAMED, 'oi');
        [$uin, $up] = $DB->get_in_or_equal(array_keys($ctx['students']), SQL_PARAMS_NAMED, 'ou');
        $n = $DB->count_records_select(
            'grade_grades',
            "itemid $iin AND userid $uin AND finalgrade IS NOT NULL AND timemodified < :start",
            $ip + $up + ['start' => $ctx['minstart']]
        );
        return $n > 0 ? ['status' => 'info', 'a' => $n, 'fixurl' => $ctx['settingsurl']] : ['status' => 'ok'];
    }

    /**
     * Course total: whether My year, My group and the reports can use it to know who is failing the course
     * (gradebook with a calculation error, pending regrading or with hidden grades that hide the total from the student).
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_coursetotal(\stdClass $course, array $cfg, array $ctx): array {
        global $DB, $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $cid = (int) $course->id;
        $s = fn($key) => get_string('diag_coursetotal_why_' . $key, 'local_alertatemprana');
        if (coursetotals::regrade_failed($cid)) {
            return ['status' => 'error', 'why' => $s('error'), 'fixurl' => $ctx['gradeurl']];
        }
        if ($DB->record_exists('grade_items', ['courseid' => $cid, 'itemtype' => 'course', 'needsupdate' => 1])) {
            return ['status' => 'info', 'why' => $s('pending'), 'fixurl' => $ctx['gradeurl']];
        }
        // Without "Grade to pass" in the total: it is deduced from the assessments or, if the scale does not start at 0,
        // who fails cannot be known.
        $total = $DB->get_record('grade_items', ['courseid' => $cid, 'itemtype' => 'course'], 'id, grademin, grademax, gradepass');
        if ($total && (float) $total->gradepass <= 0 && (float) $total->grademax > (float) $total->grademin) {
            $deduced = coursetotals::deduced_pass($cid, (float) $total->grademin, (float) $total->grademax);
            $a = (object) ['min' => format_float((float) $total->grademin, 0), 'max' => format_float((float) $total->grademax, 0),
                'pass' => $deduced !== null ? format_float($deduced, 1) : ''];
            if ($deduced !== null) {
                return ['status' => 'info', 'why' => get_string('diag_coursetotal_why_deduced', 'local_alertatemprana', $a),
                    'fixurl' => $ctx['gradeurl']];
            }
            if ((float) $total->grademin > 0) {
                return ['status' => 'error', 'why' => get_string('diag_coursetotal_why_nopass', 'local_alertatemprana', $a),
                    'fixurl' => $ctx['gradeurl']];
            }
        }
        $realtotal = (int) grade_get_setting(
            $cid,
            'report_user_showtotalsifcontainhidden',
            $CFG->grade_report_user_showtotalsifcontainhidden ?? GRADE_REPORT_HIDE_TOTAL_IF_CONTAINS_HIDDEN
        ) === GRADE_REPORT_SHOW_REAL_TOTAL_IF_CONTAINS_HIDDEN;
        if ($realtotal || !$ctx['students']) {
            return ['status' => 'ok'];
        }
        // Items with hidden grades for some student (the whole item or someone's grade).
        $now = time();
        [$uin, $up] = $DB->get_in_or_equal(array_keys($ctx['students']), SQL_PARAMS_NAMED, 'cu');
        $ids = $DB->get_fieldset_sql(
            "SELECT DISTINCT gi.id
               FROM {grade_items} gi
               JOIN {grade_grades} gg ON gg.itemid = gi.id
              WHERE gi.courseid = :courseid AND gi.itemtype <> 'course' AND gg.finalgrade IS NOT NULL AND gg.userid $uin
                    AND (gi.hidden = 1 OR gi.hidden > :now1 OR gg.hidden = 1 OR gg.hidden > :now2)",
            $up + ['courseid' => $cid, 'now1' => $now, 'now2' => $now]
        );
        if (!$ids) {
            return ['status' => 'ok'];
        }
        $items = [];
        foreach (array_slice($ids, 0, self::MAXITEMS) as $id) {
            $item = \grade_item::fetch(['id' => $id]);
            if ($item) {
                $items[] = $item->get_name(true);
            }
        }
        return ['status' => 'warning', 'items' => $items, 'why' => $s('hidden'), 'fixurl' => $ctx['gradeurl']];
    }

    /**
     * Assignments without a due date (they do not count as "not submitted").
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_assignnodue(\stdClass $course, array $cfg, array $ctx): array {
        $deadlines = new deadlines('assign', array_keys($ctx['modinfo']->get_instances_of('assign')), []);
        return self::assign_check(
            $course,
            $cfg,
            $ctx,
            fn($a) => (int) $a->duedate === 0 && !$deadlines->latest((int) $a->id)
        );
    }

    /**
     * Team assignments (not taken into account).
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_assignteam(\stdClass $course, array $cfg, array $ctx): array {
        return self::assign_check($course, $cfg, $ctx, fn($a) => !empty($a->teamsubmission));
    }

    /**
     * Visible, not excluded assignments that meet a condition.
     *
     * @param \stdClass $course
     * @param array $cfg
     * @param array $ctx
     * @param callable $match
     * @return array
     */
    private static function assign_check(\stdClass $course, array $cfg, array $ctx, callable $match): array {
        global $DB;
        $excluded = array_map('intval', $cfg['excluded']);
        $assigns = $DB->get_records('assign', ['course' => $course->id], '', 'id, name, duedate, teamsubmission');
        $items = [];
        foreach ($ctx['modinfo']->get_instances_of('assign') as $instance => $cm) {
            if (
                !$cm->visible || $cm->deletioninprogress || in_array((int) $cm->id, $excluded, true) ||
                !isset($assigns[$instance])
            ) {
                continue;
            }
            if ($match($assigns[$instance])) {
                $items[] = $cm->get_formatted_name();
            }
        }
        return $items ? ['status' => 'info', 'items' => $items, 'a' => count($items)] : ['status' => 'ok'];
    }

    /**
     * Daily snapshots enabled (without them there is no group evolution nor notices of new reds).
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_snapshots(\stdClass $course, array $cfg, array $ctx): array {
        return !empty($cfg['snapshots']) ? ['status' => 'ok'] : ['status' => 'info', 'fixurl' => $ctx['settingsurl']];
    }

    /**
     * Notifications to teachers enabled and with someone to receive them.
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_notify(\stdClass $course, array $cfg, array $ctx): array {
        if (empty($cfg['notify_teachers'])) {
            return ['status' => 'info', 'items' => [get_string('diag_notify_off', 'local_alertatemprana')], 'fixurl' =>
                $ctx['settingsurl']];
        }
        $recipients = get_enrolled_users($ctx['context'], 'local/alertatemprana:receivealerts', 0, 'u.id', null, 0, 0, true);
        if (!$recipients) {
            return ['status' => 'warning', 'items' => [get_string('diag_notify_nobody', 'local_alertatemprana')]];
        }
        return ['status' => 'ok', 'a' => count($recipients)];
    }

    /**
     * Total hours of the course set (for the 20 % absences warning of the risk file).
     *
     * @param \stdClass $course Course.
     * @param array $cfg Course settings.
     * @param array $ctx Common data of the review.
     * @return array Result of the check.
     */
    private static function check_exphours(\stdClass $course, array $cfg, array $ctx): array {
        return (int) $cfg['exp_hours'] > 0 ? ['status' => 'ok', 'a' => (int) $cfg['exp_hours']] : ['status' => 'info', 'fixurl' =>
            $ctx['settingsurl']];
    }

    /**
     * Short summary for the notice of the Overview: important problems (errors and warnings).
     *
     * @param \stdClass $course
     * @param array $cfg
     * @return int
     */
    public static function problems(\stdClass $course, array $cfg): int {
        $run = self::run($course, $cfg);
        return $run['counts']['error'] + $run['counts']['warning'];
    }
}
