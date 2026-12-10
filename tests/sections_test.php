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
 * Tests of reading the uploaded template and recognising its sections.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft;

use mod_aidraft\local\attempts;
use mod_aidraft\local\sections;
use mod_aidraft\local\structure;
use mod_aidraft_test_helper as helper;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/aidraft/tests/fixtures/test_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\local\sections::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\local\attempts::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\local\structure::class)]
/**
 * Tests of reading the uploaded template and recognising its sections.
 *
 * @covers \mod_aidraft\local\sections
 * @covers \mod_aidraft\local\attempts
 * @covers \mod_aidraft\local\structure
 */
final class sections_test extends \advanced_testcase {
    /** @var string[] Titles of the sections of the example template. */
    protected const TITLES = [
        'Country context and main problem*',
        'Reforms selected for the programme*',
        'Reforms considered and left out',
        'Sequence and priorities',
        'Risks and commitment of the Government',
    ];

    /**
     * Stores a fixture as a file a participant uploaded.
     *
     * @param string $name File name in the fixtures.
     * @return \stored_file
     */
    protected function stored(string $name): \stored_file {
        return get_file_storage()->create_file_from_pathname([
            'contextid' => \context_system::instance()->id, 'component' => 'mod_aidraft', 'filearea' => 'test',
            'itemid' => random_int(1, 999999), 'filepath' => '/', 'filename' => $name,
        ], helper::fixture($name));
    }

    /**
     * Creates the example activity with its Word template.
     *
     * @return \stdClass Activity record with cmid.
     */
    protected function example_instance(): \stdClass {
        $course = $this->getDataGenerator()->create_course();
        return $this->getDataGenerator()->get_plugin_generator('mod_aidraft')->create_instance([
            'course' => $course->id,
            'templatesections' => self::TITLES,
            'outputsections' => ['Context>1', 'Programme>2', 'Scope>3', 'Sequence>4', 'Risks>5'],
            'templatefile' => helper::fixture('template-blank.docx'),
        ]);
    }

    public function test_word_file_is_read_paragraph_by_paragraph(): void {
        $this->resetAfterTest();
        $blocks = sections::blocks_of($this->stored('template-filled.docx'));
        $this->assertContains('1. Country context and main problem', $blocks);
        $this->assertContains('Reform A: approve a medium-term fiscal framework law covering 4 years.', $blocks);
        $this->assertSame('Annex 1. Analysis for the policy letter', $blocks[0]);
    }

    public function test_file_without_text_gives_no_blocks(): void {
        $this->resetAfterTest();
        $file = get_file_storage()->create_file_from_string([
            'contextid' => \context_system::instance()->id, 'component' => 'mod_aidraft', 'filearea' => 'test',
            'itemid' => 1, 'filepath' => '/', 'filename' => 'broken.docx',
        ], 'this is not a zip file');
        $this->assertSame([], sections::blocks_of($file));
    }

    public function test_titles_match_without_numbering_case_or_accents(): void {
        $this->assertSame('country context', sections::normalise('1. Country Context'));
        $this->assertSame('situacion del pais', sections::normalise('Sección 2: SITUACIÓN del país'));
        $this->assertSame('reforms', sections::normalise('IV) Reforms:'));
    }

    public function test_sections_of_the_example_template_are_recognised(): void {
        $this->resetAfterTest();
        $instance = $this->example_instance();
        $user = $this->getDataGenerator()->create_user();
        $cm = get_coursemodule_from_id('aidraft', $instance->cmid);
        $blocks = sections::blocks_of($this->stored('template-filled.docx'));
        $attempt = attempts::submit_template($instance, $cm, (int)$user->id, $blocks);

        $this->assertSame(attempts::PHASE_CONFIRM, $attempt->phase);
        $this->assertEquals(0, $attempt->wholetext);
        global $DB;
        $answers = array_values($DB->get_records('aidraft_answers', ['attemptid' => $attempt->id], 'sortorder'));
        $this->assertCount(5, $answers);
        $this->assertSame('Country context and main problem', $answers[0]->title);
        $this->assertStringContainsString('Aurelia is a fictitious middle-income country', $answers[0]->content);
        $this->assertStringContainsString('Reform C: publish the execution', $answers[1]->content);
        $this->assertStringNotContainsString('Reform A', $answers[0]->content);
        // The instructions of the template are not the words of the participant.
        $this->assertStringNotContainsString('Describe the situation of the country', $answers[0]->content);
        $this->assertStringNotContainsString('Do not change the titles', $answers[0]->content);
        // The last section has its title and nothing written under it.
        $this->assertEquals(1, $answers[4]->found);
        $this->assertSame('', (string)$answers[4]->content);
    }

    public function test_missing_required_section_is_a_problem(): void {
        $this->resetAfterTest();
        $instance = $this->example_instance();
        $user = $this->getDataGenerator()->create_user();
        $cm = get_coursemodule_from_id('aidraft', $instance->cmid);
        // The second section, which is required, has its title and no text; the fourth has no title at all.
        $text = "Country context and main problem\n\nThe country grows slowly.\n\nReforms selected for the programme\n\n"
            . "Reforms considered and left out\n\nNone.";
        $attempt = attempts::submit_template($instance, $cm, (int)$user->id, sections::blocks_of_text($text));
        $drafter = \mod_aidraft\local\drafter::load((int)$attempt->id);
        $this->assertSame(['Reforms selected for the programme'], array_values($drafter->problems()));
        try {
            $drafter->confirm();
            $this->fail('A template without a required section cannot be confirmed');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_requiredmissing', $e->errorcode);
        }
        // The participant uploads another version in the same attempt.
        $drafter->back_to_upload();
        $text = str_replace("programme\n\n", "programme\n\nA roads law.\n\n", $text);
        $again = attempts::submit_template($instance, $cm, (int)$user->id, sections::blocks_of_text($text));
        $this->assertEquals($attempt->id, $again->id);
        $this->assertSame([], \mod_aidraft\local\drafter::load((int)$again->id)->problems());
    }

    public function test_without_titles_the_whole_text_is_used(): void {
        $this->resetAfterTest();
        global $DB;
        $instance = $this->example_instance();
        $user = $this->getDataGenerator()->create_user();
        $cm = get_coursemodule_from_id('aidraft', $instance->cmid);
        $text = "My analysis\n\nThe country grows slowly and invests little.";
        $attempt = attempts::submit_template($instance, $cm, (int)$user->id, sections::blocks_of_text($text));
        $this->assertEquals(1, $attempt->wholetext);
        $answer = $DB->get_record('aidraft_answers', ['attemptid' => $attempt->id], '*', MUST_EXIST);
        $this->assertNull($answer->templatesectionid);
        $this->assertStringContainsString('invests little', $answer->content);
        // Nothing is missing when there are no sections to miss.
        $this->assertSame([], \mod_aidraft\local\drafter::load((int)$attempt->id)->problems());
    }

    public function test_the_empty_template_is_not_an_analysis(): void {
        $this->resetAfterTest();
        $instance = $this->example_instance();
        $user = $this->getDataGenerator()->create_user();
        $cm = get_coursemodule_from_id('aidraft', $instance->cmid);
        $blocks = sections::blocks_of($this->stored('template-blank.docx'));
        $this->expectExceptionMessage(get_string('error_templateempty', 'mod_aidraft'));
        attempts::submit_template($instance, $cm, (int)$user->id, $blocks);
    }

    public function test_title_and_text_on_the_same_line(): void {
        $sections = [(object)['id' => 1, 'title' => 'Context'], (object)['id' => 2, 'title' => 'Reforms']];
        $split = sections::split(['Context: the country grows slowly.', 'Reforms - a roads law.'], $sections);
        $this->assertTrue($split['found']);
        $this->assertSame('the country grows slowly.', $split['sections'][1]['content']);
        $this->assertSame('a roads law.', $split['sections'][2]['content']);
    }

    public function test_structure_is_saved_with_its_sources(): void {
        $this->resetAfterTest();
        $instance = $this->example_instance();
        $template = array_values(structure::template_sections((int)$instance->id));
        $output = array_values(structure::output_sections((int)$instance->id));
        $this->assertCount(5, $template);
        $this->assertEquals(1, $template[0]->required);
        $this->assertEquals(0, $template[2]->required);
        $this->assertSame([(int)$template[2]->id], $output[2]->sources);
        $this->assertSame([1, 3], structure::parse_positions(' 1, 3 ,x, 3'));
    }

    public function test_one_attempt_only(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_aidraft');
        $instance = $generator->create_instance(['course' => $course->id, 'maxattempts' => 1, 'decisionquestions' => 0]);
        $user = $this->getDataGenerator()->create_user();
        helper::use_fake_ai();
        $attempt = $generator->create_attempt(['aidraftid' => $instance->id, 'userid' => $user->id]);
        helper::draft((int)$attempt->id)->accept();
        $this->assertFalse(attempts::can_start($instance, (int)$user->id));
        try {
            $generator->create_attempt(['aidraftid' => $instance->id, 'userid' => $user->id]);
            $this->fail('A second attempt is not allowed');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_noattemptsleft', $e->errorcode);
        }
        helper::reset();
    }
}
