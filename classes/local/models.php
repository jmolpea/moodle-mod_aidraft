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
 * Models of the AI provider that an activity may choose.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\local;

/**
 * Models of the AI provider that an activity may choose.
 *
 * The site sets the provider, its key and its default model. The
 * administrator may also list other models of that provider; an activity
 * can then pick one of them. A model that is not in the list is never sent
 * to the provider, whatever the activity has stored.
 */
class models {
    /** @var int Longest model identifier accepted. */
    public const MAX_LENGTH = 100;

    /**
     * Models the administrator allows activities to choose.
     *
     * @return string[] Model identifiers, without repeats.
     */
    public static function allowed(): array {
        $models = [];
        foreach (preg_split('/[\r\n,]+/', (string)get_config('mod_aidraft', 'activitymodels')) ?: [] as $line) {
            $model = self::clean($line);
            if ($model !== '') {
                $models[$model] = $model;
            }
        }
        return array_values($models);
    }

    /**
     * Cleans a model identifier.
     *
     * @param string $model Identifier as typed.
     * @return string The identifier, or an empty string when it is not a plausible one.
     */
    public static function clean(string $model): string {
        $model = trim($model);
        if ($model === '' || \core_text::strlen($model) > self::MAX_LENGTH) {
            return '';
        }
        return preg_match('~^[A-Za-z0-9][A-Za-z0-9._:/@-]*$~', $model) ? $model : '';
    }

    /**
     * Model an activity uses.
     *
     * @param \stdClass $instance Activity record.
     * @return string Model identifier, or an empty string for the default model of the site.
     */
    public static function for_instance(\stdClass $instance): string {
        $model = self::clean((string)($instance->aimodel ?? ''));
        return $model !== '' && in_array($model, self::allowed(), true) ? $model : '';
    }
}
