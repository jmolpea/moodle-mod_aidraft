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
 * Data generator of mod_aidraft.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @copyright  2026 RSMAX Consulting (portions adapted from mod_criticalcoach)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Creates activities, with their sections and indexed examples, and attempts.
 */
class mod_aidraft_generator extends testing_module_generator {
    /**
     * Creates an activity.
     *
     * Besides the fields of the activity, the record accepts:
     *  - templatesections: titles of the template sections, as a list or one string separated by
     *    semicolons. A title that ends in an asterisk is required.
     *  - outputsections: sections of the document, as a list or one string separated by semicolons.
     *    Each one is "Title" or "Title>1,2", where the numbers are the template sections it draws from.
     *  - examples: text of an example document, indexed at once.
     *  - templatefile: path of the Word template the participants download, absolute or from the root of the site.
     *
     * @param array|stdClass|null $record Fields of the activity.
     * @param array|null $options Options of the course module.
     * @return stdClass Activity record, with cmid.
     */
    public function create_instance($record = null, ?array $options = null) {
        global $DB;
        $record = (array)$record + [
            'doctype' => 'policy letter',
            'voice' => 'The Ministry of Finance, writing to the Bank in formal institutional language.',
            'extrarules' => '',
            'decisionquestions' => 2,
            'pendingmarker' => '',
            'assumptionmarker' => '',
            'maxrevisions' => 10,
            'langmode' => 'fixed',
            'fixedlang' => 'en',
            'disclaimer' => 'This is an AI assistant. You are responsible for every fact and decision in the document.',
            'maxattempts' => 0,
            'closingmessage' => '',
            'nextcmid' => 0,
            'aimodel' => '',
            'completionaccepted' => 0,
            'templatesections' => ['Context*', 'Reforms'],
            'outputsections' => ['Background>1', 'Programme>2'],
            'examples' => '',
            'templatefile' => '',
        ];
        $examples = (string)$record['examples'];
        $templatefile = (string)$record['templatefile'];
        if ($templatefile !== '' && !file_exists($templatefile)) {
            // Behat features name the file from the root of the site.
            global $CFG;
            $templatefile = $CFG->dirroot . '/' . ltrim($templatefile, '/');
        }
        $split = static fn($value): array => is_string($value)
            ? array_values(array_filter(array_map('trim', explode(';', $value)), 'strlen'))
            : array_values($value);
        $record['tstitle'] = [];
        $record['tsrequired'] = [];
        foreach ($split($record['templatesections']) as $index => $title) {
            $record['tsrequired'][$index] = substr($title, -1) === '*' ? 1 : 0;
            $record['tstitle'][$index] = rtrim($title, '*');
        }
        $record['ostitle'] = [];
        $record['osguidance'] = [];
        $record['ossources'] = [];
        foreach ($split($record['outputsections']) as $index => $section) {
            [$title, $sources] = array_pad(explode('>', $section, 2), 2, '');
            $record['ostitle'][$index] = trim($title);
            $record['osguidance'][$index] = 'What the document says about ' . \core_text::strtolower(trim($title)) . '.';
            $record['ossources'][$index] = trim($sources);
        }
        unset($record['templatesections'], $record['outputsections'], $record['examples'], $record['templatefile']);

        $instance = parent::create_instance($record, (array)$options);
        $context = context_module::instance($instance->cmid);
        $fs = get_file_storage();
        if ($templatefile !== '') {
            $fs->create_file_from_pathname([
                'contextid' => $context->id,
                'component' => 'mod_aidraft',
                'filearea' => 'template',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => basename($templatefile),
            ], $templatefile);
        }
        if ($examples !== '') {
            $fs->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'mod_aidraft',
                'filearea' => 'examples',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => 'example.txt',
            ], $examples);
        }
        \mod_aidraft\rag\indexer::index((int)$instance->id);
        $cmid = $instance->cmid;
        $instance = $DB->get_record('aidraft', ['id' => $instance->id], '*', MUST_EXIST);
        $instance->cmid = $cmid;
        return $instance;
    }

    /**
     * Starts an attempt by uploading a template.
     *
     * @param array $record aidraftid and userid; optionally text, the text of the filled-in template,
     *                      with a blank line between its paragraphs.
     * @return stdClass Attempt record, waiting for the participant to confirm the sections.
     */
    public function create_attempt(array $record): stdClass {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/aidraft/tests/fixtures/test_helper.php');
        $instance = $DB->get_record('aidraft', ['id' => $record['aidraftid']], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('aidraft', $instance->id, $instance->course, false, MUST_EXIST);
        $blocks = \mod_aidraft\local\sections::blocks_of_text($record['text'] ?? mod_aidraft_test_helper::TEMPLATE);
        return \mod_aidraft\local\attempts::submit_template($instance, $cm, (int)$record['userid'], $blocks);
    }
}
