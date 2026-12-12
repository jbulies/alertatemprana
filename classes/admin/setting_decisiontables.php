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

namespace local_alertatemprana\admin;

use local_alertatemprana\local\decisiontable;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/adminlib.php');

/**
 * Decision tables setting: shows the default ones so they can be edited, and checks the format.
 *
 * If the saved text equals the default one, it is saved empty: so, if a version of the plugin fixes a table,
 * the change reaches the sites that have not modified them.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_decisiontables extends \admin_setting_configtextarea {
    /**
     * Constructor.
     */
    public function __construct() {
        parent::__construct(
            'local_alertatemprana/' . decisiontable::SETTING,
            get_string('decisiontables', 'local_alertatemprana'),
            get_string('decisiontables_desc', 'local_alertatemprana'),
            '',
            PARAM_RAW,
            80,
            16
        );
    }

    /**
     * Current value (the default tables if they were not changed).
     *
     * @return string
     */
    public function get_setting() {
        $value = parent::get_setting();
        return $value === null || trim((string) $value) === '' ? decisiontable::DEFAULT : $value;
    }

    /**
     * Checks the format of each line.
     *
     * @param string $data
     * @return true|string
     */
    public function validate($data) {
        [, $errors] = decisiontable::parse((string) $data);
        return $errors ? get_string('decisiontables_err', 'local_alertatemprana', implode(', ', $errors)) : true;
    }

    /**
     * Saves (empty if it matches the default tables).
     *
     * @param string $data
     * @return string Error or empty string.
     */
    public function write_setting($data) {
        $normalize = fn($t) => trim(str_replace("\r\n", "\n", (string) $t));
        if ($normalize($data) === $normalize(decisiontable::DEFAULT)) {
            $data = '';
        } else {
            $valid = $this->validate($data);
            if ($valid !== true) {
                return $valid;
            }
        }
        decisiontable::reset();
        return $this->config_write($this->name, $data) ? '' : get_string('errorsetting', 'admin');
    }
}
