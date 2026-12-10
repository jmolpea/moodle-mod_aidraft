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
 * Library of functions Moodle calls on mod_aidraft.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_aidraft\local\attempts;
use mod_aidraft\local\structure;
use mod_aidraft\rag\indexer;

/**
 * Tells Moodle which features the module supports.
 *
 * The activity has no grade: it does not declare FEATURE_GRADE_HAS_GRADE and
 * never creates a grade item.
 *
 * @param string $feature FEATURE_xx constant.
 * @return mixed True, false or a value; null when the feature is unknown.
 */
function aidraft_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
        case FEATURE_SHOW_DESCRIPTION:
        case FEATURE_BACKUP_MOODLE2:
        case FEATURE_COMPLETION_TRACKS_VIEWS:
        case FEATURE_COMPLETION_HAS_RULES:
        case FEATURE_GROUPS:
        case FEATURE_GROUPINGS:
            return true;
        case FEATURE_GRADE_HAS_GRADE:
        case FEATURE_GRADE_OUTCOMES:
            return false;
        case FEATURE_MOD_ARCHETYPE:
            return MOD_ARCHETYPE_RESOURCE;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_CONTENT;
        default:
            return null;
    }
}

/**
 * Options of the file manager of the empty template.
 *
 * @return array
 */
function aidraft_template_options(): array {
    return [
        'subdirs' => 0,
        'maxfiles' => 1,
        'maxbytes' => \mod_aidraft\rag\extractor::MAX_BYTES,
        'accepted_types' => ['.docx'],
    ];
}

/**
 * Options of the file manager of the example documents.
 *
 * @return array
 */
function aidraft_examples_options(): array {
    return [
        'subdirs' => 0,
        'maxfiles' => 10,
        'maxbytes' => \mod_aidraft\rag\extractor::MAX_BYTES,
        'accepted_types' => ['.pdf', '.docx', '.txt', '.md'],
    ];
}

/**
 * Options of the file manager a participant uploads the filled-in template with.
 *
 * @return array
 */
function aidraft_submission_options(): array {
    return [
        'subdirs' => 0,
        'maxfiles' => 1,
        'maxbytes' => \mod_aidraft\rag\extractor::MAX_BYTES,
        'accepted_types' => ['.docx', '.pdf'],
    ];
}

/**
 * Fills the fields a form leaves out and tidies the ones it sends.
 *
 * @param stdClass $data Form data.
 * @return stdClass
 */
function aidraft_prepare_data(stdClass $data): stdClass {
    $data->timemodified = time();
    $data->completionaccepted = empty($data->completionaccepted) ? 0 : 1;
    $data->decisionquestions = max(0, min(3, (int)($data->decisionquestions ?? 2)));
    $data->maxrevisions = max(0, min(100, (int)($data->maxrevisions ?? 10)));
    $data->maxattempts = empty($data->maxattempts) ? 0 : 1;
    $data->nextcmid = (int)($data->nextcmid ?? 0);
    $data->aimodel = \mod_aidraft\local\models::clean((string)($data->aimodel ?? '')) ?: null;
    foreach (['doctype', 'pendingmarker', 'assumptionmarker'] as $field) {
        $data->$field = core_text::substr(trim((string)($data->$field ?? '')), 0, 255);
    }
    return $data;
}

/**
 * Saves the files and the sections of an activity and queues the indexing of
 * the examples when they changed.
 *
 * @param stdClass $data Form data, with the instance id in ->id.
 */
function aidraft_save_parts(stdClass $data): void {
    global $DB;
    $context = context_module::instance($data->coursemodule);

    if (isset($data->templatefile)) {
        file_save_draft_area_files($data->templatefile, $context->id, 'mod_aidraft', 'template', 0, aidraft_template_options());
    }
    if (isset($data->examplefiles)) {
        file_save_draft_area_files($data->examplefiles, $context->id, 'mod_aidraft', 'examples', 0, aidraft_examples_options());
    }

    if (isset($data->tstitle) && is_array($data->tstitle)) {
        $bypos = structure::save_template_sections(
            (int)$data->id,
            (array)($data->tsid ?? []),
            $data->tstitle,
            (array)($data->tsrequired ?? [])
        );
        if (isset($data->ostitle) && is_array($data->ostitle)) {
            structure::save_output_sections(
                (int)$data->id,
                (array)($data->osid ?? []),
                $data->ostitle,
                (array)($data->osguidance ?? []),
                (array)($data->ossources ?? []),
                $bypos
            );
        }
    }

    $instance = $DB->get_record('aidraft', ['id' => $data->id], '*', MUST_EXIST);
    indexer::queue_if_changed($instance, $context->id);
}

/**
 * Creates an activity.
 *
 * @param stdClass $data Form data.
 * @param mod_aidraft_mod_form|null $mform Form.
 * @return int Id of the new activity.
 */
function aidraft_add_instance(stdClass $data, $mform = null): int {
    global $DB;
    $data = aidraft_prepare_data($data);
    $data->timecreated = $data->timemodified;
    $data->indexstatus = indexer::STATUS_PENDING;
    $data->id = $DB->insert_record('aidraft', $data);
    aidraft_save_parts($data);
    return $data->id;
}

/**
 * Updates an activity.
 *
 * @param stdClass $data Form data.
 * @param mod_aidraft_mod_form|null $mform Form.
 * @return bool
 */
function aidraft_update_instance(stdClass $data, $mform = null): bool {
    global $DB;
    $data = aidraft_prepare_data($data);
    $data->id = $data->instance;
    $DB->update_record('aidraft', $data);
    aidraft_save_parts($data);
    return true;
}

/**
 * Deletes an activity with its sections, attempts and indexed examples.
 *
 * @param int $id Activity id.
 * @return bool
 */
function aidraft_delete_instance($id): bool {
    global $DB;
    if (!$DB->record_exists('aidraft', ['id' => $id])) {
        return false;
    }
    $attemptids = $DB->get_fieldset_select('aidraft_attempts', 'id', 'aidraftid = ?', [$id]);
    attempts::delete($attemptids);
    indexer::delete((int)$id);
    structure::delete((int)$id);
    $DB->delete_records('aidraft', ['id' => $id]);
    return true;
}

/**
 * Adds the custom completion rule to the course module information.
 *
 * @param stdClass $coursemodule Course module.
 * @return cached_cm_info|false
 */
function aidraft_get_coursemodule_info($coursemodule) {
    global $DB;
    $fields = 'id, name, intro, introformat, completionaccepted';
    $instance = $DB->get_record('aidraft', ['id' => $coursemodule->instance], $fields);
    if (!$instance) {
        return false;
    }
    $info = new cached_cm_info();
    $info->name = $instance->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('aidraft', $instance, $coursemodule->id, false);
    }
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completionaccepted'] = $instance->completionaccepted;
    }
    return $info;
}

/**
 * Adds the report to the navigation of the activity.
 *
 * @param settings_navigation $settings Navigation.
 * @param navigation_node $node Node of the activity.
 */
function aidraft_extend_settings_navigation(settings_navigation $settings, navigation_node $node): void {
    $cm = $settings->get_page()->cm;
    if ($cm && has_capability('mod/aidraft:viewreports', $cm->context)) {
        $node->add(
            get_string('report', 'mod_aidraft'),
            new moodle_url('/mod/aidraft/report.php', ['id' => $cm->id]),
            navigation_node::TYPE_SETTING,
            null,
            'aidraftreport'
        );
    }
}

/**
 * Serves the files of the plugin.
 *
 * @param stdClass $course Course.
 * @param stdClass $cm Course module.
 * @param context $context Context.
 * @param string $filearea File area.
 * @param array $args Remaining path.
 * @param bool $forcedownload Whether to force the download.
 * @param array $options Extra options.
 * @return bool False when the file is not served.
 */
function aidraft_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB, $USER;
    if ($context->contextlevel != CONTEXT_MODULE) {
        return false;
    }
    require_login($course, false, $cm);
    $itemid = (int)array_shift($args);
    $filename = array_pop($args);

    switch ($filearea) {
        case 'template':
            // The empty template every participant downloads.
            require_capability('mod/aidraft:view', $context);
            $itemid = 0;
            break;
        case 'examples':
            // The examples guide the drafter; only those who manage the activity download them.
            require_capability('moodle/course:manageactivities', $context);
            $itemid = 0;
            break;
        case 'submission':
            $attempt = $DB->get_record('aidraft_attempts', ['id' => $itemid, 'aidraftid' => $cm->instance]);
            if (!$attempt) {
                return false;
            }
            // An uploaded template belongs to its participant.
            // Anyone else needs the report and, with separate groups, a shared group.
            if ((int)$attempt->userid !== (int)$USER->id) {
                if (!has_capability('mod/aidraft:viewreports', $context)) {
                    return false;
                }
                if (!\mod_aidraft\local\report::can_see_user($cm, $context, (int)$attempt->userid)) {
                    return false;
                }
            }
            break;
        default:
            return false;
    }

    $fs = get_file_storage();
    $file = $fs->get_file($context->id, 'mod_aidraft', $filearea, $itemid, '/', $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, 0, 0, true, $options);
}

/**
 * Adds the options of the module to the course reset form.
 *
 * @param MoodleQuickForm $mform Form.
 */
function aidraft_reset_course_form_definition($mform): void {
    $mform->addElement('header', 'aidraftheader', get_string('modulenameplural', 'mod_aidraft'));
    $mform->addElement('advcheckbox', 'reset_aidraft_attempts', get_string('reset_attempts', 'mod_aidraft'));
}

/**
 * Defaults of the course reset form.
 *
 * @param stdClass $course Course.
 * @return array
 */
function aidraft_reset_course_form_defaults($course): array {
    return ['reset_aidraft_attempts' => 1];
}

/**
 * Deletes the attempts of a course when it is reset.
 *
 * @param stdClass $data Data of the reset form.
 * @return array Status rows.
 */
function aidraft_reset_userdata($data): array {
    global $DB;
    $status = [];
    if (!empty($data->reset_aidraft_attempts)) {
        foreach ($DB->get_records('aidraft', ['course' => $data->courseid]) as $instance) {
            $cm = get_coursemodule_from_instance('aidraft', $instance->id, $data->courseid);
            $attemptids = $DB->get_fieldset_select('aidraft_attempts', 'id', 'aidraftid = ?', [$instance->id]);
            attempts::delete($attemptids, $cm ? context_module::instance($cm->id) : null);
        }
        $status[] = [
            'component' => get_string('modulenameplural', 'mod_aidraft'),
            'item' => get_string('reset_attempts', 'mod_aidraft'),
            'error' => false,
        ];
    }
    return $status;
}
