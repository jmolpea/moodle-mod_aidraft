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
 * Event: a version of a draft was downloaded as Word or PDF.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\event;

/**
 * A version of a draft was downloaded, by its participant or by someone with the report.
 */
class draft_downloaded extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'aidraft_versions';
    }

    #[\Override]
    public static function get_name() {
        return get_string('event_draft_downloaded', 'mod_aidraft');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '$this->userid' downloaded as '{$this->other['format']}' the version with id "
            . "'$this->objectid' of the draft of the user with id '$this->relateduserid' in the AI Draft Builder activity "
            . "with course module id '$this->contextinstanceid'.";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/mod/aidraft/attempt.php', ['id' => $this->other['attemptid']]);
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'aidraft_versions', 'restore' => 'aidraft_version'];
    }

    #[\Override]
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->relateduserid)) {
            throw new \coding_exception('The \'relateduserid\' must be set.');
        }
        if (!isset($this->other['attemptid'])) {
            throw new \coding_exception('The \'attemptid\' value must be set in other.');
        }
        if (!isset($this->other['format'])) {
            throw new \coding_exception('The \'format\' value must be set in other.');
        }
    }

    #[\Override]
    public static function get_other_mapping() {
        return ['attemptid' => ['db' => 'aidraft_attempts', 'restore' => 'aidraft_attempt']];
    }
}
