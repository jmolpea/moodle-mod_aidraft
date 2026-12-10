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
 * Writes a draft as a Word document with a watermark on every page.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\export;

/**
 * Builds a DOCX file (Office Open XML) with ZipArchive and no library.
 *
 * The document holds the sections of the draft and nothing else: no logo, no
 * name of an institution, no author in its properties. The watermark is a
 * WordArt shape in the page header, which Word and LibreOffice repeat on
 * every page.
 */
class docx_writer {
    /** @var string Namespace declarations shared by the parts of the document. */
    protected const NAMESPACES = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
        . 'xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office" '
        . 'xmlns:w10="urn:schemas-microsoft-com:office:word"';

    /**
     * Writes the document to a temporary file.
     *
     * @param array[] $sections Sections of the draft, each with title and text.
     * @param string $watermark Text of the watermark.
     * @param string $lang Language code of the document, such as en or pt_br.
     * @return string Path of the file. The caller deletes it.
     */
    public static function build(array $sections, string $watermark, string $lang = 'en'): string {
        $path = make_request_directory() . '/draft.docx';
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \moodle_exception('error_export', 'mod_aidraft');
        }
        $zip->addFromString('[Content_Types].xml', self::content_types());
        $zip->addFromString('_rels/.rels', self::root_relationships());
        $zip->addFromString('word/document.xml', self::document($sections));
        $zip->addFromString('word/styles.xml', self::styles($lang));
        $zip->addFromString('word/header1.xml', self::header($watermark));
        $zip->addFromString('word/footer1.xml', self::footer());
        $zip->addFromString('word/_rels/document.xml.rels', self::document_relationships());
        $zip->close();
        return $path;
    }

    /**
     * Escapes a text for XML, dropping the characters XML 1.0 does not allow.
     *
     * @param string $text Text.
     * @return string
     */
    protected static function xml(string $text): string {
        $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text) ?? '';
        return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * A paragraph.
     *
     * @param string $text Text; line breaks inside it are kept.
     * @param string $style Paragraph style id, or an empty string for the default.
     * @return string
     */
    protected static function paragraph(string $text, string $style = ''): string {
        $runs = [];
        foreach (explode("\n", $text) as $index => $line) {
            $break = $index > 0 ? '<w:br/>' : '';
            $runs[] = '<w:r>' . $break . '<w:t xml:space="preserve">' . self::xml($line) . '</w:t></w:r>';
        }
        $properties = $style !== '' ? '<w:pPr><w:pStyle w:val="' . $style . '"/></w:pPr>' : '';
        return '<w:p>' . $properties . implode('', $runs) . '</w:p>';
    }

    /**
     * The body of the document.
     *
     * @param array[] $sections Sections of the draft.
     * @return string
     */
    protected static function document(array $sections): string {
        $body = '';
        foreach ($sections as $section) {
            if (trim((string)$section['title']) !== '') {
                $body .= self::paragraph(trim((string)$section['title']), 'Heading1');
            }
            foreach (preg_split("/\n{2,}/u", trim((string)$section['text'])) ?: [] as $block) {
                $block = trim($block);
                if ($block === '') {
                    continue;
                }
                // A block whose lines all start with "- " is a list.
                $lines = explode("\n", $block);
                $bullets = array_filter($lines, static fn(string $l): bool => preg_match('/^\s*-\s+/', $l) === 1);
                $islist = count($bullets) === count($lines);
                if ($islist) {
                    foreach ($lines as $line) {
                        $body .= self::paragraph("\u{2022}\t" . trim(preg_replace('/^\s*-\s+/', '', $line) ?? ''), 'ListItem');
                    }
                } else {
                    $body .= self::paragraph($block);
                }
            }
        }
        $page = '<w:sectPr><w:headerReference w:type="default" r:id="rId2"/><w:footerReference w:type="default" r:id="rId3"/>'
            . '<w:pgSz w:w="11906" w:h="16838"/>'
            . '<w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440" w:header="708" w:footer="708" w:gutter="0"/>'
            . '</w:sectPr>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<w:document ' . self::NAMESPACES . '><w:body>' . $body . $page . '</w:body></w:document>';
    }

    /**
     * The header, which carries the watermark.
     *
     * @param string $watermark Text of the watermark.
     * @return string
     */
    protected static function header(string $watermark): string {
        $text = self::xml($watermark);
        $shapetype = '<v:shapetype id="_x0000_t136" coordsize="21600,21600" o:spt="136" adj="10800" '
            . 'path="m@7,l@8,m@5,21600l@6,21600e"><v:formulas><v:f eqn="sum #0 0 10800"/><v:f eqn="prod #0 2 1"/>'
            . '<v:f eqn="sum 21600 0 @1"/><v:f eqn="sum 0 0 @2"/><v:f eqn="sum 21600 0 @3"/><v:f eqn="if @0 @3 0"/>'
            . '<v:f eqn="if @0 21600 @1"/><v:f eqn="if @0 0 @2"/><v:f eqn="if @0 @4 21600"/><v:f eqn="mid @5 @6"/>'
            . '<v:f eqn="mid @8 @5"/><v:f eqn="mid @7 @8"/><v:f eqn="mid @6 @7"/><v:f eqn="sum @6 0 @5"/></v:formulas>'
            . '<v:path textpathok="t" o:connecttype="custom" o:connectlocs="@9,0;@10,10800;@11,21600;@12,10800" '
            . 'o:connectangles="270,180,90,0"/><v:textpath on="t" fitshape="t"/>'
            . '<v:handles><v:h position="#0,bottomRight" xrange="6629,14971"/></v:handles>'
            . '<o:lock v:ext="edit" text="t" shapetype="t"/></v:shapetype>';
        $shape = '<v:shape id="PowerPlusWaterMarkObject1" o:spid="_x0000_s2049" type="#_x0000_t136" '
            . 'style="position:absolute;margin-left:0;margin-top:0;width:440pt;height:150pt;rotation:315;z-index:-251658752;'
            . 'mso-position-horizontal:center;mso-position-horizontal-relative:margin;'
            . 'mso-position-vertical:center;mso-position-vertical-relative:margin" '
            . 'o:allowincell="f" fillcolor="silver" stroked="f"><v:fill opacity=".5"/>'
            . '<v:textpath style="font-family:&quot;Arial&quot;;font-size:1pt;font-weight:bold" string="' . $text . '"/>'
            . '<w10:wrap anchorx="margin" anchory="margin"/></v:shape>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<w:hdr ' . self::NAMESPACES . '><w:p><w:pPr><w:pStyle w:val="Header"/></w:pPr>'
            . '<w:r><w:rPr><w:noProof/></w:rPr><w:pict>' . $shapetype . $shape . '</w:pict></w:r></w:p></w:hdr>';
    }

    /**
     * The footer: the page number.
     *
     * @return string
     */
    protected static function footer(): string {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<w:ftr ' . self::NAMESPACES . '><w:p><w:pPr><w:pStyle w:val="Footer"/><w:jc w:val="center"/></w:pPr>'
            . '<w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText xml:space="preserve"> PAGE </w:instrText></w:r>'
            . '<w:r><w:fldChar w:fldCharType="separate"/></w:r><w:r><w:t>1</w:t></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r>'
            . '</w:p></w:ftr>';
    }

    /**
     * The styles of the document.
     *
     * @param string $lang Language code of the document.
     * @return string
     */
    protected static function styles(string $lang): string {
        $parts = explode('_', preg_replace('/[^a-z_]/', '', \core_text::strtolower($lang)) ?? 'en');
        $tag = $parts[0] !== '' ? $parts[0] : 'en';
        if (isset($parts[1]) && strlen($parts[1]) === 2) {
            $tag .= '-' . strtoupper($parts[1]);
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<w:styles ' . self::NAMESPACES . '><w:docDefaults><w:rPrDefault><w:rPr>'
            . '<w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:eastAsia="Calibri" w:cs="Calibri"/>'
            . '<w:sz w:val="22"/><w:szCs w:val="22"/><w:lang w:val="' . $tag . '"/></w:rPr></w:rPrDefault>'
            . '<w:pPrDefault><w:pPr><w:spacing w:after="160" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault>'
            . '</w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/>'
            . '<w:next w:val="Normal"/><w:qFormat/><w:pPr><w:keepNext/><w:spacing w:before="360" w:after="120"/>'
            . '<w:outlineLvl w:val="0"/></w:pPr><w:rPr><w:b/><w:bCs/><w:sz w:val="28"/><w:szCs w:val="28"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="ListItem"><w:name w:val="List Paragraph"/><w:basedOn w:val="Normal"/>'
            . '<w:qFormat/><w:pPr><w:tabs><w:tab w:val="left" w:pos="720"/></w:tabs><w:spacing w:after="60"/>'
            . '<w:ind w:left="720" w:hanging="360"/></w:pPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Header"><w:name w:val="header"/><w:basedOn w:val="Normal"/></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Footer"><w:name w:val="footer"/><w:basedOn w:val="Normal"/></w:style>'
            . '</w:styles>';
    }

    /**
     * The content types of the package.
     *
     * @return string
     */
    protected static function content_types(): string {
        $base = 'application/vnd.openxmlformats-officedocument.wordprocessingml.';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="' . $base . 'document.main+xml"/>'
            . '<Override PartName="/word/styles.xml" ContentType="' . $base . 'styles+xml"/>'
            . '<Override PartName="/word/header1.xml" ContentType="' . $base . 'header+xml"/>'
            . '<Override PartName="/word/footer1.xml" ContentType="' . $base . 'footer+xml"/>'
            . '</Types>';
    }

    /**
     * The relationships of the package.
     *
     * @return string
     */
    protected static function root_relationships(): string {
        $type = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . $type . '" Target="word/document.xml"/></Relationships>';
    }

    /**
     * The relationships of the document: styles, header and footer.
     *
     * @return string
     */
    protected static function document_relationships(): string {
        $base = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . $base . 'styles" Target="styles.xml"/>'
            . '<Relationship Id="rId2" Type="' . $base . 'header" Target="header1.xml"/>'
            . '<Relationship Id="rId3" Type="' . $base . 'footer" Target="footer1.xml"/>'
            . '</Relationships>';
    }
}
