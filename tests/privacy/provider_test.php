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
 * Tests of the privacy provider.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_aidraft_test_helper as helper;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/aidraft/tests/fixtures/test_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\privacy\provider::class)]
/**
 * Tests of the privacy provider.
 *
 * @covers \mod_aidraft\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass Activity. */
    protected \stdClass $instance;

    /** @var \context_module Context of the activity. */
    protected \context_module $context;

    /** @var \stdClass First participant. */
    protected \stdClass $ana;

    /** @var \stdClass Second participant. */
    protected \stdClass $ben;

    /** @var \stdClass[] Attempts by user id. */
    protected array $attempts = [];

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        helper::use_fake_ai();
        $course = $this->getDataGenerator()->create_course();
        $this->ana = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->ben = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_aidraft');
        $this->instance = $generator->create_instance(['course' => $course->id, 'decisionquestions' => 1]);
        $this->context = \context_module::instance($this->instance->cmid);
        foreach ([$this->ana, $this->ben] as $user) {
            $attempt = $generator->create_attempt([
                'aidraftid' => $this->instance->id,
                'userid' => $user->id,
                'text' => "Context\n\nAnalysis of user {$user->id}.\n\nReforms\n\nReform of user {$user->id}.",
            ]);
            $drafter = helper::draft((int)$attempt->id, 'Explanation of user ' . $user->id);
            $drafter->request_change('Request of user ' . $user->id);
            \mod_aidraft\local\drafter::load((int)$attempt->id)->accept();
            get_file_storage()->create_file_from_string([
                'contextid' => $this->context->id, 'component' => 'mod_aidraft', 'filearea' => 'submission',
                'itemid' => $attempt->id, 'filepath' => '/', 'filename' => 'template.docx',
            ], 'Template file of user ' . $user->id);
            $this->attempts[$user->id] = $attempt;
        }
    }

    public function tearDown(): void {
        helper::reset();
        parent::tearDown();
    }

    public function test_metadata_declares_tables_files_and_the_ai_provider(): void {
        $collection = provider::get_metadata(new collection('mod_aidraft'));
        $names = array_map(static fn($item): string => $item->get_name(), $collection->get_collection());
        $expected = ['aidraft_attempts', 'aidraft_answers', 'aidraft_decisions', 'aidraft_versions', 'core_files', 'aiprovider'];
        foreach ($expected as $name) {
            $this->assertContains($name, $names);
        }
    }

    public function test_contexts_and_users(): void {
        $contexts = provider::get_contexts_for_userid((int)$this->ana->id);
        $this->assertEquals([$this->context->id], $contexts->get_contextids());
        $outsider = $this->getDataGenerator()->create_user();
        $this->assertCount(0, provider::get_contexts_for_userid((int)$outsider->id));

        $userlist = new userlist($this->context, 'mod_aidraft');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->ana->id, $this->ben->id], $userlist->get_userids());
    }

    public function test_export_gives_a_participant_their_own_data_only(): void {
        $this->export_context_data_for_user((int)$this->ana->id, $this->context, 'mod_aidraft');
        $writer = writer::with_context($this->context);
        $path = [get_string('privacy:path:attempt', 'mod_aidraft', 1)];
        $data = $writer->get_data($path);
        $this->assertSame('accepted', $data->status);
        $this->assertSame("Analysis of user {$this->ana->id}.", $data->template[0]['content']);
        $this->assertSame('Explanation of user ' . $this->ana->id, $data->decisions[0]['explanation']);
        $this->assertCount(2, $data->versions);
        $this->assertSame('Request of user ' . $this->ana->id, $data->versions[1]['request']);
        $this->assertStringContainsString("Reform of user {$this->ana->id}.", $data->versions[0]['text']);
        $this->assertCount(1, $writer->get_files($path));
        $this->assertStringNotContainsString('user ' . $this->ben->id, json_encode($data));
    }

    public function test_delete_for_one_user(): void {
        global $DB;
        $contextlist = new approved_contextlist($this->ana, 'mod_aidraft', [$this->context->id]);
        provider::delete_data_for_user($contextlist);
        $this->assert_gone($this->ana);
        $this->assert_kept($this->ben);
        $this->assertSame(1, $DB->count_records('aidraft_attempts', ['aidraftid' => $this->instance->id]));
    }

    public function test_delete_for_a_list_of_users(): void {
        $userlist = new approved_userlist($this->context, 'mod_aidraft', [$this->ben->id]);
        provider::delete_data_for_users($userlist);
        $this->assert_gone($this->ben);
        $this->assert_kept($this->ana);
    }

    public function test_delete_for_everybody(): void {
        global $DB;
        provider::delete_data_for_all_users_in_context($this->context);
        $this->assert_gone($this->ana);
        $this->assert_gone($this->ben);
        // The activity and its structure stay.
        $this->assertTrue($DB->record_exists('aidraft', ['id' => $this->instance->id]));
        $this->assertSame(2, $DB->count_records('aidraft_output_sections', ['aidraftid' => $this->instance->id]));
    }

    /**
     * Checks that nothing of a user is left in the activity.
     *
     * @param \stdClass $user User.
     */
    protected function assert_gone(\stdClass $user): void {
        global $DB;
        $attemptid = $this->attempts[$user->id]->id;
        $this->assertFalse($DB->record_exists('aidraft_attempts', ['id' => $attemptid]));
        foreach (['aidraft_answers', 'aidraft_decisions', 'aidraft_versions'] as $table) {
            $this->assertFalse($DB->record_exists($table, ['attemptid' => $attemptid]), $table);
        }
        $files = get_file_storage()->get_area_files($this->context->id, 'mod_aidraft', 'submission', $attemptid, 'id', false);
        $this->assertCount(0, $files);
    }

    /**
     * Checks that the data of a user is still in the activity.
     *
     * @param \stdClass $user User.
     */
    protected function assert_kept(\stdClass $user): void {
        global $DB;
        $attemptid = $this->attempts[$user->id]->id;
        $this->assertTrue($DB->record_exists('aidraft_attempts', ['id' => $attemptid]));
        $this->assertSame(2, $DB->count_records('aidraft_versions', ['attemptid' => $attemptid]));
        $files = get_file_storage()->get_area_files($this->context->id, 'mod_aidraft', 'submission', $attemptid, 'id', false);
        $this->assertCount(1, $files);
    }
}
