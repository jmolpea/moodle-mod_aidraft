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
 * Custom completion rule: the participant has accepted a draft.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace mod_aidraft\completion;

use core_completion\activity_custom_completion;
use mod_aidraft\local\attempts;

/**
 * Completion by accepting a draft.
 */
class custom_completion extends activity_custom_completion {
    #[\Override]
    public function get_state(string $rule): int {
        global $DB;
        $this->validate_rule($rule);
        $accepted = $DB->record_exists('aidraft_attempts', [
            'aidraftid' => $this->cm->instance,
            'userid' => $this->userid,
            'status' => attempts::STATUS_ACCEPTED,
        ]);
        return $accepted ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    #[\Override]
    public static function get_defined_custom_rules(): array {
        return ['completionaccepted'];
    }

    #[\Override]
    public function get_custom_rule_descriptions(): array {
        return ['completionaccepted' => get_string('completionaccepted_desc', 'mod_aidraft')];
    }

    #[\Override]
    public function get_sort_order(): array {
        return ['completionview', 'completionaccepted'];
    }
}
