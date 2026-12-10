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
 * Tests of the web services of the activity.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\external;

use core_external\external_api;
use mod_aidraft\ai\api_exception;
use mod_aidraft_fake_chat_provider as fake;
use mod_aidraft_test_helper as helper;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/aidraft/tests/fixtures/test_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\external\helper::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\external\get_state::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\external\generate::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\external\confirm_sections::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\external\back_to_upload::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\external\submit_explanations::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\external\request_change::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\external\restore_version::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\external\accept_draft::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\external\compare_versions::class)]
/**
 * Tests of the web services of the activity.
 *
 * @covers \mod_aidraft\external\helper
 * @covers \mod_aidraft\external\get_state
 * @covers \mod_aidraft\external\generate
 * @covers \mod_aidraft\external\confirm_sections
 * @covers \mod_aidraft\external\back_to_upload
 * @covers \mod_aidraft\external\submit_explanations
 * @covers \mod_aidraft\external\request_change
 * @covers \mod_aidraft\external\restore_version
 * @covers \mod_aidraft\external\accept_draft
 * @covers \mod_aidraft\external\compare_versions
 */
final class services_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    protected \stdClass $course;

    /** @var \stdClass Participant. */
    protected \stdClass $student;

    /** @var \stdClass Attempt. */
    protected \stdClass $attempt;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        helper::use_fake_ai();
        $this->course = $this->getDataGenerator()->create_course();
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_aidraft');
        $instance = $generator->create_instance(['course' => $this->course->id, 'decisionquestions' => 1]);
        $this->attempt = $generator->create_attempt(['aidraftid' => $instance->id, 'userid' => $this->student->id]);
    }

    protected function tearDown(): void {
        helper::reset();
        parent::tearDown();
    }

    /**
     * Calls a service and cleans its result as the web service layer does.
     *
     * @param string $class Class of the service.
     * @param array $args Arguments.
     * @return array
     */
    protected function call(string $class, array $args): array {
        $result = $class::execute(...$args);
        return external_api::clean_returnvalue($class::execute_returns(), $result);
    }

    public function test_whole_attempt_through_the_services(): void {
        $this->setUser($this->student);
        $id = (int)$this->attempt->id;

        $state = $this->call(get_state::class, [$id]);
        $this->assertSame('confirm', $state['phase']);
        $this->assertTrue($state['isconfirm']);
        $this->assertCount(2, $state['recognised']);
        $this->assertCount(0, fake::$calls);

        // Asking the AI to work when it owes nothing changes nothing.
        $state = $this->call(generate::class, [$id]);
        $this->assertSame('confirm', $state['phase']);
        $this->assertCount(0, fake::$calls);

        $state = $this->call(confirm_sections::class, [$id]);
        $this->assertTrue($state['isworking']);
        $state = $this->call(generate::class, [$id]);
        $this->assertTrue($state['isdecisions']);
        $this->assertCount(1, $state['questions']);

        $state = $this->call(submit_explanations::class, [$id, [['number' => 1, 'text' => '  ']]]);
        $this->assertSame(get_string('error_explanationempty', 'mod_aidraft'), $state['error']);
        $this->assertTrue($state['isdecisions']);

        $state = $this->call(submit_explanations::class, [$id, [['number' => 1, 'text' => 'It <b>unlocks</b> the rest.']]]);
        $this->assertTrue($state['isworking']);
        $state = $this->call(generate::class, [$id]);
        $this->assertTrue($state['isworking']);
        $this->assertSame(1, $state['progressdone']);
        $this->assertSame(2, $state['progresstotal']);
        $state = $this->call(generate::class, [$id]);
        $this->assertTrue($state['isreview']);
        $this->assertSame(1, $state['version']['number']);
        $this->assertCount(2, $state['version']['sections']);

        $state = $this->call(request_change::class, [$id, 'Rewrite section 1.']);
        $this->assertSame('', $state['error']);
        $this->assertSame(2, $state['version']['number']);
        $this->assertSame('Rewrite section 1.', $state['version']['request']);
        $this->assertCount(2, $state['history']);

        $comparison = compare_versions::execute($id, 1, 2);
        $comparison = external_api::clean_returnvalue(compare_versions::execute_returns(), $comparison);
        $this->assertFalse($comparison['identical']);
        $this->assertTrue($comparison['sections'][0]['changed']);

        $state = $this->call(restore_version::class, [$id, 1]);
        $this->assertSame(3, $state['version']['number']);

        $state = $this->call(accept_draft::class, [$id]);
        $this->assertTrue($state['isaccepted']);
        $this->assertFalse($state['isreview']);

        // Nothing else can be done to an accepted draft.
        $state = $this->call(request_change::class, [$id, 'One more.']);
        $this->assertSame(get_string('error_wrongphase', 'mod_aidraft'), $state['error']);
        $this->assertTrue($state['isaccepted']);
    }

    public function test_ai_failure_is_shown_without_its_detail_and_can_be_retried(): void {
        $this->setUser($this->student);
        $id = (int)$this->attempt->id;
        $this->call(confirm_sections::class, [$id]);
        fake::$queue[] = new api_exception(401, 'Incorrect API key provided: sk-secret');
        $state = $this->call(generate::class, [$id]);
        $this->assertSame(get_string('error_ai', 'mod_aidraft'), $state['error']);
        $this->assertStringNotContainsString('sk-secret', json_encode($state));
        $this->assertTrue($state['isworking']);
        $state = $this->call(generate::class, [$id]);
        $this->assertSame('', $state['error']);
        $this->assertTrue($state['isdecisions']);
    }

    public function test_reject_goes_back_to_the_upload(): void {
        $this->setUser($this->student);
        $id = (int)$this->attempt->id;
        $state = $this->call(back_to_upload::class, [$id]);
        $this->assertTrue($state['isupload']);
        $this->assertSame('upload', $state['phase']);
    }

    public function test_an_attempt_belongs_to_its_participant(): void {
        $id = (int)$this->attempt->id;
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        foreach ([$other, $teacher] as $user) {
            $this->setUser($user);
            foreach ([get_state::class, generate::class, confirm_sections::class, accept_draft::class] as $class) {
                try {
                    $class::execute($id);
                    $this->fail('Only the participant may use their attempt');
                } catch (\moodle_exception $e) {
                    $this->assertContains($e->errorcode, ['error_notyourattempt', 'nopermissions']);
                }
            }
        }
        $this->assertCount(0, fake::$calls);
    }

    public function test_someone_outside_the_course_is_refused(): void {
        $outsider = $this->getDataGenerator()->create_user();
        $this->setUser($outsider);
        $this->expectException(\moodle_exception::class);
        get_state::execute((int)$this->attempt->id);
    }

    public function test_long_input_is_cut(): void {
        $this->setUser($this->student);
        $id = (int)$this->attempt->id;
        $this->call(confirm_sections::class, [$id]);
        $this->call(generate::class, [$id]);
        $this->call(submit_explanations::class, [$id, [['number' => 1, 'text' => str_repeat('a', 9000)]]]);
        $explanation = \mod_aidraft\local\drafter::load($id)->decisions()[0]->explanation;
        $this->assertSame(4000, \core_text::strlen($explanation));
    }
}
