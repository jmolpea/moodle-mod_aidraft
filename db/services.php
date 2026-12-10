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
 * Web services of mod_aidraft, used by the page of the activity.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_aidraft_get_state' => [
        'classname' => 'mod_aidraft\external\get_state',
        'description' => 'Returns the state of an attempt: its phase and what the page shows.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/aidraft:view',
    ],
    'mod_aidraft_generate' => [
        'classname' => 'mod_aidraft\external\generate',
        'description' => 'Does the next piece of work the AI owes: the questions about decisions or one section of the draft.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/aidraft:submit',
    ],
    'mod_aidraft_confirm_sections' => [
        'classname' => 'mod_aidraft\external\confirm_sections',
        'description' => 'Confirms the sections recognised in the uploaded template.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/aidraft:submit',
    ],
    'mod_aidraft_back_to_upload' => [
        'classname' => 'mod_aidraft\external\back_to_upload',
        'description' => 'Sends the attempt back to the upload step, from the confirmation or by rejecting a draft.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/aidraft:submit',
    ],
    'mod_aidraft_submit_explanations' => [
        'classname' => 'mod_aidraft\external\submit_explanations',
        'description' => 'Stores the explanations of the participant about their decisions.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/aidraft:submit',
    ],
    'mod_aidraft_request_change' => [
        'classname' => 'mod_aidraft\external\request_change',
        'description' => 'Applies a change request to the draft and stores the result as a new version.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/aidraft:submit',
    ],
    'mod_aidraft_restore_version' => [
        'classname' => 'mod_aidraft\external\restore_version',
        'description' => 'Brings an earlier version of the draft back as a new version.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/aidraft:submit',
    ],
    'mod_aidraft_accept_draft' => [
        'classname' => 'mod_aidraft\external\accept_draft',
        'description' => 'Accepts the draft on screen as the final draft of the attempt.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/aidraft:submit',
    ],
    'mod_aidraft_compare_versions' => [
        'classname' => 'mod_aidraft\external\compare_versions',
        'description' => 'Compares two versions of the draft of an attempt, section by section.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/aidraft:view',
    ],
];
