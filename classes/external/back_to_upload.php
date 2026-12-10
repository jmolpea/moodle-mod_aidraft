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
 * Web service: sends the attempt back to the upload step, from the confirmation or by rejecting a draft.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_aidraft\local\drafter;

/**
 * Sends the attempt back to the upload step, from the confirmation or by rejecting a draft.
 */
class back_to_upload extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'Attempt id'),
        ]);
    }

    /**
     * Sends the attempt back to the upload step, from the confirmation or by rejecting a draft.
     *
     * @param int $attemptid Attempt id.
     * @return array What the page must show.
     */
    public static function execute(int $attemptid): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'attemptid' => $attemptid,
        ]);
        helper::check($params['attemptid'], 'mod/aidraft:submit');
        return helper::run($params['attemptid'], static function (drafter $drafter): void {
            $drafter->back_to_upload();
        });
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return helper::state_structure();
    }
}
