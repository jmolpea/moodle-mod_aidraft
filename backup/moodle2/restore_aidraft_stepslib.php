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
 * Restore structure of mod_aidraft.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @copyright  2026 RSMAX Consulting (portions adapted from mod_criticalcoach)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores an activity from its backup.
 */
class restore_aidraft_activity_structure_step extends restore_activity_structure_step {
    /**
     * Defines the paths of the backup file that are processed.
     *
     * @return restore_path_element[]
     */
    protected function define_structure() {
        $base = '/activity/aidraft';
        $paths = [
            new restore_path_element('aidraft', $base),
            new restore_path_element('aidraft_templatesection', $base . '/templatesections/templatesection'),
            new restore_path_element('aidraft_outputsection', $base . '/outputsections/outputsection'),
            new restore_path_element('aidraft_source', $base . '/outputsections/outputsection/sources/source'),
        ];
        if ($this->get_setting_value('userinfo')) {
            $attempt = $base . '/attempts/attempt';
            $paths[] = new restore_path_element('aidraft_attempt', $attempt);
            $paths[] = new restore_path_element('aidraft_answer', $attempt . '/answers/answer');
            $paths[] = new restore_path_element('aidraft_decision', $attempt . '/decisions/decision');
            $paths[] = new restore_path_element('aidraft_version', $attempt . '/versions/version');
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Restores the activity record.
     *
     * @param array $data Data of the element.
     */
    protected function process_aidraft($data) {
        global $DB;
        $data = (object)$data;
        $data->course = $this->get_courseid();
        // The fragments are rebuilt from the restored example documents.
        $data->indexstatus = 'pending';
        $data->indexerror = null;
        $data->indexhash = null;
        $data->timeindexed = 0;
        $newid = $DB->insert_record('aidraft', $data);
        $this->apply_activity_instance($newid);
    }

    /**
     * Restores a section of the template.
     *
     * @param array $data Data of the element.
     */
    protected function process_aidraft_templatesection($data) {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $data->aidraftid = $this->get_new_parentid('aidraft');
        $newid = $DB->insert_record('aidraft_template_sections', $data);
        $this->set_mapping('aidraft_templatesection', $oldid, $newid);
    }

    /**
     * Restores a section of the document.
     *
     * @param array $data Data of the element.
     */
    protected function process_aidraft_outputsection($data) {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $data->aidraftid = $this->get_new_parentid('aidraft');
        $newid = $DB->insert_record('aidraft_output_sections', $data);
        $this->set_mapping('aidraft_outputsection', $oldid, $newid);
    }

    /**
     * Restores the link between a section of the document and a section of the template.
     *
     * @param array $data Data of the element.
     */
    protected function process_aidraft_source($data) {
        global $DB;
        $data = (object)$data;
        $data->outputsectionid = $this->get_new_parentid('aidraft_outputsection');
        $data->templatesectionid = (int)$this->get_mappingid('aidraft_templatesection', $data->templatesectionid);
        if ($data->templatesectionid) {
            $DB->insert_record('aidraft_output_sources', $data);
        }
    }

    /**
     * Restores an attempt.
     *
     * @param array $data Data of the element.
     */
    protected function process_aidraft_attempt($data) {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $data->aidraftid = $this->get_new_parentid('aidraft');
        $data->userid = $this->get_mappingid('user', $data->userid);
        if (!$data->userid) {
            return;
        }
        // The accepted version is pointed to again once the versions exist.
        $newid = $DB->insert_record('aidraft_attempts', $data);
        $this->set_mapping('aidraft_attempt', $oldid, $newid, true);
    }

    /**
     * Restores what the participant wrote in a section of the template.
     *
     * @param array $data Data of the element.
     */
    protected function process_aidraft_answer($data) {
        global $DB;
        $data = (object)$data;
        $data->attemptid = $this->get_new_parentid('aidraft_attempt');
        if (!$data->attemptid) {
            return;
        }
        if ($data->templatesectionid) {
            $data->templatesectionid = $this->get_mappingid('aidraft_templatesection', $data->templatesectionid) ?: null;
        }
        $DB->insert_record('aidraft_answers', $data);
    }

    /**
     * Restores a question about a decision and its explanation.
     *
     * @param array $data Data of the element.
     */
    protected function process_aidraft_decision($data) {
        global $DB;
        $data = (object)$data;
        $data->attemptid = $this->get_new_parentid('aidraft_attempt');
        if ($data->attemptid) {
            $DB->insert_record('aidraft_decisions', $data);
        }
    }

    /**
     * Restores a version of a draft.
     *
     * @param array $data Data of the element.
     */
    protected function process_aidraft_version($data) {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $data->attemptid = $this->get_new_parentid('aidraft_attempt');
        if (!$data->attemptid) {
            return;
        }
        $newid = $DB->insert_record('aidraft_versions', $data);
        $this->set_mapping('aidraft_version', $oldid, $newid);
    }

    /**
     * Restores the files and points every attempt to its accepted version.
     */
    protected function after_execute() {
        global $DB;
        $this->add_related_files('mod_aidraft', 'intro', null);
        $this->add_related_files('mod_aidraft', 'template', null);
        $this->add_related_files('mod_aidraft', 'examples', null);
        if (!$this->get_setting_value('userinfo')) {
            return;
        }
        $this->add_related_files('mod_aidraft', 'submission', 'aidraft_attempt');
        $instanceid = $this->task->get_activityid();
        $select = 'aidraftid = ? AND acceptedversionid IS NOT NULL';
        foreach ($DB->get_records_select('aidraft_attempts', $select, [$instanceid], '', 'id, acceptedversionid') as $attempt) {
            $newid = (int)$this->get_mappingid('aidraft_version', $attempt->acceptedversionid);
            $DB->set_field('aidraft_attempts', 'acceptedversionid', $newid ?: null, ['id' => $attempt->id]);
        }
    }

    /**
     * Once every activity of the course exists: points the activity to the
     * restored copy of the next activity, and indexes its example documents.
     */
    protected function after_restore() {
        global $DB;
        $instanceid = $this->task->get_activityid();
        $instance = $DB->get_record('aidraft', ['id' => $instanceid], 'id, nextcmid');
        if (!$instance) {
            return;
        }
        if ($instance->nextcmid) {
            // An activity that is not part of the restore cannot be linked.
            $instance->nextcmid = (int)$this->get_mappingid('course_module', $instance->nextcmid);
            $DB->update_record('aidraft', $instance);
        }
        \mod_aidraft\rag\indexer::queue((int)$instanceid);
    }
}
