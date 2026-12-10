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
 * Privacy API of mod_aidraft.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @copyright  2026 RSMAX Consulting (portions adapted from mod_criticalcoach)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_aidraft\local\attempts;
use mod_aidraft\local\drafter;

/**
 * Declares, exports and deletes the personal data the plugin stores or sends.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('aidraft_attempts', [
            'userid' => 'privacy:metadata:attempts:userid',
            'attempt' => 'privacy:metadata:attempts:attempt',
            'status' => 'privacy:metadata:attempts:status',
            'phase' => 'privacy:metadata:attempts:phase',
            'wholetext' => 'privacy:metadata:attempts:wholetext',
            'flagged' => 'privacy:metadata:attempts:flagged',
            'lang' => 'privacy:metadata:attempts:lang',
            'acceptedversionid' => 'privacy:metadata:attempts:acceptedversionid',
            'tokensin' => 'privacy:metadata:attempts:tokensin',
            'tokensout' => 'privacy:metadata:attempts:tokensout',
            'timestarted' => 'privacy:metadata:attempts:timestarted',
            'timeaccepted' => 'privacy:metadata:attempts:timeaccepted',
            'timemodified' => 'privacy:metadata:attempts:timemodified',
        ], 'privacy:metadata:attempts');
        $collection->add_database_table('aidraft_answers', [
            'title' => 'privacy:metadata:answers:title',
            'content' => 'privacy:metadata:answers:content',
            'found' => 'privacy:metadata:answers:found',
        ], 'privacy:metadata:answers');
        $collection->add_database_table('aidraft_decisions', [
            'questionnumber' => 'privacy:metadata:decisions:questionnumber',
            'question' => 'privacy:metadata:decisions:question',
            'explanation' => 'privacy:metadata:decisions:explanation',
            'timecreated' => 'privacy:metadata:decisions:timecreated',
            'timeanswered' => 'privacy:metadata:decisions:timeanswered',
        ], 'privacy:metadata:decisions');
        $collection->add_database_table('aidraft_versions', [
            'version' => 'privacy:metadata:versions:version',
            'origin' => 'privacy:metadata:versions:origin',
            'baseversion' => 'privacy:metadata:versions:baseversion',
            'content' => 'privacy:metadata:versions:content',
            'request' => 'privacy:metadata:versions:request',
            'note' => 'privacy:metadata:versions:note',
            'status' => 'privacy:metadata:versions:status',
            'timecreated' => 'privacy:metadata:versions:timecreated',
            'timemodified' => 'privacy:metadata:versions:timemodified',
        ], 'privacy:metadata:versions');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:files');
        $collection->add_external_location_link('aiprovider', [
            'template' => 'privacy:metadata:aiprovider:template',
            'explanations' => 'privacy:metadata:aiprovider:explanations',
            'requests' => 'privacy:metadata:aiprovider:requests',
        ], 'privacy:metadata:aiprovider');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {context} ctx
               JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
               JOIN {modules} m ON m.id = cm.module AND m.name = :modname
               JOIN {aidraft_attempts} a ON a.aidraftid = cm.instance
              WHERE a.userid = :userid",
            ['level' => CONTEXT_MODULE, 'modname' => 'aidraft', 'userid' => $userid]
        );
        return $contextlist;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        $userlist->add_from_sql(
            'userid',
            "SELECT a.userid
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module AND m.name = :modname
               JOIN {aidraft_attempts} a ON a.aidraftid = cm.instance
              WHERE cm.id = :cmid",
            ['cmid' => $context->instanceid, 'modname' => 'aidraft']
        );
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }
            $cm = get_coursemodule_from_id('aidraft', $context->instanceid);
            if (!$cm) {
                continue;
            }
            $data = helper::get_context_data($context, $user);
            writer::with_context($context)->export_data([], $data);
            helper::export_context_files($context, $user);

            $records = $DB->get_records('aidraft_attempts', ['aidraftid' => $cm->instance, 'userid' => $user->id], 'attempt');
            foreach ($records as $attempt) {
                $path = [get_string('privacy:path:attempt', 'mod_aidraft', $attempt->attempt)];
                $answers = [];
                foreach ($DB->get_records('aidraft_answers', ['attemptid' => $attempt->id], 'sortorder, id') as $answer) {
                    $answers[] = ['section' => $answer->title, 'content' => $answer->content];
                }
                $decisions = [];
                foreach ($DB->get_records('aidraft_decisions', ['attemptid' => $attempt->id], 'questionnumber') as $decision) {
                    $decisions[] = [
                        'question' => $decision->question,
                        'explanation' => $decision->explanation,
                        'time' => $decision->timeanswered ? transform::datetime($decision->timeanswered) : null,
                    ];
                }
                $versions = [];
                foreach ($DB->get_records('aidraft_versions', ['attemptid' => $attempt->id], 'version') as $version) {
                    if ($version->status === drafter::VERSION_GENERATING) {
                        continue;
                    }
                    $versions[] = [
                        'version' => $version->version,
                        'origin' => $version->origin,
                        'baseversion' => $version->baseversion,
                        'status' => $version->status,
                        'request' => $version->request,
                        'note' => $version->note,
                        'text' => drafter::text_of($version),
                        'time' => transform::datetime($version->timecreated),
                    ];
                }
                writer::with_context($context)->export_data($path, (object)[
                    'status' => $attempt->status,
                    'phase' => $attempt->phase,
                    'started' => transform::datetime($attempt->timestarted),
                    'accepted' => $attempt->timeaccepted ? transform::datetime($attempt->timeaccepted) : null,
                    'language' => $attempt->lang,
                    'flagged' => transform::yesno($attempt->flagged),
                    'tokensin' => (int)$attempt->tokensin,
                    'tokensout' => (int)$attempt->tokensout,
                    'template' => $answers,
                    'decisions' => $decisions,
                    'versions' => $versions,
                ]);
                writer::with_context($context)->export_area_files($path, 'mod_aidraft', 'submission', $attempt->id);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if (!$context instanceof \context_module) {
            return;
        }
        $cm = get_coursemodule_from_id('aidraft', $context->instanceid);
        if (!$cm) {
            return;
        }
        $attemptids = $DB->get_fieldset_select('aidraft_attempts', 'id', 'aidraftid = ?', [$cm->instance]);
        attempts::delete($attemptids, $context);
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_module) {
                self::delete_users($context, [(int)$contextlist->get_user()->id]);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist) {
        $context = $userlist->get_context();
        if ($context instanceof \context_module) {
            self::delete_users($context, array_map('intval', $userlist->get_userids()));
        }
    }

    /**
     * Deletes the attempts of some users in an activity, with everything in them.
     *
     * @param \context_module $context Module context.
     * @param int[] $userids Users.
     */
    protected static function delete_users(\context_module $context, array $userids): void {
        global $DB;
        $cm = get_coursemodule_from_id('aidraft', $context->instanceid);
        if (!$cm || empty($userids)) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['instanceid'] = $cm->instance;
        $attemptids = $DB->get_fieldset_select('aidraft_attempts', 'id', "aidraftid = :instanceid AND userid $insql", $params);
        attempts::delete($attemptids, $context);
    }
}
