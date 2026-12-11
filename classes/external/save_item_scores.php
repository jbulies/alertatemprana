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

namespace local_alertatemprana\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_alertatemprana\local\helper;
use local_alertatemprana\local\qexam;

/**
 * Guarda notas por pregunta desde la planilla (cada casilla se envía sola, agrupada con las que se escribieron a la vez).
 *
 * Solo para quien puede editar el libro de calificaciones del curso, y solo de los estudiantes que puede ver (grupos
 * separados).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_item_scores extends external_api {
    /** @var int Casillas como máximo por envío. */
    private const LIMIT = 2000;

    /**
     * Parámetros.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Curso'),
            'itemid' => new external_value(PARAM_INT, 'Elemento de calificación'),
            'scores' => new external_multiple_structure(new external_single_structure([
                'userid' => new external_value(PARAM_INT, 'Estudiante'),
                'qnum' => new external_value(PARAM_INT, 'Pregunta'),
                'value' => new external_value(PARAM_RAW_TRIMMED, 'Nota tal como se escribió; vacía para borrarla'),
            ])),
        ]);
    }

    /**
     * Guarda.
     *
     * @param int $courseid
     * @param int $itemid
     * @param array $scores
     * @return array
     */
    public static function execute(int $courseid, int $itemid, array $scores): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'itemid' => $itemid,
            'scores' => $scores,
        ]);
        $course = get_course($params['courseid']);
        $context = \context_course::instance($course->id);
        self::validate_context($context);
        require_capability('local/alertatemprana:view', $context);
        require_capability('moodle/grade:edit', $context);
        if (count($params['scores']) > self::LIMIT) {
            throw new \invalid_parameter_exception('scores');
        }
        $item = $DB->get_record('grade_items', ['id' => $params['itemid'], 'courseid' => $course->id], 'id', MUST_EXIST);
        $exam = qexam::get((int) $item->id);
        if (!$exam) {
            throw new \moodle_exception('qs_err_noexam', 'local_alertatemprana');
        }
        $students = helper::get_students($context, 0, helper::allowed_userids($course, $context));
        [$saved, $errors] = qexam::save_scores($exam, $params['scores'], array_fill_keys(array_keys($students), true));
        return ['saved' => $saved, 'errors' => $errors, 'time' => time()];
    }

    /**
     * Respuesta.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'saved' => new external_value(PARAM_INT, 'Casillas guardadas'),
            'errors' => new external_multiple_structure(new external_single_structure([
                'userid' => new external_value(PARAM_INT, 'Estudiante'),
                'qnum' => new external_value(PARAM_INT, 'Pregunta'),
                'message' => new external_value(PARAM_TEXT, 'Motivo'),
            ])),
            'time' => new external_value(PARAM_INT, 'Hora del servidor'),
        ]);
    }
}
