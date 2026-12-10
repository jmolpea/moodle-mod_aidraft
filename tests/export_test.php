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
 * Tests of the Word and PDF files of a draft.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft;

use mod_aidraft\export\docx_writer;
use mod_aidraft\export\pdf_writer;
use mod_aidraft\local\sections;
use mod_aidraft\local\structure;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/pdflib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\export\docx_writer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aidraft\export\pdf_writer::class)]
/**
 * Tests of the Word and PDF files of a draft.
 *
 * @covers \mod_aidraft\export\docx_writer
 * @covers \mod_aidraft\export\pdf_writer
 */
final class export_test extends \advanced_testcase {
    /**
     * A draft long enough to need several pages.
     *
     * @return array[]
     */
    protected function sections(): array {
        $paragraph = 'The Government of Aurelia & its "partners" <agree> to plan public investment over four years. ';
        return [
            ['title' => 'Purpose of the letter', 'text' => str_repeat($paragraph, 6) . "\n\n" . str_repeat($paragraph, 30)],
            ['title' => 'Programme', 'text' => "The reforms are:\n\n- a fiscal framework law\n- an investment unit\n\n"
                . str_repeat($paragraph, 40)],
            ['title' => 'Risks', 'text' => structure::DEFAULT_PENDING],
        ];
    }

    public function test_word_file_is_a_valid_package_with_the_watermark_in_the_header(): void {
        $this->resetAfterTest();
        $path = docx_writer::build($this->sections(), structure::WATERMARK, 'es');
        $this->assertFileExists($path);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path));
        $parts = [
            '[Content_Types].xml', '_rels/.rels', 'word/document.xml', 'word/styles.xml', 'word/header1.xml',
            'word/footer1.xml', 'word/_rels/document.xml.rels',
        ];
        $xml = [];
        foreach ($parts as $part) {
            $content = $zip->getFromName($part);
            $this->assertNotFalse($content, $part);
            $dom = new \DOMDocument();
            $this->assertTrue($dom->loadXML($content), $part . ' is well-formed XML');
            $xml[$part] = $content;
        }
        $zip->close();

        // The watermark lives in the default header, which Word repeats on every page of the only section.
        $this->assertStringContainsString('string="DRAFT"', $xml['word/header1.xml']);
        $this->assertStringContainsString('rotation:315', $xml['word/header1.xml']);
        $this->assertStringContainsString('<w:headerReference w:type="default" r:id="rId2"/>', $xml['word/document.xml']);
        $this->assertSame(1, substr_count($xml['word/document.xml'], '<w:sectPr>'));
        $this->assertStringNotContainsString('w:titlePg', $xml['word/document.xml']);
        $this->assertStringContainsString('header1.xml', $xml['word/_rels/document.xml.rels']);
        $this->assertStringContainsString('header+xml', $xml['[Content_Types].xml']);

        // The text is there, escaped, with its headings and its list.
        $this->assertStringContainsString('Purpose of the letter', $xml['word/document.xml']);
        $this->assertStringContainsString('Aurelia &amp; its &quot;partners&quot; &lt;agree&gt;', $xml['word/document.xml']);
        $this->assertStringContainsString('an investment unit', $xml['word/document.xml']);
        $this->assertStringContainsString('Information still required', $xml['word/document.xml']);
        $this->assertStringContainsString('<w:lang w:val="es"/>', $xml['word/styles.xml']);

        // No logo, no picture and no name of any institution or person.
        $package = implode('', $xml);
        foreach (['<w:drawing', 'media/', 'Inter-American', 'IDB', 'Moodle', 'dc:creator'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $package);
        }
        unlink($path);
    }

    public function test_word_file_can_be_read_back(): void {
        $this->resetAfterTest();
        $path = docx_writer::build($this->sections(), structure::WATERMARK, 'en');
        $file = get_file_storage()->create_file_from_pathname([
            'contextid' => \context_system::instance()->id, 'component' => 'mod_aidraft', 'filearea' => 'test',
            'itemid' => 1, 'filepath' => '/', 'filename' => 'draft.docx',
        ], $path);
        $blocks = sections::blocks_of($file);
        $this->assertContains('Purpose of the letter', $blocks);
        $this->assertContains('Risks', $blocks);
        // The watermark is not part of the body.
        $this->assertNotContains('DRAFT', $blocks);
        unlink($path);
    }

    public function test_pdf_has_the_watermark_on_every_page(): void {
        $this->resetAfterTest();
        $content = pdf_writer::build($this->sections(), structure::WATERMARK);
        $this->assertStringStartsWith('%PDF-', $content);
        $pages = preg_match_all('/\/Type\s*\/Page\b(?!s)/', $content);
        $this->assertGreaterThan(1, $pages);

        // The page streams are compressed: each one is opened to look for the watermark text.
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $content, $streams);
        $withwatermark = 0;
        foreach ($streams[1] as $stream) {
            $plain = @gzuncompress($stream);
            if ($plain !== false && strpos($plain, '(DRAFT)') !== false) {
                $withwatermark++;
            }
        }
        $this->assertSame($pages, $withwatermark);
        $plain = '';
        foreach ($streams[1] as $stream) {
            $plain .= (string)@gzuncompress($stream);
        }
        foreach (['Inter-American', 'Moodle', 'Powered by'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $content . $plain);
        }
    }
}
