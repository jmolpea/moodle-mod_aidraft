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
 * Tests of the audit events and of the refusal to talk to an AI service without TLS.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft;

use mod_aidraft\ai\provider\openai_compatible;
use mod_aidraft\local\drafter;
use mod_aidraft\rag\embeddings;
use mod_aidraft_test_helper as helper;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/aidraft/tests/fixtures/test_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\event\attempt_viewed::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\event\report_viewed::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\event\draft_downloaded::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\event\draft_generated::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\ai\provider\openai_compatible::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\rag\embeddings::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\privacy\provider::class)]
/**
 * Tests of the audit events and of the refusal to talk to an AI service without TLS.
 *
 * @covers \mod_aidraft\event\attempt_viewed
 * @covers \mod_aidraft\event\report_viewed
 * @covers \mod_aidraft\event\draft_downloaded
 * @covers \mod_aidraft\event\draft_generated
 * @covers \mod_aidraft\ai\provider\openai_compatible
 * @covers \mod_aidraft\rag\embeddings
 * @covers \mod_aidraft\privacy\provider
 */
final class security_test extends \advanced_testcase {
    /** @var \stdClass Participant. */
    protected \stdClass $student;

    /** @var \stdClass Teacher. */
    protected \stdClass $teacher;

    /** @var \stdClass Activity. */
    protected \stdClass $instance;

    /** @var \context_module Context of the activity. */
    protected \context_module $context;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        helper::use_fake_ai();
        $course = $this->getDataGenerator()->create_course();
        $this->student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_aidraft');
        $this->instance = $generator->create_instance(['course' => $course->id, 'decisionquestions' => 0]);
        $this->context = \context_module::instance($this->instance->cmid);
    }

    protected function tearDown(): void {
        helper::reset();
        parent::tearDown();
    }

    /**
     * Takes the participant to the review of a first draft.
     *
     * @return drafter
     */
    protected function draft(): drafter {
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_aidraft');
        $attempt = $generator->create_attempt(['aidraftid' => $this->instance->id, 'userid' => $this->student->id]);
        return helper::draft((int)$attempt->id);
    }

    public function test_reading_the_work_of_a_participant_leaves_an_event(): void {
        $drafter = $this->draft();
        $attempt = $drafter->attempt();
        $version = $drafter->current();
        $this->setUser($this->teacher);
        $sink = $this->redirectEvents();

        \mod_aidraft\event\report_viewed::create(['context' => $this->context])->trigger();
        \mod_aidraft\event\attempt_viewed::create([
            'objectid' => $attempt->id,
            'context' => $this->context,
            'relateduserid' => $attempt->userid,
        ])->trigger();
        \mod_aidraft\event\draft_downloaded::create([
            'objectid' => $version->id,
            'context' => $this->context,
            'relateduserid' => $attempt->userid,
            'other' => ['attemptid' => (int)$attempt->id, 'format' => 'pdf'],
        ])->trigger();

        $events = $sink->get_events();
        $sink->close();
        $this->assertCount(3, $events);
        foreach ($events as $event) {
            $this->assertEquals($this->teacher->id, $event->userid);
            $this->assertEquals($this->context->id, $event->contextid);
            $this->assertSame('r', $event->crud);
            $this->assertNotEmpty($event::get_name());
            $this->assertNotEmpty($event->get_description());
            $this->assertInstanceOf(\moodle_url::class, $event->get_url());
            $this->assertEventContextNotUsed($event);
        }
        $this->assertEquals($this->student->id, $events[1]->relateduserid);
        $this->assertEquals($attempt->id, $events[1]->objectid);
        $this->assertEquals($this->student->id, $events[2]->relateduserid);
        $this->assertEquals($version->id, $events[2]->objectid);
        $this->assertSame('pdf', $events[2]->other['format']);
    }

    public function test_events_about_a_participant_must_name_them(): void {
        $attempt = $this->draft()->attempt();
        $this->expectException(\coding_exception::class);
        \mod_aidraft\event\attempt_viewed::create(['objectid' => $attempt->id, 'context' => $this->context]);
    }

    public function test_a_version_brought_back_leaves_an_event(): void {
        $drafter = $this->draft();
        $id = (int)$drafter->attempt()->id;
        $drafter->request_change('Rewrite section 1.');
        $sink = $this->redirectEvents();
        $restored = drafter::load($id)->restore(1);
        $events = array_values(array_filter(
            $sink->get_events(),
            static fn($event): bool => $event instanceof \mod_aidraft\event\draft_generated
        ));
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertEquals($restored->id, $events[0]->objectid);
        $this->assertSame(drafter::ORIGIN_RESTORE, $events[0]->other['origin']);
        $this->assertEquals($this->student->id, $events[0]->relateduserid);
    }

    public function test_an_address_without_tls_is_refused(): void {
        set_config('openai_baseurl', '', 'mod_aidraft');
        $this->assertSame(openai_compatible::DEFAULT_BASE_URL, openai_compatible::base_url());
        set_config('openai_baseurl', 'https://gateway.example.org/v1/', 'mod_aidraft');
        $this->assertSame('https://gateway.example.org/v1', openai_compatible::base_url());

        set_config('openai_baseurl', 'http://gateway.example.org/v1', 'mod_aidraft');
        try {
            openai_compatible::base_url();
            $this->fail('An http address must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_insecureurl', $e->errorcode);
        }
    }

    public function test_embeddings_send_nothing_to_an_address_without_tls(): void {
        set_config('openai_apikey', \core\encryption::encrypt('sk-test'), 'mod_aidraft');
        set_config('embeddings_provider', 'openai', 'mod_aidraft');
        set_config('openai_baseurl', 'http://gateway.example.org/v1', 'mod_aidraft');
        $embedder = embeddings::instance();
        $this->assertNotNull($embedder);
        // A request, had it been made, would fail the test: PHPUnit has no answer mocked for it.
        $this->assertNull($embedder->embed(['Some text of an example document.']));
    }

    public function test_every_field_about_a_participant_is_declared(): void {
        global $DB;
        $collection = privacy\provider::get_metadata(new \core_privacy\local\metadata\collection('mod_aidraft'));
        $declared = [];
        foreach ($collection->get_collection() as $item) {
            if ($item instanceof \core_privacy\local\metadata\types\database_table) {
                $declared[$item->get_name()] = array_keys($item->get_privacy_fields());
            }
        }
        // Keys to other rows and the order of the rows say nothing about a person.
        $structural = ['id', 'aidraftid', 'attemptid', 'templatesectionid', 'sortorder'];
        foreach (['aidraft_attempts', 'aidraft_answers', 'aidraft_decisions', 'aidraft_versions'] as $table) {
            $columns = array_diff(array_keys($DB->get_columns($table)), $structural);
            $this->assertEqualsCanonicalizing(array_values($columns), $declared[$table], $table);
        }
    }
}
