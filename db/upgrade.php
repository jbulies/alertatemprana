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

/**
 * Upgrade steps of Alerta temprana.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade steps.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_alertatemprana_upgrade($oldversion) {
    global $DB;

    if ($oldversion < 2026112010) {
        // The quiz indicators become indicators of all the assessments: the weights already configured are kept.
        $rename = ['w_quizperf' => 'w_gradeperf', 'w_quizmiss' => 'w_missed'];
        foreach ($DB->get_records('local_alertatemprana_cfg') as $row) {
            $stored = json_decode($row->config, true);
            if (!is_array($stored)) {
                continue;
            }
            foreach ($rename as $old => $new) {
                if (array_key_exists($old, $stored)) {
                    if (!array_key_exists($new, $stored)) {
                        $stored[$new] = $stored[$old];
                    }
                    unset($stored[$old]);
                }
            }
            $row->config = json_encode($stored);
            $DB->update_record('local_alertatemprana_cfg', $row);
        }

        // Reinforcement: the student role is prohibited from accessing Early warning, even if someone grants
        // the permission by mistake to another more general role (for example, "authenticated user").
        $systemcontext = context_system::instance();
        $capabilities = [
            'local/alertatemprana:view',
            'local/alertatemprana:followup',
            'local/alertatemprana:configure',
            'local/alertatemprana:receivealerts',
        ];
        foreach (get_archetype_roles('student') as $role) {
            foreach ($capabilities as $capability) {
                assign_capability($capability, CAP_PROHIBIT, $role->id, $systemcontext->id, true);
            }
        }

        upgrade_plugin_savepoint(true, 2026112010, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112020) {
        // Risk files and measures plan.
        $dbman = $DB->get_manager();

        $table = new xmldb_table('local_alertatemprana_exp');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('number', XMLDB_TYPE_CHAR, '20', null, null, null, null);
        $table->add_field('datemade', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        foreach (['abs_total', 'abs_unjust', 'abs_conf', 'abs_taller', 'abs_practice', 'abs_seminar', 'abs_et'] as $name) {
            $table->add_field($name, XMLDB_TYPE_NUMBER, '7, 1', null, null, null, null);
        }
        foreach (['eval_total', 'eval_fail', 'freq_total', 'freq_fail', 'part_total', 'part_fail'] as $name) {
            $table->add_field($name, XMLDB_TYPE_INTEGER, '5', null, null, null, null);
        }
        $table->add_field('notes', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('course_user', XMLDB_KEY_UNIQUE, ['courseid', 'userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_alertatemprana_med');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('mtype', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'other');
        $table->add_field('measure', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('duedate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('result', XMLDB_TYPE_CHAR, '100', null, null, null, null);
        $table->add_field('outcome', XMLDB_TYPE_CHAR, '12', null, XMLDB_NOTNULL, null, 'pending');
        $table->add_field('progress', XMLDB_TYPE_CHAR, '12', null, null, null, null);
        $table->add_field('assessment', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('course_user_due', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'userid', 'duedate']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026112020, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112300) {
        // Official name of the faculty: it is corrected only if it still has the value of the previous versions.
        $current = trim((string) get_config('local_alertatemprana', 'facultyname'));
        $previous = [
            '',
            'FACULTAD DE MEDICINA “NOMBRE DE LA FACULTAD”',
            'FACULTAD DE MEDICINA “NOMBRE DE LA FACULTAD”',
        ];
        if (in_array($current, $previous, true)) {
            set_config('facultyname', get_string('exp_faculty_default', 'local_alertatemprana'), 'local_alertatemprana');
        }
        upgrade_plugin_savepoint(true, 2026112300, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112400) {
        // 0.3.2: gradebook weights, failed assessments rule and proportional preliminary weeks.
        // The new settings take their default values in the courses that already had their own configuration.
        \cache::make('local_alertatemprana', 'results')->purge();
        upgrade_plugin_savepoint(true, 2026112400, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112402) {
        // 0.3.4: the results now store all the risk rules met per student.
        \cache::make('local_alertatemprana', 'results')->purge();
        upgrade_plugin_savepoint(true, 2026112402, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112600) {
        // 0.4.0: next review of the follow-ups, overdue measures notification and dismissed alerts.
        $dbman = $DB->get_manager();

        $table = new xmldb_table('local_alertatemprana_fup');
        $field = new xmldb_field('nextreview', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timecreated');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('reviewnotified', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'nextreview');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $table = new xmldb_table('local_alertatemprana_med');
        $field = new xmldb_field('notified', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'assessment');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // Measures that were already overdue do not generate a retroactive notification.
        $DB->set_field_select('local_alertatemprana_med', 'notified', 1, 'duedate > 0 AND duedate < :now', ['now' => time()]);

        $table = new xmldb_table('local_alertatemprana_dis');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('reason', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'other');
        $table->add_field('note', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('score', XMLDB_TYPE_NUMBER, '6, 2', null, null, null, null);
        $table->add_field('level', XMLDB_TYPE_INTEGER, '2', null, null, null, null);
        $table->add_field('timeuntil', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('active', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('authorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('revokedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timerevoked', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('course_user_active', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'userid', 'active']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        \cache::make('local_alertatemprana', 'results')->purge();
        upgrade_plugin_savepoint(true, 2026112600, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112601) {
        // 0.4.1: each quiz is compared with its own "Grade to pass" (before, with the minimum of the course).
        \cache::make('local_alertatemprana', 'results')->purge();
        upgrade_plugin_savepoint(true, 2026112601, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112700) {
        // 0.4.2: consecutive number of each risk file in its course, numbering the existing ones by creation date.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_exp');
        $field = new xmldb_field('seq', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'userid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $counters = [];
        $rs = $DB->get_recordset('local_alertatemprana_exp', null, 'courseid ASC, timecreated ASC, id ASC', 'id, courseid, seq');
        foreach ($rs as $rec) {
            $cid = (int) $rec->courseid;
            $counters[$cid] = ($counters[$cid] ?? 0) + 1;
            if ((int) $rec->seq !== $counters[$cid]) {
                $DB->set_field('local_alertatemprana_exp', 'seq', $counters[$cid], ['id' => $rec->id]);
            }
        }
        $rs->close();
        upgrade_plugin_savepoint(true, 2026112700, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112800) {
        // 0.4.5: index by date in the snapshots, so that the nightly deletion of the old ones does not go through the whole table.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_snap');
        $index = new xmldb_index('snapdate', XMLDB_INDEX_NOTUNIQUE, ['snapdate']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_plugin_savepoint(true, 2026112800, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112900) {
        // 0.4.6: enabling by categories. Until now, saving the settings of a course left its enabling fixed
        // even if it matched the site's; it is removed in that case (the course stays the same) so it follows the general rule.
        $default = get_config('local_alertatemprana', 'enabledbydefault');
        $default = $default === false ? true : (bool) $default;
        $rs = $DB->get_recordset('local_alertatemprana_cfg', null, '', 'id, config');
        foreach ($rs as $rec) {
            $stored = json_decode($rec->config, true);
            if (is_array($stored) && array_key_exists('enabled', $stored) && (bool) $stored['enabled'] === $default) {
                unset($stored['enabled']);
                $DB->set_field('local_alertatemprana_cfg', 'config', json_encode($stored), ['id' => $rec->id]);
            }
        }
        $rs->close();
        upgrade_plugin_savepoint(true, 2026112900, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112906) {
        // 0.7.0: group of the student stored when the risk file is opened.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_exp');
        $field = new xmldb_field('brigade', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'notes');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026112906, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112907) {
        // 0.8.0: class tutors of the cohorts and year coordinators of the categories.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_guide');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('role', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'guide');
        $table->add_field('cohortid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('categoryid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('timestart', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timeend', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        $table->add_index('cohortid', XMLDB_INDEX_NOTUNIQUE, ['cohortid']);
        $table->add_index('categoryid', XMLDB_INDEX_NOTUNIQUE, ['categoryid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026112907, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112909) {
        // 0.9.0: the risk file stores the class tutor the student had when it was opened.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_exp');
        $field = new xmldb_field('guide', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'brigade');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026112909, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112910) {
        // 0.10.0: notices of the teachers to the class tutor and notes of the tutor.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_gnote');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('authorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('kind', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'note');
        $table->add_field('message', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('recipients', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        $table->add_index('authorid', XMLDB_INDEX_NOTUNIQUE, ['authorid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026112910, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112911) {
        // 0.10.0: the tutor can correct their note during the first 24 hours.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_gnote');
        $field = new xmldb_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timecreated');
        if ($dbman->table_exists($table) && !$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026112911, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112912) {
        // 0.11.0: "no result" per group and without counting exempt grades; the stored results are recalculated.
        \cache::make('local_alertatemprana', 'results')->purge();
        upgrade_plugin_savepoint(true, 2026112912, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112913) {
        // 0.12.0: own cache for the ended courses (registered with the new version); nothing to migrate.
        upgrade_plugin_savepoint(true, 2026112913, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112918) {
        // 0.15.0: daily summary per year and of the site for the management overview. It is filled in the nightly
        // task (also the 12 previous weeks, with the snapshots that already exist), not here: so the
        // upgrade does not take long on large sites.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_daystat');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('snapdate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('categoryid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('students', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('high', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('medium', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('unattended', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '-1');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('date_category', XMLDB_KEY_UNIQUE, ['snapdate', 'categoryid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026112918, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112923) {
        // 0.17.0: grades per question of the exams that are not quizzes, for the question analysis.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_qexam');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('itemid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('scale', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'points');
        $table->add_field('numq', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('itemid', XMLDB_INDEX_UNIQUE, ['itemid']);
        $table->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_alertatemprana_qquest');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('examid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('qnum', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL);
        $table->add_field('maxscore', XMLDB_TYPE_NUMBER, '10, 2', null, XMLDB_NOTNULL, null, '5');
        $table->add_field('name', XMLDB_TYPE_CHAR, '255');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('examid', XMLDB_KEY_FOREIGN, ['examid'], 'local_alertatemprana_qexam', ['id']);
        $table->add_index('exam_qnum', XMLDB_INDEX_UNIQUE, ['examid', 'qnum']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_alertatemprana_qscore');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('examid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('qnum', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL);
        $table->add_field('score', XMLDB_TYPE_NUMBER, '10, 2', null, XMLDB_NOTNULL);
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('examid', XMLDB_KEY_FOREIGN, ['examid'], 'local_alertatemprana_qexam', ['id']);
        $table->add_index('exam_user_qnum', XMLDB_INDEX_UNIQUE, ['examid', 'userid', 'qnum']);
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        $table->add_index('usermodified', XMLDB_INDEX_NOTUNIQUE, ['usermodified']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026112923, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026113010) {
        // What was failed in the daily snapshot (for the management overview) and in the daily summary per year.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_snap');
        $fields = [
            new xmldb_field('failedevals', XMLDB_TYPE_INTEGER, '4', null, null, null, null, 'components'),
            new xmldb_field('totalfailing', XMLDB_TYPE_INTEGER, '1', null, null, null, null, 'failedevals'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        $table = new xmldb_table('local_alertatemprana_daystat');
        $fields = [
            new xmldb_field('failing', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '-1', 'unattended'),
            new xmldb_field('failing2', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '-1', 'failing'),
            new xmldb_field('failed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '-1', 'failing2'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026113010, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026113020) {
        // History of the student: close of each course in each cycle, which survives the course reset.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_hist');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('cyclestart', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('cycleend', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('shortname', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('fullname', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('yearname', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('period', XMLDB_TYPE_CHAR, '20', null, null, null, null);
        $table->add_field('brigade', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('guide', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('passed', XMLDB_TYPE_INTEGER, '1', null, null, null, null);
        $table->add_field('totaltext', XMLDB_TYPE_CHAR, '50', null, null, null, null);
        $table->add_field('isfinal', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('evalstotal', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('evalsfailed', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('levelfinal', XMLDB_TYPE_INTEGER, '2', null, null, null, null);
        $table->add_field('scorefinal', XMLDB_TYPE_NUMBER, '6, 2', null, null, null, null);
        $table->add_field('levelmax', XMLDB_TYPE_INTEGER, '2', null, null, null, null);
        $table->add_field('highdays', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('followups', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('laststatus', XMLDB_TYPE_CHAR, '20', null, null, null, null);
        $table->add_field('expcode', XMLDB_TYPE_CHAR, '20', null, null, null, null);
        $table->add_field('expdoc', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('measures', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('dismissed', XMLDB_TYPE_CHAR, '20', null, null, null, null);
        $table->add_field('closed', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('user_course_cycle', XMLDB_INDEX_UNIQUE, ['userid', 'courseid', 'cyclestart']);
        $table->add_index('course_cycle', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'cyclestart']);
        $table->add_index('cycleend', XMLDB_INDEX_NOTUNIQUE, ['cycleend']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026113020, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026113030) {
        // ID number of the course in the history (to recognise the same course in a new course of another year).
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_hist');
        $field = new xmldb_field('courseidnumber', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'fullname');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $DB->execute("UPDATE {local_alertatemprana_hist}
                         SET courseidnumber = (SELECT c.idnumber FROM {course} c WHERE c.id = courseid)
                       WHERE courseidnumber IS NULL");
        // Weights: the courses that saved their configuration with the usual weights now follow the default ones
        // (more weight to the assessments). Those the teacher changed by hand are respected.
        $old = ['w_inactivity' => 20, 'w_frequency' => 10, 'w_trend' => 10, 'w_gradeperf' => 25, 'w_gradefail' => 10,
            'w_missed' => 10, 'w_assign' => 10, 'w_forum' => 5];
        foreach ($DB->get_records('local_alertatemprana_cfg') as $row) {
            $stored = json_decode($row->config, true);
            if (!is_array($stored)) {
                continue;
            }
            $same = true;
            foreach ($old as $key => $value) {
                if (array_key_exists($key, $stored) && (int) $stored[$key] !== $value) {
                    $same = false;
                }
            }
            if (!$same) {
                continue;
            }
            $stored = array_diff_key($stored, $old);
            $DB->set_field('local_alertatemprana_cfg', 'config', json_encode($stored), ['id' => $row->id]);
        }
        \cache::make('local_alertatemprana', 'results')->purge();
        \cache::make('local_alertatemprana', 'pastresults')->purge();
        upgrade_plugin_savepoint(true, 2026113030, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026120201) {
        // 0.23.0 changed the calculation (courses without assessments, activity alone): today's snapshot is rebuilt so
        // that the management overview does not show until the night the figures of the previous version. It is a
        // one-off task: Moodle runs it in the next cron and deletes it; if it is already queued, it is not duplicated.
        \local_alertatemprana\task\refresh_today_task::queue();
        upgrade_plugin_savepoint(true, 2026120201, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026120203) {
        // The pass mark of the course total changes (deduced from the assessments or not judged): today's snapshot again.
        \local_alertatemprana\task\refresh_today_task::queue();
        upgrade_plugin_savepoint(true, 2026120203, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026120402) {
        // Plugin usage tracking (disabled by default): visits per person, page, course and day.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_usage');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('page', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('day', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('hits', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('user_course_page_day', XMLDB_INDEX_UNIQUE, ['userid', 'courseid', 'page', 'day']);
        $table->add_index('day', XMLDB_INDEX_NOTUNIQUE, ['day']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026120402, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026121201) {
        // Institutional profile (0.29.0). Everything the plugin did until now is the Cuban medical education
        // profile: the site keeps it, and the administration must confirm it or switch to the general profile (notice in
        // the notification area). A new installation does not go through here: it starts in the general profile.
        set_config('profile', 'cuba', 'local_alertatemprana');
        set_config('profileconfirmed', 0, 'local_alertatemprana');
        upgrade_plugin_savepoint(true, 2026121201, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026121202) {
        // The assessments with a Moodle scale count in the risk (scales): today's snapshot again.
        \local_alertatemprana\task\refresh_today_task::queue();
        upgrade_plugin_savepoint(true, 2026121202, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026122600) {
        // Attempts still to be graded and ended courses without logs change the risk: today's snapshot again.
        \local_alertatemprana\task\refresh_today_task::queue();
        upgrade_plugin_savepoint(true, 2026122600, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026122601) {
        // Restricted activities, assignments graded without a submission and hidden courses: today's snapshot again.
        \local_alertatemprana\task\refresh_today_task::queue();
        upgrade_plugin_savepoint(true, 2026122601, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026122603) {
        // The deadline of each student (user and group overrides) changes the risk: today's snapshot again.
        \local_alertatemprana\task\refresh_today_task::queue();
        upgrade_plugin_savepoint(true, 2026122603, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026122900) {
        // Inactivity and an academic signal add up from the high risk days: past results and today's snapshot again.
        \cache::make('local_alertatemprana', 'results')->purge();
        \cache::make('local_alertatemprana', 'pastresults')->purge();
        \local_alertatemprana\task\refresh_today_task::queue();
        upgrade_plugin_savepoint(true, 2026122900, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026123100) {
        // The history also keeps the actions of the case (follow-ups, measures and dismissed alerts).
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_hist');
        $field = new xmldb_field('actions', XMLDB_TYPE_TEXT, null, null, null, null, null, 'measures');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026123100, 'local', 'alertatemprana');
    }

    return true;
}
