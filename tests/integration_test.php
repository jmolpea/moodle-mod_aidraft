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
 * Tests of what the plugin offers to other plugins, and of the report.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft;

use mod_aidraft\local\drafter;
use mod_aidraft\local\report;
use mod_aidraft_test_helper as helper;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/aidraft/tests/fixtures/test_helper.php');
require_once($CFG->dirroot . '/mod/aidraft/lib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\local\report::class)]
/**
 * Tests of the report, of who is served the uploaded files and of deleting the activity.
 *
 * @covers \mod_aidraft\local\report
 */
final class integration_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    protected \stdClass $course;

    /** @var \stdClass Activity. */
    protected \stdClass $instance;

    /** @var \stdClass Participant. */
    protected \stdClass $student;

    /** @var \mod_aidraft_generator Generator of the plugin. */
    protected \mod_aidraft_generator $generator;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        helper::use_fake_ai();
        $this->course = $this->getDataGenerator()->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_aidraft');
        $this->instance = $this->generator->create_instance(['course' => $this->course->id, 'decisionquestions' => 0]);
    }

    protected function tearDown(): void {
        helper::reset();
        parent::tearDown();
    }

    /**
     * Takes a participant to an accepted draft.
     *
     * @param \stdClass $user Participant.
     * @param string $text Template.
     * @return int Attempt id.
     */
    protected function accepted(\stdClass $user, string $text = helper::TEMPLATE): int {
        $attempt = $this->generator->create_attempt(['aidraftid' => $this->instance->id, 'userid' => $user->id, 'text' => $text]);
        helper::draft((int)$attempt->id)->accept();
        return (int)$attempt->id;
    }

    public function test_report_lists_participants_with_their_state(): void {
        $uploaded = $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['lastname' => 'Bbb']);
        $inreview = $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['lastname' => 'Ccc']);
        $idle = $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['lastname' => 'Ddd']);
        $this->accepted($this->student);
        $this->generator->create_attempt(['aidraftid' => $this->instance->id, 'userid' => $uploaded->id]);
        $attempt = $this->generator->create_attempt(['aidraftid' => $this->instance->id, 'userid' => $inreview->id]);
        helper::draft((int)$attempt->id)->request_change('Shorter.');

        $this->setAdminUser();
        $cm = get_coursemodule_from_id('aidraft', $this->instance->cmid);
        $context = \context_module::instance($cm->id);
        $rows = [];
        foreach (report::rows($this->instance, $cm, $context, 0) as $row) {
            $rows[$row['fullname']] = $row;
        }
        $this->assertCount(4, $rows);
        $this->assertSame('Accepted', $rows[fullname($this->student)]['status']);
        $this->assertSame(1, $rows[fullname($this->student)]['versions']);
        $this->assertSame('Template uploaded', $rows[fullname($uploaded)]['status']);
        $this->assertSame(0, $rows[fullname($uploaded)]['versions']);
        $this->assertSame('In review', $rows[fullname($inreview)]['status']);
        $this->assertSame(2, $rows[fullname($inreview)]['versions']);
        $this->assertSame('Not started', $rows[fullname($idle)]['status']);
        $this->assertSame('', $rows[fullname($idle)]['attempturl']);
    }

    public function test_report_respects_separate_groups(): void {
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $mine = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $theirs = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        groups_add_member($mine, $teacher);
        groups_add_member($mine, $this->student);
        groups_add_member($theirs, $other);
        $this->accepted($this->student);
        $this->accepted($other);

        $this->setUser($teacher);
        $cm = get_coursemodule_from_id('aidraft', $this->instance->cmid);
        $context = \context_module::instance($cm->id);
        $rows = report::rows($this->instance, $cm, $context, 0);
        $this->assertSame([fullname($this->student)], array_column($rows, 'fullname'));
        $this->assertTrue(report::can_see_user($cm, $context, (int)$this->student->id));
        $this->assertFalse(report::can_see_user($cm, $context, (int)$other->id));

        // An editing teacher sees every group.
        $editing = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($editing);
        $this->assertTrue(report::can_see_user($cm, $context, (int)$other->id));
        $this->assertCount(2, report::rows($this->instance, $cm, $context, 0));
    }

    public function test_uploaded_files_are_served_only_to_their_owner_and_to_teachers_of_the_group(): void {
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $attemptid = $this->accepted($this->student);
        $cm = get_coursemodule_from_id('aidraft', $this->instance->cmid);
        $context = \context_module::instance($cm->id);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'mod_aidraft', 'filearea' => 'submission',
            'itemid' => $attemptid, 'filepath' => '/', 'filename' => 'mine.docx',
        ], 'my template');

        $this->setUser($other);
        $served = aidraft_pluginfile($this->course, $cm, $context, 'submission', [$attemptid, 'mine.docx'], false);
        $this->assertFalse($served);
        // An area that does not exist is never served.
        $this->assertFalse(aidraft_pluginfile($this->course, $cm, $context, 'secrets', [0, 'x.txt'], false));
    }

    public function test_deleting_the_activity_removes_everything(): void {
        global $DB;
        $attemptid = $this->accepted($this->student);
        $actions = \core_courseformat\formatactions::cm((int)$this->instance->course);
        if (method_exists($actions, 'delete')) {
            $actions->delete((int)$this->instance->cmid);
        } else {
            // Moodle 4.5 to 5.1: the format actions cannot delete an activity yet.
            course_delete_module($this->instance->cmid);
        }
        foreach (['aidraft', 'aidraft_template_sections', 'aidraft_output_sections', 'aidraft_attempts'] as $table) {
            $field = $table === 'aidraft' ? 'id' : 'aidraftid';
            $this->assertFalse($DB->record_exists($table, [$field => $this->instance->id]), $table);
        }
        foreach (['aidraft_answers', 'aidraft_decisions', 'aidraft_versions'] as $table) {
            $this->assertFalse($DB->record_exists($table, ['attemptid' => $attemptid]), $table);
        }
        $this->assertSame(0, $DB->count_records('aidraft_output_sources'));
    }
}
