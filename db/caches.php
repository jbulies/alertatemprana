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
 * Cache definitions of Alerta temprana.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$definitions = [
    // Result of each course. It is invalidated at once when its data change (see "versions"); the lifetime only limits
    // how long the activity (accesses), which generates no events, can take to be reflected.
    'results' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => false,
        'staticacceleration' => false,
        'ttl' => 1800,
    ],
    // Result of the courses already ended (calculated at their end date): their data hardly change and any change
    // invalidates them anyway through the version; they are kept for a week so as not to recalculate them every half hour.
    'pastresults' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => false,
        'staticacceleration' => false,
        'ttl' => 7 * DAYSECS,
    ],
    // Version of the data of each course: it changes with each grade, submission, attempt, enrolment, etc.
    'versions' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => true,
        'staticacceleration' => false,
    ],
    // Scores of past weeks of each student (evolution chart), tied to the version of the data.
    'history' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => true,
        'staticacceleration' => false,
        'ttl' => DAYSECS,
    ],
    // Events per day of the days already closed (past logs do not change).
    'activity' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => true,
        'staticacceleration' => false,
        'ttl' => DAYSECS,
    ],
];
