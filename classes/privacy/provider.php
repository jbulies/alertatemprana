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

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider of Early warning.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /**
     * Describes the personal data the plugin stores.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_alertatemprana_snap', [
            'userid' => 'privacy:metadata:snap:userid',
            'courseid' => 'privacy:metadata:snap:courseid',
            'snapdate' => 'privacy:metadata:snap:snapdate',
            'score' => 'privacy:metadata:snap:score',
            'level' => 'privacy:metadata:snap:level',
            'components' => 'privacy:metadata:snap:components',
            'failedevals' => 'privacy:metadata:snap:failedevals',
            'totalfailing' => 'privacy:metadata:snap:totalfailing',
        ], 'privacy:metadata:snap');
        $collection->add_database_table('local_alertatemprana_fup', [
            'userid' => 'privacy:metadata:fup:userid',
            'authorid' => 'privacy:metadata:fup:authorid',
            'status' => 'privacy:metadata:fup:status',
            'note' => 'privacy:metadata:fup:note',
            'messagesent' => 'privacy:metadata:fup:messagesent',
            'score' => 'privacy:metadata:fup:score',
            'level' => 'privacy:metadata:fup:level',
            'timecreated' => 'privacy:metadata:fup:timecreated',
        ], 'privacy:metadata:fup');
        $collection->add_database_table('local_alertatemprana_exp', [
            'userid' => 'privacy:metadata:exp:userid',
            'seq' => 'privacy:metadata:exp:seq',
            'number' => 'privacy:metadata:exp:number',
            'abs_total' => 'privacy:metadata:exp:hours',
            'eval_total' => 'privacy:metadata:exp:evals',
            'notes' => 'privacy:metadata:exp:notes',
            'brigade' => 'privacy:metadata:exp:brigade',
            'guide' => 'privacy:metadata:exp:guide',
            'usermodified' => 'privacy:metadata:exp:usermodified',
            'timemodified' => 'privacy:metadata:exp:timemodified',
        ], 'privacy:metadata:exp');
        $collection->add_database_table('local_alertatemprana_med', [
            'userid' => 'privacy:metadata:med:userid',
            'measure' => 'privacy:metadata:med:measure',
            'result' => 'privacy:metadata:med:result',
            'assessment' => 'privacy:metadata:med:assessment',
            'usermodified' => 'privacy:metadata:med:usermodified',
            'timemodified' => 'privacy:metadata:med:timemodified',
        ], 'privacy:metadata:med');
        $collection->add_database_table('local_alertatemprana_dis', [
            'userid' => 'privacy:metadata:dis:userid',
            'reason' => 'privacy:metadata:dis:reason',
            'note' => 'privacy:metadata:dis:note',
            'score' => 'privacy:metadata:dis:score',
            'authorid' => 'privacy:metadata:dis:authorid',
            'timecreated' => 'privacy:metadata:dis:timecreated',
        ], 'privacy:metadata:dis');
        $collection->add_database_table('local_alertatemprana_cfg', [
            'usermodified' => 'privacy:metadata:cfg:usermodified',
            'timemodified' => 'privacy:metadata:cfg:timemodified',
        ], 'privacy:metadata:cfg');
        $collection->add_database_table('local_alertatemprana_guide', [
            'userid' => 'privacy:metadata:guide:userid',
            'role' => 'privacy:metadata:guide:role',
            'name' => 'privacy:metadata:guide:name',
            'timestart' => 'privacy:metadata:guide:timestart',
            'timeend' => 'privacy:metadata:guide:timeend',
            'usermodified' => 'privacy:metadata:guide:usermodified',
        ], 'privacy:metadata:guide');
        $collection->add_database_table('local_alertatemprana_gnote', [
            'userid' => 'privacy:metadata:gnote:userid',
            'authorid' => 'privacy:metadata:gnote:authorid',
            'courseid' => 'privacy:metadata:gnote:courseid',
            'kind' => 'privacy:metadata:gnote:kind',
            'message' => 'privacy:metadata:gnote:message',
            'recipients' => 'privacy:metadata:gnote:recipients',
            'timecreated' => 'privacy:metadata:gnote:timecreated',
            'timemodified' => 'privacy:metadata:gnote:timemodified',
        ], 'privacy:metadata:gnote');
        $collection->add_database_table('local_alertatemprana_qscore', [
            'userid' => 'privacy:metadata:qscore:userid',
            'qnum' => 'privacy:metadata:qscore:qnum',
            'score' => 'privacy:metadata:qscore:score',
            'usermodified' => 'privacy:metadata:qscore:usermodified',
            'timemodified' => 'privacy:metadata:qscore:timemodified',
        ], 'privacy:metadata:qscore');
        $collection->add_database_table('local_alertatemprana_qexam', [
            'usermodified' => 'privacy:metadata:qexam:usermodified',
            'timemodified' => 'privacy:metadata:qexam:timemodified',
        ], 'privacy:metadata:qexam');
        $collection->add_database_table('local_alertatemprana_hist', [
            'userid' => 'privacy:metadata:hist:userid',
            'courseid' => 'privacy:metadata:hist:courseid',
            'period' => 'privacy:metadata:hist:period',
            'passed' => 'privacy:metadata:hist:passed',
            'evalsfailed' => 'privacy:metadata:hist:evalsfailed',
            'levelmax' => 'privacy:metadata:hist:levelmax',
            'followups' => 'privacy:metadata:hist:followups',
            'expdoc' => 'privacy:metadata:hist:expdoc',
            'actions' => 'privacy:metadata:hist:actions',
        ], 'privacy:metadata:hist');
        $collection->add_database_table('local_alertatemprana_usage', [
            'userid' => 'privacy:metadata:usage:userid',
            'courseid' => 'privacy:metadata:usage:courseid',
            'page' => 'privacy:metadata:usage:page',
            'day' => 'privacy:metadata:usage:day',
            'hits' => 'privacy:metadata:usage:hits',
            'timemodified' => 'privacy:metadata:usage:timemodified',
        ], 'privacy:metadata:usage');
        $collection->add_user_preference('local_alertatemprana_digest', 'privacy:metadata:preference:digest');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:messages');
        return $collection;
    }

    /**
     * Contexts (courses) where there are data of the user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                 WHERE ctx.contextlevel = :level AND ctx.instanceid IN (
                       SELECT courseid FROM {local_alertatemprana_snap} WHERE userid = :u1
                       UNION
                       SELECT courseid FROM {local_alertatemprana_fup} WHERE userid = :u2 OR authorid = :u3
                       UNION
                       SELECT courseid FROM {local_alertatemprana_cfg} WHERE usermodified = :u4
                       UNION
                       SELECT courseid FROM {local_alertatemprana_exp} WHERE userid = :u5 OR usermodified = :u6
                       UNION
                       SELECT courseid FROM {local_alertatemprana_med} WHERE userid = :u7 OR usermodified = :u8
                       UNION
                       SELECT courseid FROM {local_alertatemprana_dis} WHERE userid = :u9 OR authorid = :u10
                       UNION
                       SELECT courseid FROM {local_alertatemprana_qexam} WHERE usermodified = :u11
                       UNION
                       SELECT e.courseid
                         FROM {local_alertatemprana_qexam} e
                         JOIN {local_alertatemprana_qscore} q ON q.examid = e.id
                        WHERE q.userid = :u12 OR q.usermodified = :u13)";
        $contextlist->add_from_sql($sql, [
            'level' => CONTEXT_COURSE, 'u1' => $userid, 'u2' => $userid, 'u3' => $userid, 'u4' => $userid,
            'u5' => $userid, 'u6' => $userid, 'u7' => $userid, 'u8' => $userid, 'u9' => $userid, 'u10' => $userid,
            'u11' => $userid, 'u12' => $userid, 'u13' => $userid,
        ]);
        // Class tutor or year coordinator appointments (system context).
        $contextlist->add_from_sql(
            "SELECT ctx.id FROM {context} ctx
              WHERE ctx.contextlevel = :sys AND EXISTS (
                    SELECT 1 FROM {local_alertatemprana_guide} WHERE userid = :g1 OR usermodified = :g2
                     UNION
                    SELECT 1 FROM {local_alertatemprana_gnote} WHERE userid = :n1 OR authorid = :n2
                     UNION
                    SELECT 1 FROM {local_alertatemprana_hist} WHERE userid = :h1
                     UNION
                    SELECT 1 FROM {local_alertatemprana_usage} WHERE userid = :us1)",
            ['sys' => CONTEXT_SYSTEM, 'g1' => $userid, 'g2' => $userid, 'n1' => $userid, 'n2' => $userid, 'h1' => $userid,
                'us1' => $userid]
        );
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            $userlist->add_from_sql('userid', "SELECT userid FROM {local_alertatemprana_guide}", []);
            $userlist->add_from_sql('usermodified', "SELECT usermodified FROM {local_alertatemprana_guide}", []);
            $userlist->add_from_sql('userid', "SELECT userid FROM {local_alertatemprana_gnote}", []);
            $userlist->add_from_sql('authorid', "SELECT authorid FROM {local_alertatemprana_gnote}", []);
            $userlist->add_from_sql('userid', "SELECT userid FROM {local_alertatemprana_usage}", []);
            $userlist->add_from_sql('userid', "SELECT userid FROM {local_alertatemprana_hist}", []);
            return;
        }
        if ($context->contextlevel != CONTEXT_COURSE) {
            return;
        }
        $params = ['courseid' => $context->instanceid];
        $userlist->add_from_sql('userid', "SELECT userid FROM {local_alertatemprana_snap} WHERE courseid = :courseid", $params);
        $userlist->add_from_sql('userid', "SELECT userid FROM {local_alertatemprana_fup} WHERE courseid = :courseid", $params);
        $userlist->add_from_sql('authorid', "SELECT authorid FROM {local_alertatemprana_fup} WHERE courseid = :courseid", $params);
        $userlist->add_from_sql(
            'usermodified',
            "SELECT usermodified FROM {local_alertatemprana_cfg} WHERE courseid = :courseid",
            $params
        );
        $userlist->add_from_sql('userid', "SELECT userid FROM {local_alertatemprana_exp} WHERE courseid = :courseid", $params);
        $userlist->add_from_sql(
            'usermodified',
            "SELECT usermodified FROM {local_alertatemprana_exp} WHERE courseid = :courseid",
            $params
        );
        $userlist->add_from_sql('userid', "SELECT userid FROM {local_alertatemprana_med} WHERE courseid = :courseid", $params);
        $userlist->add_from_sql(
            'usermodified',
            "SELECT usermodified FROM {local_alertatemprana_med} WHERE courseid = :courseid",
            $params
        );
        $userlist->add_from_sql('userid', "SELECT userid FROM {local_alertatemprana_dis} WHERE courseid = :courseid", $params);
        $userlist->add_from_sql('authorid', "SELECT authorid FROM {local_alertatemprana_dis} WHERE courseid = :courseid", $params);
        $userlist->add_from_sql(
            'usermodified',
            "SELECT usermodified FROM {local_alertatemprana_qexam} WHERE courseid = :courseid",
            $params
        );
        foreach (['userid', 'usermodified'] as $field) {
            $userlist->add_from_sql(
                $field,
                "SELECT q.$field
                   FROM {local_alertatemprana_qscore} q
                   JOIN {local_alertatemprana_qexam} e ON e.id = q.examid
                  WHERE e.courseid = :courseid",
                $params
            );
        }
    }

    /**
     * Exports the data of the user.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                self::export_guides($context, (int) $userid);
                self::export_notes($context, (int) $userid);
                self::export_history($context, (int) $userid);
                self::export_usage($context, (int) $userid);
                continue;
            }
            if ($context->contextlevel != CONTEXT_COURSE) {
                continue;
            }
            $courseid = $context->instanceid;
            $snaps = [];
            foreach (
                $DB->get_records(
                    'local_alertatemprana_snap',
                    ['courseid' => $courseid, 'userid' => $userid],
                    'snapdate'
                ) as $row
            ) {
                $snaps[] = [
                    'date' => \core_privacy\local\request\transform::date($row->snapdate),
                    'score' => $row->score,
                    'level' => $row->level,
                    'components' => $row->components,
                    'failedevals' => $row->failedevals,
                    'totalfailing' => $row->totalfailing,
                ];
            }
            if ($snaps) {
                writer::with_context($context)->export_data(
                    [get_string('privacy:path:snapshots', 'local_alertatemprana')],
                    (object) ['snapshots' => $snaps]
                );
            }
            $fups = [];
            $select = 'courseid = :c AND (userid = :u1 OR authorid = :u2)';
            foreach (
                $DB->get_records_select('local_alertatemprana_fup', $select, ['c' => $courseid, 'u1' => $userid, 'u2' =>
                $userid], 'timecreated') as $row
            ) {
                $fups[] = [
                    'date' => \core_privacy\local\request\transform::datetime($row->timecreated),
                    'status' => $row->status,
                    'note' => $row->note,
                    'messagesent' => \core_privacy\local\request\transform::yesno($row->messagesent),
                    'score' => $row->score,
                    'level' => $row->level,
                    'is_about_user' => \core_privacy\local\request\transform::yesno($row->userid == $userid),
                ];
            }
            if ($fups) {
                writer::with_context($context)->export_data(
                    [get_string('privacy:path:followups', 'local_alertatemprana')],
                    (object) ['followups' => $fups]
                );
            }
            $exp = $DB->get_record('local_alertatemprana_exp', ['courseid' => $courseid, 'userid' => $userid]);
            if ($exp) {
                $measures = [];
                foreach (
                    $DB->get_records(
                        'local_alertatemprana_med',
                        ['courseid' => $courseid, 'userid' => $userid],
                        'duedate, id'
                    ) as $m
                ) {
                    $measures[] = [
                        'type' => $m->mtype,
                        'measure' => $m->measure,
                        'date' => $m->duedate ? \core_privacy\local\request\transform::date($m->duedate) : '',
                        'outcome' => $m->outcome,
                        'result' => $m->result,
                        'progress' => $m->progress,
                        'assessment' => $m->assessment,
                    ];
                }
                writer::with_context($context)->export_data(
                    [get_string('privacy:path:expediente', 'local_alertatemprana')],
                    (object) ['file' => $exp, 'measures' => $measures]
                );
            }
            $dis = [];
            $select = 'courseid = :c AND (userid = :u1 OR authorid = :u2)';
            foreach (
                $DB->get_records_select('local_alertatemprana_dis', $select, ['c' => $courseid, 'u1' => $userid, 'u2' =>
                $userid], 'timecreated') as $row
            ) {
                $dis[] = [
                    'date' => \core_privacy\local\request\transform::datetime($row->timecreated),
                    'reason' => $row->reason,
                    'note' => $row->note,
                    'score' => $row->score,
                    'until' => $row->timeuntil ? \core_privacy\local\request\transform::date($row->timeuntil) : '',
                    'active' => \core_privacy\local\request\transform::yesno($row->active),
                    'is_about_user' => \core_privacy\local\request\transform::yesno($row->userid == $userid),
                ];
            }
            if ($dis) {
                writer::with_context($context)->export_data(
                    [get_string('privacy:path:dismissals', 'local_alertatemprana')],
                    (object) ['dismissals' => $dis]
                );
            }
            self::export_qscores($context, (int) $courseid, (int) $userid);
        }
    }

    /**
     * Exports the grades per question of the user (as a student) and those they entered (as a teacher).
     *
     * @param \context $context
     * @param int $courseid
     * @param int $userid
     */
    private static function export_qscores(\context $context, int $courseid, int $userid): void {
        global $DB;
        $sql = "SELECT q.id, q.userid, q.qnum, q.score, q.usermodified, q.timemodified, e.itemid, gi.itemname
                  FROM {local_alertatemprana_qscore} q
                  JOIN {local_alertatemprana_qexam} e ON e.id = q.examid
             LEFT JOIN {grade_items} gi ON gi.id = e.itemid
                 WHERE e.courseid = :c AND (q.userid = :u1 OR q.usermodified = :u2)
              ORDER BY e.itemid, q.userid, q.qnum";
        $rows = [];
        foreach ($DB->get_records_sql($sql, ['c' => $courseid, 'u1' => $userid, 'u2' => $userid]) as $r) {
            $rows[] = [
                'item' => (string) $r->itemname,
                'question' => (int) $r->qnum,
                'score' => (float) $r->score,
                'is_about_user' => \core_privacy\local\request\transform::yesno($r->userid == $userid),
                'entered_by_user' => \core_privacy\local\request\transform::yesno($r->usermodified == $userid),
                'date' => \core_privacy\local\request\transform::datetime($r->timemodified),
            ];
        }
        if ($rows) {
            writer::with_context($context)->export_data(
                [get_string('privacy:path:qscores', 'local_alertatemprana')],
                (object) ['scores' => $rows]
            );
        }
    }

    /**
     * Deletes the data of all the users of a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            $DB->delete_records('local_alertatemprana_guide');
            $DB->delete_records('local_alertatemprana_gnote');
            $DB->delete_records('local_alertatemprana_hist');
            $DB->delete_records('local_alertatemprana_usage');
            return;
        }
        if ($context->contextlevel != CONTEXT_COURSE) {
            return;
        }
        $DB->delete_records('local_alertatemprana_snap', ['courseid' => $context->instanceid]);
        $DB->delete_records('local_alertatemprana_fup', ['courseid' => $context->instanceid]);
        $DB->delete_records('local_alertatemprana_exp', ['courseid' => $context->instanceid]);
        $DB->delete_records('local_alertatemprana_med', ['courseid' => $context->instanceid]);
        $DB->delete_records('local_alertatemprana_dis', ['courseid' => $context->instanceid]);
        \local_alertatemprana\local\qexam::delete_course((int) $context->instanceid);
    }

    /**
     * Deletes the data of a user in the given contexts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                self::delete_guides((int) $userid);
                continue;
            }
            if ($context->contextlevel != CONTEXT_COURSE) {
                continue;
            }
            self::delete_user_in_course($context->instanceid, $userid);
        }
    }

    /**
     * Deletes the data of several users in a context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        $context = $userlist->get_context();
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            foreach ($userlist->get_userids() as $userid) {
                self::delete_guides((int) $userid);
            }
            return;
        }
        if ($context->contextlevel != CONTEXT_COURSE) {
            return;
        }
        foreach ($userlist->get_userids() as $userid) {
            self::delete_user_in_course($context->instanceid, (int) $userid);
        }
    }

    /**
     * Deletes what is about the user and unlinks what they wrote or configured.
     *
     * @param int $courseid
     * @param int $userid
     */
    private static function delete_user_in_course(int $courseid, int $userid): void {
        global $DB;
        $DB->delete_records('local_alertatemprana_snap', ['courseid' => $courseid, 'userid' => $userid]);
        $DB->delete_records('local_alertatemprana_fup', ['courseid' => $courseid, 'userid' => $userid]);
        $DB->set_field('local_alertatemprana_fup', 'authorid', 0, ['courseid' => $courseid, 'authorid' => $userid]);
        $DB->delete_records('local_alertatemprana_exp', ['courseid' => $courseid, 'userid' => $userid]);
        $DB->delete_records('local_alertatemprana_med', ['courseid' => $courseid, 'userid' => $userid]);
        $DB->set_field('local_alertatemprana_exp', 'usermodified', 0, ['courseid' => $courseid, 'usermodified' => $userid]);
        $DB->set_field('local_alertatemprana_med', 'usermodified', 0, ['courseid' => $courseid, 'usermodified' => $userid]);
        $DB->set_field('local_alertatemprana_cfg', 'usermodified', 0, ['courseid' => $courseid, 'usermodified' => $userid]);
        $DB->delete_records('local_alertatemprana_dis', ['courseid' => $courseid, 'userid' => $userid]);
        $DB->set_field('local_alertatemprana_dis', 'authorid', 0, ['courseid' => $courseid, 'authorid' => $userid]);
        $DB->set_field('local_alertatemprana_dis', 'revokedby', 0, ['courseid' => $courseid, 'revokedby' => $userid]);
        $exams = $DB->get_fieldset_select('local_alertatemprana_qexam', 'id', 'courseid = ?', [$courseid]);
        if ($exams) {
            [$in, $params] = $DB->get_in_or_equal($exams, SQL_PARAMS_NAMED, 'qe');
            $DB->delete_records_select('local_alertatemprana_qscore', "examid $in AND userid = :u", $params + ['u' => $userid]);
            $DB->set_field_select(
                'local_alertatemprana_qscore',
                'usermodified',
                0,
                "examid $in AND usermodified = :u",
                $params + ['u' => $userid]
            );
            $DB->set_field('local_alertatemprana_qexam', 'usermodified', 0, ['courseid' => $courseid, 'usermodified' => $userid]);
        }
    }

    /**
     * Exports the class tutor or year coordinator appointments of the user.
     *
     * @param \context $context
     * @param int $userid
     */
    private static function export_guides(\context $context, int $userid): void {
        global $DB;
        $rows = [];
        foreach ($DB->get_records('local_alertatemprana_guide', ['userid' => $userid], 'timestart') as $a) {
            $rows[] = [
                'role' => $a->role,
                'name' => $a->name,
                'timestart' => \core_privacy\local\request\transform::date($a->timestart),
                'timeend' => $a->timeend ? \core_privacy\local\request\transform::date($a->timeend) : '',
            ];
        }
        if ($rows) {
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'local_alertatemprana'), get_string('guides_title', 'local_alertatemprana')],
                (object) ['assignments' => $rows]
            );
        }
    }

    /**
     * Deletes the appointments of the user and unlinks those they made.
     *
     * @param int $userid
     */
    private static function delete_guides(int $userid): void {
        global $DB;
        $DB->delete_records('local_alertatemprana_guide', ['userid' => $userid]);
        $DB->set_field('local_alertatemprana_guide', 'usermodified', 0, ['usermodified' => $userid]);
        // Notices and notes: those about the user are deleted; those they wrote are left without author.
        $DB->delete_records('local_alertatemprana_gnote', ['userid' => $userid]);
        $DB->set_field('local_alertatemprana_gnote', 'authorid', 0, ['authorid' => $userid]);
        \local_alertatemprana\local\casehistory::forget_author($userid);
        // History of the student.
        $DB->delete_records('local_alertatemprana_hist', ['userid' => $userid]);
        // Plugin usage.
        $DB->delete_records('local_alertatemprana_usage', ['userid' => $userid]);
    }

    /**
     * Exports the plugin usage of the user (visits per page, course and day).
     *
     * @param \context $context
     * @param int $userid
     */
    private static function export_usage(\context $context, int $userid): void {
        global $DB;
        $rows = [];
        foreach ($DB->get_records('local_alertatemprana_usage', ['userid' => $userid], 'day, page') as $r) {
            $rows[] = [
                'courseid' => (int) $r->courseid,
                'page' => $r->page,
                'day' => \core_privacy\local\request\transform::date($r->day),
                'hits' => (int) $r->hits,
                'timemodified' => \core_privacy\local\request\transform::datetime($r->timemodified),
            ];
        }
        if ($rows) {
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'local_alertatemprana'), get_string('usage_title', 'local_alertatemprana')],
                (object) ['usage' => $rows]
            );
        }
    }

    /**
     * Exports the history of the student (close of each course in each cycle, with its archived risk file).
     *
     * @param \context $context
     * @param int $userid
     */
    private static function export_history(\context $context, int $userid): void {
        global $DB;
        $rows = [];
        foreach ($DB->get_records('local_alertatemprana_hist', ['userid' => $userid], 'cycleend') as $h) {
            $rows[] = [
                'course' => $h->fullname,
                'period' => $h->period,
                'year' => $h->yearname,
                'end' => \core_privacy\local\request\transform::date($h->cycleend),
                'passed' => $h->passed === null ? '' : \core_privacy\local\request\transform::yesno($h->passed),
                'total' => $h->totaltext,
                'evaluations' => (int) $h->evalstotal,
                'failedevaluations' => (int) $h->evalsfailed,
                'finallevel' => $h->levelfinal,
                'maxlevel' => $h->levelmax,
                'highriskdays' => (int) $h->highdays,
                'followups' => (int) $h->followups,
                'expediente' => $h->expdoc ? json_decode($h->expdoc, true) : null,
                'actions' => $h->actions ? json_decode($h->actions, true) : null,
            ];
        }
        if ($rows) {
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'local_alertatemprana'), get_string('hist_title', 'local_alertatemprana')],
                (object) ['history' => $rows]
            );
        }
    }

    /**
     * Exports the notices and notes about the user and those they wrote.
     *
     * @param \context $context
     * @param int $userid
     */
    private static function export_notes(\context $context, int $userid): void {
        global $DB;
        $rows = [];
        $records = $DB->get_records_select(
            'local_alertatemprana_gnote',
            'userid = :u1 OR authorid = :u2',
            ['u1' => $userid, 'u2' => $userid],
            'timecreated'
        );
        foreach ($records as $n) {
            $rows[] = [
                'kind' => $n->kind,
                'aboutyou' => \core_privacy\local\request\transform::yesno((int) $n->userid === $userid),
                'writtenbyyou' => \core_privacy\local\request\transform::yesno((int) $n->authorid === $userid),
                'courseid' => (int) $n->courseid,
                'message' => $n->message,
                'recipients' => (string) $n->recipients,
                'timecreated' => \core_privacy\local\request\transform::datetime($n->timecreated),
            ];
        }
        if ($rows) {
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'local_alertatemprana'), get_string('gnote_title', 'local_alertatemprana')],
                (object) ['notes' => $rows]
            );
        }
    }

    /**
     * Exports the preferences of the user (students at high risk of the last weekly summary).
     *
     * @param int $userid
     */
    public static function export_user_preferences(int $userid) {
        foreach (get_user_preferences(null, null, $userid) as $name => $value) {
            if (strpos($name, 'local_alertatemprana_digest_') === 0) {
                writer::export_user_preference(
                    'local_alertatemprana',
                    $name,
                    $value,
                    get_string('privacy:metadata:preference:digest', 'local_alertatemprana')
                );
            }
        }
    }
}
