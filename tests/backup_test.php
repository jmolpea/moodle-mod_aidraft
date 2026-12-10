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
 * Tests of backup and restore.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @copyright  2026 RSMAX Consulting (portions adapted from mod_criticalcoach)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft;

use mod_aidraft\local\drafter;
use mod_aidraft\local\structure;
use mod_aidraft_test_helper as helper;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/aidraft/tests/fixtures/test_helper.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * Tests of backup and restore.
 *
 * @coversNothing
 */
final class backup_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    protected \stdClass $course;

    /** @var \stdClass Activity. */
    protected \stdClass $instance;

    /** @var \stdClass Participant. */
    protected \stdClass $student;

    /** @var \stdClass Attempt. */
    protected \stdClass $attempt;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        helper::use_fake_ai();

        $this->course = $this->getDataGenerator()->create_course();
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'name' => 'Next step']);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_aidraft');
        $this->instance = $generator->create_instance([
            'course' => $this->course->id,
            'name' => 'Policy letter',
            'doctype' => 'policy letter',
            'voice' => 'The Government, writing to the Bank.',
            'extrarules' => 'No policy matrix, indicators or objectives.',
            'decisionquestions' => 1,
            'maxrevisions' => 4,
            'closingmessage' => 'Now take the letter to the review.',
            'nextcmid' => $page->cmid,
            'completionaccepted' => 1,
            'templatesections' => ['Context*', 'Reforms', 'Risks'],
            'outputsections' => ['Background>1', 'Programme>2,3', 'Closing'],
            'examples' => 'An example letter that shows the register of the document.',
            'templatefile' => helper::fixture('template-blank.docx'),
        ]);
        $context = \context_module::instance($this->instance->cmid);

        $this->attempt = $generator->create_attempt([
            'aidraftid' => $this->instance->id,
            'userid' => $this->student->id,
            'text' => "Context\n\nThe country invests little in roads.\n\nReforms\n\nA roads law.\n\nRisks\n\nElections.",
        ]);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'mod_aidraft', 'filearea' => 'submission',
            'itemid' => $this->attempt->id, 'filepath' => '/', 'filename' => 'mine.docx',
        ], 'The filled-in template.');
        helper::draft((int)$this->attempt->id, 'It comes first.')->request_change('Rewrite section 2.');
        drafter::load((int)$this->attempt->id)->accept();
    }

    protected function tearDown(): void {
        helper::reset();
        parent::tearDown();
    }

    /**
     * Backs the course up and restores it as a new course.
     *
     * @param bool $userdata Whether user data travels.
     * @return int Id of the new course.
     */
    protected function backup_and_restore(bool $userdata): int {
        global $USER, $CFG;
        $CFG->backup_file_logger_level = \backup::LOG_NONE;

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $bc->get_plan()->get_setting('users')->set_value($userdata);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $newcourseid = \restore_dbops::create_new_course('Restored', 'restored' . (int)$userdata, $this->course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $rc->get_plan()->get_setting('users')->set_value($userdata);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return $newcourseid;
    }

    public function test_restore_with_user_data(): void {
        global $DB;
        $newcourseid = $this->backup_and_restore(true);
        $restored = $DB->get_record('aidraft', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertNotEquals($this->instance->id, $restored->id);

        // Configuration.
        foreach (
            ['name', 'doctype', 'voice', 'extrarules', 'decisionquestions', 'pendingmarker', 'assumptionmarker',
                'maxrevisions', 'langmode', 'fixedlang', 'disclaimer', 'maxattempts', 'closingmessage',
                'completionaccepted'] as $field
        ) {
            $this->assertEquals($this->instance->$field, $restored->$field, $field);
        }
        // The next activity is the restored copy, not the original.
        $nextcm = $DB->get_record('course_modules', ['id' => $restored->nextcmid], '*', MUST_EXIST);
        $this->assertEquals($newcourseid, $nextcm->course);
        $this->assertNotEquals($this->instance->nextcmid, $restored->nextcmid);

        // Structure, with the links between sections pointing to the restored ones.
        $template = array_values(structure::template_sections((int)$restored->id));
        $output = array_values(structure::output_sections((int)$restored->id));
        $this->assertSame(['Context', 'Reforms', 'Risks'], array_column($template, 'title'));
        $this->assertEquals([1, 0, 0], array_column($template, 'required'));
        $this->assertSame(['Background', 'Programme', 'Closing'], array_column($output, 'title'));
        $this->assertSame([(int)$template[0]->id], $output[0]->sources);
        $this->assertSame([(int)$template[1]->id, (int)$template[2]->id], $output[1]->sources);
        $this->assertSame([], $output[2]->sources);
        $original = array_keys(structure::template_sections((int)$this->instance->id));
        $this->assertEmpty(array_intersect($original, array_column($template, 'id')));

        // Files.
        $cm = get_coursemodule_from_instance('aidraft', $restored->id, $newcourseid, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        $fs = get_file_storage();
        $this->assertCount(1, $fs->get_area_files($context->id, 'mod_aidraft', 'template', 0, 'id', false));
        $this->assertCount(1, $fs->get_area_files($context->id, 'mod_aidraft', 'examples', 0, 'id', false));

        // The examples are indexed again from the restored documents.
        $this->assertSame('pending', $restored->indexstatus);
        $this->assertFalse($DB->record_exists('aidraft_chunks', ['aidraftid' => $restored->id]));
        $this->runAdhocTasks(\mod_aidraft\task\index_examples::class);
        $this->assertSame('ready', $DB->get_field('aidraft', 'indexstatus', ['id' => $restored->id]));
        $this->assertTrue($DB->record_exists('aidraft_chunks', ['aidraftid' => $restored->id]));

        // The attempt, with what the participant wrote.
        $attempt = $DB->get_record('aidraft_attempts', ['aidraftid' => $restored->id], '*', MUST_EXIST);
        $this->assertEquals($this->student->id, $attempt->userid);
        $this->assertSame('accepted', $attempt->status);
        $answers = array_values($DB->get_records('aidraft_answers', ['attemptid' => $attempt->id], 'sortorder'));
        $written = ['The country invests little in roads.', 'A roads law.', 'Elections.'];
        $this->assertSame($written, array_column($answers, 'content'));
        $this->assertEquals(array_column($template, 'id'), array_column($answers, 'templatesectionid'));
        $decision = $DB->get_record('aidraft_decisions', ['attemptid' => $attempt->id], '*', MUST_EXIST);
        $this->assertSame('It comes first.', $decision->explanation);
        $this->assertCount(1, $fs->get_area_files($context->id, 'mod_aidraft', 'submission', $attempt->id, 'id', false));

        // Every version, and the accepted one is the restored copy.
        $original = array_values($DB->get_records('aidraft_versions', ['attemptid' => $this->attempt->id], 'version'));
        $copied = array_values($DB->get_records('aidraft_versions', ['attemptid' => $attempt->id], 'version'));
        $this->assertCount(2, $copied);
        $this->assertSame(array_column($original, 'content'), array_column($copied, 'content'));
        $this->assertSame('Rewrite section 2.', $copied[1]->request);
        $this->assertSame('accepted', $copied[1]->status);
        $this->assertEquals($copied[1]->id, $attempt->acceptedversionid);
        $this->assertStringContainsString(
            'Changed as requested: Rewrite section 2.',
            drafter::text_of($copied[1])
        );
    }

    public function test_restore_without_user_data(): void {
        global $DB;
        $newcourseid = $this->backup_and_restore(false);
        $restored = $DB->get_record('aidraft', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertSame('Policy letter', $restored->name);
        $this->assertSame(3, $DB->count_records('aidraft_template_sections', ['aidraftid' => $restored->id]));
        $this->assertSame(3, $DB->count_records('aidraft_output_sections', ['aidraftid' => $restored->id]));
        $this->assertSame(0, $DB->count_records('aidraft_attempts', ['aidraftid' => $restored->id]));

        $cm = get_coursemodule_from_instance('aidraft', $restored->id, $newcourseid, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        $fs = get_file_storage();
        $this->assertCount(1, $fs->get_area_files($context->id, 'mod_aidraft', 'template', 0, 'id', false));
        $this->assertCount(1, $fs->get_area_files($context->id, 'mod_aidraft', 'examples', 0, 'id', false));
        $this->assertCount(0, $fs->get_area_files($context->id, 'mod_aidraft', 'submission', false, 'id', false));
    }
}
