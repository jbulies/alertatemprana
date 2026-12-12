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
use local_alertatemprana\local\guides;

/**
 * User search to appoint year coordinators and class tutors.
 *
 * Searches all active users of the site, like Moodle's selectors, but only answers those who can
 * appoint (administrator or current year coordinator), who do not always have the permission of Moodle's search.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class search_users extends external_api {
    /** @var int Maximum results. */
    private const LIMIT = 50;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'query' => new external_value(PARAM_TEXT, 'Text to search (first name, last name, email or ID number)'),
        ]);
    }

    /**
     * Busca usuarios.
     *
     * @param string $query
     * @return array
     */
    public static function execute(string $query): array {
        global $CFG, $DB;
        ['query' => $query] = self::validate_parameters(self::execute_parameters(), ['query' => $query]);
        $context = \context_system::instance();
        self::validate_context($context);
        if (!guides::manageable_categories() && !guides::can_manage_all()) {
            throw new \required_capability_exception($context, 'local/alertatemprana:manageguides', 'nopermissions', '');
        }
        $query = trim($query);
        if (\core_text::strlen($query) < 2) {
            return ['users' => [], 'more' => false];
        }
        require_once($CFG->dirroot . '/user/lib.php');
        // The same identity fields Moodle shows to this user ("Show user identity" setting and permissions).
        $identity = \core_user\fields::get_identity_fields($context, false);
        [$where, $params] = users_search_sql($query, 'u', USER_SEARCH_CONTAINS, $identity);
        $fields = \core_user\fields::for_name()->with_identity($context, false)->get_sql('u', false, '', '', false)->selects;
        $sql = "SELECT u.id, $fields
                  FROM {user} u
                 WHERE $where AND u.suspended = 0 AND u.confirmed = 1
              ORDER BY u.lastname, u.firstname, u.id";
        $records = $DB->get_records_sql($sql, $params, 0, self::LIMIT + 1);
        $users = [];
        foreach (array_slice($records, 0, self::LIMIT) as $u) {
            $extra = [];
            foreach ($identity as $field) {
                if (!empty($u->$field)) {
                    $extra[] = s($u->$field);
                }
            }
            $users[] = ['id' => (int) $u->id, 'fullname' => fullname($u), 'identity' => implode(', ', $extra)];
        }
        return ['users' => $users, 'more' => count($records) > self::LIMIT];
    }

    /**
     * Respuesta.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'users' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'User id'),
                'fullname' => new external_value(PARAM_TEXT, 'Full name'),
                'identity' => new external_value(PARAM_RAW, 'Visible identity fields (email, number…)'),
            ])),
            'more' => new external_value(PARAM_BOOL, 'There are more results than those returned'),
        ]);
    }
}
