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
 * Page of the activity: the participant uploads the template and works on the draft.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
require_once($CFG->libdir . '/completionlib.php');

use mod_aidraft\ai\factory;
use mod_aidraft\form\upload_form;
use mod_aidraft\local\attempts;
use mod_aidraft\local\drafter;
use mod_aidraft\local\sections;
use mod_aidraft\local\view;

$id = required_param('id', PARAM_INT);
$new = optional_param('new', 0, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'aidraft');
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/aidraft:view', $context);
$instance = $DB->get_record('aidraft', ['id' => $cm->instance], '*', MUST_EXIST);

$PAGE->set_url('/mod/aidraft/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($instance->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$event = \mod_aidraft\event\course_module_viewed::create(['objectid' => $instance->id, 'context' => $context]);
$event->add_record_snapshot('course', $course);
$event->add_record_snapshot('aidraft', $instance);
$event->trigger();
$completion = new completion_info($course);
$completion->set_module_viewed($cm);

$cansubmit = has_capability('mod/aidraft:submit', $context, null, false);
$canreport = has_capability('mod/aidraft:viewreports', $context);
$hasstructure = $DB->record_exists('aidraft_output_sections', ['aidraftid' => $instance->id]);
$ready = factory::is_configured() && $hasstructure;
$attempt = $cansubmit ? attempts::latest((int)$instance->id, (int)$USER->id) : null;
$canstart = $cansubmit && $ready && attempts::can_start($instance, (int)$USER->id);
$reupload = $attempt && $attempt->status === attempts::STATUS_INPROGRESS && $attempt->phase === attempts::PHASE_UPLOAD;
$showform = $cansubmit && $ready && ($reupload || ($canstart && (!$attempt || $new)));

// The upload is processed before any output, because it redirects.
$form = null;
$formerror = '';
if ($showform) {
    $form = new upload_form($PAGE->url, ['cmid' => $cm->id, 'new' => $new]);
    if ($data = $form->get_data()) {
        $fs = get_file_storage();
        $usercontext = context_user::instance($USER->id);
        $drafts = $fs->get_area_files($usercontext->id, 'user', 'draft', $data->templatefile, 'id', false);
        $draftfile = reset($drafts) ?: null;
        $blocks = $draftfile ? sections::blocks_of($draftfile) : [];
        if (empty($blocks)) {
            $formerror = get_string('error_templateunreadable', 'mod_aidraft');
        } else {
            try {
                $attempt = attempts::submit_template($instance, $cm->get_course_module_record(), (int)$USER->id, $blocks);
                file_save_draft_area_files(
                    $data->templatefile,
                    $context->id,
                    'mod_aidraft',
                    'submission',
                    $attempt->id,
                    aidraft_submission_options()
                );
                redirect($PAGE->url);
            } catch (moodle_exception $e) {
                if ($e->module !== 'mod_aidraft') {
                    throw $e;
                }
                $formerror = get_string($e->errorcode, 'mod_aidraft');
            }
        }
    }
}

echo $OUTPUT->header();

if ($canreport) {
    $reporturl = new moodle_url('/mod/aidraft/report.php', ['id' => $cm->id]);
    $link = html_writer::link($reporturl, get_string('report', 'mod_aidraft'), ['class' => 'btn btn-secondary']);
    echo html_writer::div($link, 'mb-3');
    if (!factory::is_configured()) {
        echo $OUTPUT->notification(get_string('error_notconfigured', 'mod_aidraft'), 'warning');
    } else if (!$hasstructure) {
        echo $OUTPUT->notification(get_string('error_nostructure', 'mod_aidraft'), 'warning');
    } else if ($instance->indexstatus === 'error') {
        $text = get_string('examples_error', 'mod_aidraft') . ' ' . s((string)$instance->indexerror);
        echo $OUTPUT->notification($text, 'warning');
    }
}

$disclaimer = trim((string)$instance->disclaimer);
if (!$cansubmit) {
    echo $OUTPUT->box(get_string('teacherview', 'mod_aidraft'), 'generalbox');
} else if ($showform) {
    $fs = get_file_storage();
    $templates = $fs->get_area_files($context->id, 'mod_aidraft', 'template', 0, 'filename', false);
    $template = reset($templates) ?: null;
    $templateurl = '';
    if ($template) {
        $templateurl = moodle_url::make_pluginfile_url(
            $context->id,
            'mod_aidraft',
            'template',
            0,
            '/',
            $template->get_filename(),
            true
        )->out(false);
    }
    echo $OUTPUT->render_from_template('mod_aidraft/start', [
        'disclaimer' => $disclaimer,
        'steps' => view::steps(attempts::PHASE_UPLOAD, (int)$instance->decisionquestions > 0),
        'hastemplate' => $template !== null,
        'templateurl' => $templateurl,
        'templatename' => $template ? $template->get_filename() : '',
        'doctype' => trim((string)$instance->doctype),
        'isreupload' => $reupload,
        'error' => $formerror,
    ]);
    $form->display();
} else if ($attempt) {
    $drafter = new drafter($attempt, $instance, $cm->get_course_module_record());
    $state = view::state($drafter);
    echo $OUTPUT->render_from_template('mod_aidraft/page', ['disclaimer' => $disclaimer, 'state' => $state]);
    $PAGE->requires->js_call_amd('mod_aidraft/app', 'init', [(int)$attempt->id, (string)$attempt->phase, $state['isworking']]);
} else if (!$ready) {
    echo $OUTPUT->notification(get_string('notready', 'mod_aidraft'), 'info');
} else {
    echo $OUTPUT->notification(get_string('error_noattemptsleft', 'mod_aidraft'), 'info');
}

echo $OUTPUT->footer();
