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
 * Pasos de actualización.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_alertatemprana_upgrade($oldversion) {
    global $DB;

    if ($oldversion < 2026112010) {
        // Los indicadores de cuestionarios pasan a ser de todas las evaluaciones: se conservan los pesos ya configurados.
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

        // Refuerzo: el rol estudiante tiene prohibido el acceso a Alerta temprana, aunque alguien conceda
        // el permiso por error a otro rol más general (por ejemplo, «usuario autenticado»).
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
        // Expedientes de riesgo y plan de medidas.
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
        // Nombre oficial de la facultad: se corrige solo si todavía tiene el valor de las versiones anteriores.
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
        // 0.3.2: pesos del libro de calificaciones, regla de evaluaciones desaprobadas y semanas preliminares proporcionales.
        // Los ajustes nuevos toman sus valores por defecto en los cursos que ya tenían configuración propia.
        \cache::make('local_alertatemprana', 'results')->purge();
        upgrade_plugin_savepoint(true, 2026112400, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112402) {
        // 0.3.4: los resultados guardan ahora todas las reglas de riesgo cumplidas por estudiante.
        \cache::make('local_alertatemprana', 'results')->purge();
        upgrade_plugin_savepoint(true, 2026112402, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112600) {
        // 0.4.0: próxima revisión de los seguimientos, aviso de medidas vencidas y alertas descartadas.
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
        // Las medidas que ya estaban vencidas no generan un aviso retroactivo.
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
        // 0.4.1: cada cuestionario se compara con su propia «Calificación para aprobar» (antes, con el mínimo del curso).
        \cache::make('local_alertatemprana', 'results')->purge();
        upgrade_plugin_savepoint(true, 2026112601, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112700) {
        // 0.4.2: número consecutivo de cada expediente en su curso, numerando los existentes por fecha de creación.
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
        // 0.4.5: índice por fecha en las instantáneas, para que el borrado nocturno de las antiguas no recorra toda la tabla.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_snap');
        $index = new xmldb_index('snapdate', XMLDB_INDEX_NOTUNIQUE, ['snapdate']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_plugin_savepoint(true, 2026112800, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112900) {
        // 0.4.6: activación por categorías. Hasta ahora, guardar los ajustes de un curso dejaba fijada su activación
        // aunque coincidiera con la del sitio; se quita en ese caso (el curso queda igual) para que siga la regla general.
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
        // 0.7.0: brigada del estudiante guardada al abrir el expediente.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_exp');
        $field = new xmldb_field('brigade', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'notes');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026112906, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112907) {
        // 0.8.0: profesores guía de las cohortes y jefes de año de las categorías.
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
        // 0.9.0: el expediente guarda el profesor guía que tenía el estudiante al abrirse.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_exp');
        $field = new xmldb_field('guide', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'brigade');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026112909, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112910) {
        // 0.10.0: avisos de los profesores al profesor guía y notas del guía.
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
        // 0.10.0: el guía puede corregir su nota durante las primeras 24 horas.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_gnote');
        $field = new xmldb_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timecreated');
        if ($dbman->table_exists($table) && !$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026112911, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112912) {
        // 0.11.0: «sin resultado» por brigada y sin contar las notas exentas; se recalculan los resultados guardados.
        \cache::make('local_alertatemprana', 'results')->purge();
        upgrade_plugin_savepoint(true, 2026112912, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112913) {
        // 0.12.0: caché propia para los cursos terminados (se registra con la nueva versión); nada que migrar.
        upgrade_plugin_savepoint(true, 2026112913, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026112918) {
        // 0.15.0: resumen diario por año y del sitio para el panorama de la administración. Se llena en la tarea
        // nocturna (también las 12 semanas anteriores, con las instantáneas que ya existan), no aquí: así la
        // actualización no tarda en sitios grandes.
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
        // 0.17.0: notas por pregunta de los exámenes que no son cuestionarios, para el análisis por pregunta.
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
        // Lo desaprobado en la instantánea diaria (para el panorama de la dirección) y en el resumen diario por año.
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
        // Historial del estudiante: cierre de cada asignatura en cada ciclo, que sobrevive al reinicio del curso.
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
        // Número ID del curso en el historial (para reconocer la misma asignatura en un curso nuevo de otro año).
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_alertatemprana_hist');
        $field = new xmldb_field('courseidnumber', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'fullname');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $DB->execute("UPDATE {local_alertatemprana_hist}
                         SET courseidnumber = (SELECT c.idnumber FROM {course} c WHERE c.id = courseid)
                       WHERE courseidnumber IS NULL");
        // Pesos: los cursos que guardaron su configuración con los pesos de siempre pasan a seguir los de por defecto
        // (más peso a las evaluaciones). Los que el profesor cambió a mano se respetan.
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
        // La 0.23.0 cambió el cálculo (asignaturas sin evaluaciones, actividad sola): se rehace la instantánea de hoy para
        // que el panorama de la dirección no muestre hasta la noche las cifras de la versión anterior. Es una tarea de
        // una sola vez: Moodle la ejecuta en el siguiente cron y la borra; si ya está en la cola, no se duplica.
        \local_alertatemprana\task\refresh_today_task::queue();
        upgrade_plugin_savepoint(true, 2026120201, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026120203) {
        // El aprobado del total del curso cambia (se deduce de las evaluaciones o no se juzga): instantánea de hoy de nuevo.
        \local_alertatemprana\task\refresh_today_task::queue();
        upgrade_plugin_savepoint(true, 2026120203, 'local', 'alertatemprana');
    }

    if ($oldversion < 2026120402) {
        // Medición del uso del plugin (desactivada por defecto): visitas por persona, página, curso y día.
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

    return true;
}
