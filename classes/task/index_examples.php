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
 * Adhoc task that indexes the example documents of an activity.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\task;

/**
 * Indexes the example documents of one activity, away from the request that saved them.
 */
class index_examples extends \core\task\adhoc_task {
    #[\Override]
    public function get_name() {
        return get_string('task_index', 'mod_aidraft');
    }

    #[\Override]
    public function execute() {
        $data = $this->get_custom_data();
        if (!empty($data->instanceid)) {
            if (!\mod_aidraft\rag\indexer::index((int)$data->instanceid)) {
                // The state and the reason are stored in the activity, where its teachers read them.
                mtrace('mod_aidraft: the examples of activity ' . (int)$data->instanceid . ' were not indexed');
            }
        }
    }
}
