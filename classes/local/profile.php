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
 * Institutional profile: general or Cuban medical education.
 *
 * The profile decides the parts specific to Cuban medical education: the item analysis with 5, 4, 3 and 2 and the quality,
 * the question analysis with grades from 2 to 5 and decision tables, the risk file with the official template and the
 * diagnostics of the 2 to 5 scale. The names (brigada, profesor guía, jefe de año) do not depend on the profile: they
 * are changed with Moodle's language customisation (file terminology/cuba/local_alertatemprana.php).
 *
 * A new installation starts in the general profile. When upgrading from an earlier version, the site stays in the
 * Cuban profile (what it already had) and the administration must confirm or change it (notice in the notification area).
 *
 * @package    local_alertatemprana
 * @copyright  2026 jbulies
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class profile {
    /** @var string Perfil general. */
    public const GENERAL = 'general';
    /** @var string Profile of Cuban medical education. */
    public const CUBA = 'cuba';

    /**
     * Profile of the site.
     *
     * @return string general or cuba.
     */
    public static function get(): string {
        return get_config('local_alertatemprana', 'profile') === self::CUBA ? self::CUBA : self::GENERAL;
    }

    /**
     * Whether the site uses the Cuban medical education profile.
     *
     * @return bool
     */
    public static function is_cuba(): bool {
        return self::get() === self::CUBA;
    }

    /**
     * Changes the profile and marks it as confirmed.
     *
     * @param string $profile general or cuba.
     */
    public static function set(string $profile): void {
        set_config('profile', $profile === self::CUBA ? self::CUBA : self::GENERAL, 'local_alertatemprana');
        self::confirm();
    }

    /**
     * Marks the current profile as confirmed (the administration chose it).
     */
    public static function confirm(): void {
        set_config('profileconfirmed', 1, 'local_alertatemprana');
    }

    /**
     * Whether the administration still has to confirm the profile (only after upgrading from a version without profiles).
     *
     * @return bool
     */
    public static function needs_confirmation(): bool {
        return get_config('local_alertatemprana', 'profileconfirmed') === '0';
    }

    /**
     * Strings of the Cuban terms file still to be imported in the Spanish of the site: all of them the first time, and
     * later the ones added by each version of the plugin.
     *
     * @return string[] Keys of the strings.
     */
    public static function cuban_terms_pending(): array {
        if (!is_readable(self::cuban_terms_file())) {
            return [];
        }
        $string = [];
        include(self::cuban_terms_file());
        $manager = get_string_manager();
        return self::pending_terms(
            $string,
            $manager->load_component_strings('local_alertatemprana', 'es', true, true),
            $manager->load_component_strings('local_alertatemprana', 'es')
        );
    }

    /**
     * Terms that the site still shows with the text of the plugin. Those that the site customised with a text of its own
     * do not count: that was a decision of the administration.
     *
     * @param string[] $terms Key => text of the terms file.
     * @param string[] $original Key => text of the plugin, without customisation.
     * @param string[] $current Key => text that the site shows.
     * @return string[] Keys of the strings.
     */
    public static function pending_terms(array $terms, array $original, array $current): array {
        $pending = [];
        foreach ($terms as $key => $text) {
            if (isset($original[$key]) && $text !== $original[$key] && ($current[$key] ?? null) === $original[$key]) {
                $pending[] = $key;
            }
        }
        return $pending;
    }

    /**
     * Path of the file with the terms of Cuban higher education.
     *
     * @return string
     */
    public static function cuban_terms_file(): string {
        return __DIR__ . '/../../terminology/cuba/local_alertatemprana.php';
    }
}
