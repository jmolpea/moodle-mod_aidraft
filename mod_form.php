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
 * Settings form of the activity.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');
require_once($CFG->dirroot . '/mod/aidraft/lib.php');

use mod_aidraft\local\models;
use mod_aidraft\local\structure;
use mod_aidraft\rag\indexer;

/**
 * Settings form of the activity.
 */
class mod_aidraft_mod_form extends moodleform_mod {
    /**
     * Defines the form.
     */
    public function definition() {
        global $CFG;
        $mform = $this->_form;
        $component = 'mod_aidraft';

        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => '64']);
        $mform->setType('name', empty($CFG->formatstringstriptags) ? PARAM_CLEANHTML : PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();

        // The template the participant fills in.
        $mform->addElement('header', 'templateheader', get_string('templateheader', $component));
        $mform->setExpanded('templateheader');
        $mform->addElement('filemanager', 'templatefile', get_string('templatefile', $component), null, aidraft_template_options());
        $mform->addRule('templatefile', null, 'required', null, 'client');
        $mform->addHelpButton('templatefile', 'templatefile', $component);
        $mform->addElement('static', 'tsintro', '', get_string('templatesections_intro', $component));
        $this->add_template_sections();

        // The document the AI drafts.
        $mform->addElement('header', 'documentheader', get_string('documentheader', $component));
        $mform->setExpanded('documentheader');
        $mform->addElement('text', 'doctype', get_string('doctype', $component), ['size' => '64']);
        $mform->setType('doctype', PARAM_TEXT);
        $mform->addRule('doctype', null, 'required', null, 'client');
        $mform->addRule('doctype', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $mform->addHelpButton('doctype', 'doctype', $component);
        $mform->addElement('textarea', 'voice', get_string('voice', $component), ['rows' => 3, 'cols' => 80]);
        $mform->setType('voice', PARAM_TEXT);
        $mform->addRule('voice', null, 'required', null, 'client');
        $mform->addHelpButton('voice', 'voice', $component);
        $mform->addElement('select', 'langmode', get_string('langmode', $component), [
            'participant' => get_string('langmode_participant', $component),
            'fixed' => get_string('langmode_fixed', $component),
        ]);
        $mform->setDefault('langmode', 'participant');
        $mform->addHelpButton('langmode', 'langmode', $component);
        $mform->addElement('select', 'fixedlang', get_string('fixedlang', $component), $this->language_options());
        $mform->setDefault('fixedlang', 'en');
        $mform->hideIf('fixedlang', 'langmode', 'neq', 'fixed');
        $mform->addElement('static', 'osintro', '', get_string('outputsections_intro', $component));
        $this->add_output_sections();

        // The drafter.
        $mform->addElement('header', 'drafterheader', get_string('drafterheader', $component));
        $mform->setExpanded('drafterheader');
        $mform->addElement('static', 'fixedrules', get_string('fixedrules', $component), get_string('fixedrules_text', $component));
        $models = models::allowed();
        if ($models) {
            $default = get_string('aimodel_default', $component);
            $options = ['' => $default] + array_combine($models, $models);
            $mform->addElement('select', 'aimodel', get_string('aimodel', $component), $options);
            $mform->addHelpButton('aimodel', 'aimodel', $component);
        }
        $mform->addElement('textarea', 'extrarules', get_string('extrarules', $component), ['rows' => 4, 'cols' => 80]);
        $mform->setType('extrarules', PARAM_TEXT);
        $mform->addHelpButton('extrarules', 'extrarules', $component);
        $mform->addElement('select', 'decisionquestions', get_string('decisionquestions', $component), [0, 1, 2, 3]);
        $mform->setDefault('decisionquestions', 2);
        $mform->addHelpButton('decisionquestions', 'decisionquestions', $component);
        $mform->addElement('text', 'pendingmarker', get_string('pendingmarker', $component), ['size' => '64']);
        $mform->setType('pendingmarker', PARAM_TEXT);
        $mform->setDefault('pendingmarker', structure::DEFAULT_PENDING);
        $mform->addRule('pendingmarker', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $mform->addHelpButton('pendingmarker', 'pendingmarker', $component);
        $mform->addElement('text', 'assumptionmarker', get_string('assumptionmarker', $component), ['size' => '64']);
        $mform->setType('assumptionmarker', PARAM_TEXT);
        $mform->setDefault('assumptionmarker', structure::DEFAULT_ASSUMPTION);
        $mform->addRule('assumptionmarker', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $mform->addHelpButton('assumptionmarker', 'assumptionmarker', $component);
        $mform->addElement('textarea', 'disclaimer', get_string('disclaimer', $component), ['rows' => 3, 'cols' => 80]);
        $mform->setType('disclaimer', PARAM_TEXT);
        $mform->setDefault('disclaimer', get_string('disclaimer_default', $component));
        $mform->addHelpButton('disclaimer', 'disclaimer', $component);

        // Example documents.
        $mform->addElement('header', 'examplesheader', get_string('examplesheader', $component));
        $mform->addElement('static', 'indexstatusinfo', get_string('indexstatus', $component), $this->index_status());
        $mform->addElement('filemanager', 'examplefiles', get_string('examplefiles', $component), null, aidraft_examples_options());
        $mform->addHelpButton('examplefiles', 'examplefiles', $component);

        // Revisions and attempts.
        $mform->addElement('header', 'attemptsheader', get_string('attemptsheader', $component));
        $mform->addElement('text', 'maxrevisions', get_string('maxrevisions', $component), ['size' => '4']);
        $mform->setType('maxrevisions', PARAM_INT);
        $mform->setDefault('maxrevisions', 10);
        $mform->addHelpButton('maxrevisions', 'maxrevisions', $component);
        $mform->addElement('select', 'maxattempts', get_string('maxattempts', $component), [
            1 => get_string('maxattempts_one', $component),
            0 => get_string('maxattempts_unlimited', $component),
        ]);
        $mform->setDefault('maxattempts', 1);

        // After a draft is accepted.
        $mform->addElement('header', 'closingheader', get_string('closingheader', $component));
        $mform->addElement('textarea', 'closingmessage', get_string('closingmessage', $component), ['rows' => 3, 'cols' => 80]);
        $mform->setType('closingmessage', PARAM_TEXT);
        $mform->addHelpButton('closingmessage', 'closingmessage', $component);
        $mform->addElement('select', 'nextcmid', get_string('nextcmid', $component), $this->activity_options());
        $mform->addHelpButton('nextcmid', 'nextcmid', $component);

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * Adds the repeatable sections of the template.
     */
    protected function add_template_sections(): void {
        global $DB;
        $mform = $this->_form;
        $component = 'mod_aidraft';
        $count = $this->_instance ? $DB->count_records('aidraft_template_sections', ['aidraftid' => $this->_instance]) : 0;

        $elements = [
            $mform->createElement('hidden', 'tsid', 0),
            $mform->createElement('text', 'tstitle', get_string('tstitle', $component), ['size' => '64']),
            $mform->createElement('advcheckbox', 'tsrequired', get_string('tsrequired', $component)),
        ];
        $options = [
            'tsid' => ['type' => PARAM_INT],
            'tstitle' => ['type' => PARAM_TEXT, 'helpbutton' => ['tstitle', $component]],
            'tsrequired' => ['type' => PARAM_BOOL, 'default' => 1],
        ];
        $this->repeat_elements(
            $elements,
            max(3, $count),
            $options,
            'tsrepeats',
            'tsadd',
            1,
            get_string('tsadd', $component),
            true
        );
    }

    /**
     * Adds the repeatable sections of the document to draft.
     */
    protected function add_output_sections(): void {
        global $DB;
        $mform = $this->_form;
        $component = 'mod_aidraft';
        $count = $this->_instance ? $DB->count_records('aidraft_output_sections', ['aidraftid' => $this->_instance]) : 0;

        $elements = [
            $mform->createElement('html', '<hr>'),
            $mform->createElement('hidden', 'osid', 0),
            $mform->createElement('text', 'ostitle', get_string('ostitle', $component), ['size' => '64']),
            $mform->createElement('textarea', 'osguidance', get_string('osguidance', $component), ['rows' => 3, 'cols' => 80]),
            $mform->createElement('text', 'ossources', get_string('ossources', $component), ['size' => '16']),
        ];
        $options = [
            'osid' => ['type' => PARAM_INT],
            'ostitle' => ['type' => PARAM_TEXT, 'helpbutton' => ['ostitle', $component]],
            'osguidance' => ['type' => PARAM_TEXT, 'helpbutton' => ['osguidance', $component]],
            'ossources' => ['type' => PARAM_TEXT, 'helpbutton' => ['ossources', $component]],
        ];
        $this->repeat_elements(
            $elements,
            max(3, $count),
            $options,
            'osrepeats',
            'osadd',
            1,
            get_string('osadd', $component),
            true
        );
    }

    /**
     * Languages the document can be fixed to.
     *
     * Every language is offered, installed in the site or not: the AI can
     * write in any of them.
     *
     * @return array Code => name.
     */
    protected function language_options(): array {
        $languages = get_string_manager()->get_list_of_languages();
        foreach (get_string_manager()->get_list_of_translations() as $code => $name) {
            $languages[$code] = $name;
        }
        core_collator::asort($languages);
        return $languages;
    }

    /**
     * Activities of the course that can be the next step.
     *
     * @return array Course module id => name.
     */
    protected function activity_options(): array {
        $options = [0 => get_string('nextcmid_none', 'mod_aidraft')];
        $current = $this->_cm ? (int)$this->_cm->id : 0;
        foreach (get_fast_modinfo($this->get_course())->get_cms() as $cm) {
            if ((int)$cm->id === $current || $cm->deletioninprogress) {
                continue;
            }
            $options[$cm->id] = $cm->get_formatted_name() . ' (' . $cm->get_module_type_name() . ')';
        }
        return $options;
    }

    /**
     * State of the example documents, with the link to index them again.
     *
     * @return string HTML.
     */
    protected function index_status(): string {
        global $DB, $OUTPUT;
        if (!$this->_instance) {
            return get_string('indexstatus_new', 'mod_aidraft');
        }
        $instance = $DB->get_record('aidraft', ['id' => $this->_instance], 'id, indexstatus, indexerror, timeindexed');
        $data = [
            'status' => get_string('indexstatus_' . $instance->indexstatus, 'mod_aidraft'),
            'iserror' => $instance->indexstatus === indexer::STATUS_ERROR,
            'isready' => $instance->indexstatus === indexer::STATUS_READY,
            'message' => (string)$instance->indexerror,
            'time' => $instance->timeindexed ? userdate($instance->timeindexed) : '',
            'chunks' => $DB->count_records('aidraft_chunks', ['aidraftid' => $instance->id]),
            'reindexurl' => (new moodle_url('/mod/aidraft/reindex.php', [
                'id' => $this->_cm->id,
                'sesskey' => sesskey(),
            ]))->out(false),
        ];
        return $OUTPUT->render_from_template('mod_aidraft/index_status', $data);
    }

    /**
     * Loads the files and the sections into the form.
     *
     * @param array $defaultvalues Values of the form.
     */
    public function data_preprocessing(&$defaultvalues) {
        $contextid = $this->context && $this->_instance ? $this->context->id : null;

        $draftid = file_get_submitted_draft_itemid('templatefile');
        file_prepare_draft_area($draftid, $contextid, 'mod_aidraft', 'template', 0, aidraft_template_options());
        $defaultvalues['templatefile'] = $draftid;
        $draftid = file_get_submitted_draft_itemid('examplefiles');
        file_prepare_draft_area($draftid, $contextid, 'mod_aidraft', 'examples', 0, aidraft_examples_options());
        $defaultvalues['examplefiles'] = $draftid;

        if ($this->_instance) {
            $positions = [];
            $index = 0;
            foreach (structure::template_sections((int)$this->_instance) as $section) {
                $defaultvalues["tsid[$index]"] = $section->id;
                $defaultvalues["tstitle[$index]"] = $section->title;
                $defaultvalues["tsrequired[$index]"] = $section->required;
                $positions[(int)$section->id] = ++$index;
            }
            $index = 0;
            foreach (structure::output_sections((int)$this->_instance) as $section) {
                $sources = array_filter(array_map(static fn(int $id) => $positions[$id] ?? null, $section->sources));
                sort($sources);
                $defaultvalues["osid[$index]"] = $section->id;
                $defaultvalues["ostitle[$index]"] = $section->title;
                $defaultvalues["osguidance[$index]"] = $section->guidance;
                $defaultvalues["ossources[$index]"] = implode(', ', $sources);
                $index++;
            }
        }
    }

    /**
     * Adds the custom completion rule.
     *
     * @return string[] Names of the added elements.
     */
    public function add_completion_rules() {
        $mform = $this->_form;
        $name = 'completionaccepted' . $this->get_suffix();
        $mform->addElement('advcheckbox', $name, '', get_string('completionaccepted', 'mod_aidraft'));
        $mform->setDefault($name, 1);
        return [$name];
    }

    /**
     * Tells whether the custom completion rule is enabled.
     *
     * @param array $data Form data.
     * @return bool
     */
    public function completion_rule_enabled($data) {
        return !empty($data['completionaccepted' . $this->get_suffix()]);
    }

    /**
     * Validates the form.
     *
     * @param array $data Form data.
     * @param array $files Files.
     * @return array Errors by element.
     */
    public function validation($data, $files) {
        global $USER;
        $errors = parent::validation($data, $files);

        $templatecount = 0;
        foreach ((array)($data['tstitle'] ?? []) as $title) {
            $templatecount += trim((string)$title) !== '' ? 1 : 0;
        }
        $hasoutput = false;
        foreach ((array)($data['ostitle'] ?? []) as $index => $title) {
            if (trim((string)$title) === '') {
                continue;
            }
            $hasoutput = true;
            foreach (structure::parse_positions((string)($data['ossources'][$index] ?? '')) as $position) {
                if ($position > $templatecount) {
                    $errors["ossources[$index]"] = get_string('error_sourceposition', 'mod_aidraft', $templatecount);
                }
            }
        }
        if (!$hasoutput) {
            $errors['ostitle[0]'] = get_string('error_nooutputsections', 'mod_aidraft');
        }

        $fs = get_file_storage();
        $usercontext = context_user::instance($USER->id);
        $draft = $fs->get_area_files($usercontext->id, 'user', 'draft', (int)($data['templatefile'] ?? 0), 'id', false);
        if (empty($draft)) {
            $errors['templatefile'] = get_string('error_notemplate', 'mod_aidraft');
        }
        if ((int)($data['maxrevisions'] ?? 0) < 0) {
            $errors['maxrevisions'] = get_string('error_maxrevisions', 'mod_aidraft');
        }
        return $errors;
    }
}
