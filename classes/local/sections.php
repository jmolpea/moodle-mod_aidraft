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
 * Splits the text of an uploaded template into the sections the teacher configured.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\local;

use mod_aidraft\rag\extractor;

/**
 * Recognises the sections of a filled-in template by their titles.
 *
 * The text is handled as a list of blocks: the paragraphs of a Word file
 * (table cells included) or the lines of a PDF. A block that is the title of a
 * configured section opens that section; what follows belongs to it until the
 * next title. Blocks that are identical to a block of the empty template are
 * its own instructions, not the participant's words, and are left out.
 */
class sections {
    /**
     * The blocks of a stored file.
     *
     * @param \stored_file $file A DOCX or PDF file.
     * @return string[] Blocks in document order; empty when the file has no readable text.
     */
    public static function blocks_of(\stored_file $file): array {
        $text = extractor::from_file($file);
        if (extractor::is_unreadable($text)) {
            return [];
        }
        $extension = \core_text::strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        return self::blocks_of_text($text, $extension !== 'docx');
    }

    /**
     * The blocks of a text.
     *
     * @param string $text Text.
     * @param bool $bylines True to cut on every line break (PDF); false to cut on blank lines (Word paragraphs).
     * @return string[]
     */
    public static function blocks_of_text(string $text, bool $bylines = false): array {
        $parts = preg_split($bylines ? "/\n+/u" : "/\n{2,}/u", $text) ?: [];
        return array_values(array_filter(array_map('trim', $parts), static fn(string $part): bool => $part !== ''));
    }

    /**
     * Reduces a title or a block to what is compared: lower case, no accents,
     * no numbering, no punctuation.
     *
     * @param string $text Text.
     * @return string
     */
    public static function normalise(string $text): string {
        $text = \core_text::strtolower(trim($text));
        $text = strtr($text, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ç' => 'c',
        ]);
        // Numbering such as "1.", "2)", "IV." or "Section 3:" in front of the title.
        $text = preg_replace('/^(?:(?:section|seccion|secao|part|parte)\s+)?(?:\d+|[ivx]+)\s*[.):\-]\s*/u', '', $text) ?? $text;
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? $text;
        return trim($text);
    }

    /**
     * Tells whether a text has nothing a document could be written from.
     *
     * @param string $text Text.
     * @return bool
     */
    public static function is_empty(string $text): bool {
        return preg_match_all('/[\p{L}\p{N}]/u', $text) < 3;
    }

    /**
     * When a block starts with a title followed by a colon or a dash and more
     * text ("Context: the country..."), returns that text.
     *
     * @param string $block Block.
     * @param string $title Title of a section.
     * @return string|null The text after the title, or null when the block is not of that form.
     */
    protected static function inline_content(string $block, string $title): ?string {
        $words = preg_split('/[^\p{L}\p{N}]+/u', trim($title), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (empty($words)) {
            return null;
        }
        $pattern = '/^\W*(?:(?:\d+|[ivx]+)\s*[.):\-]\s*)?' . implode('[^\p{L}\p{N}]+', array_map(
            static fn(string $word): string => preg_quote($word, '/'),
            $words
        )) . '\s*[:\x{2013}\x{2014}-]\s*(\S.*)$/isu';
        return preg_match($pattern, $block, $match) === 1 ? trim($match[1]) : null;
    }

    /**
     * Splits the blocks of a filled-in template into its sections.
     *
     * @param string[] $blocks Blocks of the uploaded file.
     * @param \stdClass[] $templatesections Configured sections (id, title, required), in order.
     * @param string[] $blankblocks Blocks of the empty template, to tell its own text apart.
     * @return array ['found' => bool, whether any title was recognised;
     *                'sections' => [section id => ['found' => bool, 'content' => string]];
     *                'whole' => string, every block that is not template text]
     */
    public static function split(array $blocks, array $templatesections, array $blankblocks = []): array {
        $titles = [];
        $rawtitles = [];
        foreach ($templatesections as $section) {
            $normalised = self::normalise($section->title);
            if ($normalised !== '') {
                $titles[(int)$section->id] = $normalised;
                $rawtitles[(int)$section->id] = (string)$section->title;
            }
        }
        $blank = [];
        foreach ($blankblocks as $block) {
            $blank[self::normalise($block)] = true;
        }

        $result = [];
        foreach ($templatesections as $section) {
            $result[(int)$section->id] = ['found' => false, 'content' => []];
        }
        $whole = [];
        $current = null;
        foreach ($blocks as $block) {
            $normalised = self::normalise($block);
            if ($normalised === '') {
                continue;
            }
            // A block that is exactly a title, of a section not opened yet, opens it.
            $opened = false;
            foreach ($titles as $id => $title) {
                if ($result[$id]['found']) {
                    continue;
                }
                if ($normalised === $title) {
                    $result[$id]['found'] = true;
                    $current = $id;
                    $opened = true;
                    break;
                }
                $inline = self::inline_content($block, $rawtitles[$id]);
                if ($inline !== null) {
                    $result[$id]['found'] = true;
                    $current = $id;
                    $opened = true;
                    if (!isset($blank[$normalised])) {
                        $result[$id]['content'][] = $inline;
                        $whole[] = $block;
                    }
                    break;
                }
            }
            if ($opened) {
                continue;
            }
            if (isset($blank[$normalised])) {
                continue;
            }
            $whole[] = $block;
            if ($current !== null) {
                $result[$current]['content'][] = $block;
            }
        }

        $found = false;
        foreach ($result as $id => $section) {
            $found = $found || $section['found'];
            $content = trim(implode("\n\n", $section['content']));
            $result[$id]['content'] = self::is_empty($content) ? '' : $content;
        }
        return ['found' => $found, 'sections' => $result, 'whole' => trim(implode("\n\n", $whole))];
    }
}
