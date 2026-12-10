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
 * Backup structure of mod_aidraft.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @copyright  2026 RSMAX Consulting (portions adapted from mod_criticalcoach)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Defines what a backup of the activity contains.
 *
 * The indexed fragments of the examples are not backed up: they are rebuilt
 * from the example documents, which are, when the activity is restored.
 */
class backup_aidraft_activity_structure_step extends backup_activity_structure_step {
    /**
     * Defines the structure.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $aidraft = new backup_nested_element('aidraft', ['id'], [
            'name', 'intro', 'introformat', 'doctype', 'voice', 'extrarules', 'decisionquestions', 'pendingmarker',
            'assumptionmarker', 'maxrevisions', 'langmode', 'fixedlang', 'disclaimer', 'maxattempts', 'closingmessage',
            'nextcmid', 'aimodel', 'completionaccepted', 'timecreated', 'timemodified',
        ]);
        $templatesections = new backup_nested_element('templatesections');
        $templatesection = new backup_nested_element('templatesection', ['id'], ['title', 'required', 'sortorder']);
        $outputsections = new backup_nested_element('outputsections');
        $outputsection = new backup_nested_element('outputsection', ['id'], ['title', 'guidance', 'sortorder']);
        $sources = new backup_nested_element('sources');
        $source = new backup_nested_element('source', ['id'], ['templatesectionid']);
        $attempts = new backup_nested_element('attempts');
        $attempt = new backup_nested_element('attempt', ['id'], [
            'userid', 'attempt', 'status', 'phase', 'wholetext', 'flagged', 'lang', 'acceptedversionid', 'tokensin',
            'tokensout', 'timestarted', 'timeaccepted', 'timemodified',
        ]);
        $answers = new backup_nested_element('answers');
        $answer = new backup_nested_element('answer', ['id'], ['templatesectionid', 'title', 'content', 'found', 'sortorder']);
        $decisions = new backup_nested_element('decisions');
        $decision = new backup_nested_element('decision', ['id'], [
            'questionnumber', 'question', 'explanation', 'timecreated', 'timeanswered',
        ]);
        $versions = new backup_nested_element('versions');
        $version = new backup_nested_element('version', ['id'], [
            'version', 'origin', 'request', 'note', 'baseversion', 'content', 'status', 'timecreated', 'timemodified',
        ]);

        $aidraft->add_child($templatesections);
        $templatesections->add_child($templatesection);
        $aidraft->add_child($outputsections);
        $outputsections->add_child($outputsection);
        $outputsection->add_child($sources);
        $sources->add_child($source);
        $aidraft->add_child($attempts);
        $attempts->add_child($attempt);
        $attempt->add_child($answers);
        $answers->add_child($answer);
        $attempt->add_child($decisions);
        $decisions->add_child($decision);
        $attempt->add_child($versions);
        $versions->add_child($version);

        $aidraft->set_source_table('aidraft', ['id' => backup::VAR_ACTIVITYID]);
        $templatesection->set_source_table('aidraft_template_sections', ['aidraftid' => backup::VAR_PARENTID], 'sortorder, id');
        $outputsection->set_source_table('aidraft_output_sections', ['aidraftid' => backup::VAR_PARENTID], 'sortorder, id');
        $source->set_source_table('aidraft_output_sources', ['outputsectionid' => backup::VAR_PARENTID], 'id');
        if ($userinfo) {
            $attempt->set_source_table('aidraft_attempts', ['aidraftid' => backup::VAR_PARENTID], 'id');
            $answer->set_source_table('aidraft_answers', ['attemptid' => backup::VAR_PARENTID], 'sortorder, id');
            $decision->set_source_table('aidraft_decisions', ['attemptid' => backup::VAR_PARENTID], 'id');
            $version->set_source_table('aidraft_versions', ['attemptid' => backup::VAR_PARENTID], 'version, id');
        }

        $attempt->annotate_ids('user', 'userid');

        $aidraft->annotate_files('mod_aidraft', 'intro', null);
        $aidraft->annotate_files('mod_aidraft', 'template', null);
        $aidraft->annotate_files('mod_aidraft', 'examples', null);
        $attempt->annotate_files('mod_aidraft', 'submission', 'id');

        return $this->prepare_activity_structure($aidraft);
    }
}
