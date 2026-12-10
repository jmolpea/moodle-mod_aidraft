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
 * Writes a draft as a PDF with a watermark on every page.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\export;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/pdflib.php');

/**
 * A PDF made with the TCPDF library that ships with Moodle.
 *
 * TCPDF calls Header() for every page it starts, also for the pages it adds
 * by itself when the text overflows, so the watermark cannot be missing from
 * any of them. The document has no logo and no name of an institution.
 */
class pdf_writer extends \pdf {
    /** @var string Text of the watermark. */
    protected string $watermark = '';

    /**
     * Writes the document.
     *
     * @param array[] $sections Sections of the draft, each with title and text.
     * @param string $watermark Text of the watermark.
     * @return string Content of the PDF file.
     */
    public static function build(array $sections, string $watermark): string {
        $pdf = new self('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->watermark = $watermark;
        // No mark of the tool that wrote the file either.
        $pdf->tcpdflink = false;
        $pdf->SetCreator('');
        $pdf->SetAuthor('');
        $pdf->SetTitle($watermark);
        $pdf->setPrintHeader(true);
        $pdf->setPrintFooter(true);
        $pdf->SetMargins(25, 25, 25);
        $pdf->setHeaderMargin(0);
        $pdf->setFooterMargin(15);
        $pdf->SetAutoPageBreak(true, 25);
        $pdf->AddPage();
        foreach ($sections as $section) {
            if (trim((string)$section['title']) !== '') {
                $pdf->Ln(2);
                $pdf->SetFont('freesans', 'B', 14);
                $pdf->MultiCell(0, 0, trim((string)$section['title']), 0, 'L', false, 1);
                $pdf->Ln(2);
            }
            $pdf->SetFont('freesans', '', 11);
            foreach (preg_split("/\n{2,}/u", trim((string)$section['text'])) ?: [] as $block) {
                $block = trim($block);
                if ($block === '') {
                    continue;
                }
                foreach (explode("\n", $block) as $line) {
                    if (preg_match('/^\s*-\s+(.*)$/u', $line, $match)) {
                        $pdf->MultiCell(6, 0, "\u{2022}", 0, 'R', false, 0);
                        $pdf->MultiCell(0, 0, $match[1], 0, 'L', false, 1);
                    } else {
                        $pdf->MultiCell(0, 0, $line, 0, 'L', false, 1);
                    }
                }
                $pdf->Ln(3);
            }
        }
        return $pdf->Output('', 'S');
    }

    /**
     * Draws the watermark across the page.
     */
    public function Header() { // phpcs:ignore moodle.NamingConventions.ValidFunctionName.LowercaseMethod
        if ($this->watermark === '') {
            return;
        }
        $width = $this->getPageWidth();
        $height = $this->getPageHeight();
        $this->StartTransform();
        $this->SetFont('helvetica', 'B', 110);
        $this->SetTextColor(215, 215, 215);
        $this->Rotate(45, $width / 2, $height / 2);
        $textwidth = $this->GetStringWidth($this->watermark);
        $this->Text(($width - $textwidth) / 2, $height / 2 - 20, $this->watermark);
        $this->StopTransform();
        $this->SetTextColor(0, 0, 0);
    }

    /**
     * Prints the page number.
     */
    public function Footer() { // phpcs:ignore moodle.NamingConventions.ValidFunctionName.LowercaseMethod
        $this->SetFont('freesans', '', 9);
        $this->SetTextColor(90, 90, 90);
        $this->Cell(0, 8, (string)$this->getAliasNumPage(), 0, 0, 'C');
    }
}
