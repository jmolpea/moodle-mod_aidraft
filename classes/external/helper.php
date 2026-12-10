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
 * Access checks and the answer shared by the web services of the activity.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\external;

use core_external\external_api;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_aidraft\local\drafter;
use mod_aidraft\local\log;
use mod_aidraft\local\view;

/**
 * Access checks and the answer every service returns.
 */
class helper {
    /**
     * Checks that the current user may use an attempt.
     *
     * The attempt must be their own: teachers read attempts in the report,
     * never through these services.
     *
     * @param int $attemptid Attempt id.
     * @param string $capability Capability required.
     * @return \context_module
     */
    public static function check(int $attemptid, string $capability): \context_module {
        global $DB, $USER;
        $attempt = $DB->get_record('aidraft_attempts', ['id' => $attemptid], 'id, aidraftid, userid', MUST_EXIST);
        $cm = get_coursemodule_from_instance('aidraft', $attempt->aidraftid, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        external_api::validate_context($context);
        require_capability($capability, $context);
        if ((int)$attempt->userid !== (int)$USER->id) {
            throw new \moodle_exception('error_notyourattempt', 'mod_aidraft');
        }
        return $context;
    }

    /**
     * Runs an action on an attempt and returns what the page must show.
     *
     * When the AI fails, or the action is not possible, the attempt is left
     * as it was and the answer carries a message for the participant. The
     * detail of the failure goes to the server log only.
     *
     * @param int $attemptid Attempt id.
     * @param callable|null $action Receives the drafter; null only reads the attempt.
     * @return array
     */
    public static function run(int $attemptid, ?callable $action = null): array {
        return drafter::locked($attemptid, static function (drafter $drafter) use ($action, $attemptid): array {
            $error = '';
            if ($action !== null) {
                try {
                    $action($drafter);
                } catch (\moodle_exception $e) {
                    $own = $e->module === 'mod_aidraft' && $e->errorcode !== 'error_ai';
                    if (!$own) {
                        log::error('attempt ' . $attemptid, $e);
                    }
                    $error = get_string($own ? $e->errorcode : 'error_ai', 'mod_aidraft');
                }
            }
            // The action may have stopped half-way through its own object: the attempt is read again.
            return view::state(drafter::load($attemptid), $error);
        });
    }

    /**
     * Structure of the answer of every service.
     *
     * @return external_single_structure
     */
    public static function state_structure(): external_single_structure {
        $text = static fn(string $description): external_value => new external_value(PARAM_RAW, $description);
        $bool = static fn(string $description): external_value => new external_value(PARAM_BOOL, $description);
        $int = static fn(string $description): external_value => new external_value(PARAM_INT, $description);
        return new external_single_structure([
            'attemptid' => $int('Attempt id'),
            'cmid' => $int('Course module id'),
            'phase' => new external_value(PARAM_ALPHA, 'Phase of the attempt'),
            'error' => $text('Message to show when the last action failed, or empty'),
            'haserror' => $bool('Whether there is an error message'),
            'steps' => new external_multiple_structure(new external_single_structure([
                'number' => $int('Position of the step'),
                'label' => $text('Name of the step'),
                'current' => $bool('Whether it is the current step'),
                'done' => $bool('Whether it is behind the participant'),
            ])),
            'isupload' => $bool('The participant has to upload a template'),
            'isconfirm' => $bool('The participant has to confirm the recognised sections'),
            'isworking' => $bool('The AI owes something: call generate again'),
            'isdecisions' => $bool('The participant has to explain decisions'),
            'isreview' => $bool('The participant is reviewing a draft'),
            'isaccepted' => $bool('A draft was accepted'),
            'watermark' => $text('Text of the watermark'),
            'workingtext' => $text('What the AI is doing'),
            'hasprogress' => $bool('Whether the progress of the draft is known'),
            'progressdone' => $int('Sections written'),
            'progresstotal' => $int('Sections in total'),
            'progresspercent' => $int('Progress from 0 to 100'),
            'recognised' => new external_multiple_structure(new external_single_structure([
                'title' => $text('Title of the section'),
                'required' => $bool('Whether the section is required'),
                'content' => $text('Text recognised in the section'),
                'hascontent' => $bool('Whether there is text'),
                'ok' => $bool('Whether the section was found and has text'),
                'problem' => $bool('Whether a required section is missing or empty'),
                'status' => $text('State of the section, in words'),
            ])),
            'wholetext' => $bool('No title was recognised and the whole text is used'),
            'problems' => $text('Required sections that are missing or empty'),
            'hasproblems' => $bool('Whether a required section is missing or empty'),
            'questions' => new external_multiple_structure(new external_single_structure([
                'number' => $int('Number of the question'),
                'question' => $text('Question about a decision'),
                'explanation' => $text('Explanation given so far'),
            ])),
            'hasversion' => $bool('Whether there is a draft to show'),
            'version' => new external_single_structure([
                'id' => $int('Version id'),
                'number' => $int('Version number'),
                'sections' => new external_multiple_structure(new external_single_structure([
                    'number' => $int('Number of the section'),
                    'title' => $text('Title'),
                    'text' => $text('Text'),
                    'haswarnings' => $bool('Whether there are figures to check'),
                    'warnings' => $text('Figures that are not in the material of the participant'),
                ])),
                'request' => $text('Change request that produced the version'),
                'hasrequest' => $bool('Whether it comes from a change request'),
                'note' => $text('Note of the drafter about the request'),
                'hasnote' => $bool('Whether there is a note'),
                'nochanges' => $bool('Whether the request changed nothing'),
            ], 'Draft on screen', VALUE_OPTIONAL),
            'history' => new external_multiple_structure(new external_single_structure([
                'number' => $int('Version number'),
                'label' => $text('Name of the version'),
                'date' => $text('Date'),
                'origin' => $text('Where the version comes from'),
                'request' => $text('Change request'),
                'hasrequest' => $bool('Whether it comes from a change request'),
                'note' => $text('Note of the drafter'),
                'hasnote' => $bool('Whether there is a note'),
                'iscurrent' => $bool('Whether it is the version on screen'),
                'isaccepted' => $bool('Whether it was accepted'),
                'canrestore' => $bool('Whether it can be brought back'),
                'cancompare' => $bool('Whether it can be compared with the version on screen'),
                'docxurl' => $text('Download as Word'),
                'pdfurl' => $text('Download as PDF'),
            ])),
            'hashistory' => $bool('Whether there is more than one version'),
            'canrequest' => $bool('Whether changes can still be requested'),
            'revisions' => $text('Change requests left, in words'),
            'maxinput' => $int('Longest text accepted'),
            'docxurl' => $text('Download the draft on screen as Word'),
            'pdfurl' => $text('Download the draft on screen as PDF'),
            'closingmessage' => $text('Text shown when a draft is accepted'),
            'nexturl' => $text('URL of the next activity, or empty'),
            'nextname' => $text('Name of the next activity'),
            'newattempturl' => $text('URL to start another attempt, or empty'),
        ]);
    }
}
