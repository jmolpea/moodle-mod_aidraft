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
 * Web service: compares two versions of the draft of an attempt.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_aidraft\local\diff;
use mod_aidraft\local\drafter;

/**
 * Compares two versions of the draft of an attempt, section by section.
 */
class compare_versions extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'Attempt id'),
            'from' => new external_value(PARAM_INT, 'Number of the earlier version'),
            'to' => new external_value(PARAM_INT, 'Number of the later version'),
        ]);
    }

    /**
     * Compares two versions of the draft of an attempt, section by section.
     *
     * @param int $attemptid Attempt id.
     * @param int $from Number of the earlier version.
     * @param int $to Number of the later version.
     * @return array The comparison.
     */
    public static function execute(int $attemptid, int $from, int $to): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'attemptid' => $attemptid,
            'from' => $from,
            'to' => $to,
        ]);
        helper::check($params['attemptid'], 'mod/aidraft:view');
        return self::compare(drafter::load($params['attemptid']), $params['from'], $params['to']);
    }

    /**
     * Builds the comparison of two versions.
     *
     * @param drafter $drafter Attempt.
     * @param int $from Number of the earlier version.
     * @param int $to Number of the later version.
     * @return array
     */
    public static function compare(drafter $drafter, int $from, int $to): array {
        $versions = [];
        foreach ($drafter->versions() as $version) {
            $versions[(int)$version->version] = $version;
        }
        if (!isset($versions[$from], $versions[$to])) {
            throw new \moodle_exception('error_versionnotfound', 'mod_aidraft');
        }
        $old = drafter::sections_of($versions[$from]);
        $new = drafter::sections_of($versions[$to]);
        $sections = [];
        $changed = 0;
        for ($index = 0; $index < max(count($old), count($new)); $index++) {
            $before = $old[$index]['text'] ?? '';
            $after = $new[$index]['text'] ?? '';
            $segments = [];
            foreach (diff::words($before, $after) as $segment) {
                $segments[] = [
                    'text' => $segment['text'],
                    'added' => $segment['type'] === 'added',
                    'removed' => $segment['type'] === 'removed',
                ];
            }
            $ischanged = $before !== $after;
            $changed += $ischanged ? 1 : 0;
            $sections[] = [
                'number' => $index + 1,
                'title' => $new[$index]['title'] ?? ($old[$index]['title'] ?? ''),
                'changed' => $ischanged,
                'segments' => $segments,
            ];
        }
        return [
            'fromlabel' => get_string('version_n', 'mod_aidraft', $from),
            'tolabel' => get_string('version_n', 'mod_aidraft', $to),
            'identical' => $changed === 0,
            'sections' => $sections,
        ];
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'fromlabel' => new external_value(PARAM_RAW, 'Name of the earlier version'),
            'tolabel' => new external_value(PARAM_RAW, 'Name of the later version'),
            'identical' => new external_value(PARAM_BOOL, 'Whether the two versions have the same text'),
            'sections' => new external_multiple_structure(new external_single_structure([
                'number' => new external_value(PARAM_INT, 'Number of the section'),
                'title' => new external_value(PARAM_RAW, 'Title of the section'),
                'changed' => new external_value(PARAM_BOOL, 'Whether the section differs'),
                'segments' => new external_multiple_structure(new external_single_structure([
                    'text' => new external_value(PARAM_RAW, 'Text of the segment'),
                    'added' => new external_value(PARAM_BOOL, 'Only in the later version'),
                    'removed' => new external_value(PARAM_BOOL, 'Only in the earlier version'),
                ])),
            ])),
        ]);
    }
}
