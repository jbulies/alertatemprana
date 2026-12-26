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

use core_availability\info_module;

/**
 * Activities a student cannot open because of their access restrictions (group, grouping, profile or grade).
 *
 * An activity meant for others is neither "no result" nor "not submitted". Dates do not count (that is what the due
 * date is for) nor does completion: not having done the previous activity is up to the student.
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restrictions {
    /** @var string[] Conditions that say for whom the activity is. */
    private const TYPES = ['group', 'grouping', 'profile', 'grade'];

    /** @var array[] Result of the restrictions shared by a whole list, by restriction. */
    private array $lists = [];

    /** @var bool[] Result of the restrictions by grade, by restriction and student. */
    private array $single = [];

    /**
     * Constructor.
     *
     * @param \course_modinfo $modinfo
     * @param \stdClass[] $students userid => user
     */
    public function __construct(
        /** @var \course_modinfo Activities of the course. */
        private \course_modinfo $modinfo,
        /** @var \stdClass[] Students. */
        private array $students
    ) {
    }

    /**
     * Students for whom an activity is not meant.
     *
     * @param \cm_info $cm
     * @param array $done userid => anything: students with a result, not checked one by one.
     * @return bool[] userid => true
     */
    public function blocked(\cm_info $cm, array $done = []): array {
        global $CFG;
        $section = $this->modinfo->get_section_info($cm->sectionnum);
        $trees = array_values(array_filter([(string) $cm->availability, (string) ($section->availability ?? '')]));
        if (!$trees || empty($CFG->enableavailability)) {
            return [];
        }
        try {
            // Groups, groupings and profile: Moodle filters the whole list at once.
            $key = implode('|', $trees);
            $this->lists[$key] ??= array_diff_key(
                $this->students,
                (new info_module($cm))->filter_user_list($this->students)
            );
            $out = array_fill_keys(array_keys($this->lists[$key]), true);
            // Grade: student by student, only those without a result.
            foreach ($trees as $json) {
                if (!str_contains($json, '"grade"')) {
                    continue;
                }
                [$node] = self::prune(json_decode($json));
                if ($node === null) {
                    continue;
                }
                $info = self::info($cm, $node);
                foreach (array_diff_key($this->students, $out, $done) as $uid => $unused) {
                    $text = '';
                    $this->single[$json . $uid] ??= $info->is_available($text, false, (int) $uid, $this->modinfo);
                    if (!$this->single[$json . $uid]) {
                        $out[$uid] = true;
                    }
                }
            }
            return $out;
        } catch (\coding_exception $e) {
            // Damaged restriction: the activity counts as if it had none.
            return [];
        }
    }

    /**
     * Restriction without the conditions that do not say for whom the activity is. When in doubt, the student can open it.
     *
     * @param \stdClass $node
     * @return array [\stdClass|null (nothing left to check), bool whether nothing was removed]
     */
    private static function prune(\stdClass $node): array {
        $negated = in_array($node->op, ['!&', '!|'], true);
        $and = in_array($node->op, ['&', '!|'], true);
        $exact = true;
        $children = [];
        foreach ($node->c as $child) {
            if (isset($child->type)) {
                [$kept, $same] = in_array($child->type, self::TYPES, true) ? [$child, true] : [null, false];
            } else if (!$child->c) {
                continue;
            } else {
                [$kept, $same] = self::prune($child);
            }
            if (!$same) {
                $exact = false;
                // A relaxed condition cannot be negated.
                $kept = $negated ? null : $kept;
            }
            if ($kept !== null) {
                $children[] = $kept;
            } else if (!$and) {
                return [null, false];
            }
        }
        return [$children ? (object) ['op' => $node->op, 'c' => $children] : null, $exact];
    }

    /**
     * Availability of an activity with another restriction.
     *
     * @param \cm_info $cm
     * @param \stdClass $node
     * @return info_module
     */
    private static function info(\cm_info $cm, \stdClass $node): info_module {
        $node->show = true;
        $node->showc = array_fill(0, count($node->c), true);
        return new class ($cm, json_encode($node)) extends info_module {
            /**
             * Constructor.
             *
             * @param \cm_info $cm
             * @param string $availability
             */
            public function __construct(\cm_info $cm, string $availability) {
                parent::__construct($cm);
                $this->availability = $availability;
            }
        };
    }
}
