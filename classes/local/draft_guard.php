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
 * Checks what the model writes before it becomes part of a draft.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\local;

/**
 * Second line of defence behind the fixed rules of the prompt.
 *
 * It looks at two things a model can get wrong and a program can see:
 * figures that the participant never gave, and wording lifted from the
 * example documents. It cannot see an invented fact that has no figure in
 * it, so the participant still reads and accepts every draft.
 */
class draft_guard {
    /** @var int Words in a row that count as wording copied from an example. */
    protected const COPIED_WORDS = 8;

    /**
     * Removes the wrapping a model sometimes adds around a section.
     *
     * @param string $text Answer of the model.
     * @param string $title Title of the section, dropped when the answer repeats it as its first line.
     * @return string
     */
    public static function clean(string $text, string $title = ''): string {
        $text = preg_replace("/\r\n?/u", "\n", $text) ?? '';
        $text = preg_replace('/^\s*\x60{3}[a-z]*\s*\n|\n\x60{3}\s*$/iu', '', $text) ?? $text;
        $lines = explode("\n", trim($text));
        if ($title !== '' && $lines) {
            $first = trim(preg_replace('/^[#*\s]+|[*:\s]+$/u', '', $lines[0]) ?? '');
            if ($first !== '' && sections::normalise($first) === sections::normalise($title)) {
                array_shift($lines);
            }
        }
        foreach ($lines as $index => $line) {
            // Markdown headings and emphasis become plain text; "* item" becomes "- item".
            $line = preg_replace('/^\s{0,3}#{1,6}\s+/u', '', $line) ?? $line;
            $line = preg_replace('/^\s*[*\x{2022}]\s+/u', '- ', $line) ?? $line;
            $line = preg_replace('/\*\*(.+?)\*\*/u', '$1', $line) ?? $line;
            $lines[$index] = rtrim($line);
        }
        $text = implode("\n", $lines);
        $text = preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text;
        return trim($text);
    }

    /**
     * The figures of a text: every number of two or more digits.
     *
     * Separators are dropped, so "1,500" and "1.500" are one figure. One-digit
     * numbers are left out: they are list numbers far more often than data.
     *
     * @param string $text Text.
     * @return string[] Digits only => the figure as written the first time.
     */
    public static function figures(string $text): array {
        $figures = [];
        if (preg_match_all('/\d(?:[\d.,]*\d)?/u', $text, $matches)) {
            foreach ($matches[0] as $match) {
                $digits = preg_replace('/\D/', '', $match) ?? '';
                if (strlen($digits) >= 2 && !isset($figures[$digits])) {
                    $figures[$digits] = $match;
                }
            }
        }
        return $figures;
    }

    /**
     * Figures of a draft text that the participant's material does not contain.
     *
     * @param string $text Text written by the model.
     * @param string $allowed Everything the figures may come from: template, explanations, requests and settings.
     * @return string[] Digits only => figure as written.
     */
    public static function unverified_figures(string $text, string $allowed): array {
        return array_diff_key(self::figures($text), self::figures($allowed));
    }

    /**
     * Lower-case words of a text.
     *
     * @param string $text Text.
     * @return string[]
     */
    protected static function words(string $text): array {
        return preg_split('/[^\p{L}\p{N}]+/u', \core_text::strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * Tells whether a paragraph repeats a run of words of the examples that
     * the participant did not write.
     *
     * @param string $paragraph Paragraph written by the model.
     * @param string $examples Text of the example documents, words joined by single spaces (see flatten()).
     * @param string $allowed The participant's material and the settings, flattened the same way.
     * @return bool
     */
    protected static function copies(string $paragraph, string $examples, string $allowed): bool {
        $words = self::words($paragraph);
        for ($i = 0; $i + self::COPIED_WORDS <= count($words); $i++) {
            $run = ' ' . implode(' ', array_slice($words, $i, self::COPIED_WORDS)) . ' ';
            if (strpos($examples, $run) !== false && strpos($allowed, $run) === false) {
                return true;
            }
        }
        return false;
    }

    /**
     * A text as a line of lower-case words between single spaces, to search runs of words in.
     *
     * @param string $text Text.
     * @return string
     */
    public static function flatten(string $text): string {
        return ' ' . implode(' ', self::words($text)) . ' ';
    }

    /**
     * Examines a section written by the model.
     *
     * @param string $text Text of the section.
     * @param string $allowed The participant's material and the settings.
     * @param string $examples Text of the example documents; empty when there are none.
     * @return array ['unverified' => string[] figures not given by the participant, as written;
     *                'leaks' => int[] indexes of the paragraphs that take a figure or wording from the examples;
     *                'copied' => bool whether any paragraph copies wording]
     */
    public static function examine(string $text, string $allowed, string $examples): array {
        $unverified = self::unverified_figures($text, $allowed);
        $leaks = [];
        $copied = false;
        if (trim($examples) !== '') {
            $examplefigures = self::figures($examples);
            $flatexamples = self::flatten($examples);
            $flatallowed = self::flatten($allowed);
            foreach (self::paragraphs($text) as $index => $paragraph) {
                $fromexample = array_intersect_key(self::unverified_figures($paragraph, $allowed), $examplefigures);
                $copies = self::copies($paragraph, $flatexamples, $flatallowed);
                $copied = $copied || $copies;
                if ($fromexample || $copies) {
                    $leaks[] = $index;
                }
            }
        }
        return ['unverified' => array_values($unverified), 'leaks' => $leaks, 'copied' => $copied];
    }

    /**
     * Paragraphs of a text.
     *
     * @param string $text Text.
     * @return string[]
     */
    public static function paragraphs(string $text): array {
        return array_values(array_filter(
            array_map('trim', preg_split("/\n{2,}/u", $text) ?: []),
            static fn(string $paragraph): bool => $paragraph !== ''
        ));
    }

    /**
     * Applies the last resort to a section that still breaks the rules after
     * the second try.
     *
     * A paragraph that takes a figure or wording from the examples is replaced
     * by the marker for missing information: nothing of an example may reach
     * a draft. Other figures the participant did not give stay in the text
     * and are returned as warnings, which the participant and the teacher see.
     *
     * @param string $text Text of the section.
     * @param string $allowed The participant's material and the settings.
     * @param string $examples Text of the example documents.
     * @param string $pending Marker for missing information.
     * @return array ['text' => string, 'warnings' => string[] figures to check]
     */
    public static function enforce(string $text, string $allowed, string $examples, string $pending): array {
        $result = self::examine($text, $allowed, $examples);
        if ($result['leaks']) {
            $paragraphs = self::paragraphs($text);
            foreach ($result['leaks'] as $index) {
                $paragraphs[$index] = $pending;
            }
            // Two markers in a row say nothing more than one.
            $kept = [];
            foreach ($paragraphs as $paragraph) {
                if ($paragraph !== $pending || end($kept) !== $pending) {
                    $kept[] = $paragraph;
                }
            }
            $text = implode("\n\n", $kept);
        }
        return ['text' => $text, 'warnings' => array_values(self::unverified_figures($text, $allowed))];
    }

    /**
     * Keeps a question about a decision only when it is a neutral question.
     *
     * @param string $question Question written by the model.
     * @return string The question, or an empty string when it must not be shown.
     */
    public static function question(string $question): string {
        $question = trim(preg_replace('/\s+/u', ' ', self::clean($question)) ?? '');
        $length = \core_text::strlen($question);
        if ($length < 10 || $length > 500 || !preg_match('/[?\x{FF1F}]\s*$/u', $question)) {
            return '';
        }
        $judgement = '/\b(grade|score|mark|marks|points?|rubric|weak|poor|wrong|incorrect|mistake|flaw|should have|'
            . 'better to|you failed|nota|calificaci[oó]n|puntuaci[oó]n|d[eé]bil|err[oó]ne[oa]|incorrect[oa]|'
            . 'deber[ií]as?|pontua[cç][aã]o|fraco|errad[oa]|deveria)\b/iu';
        return preg_match($judgement, $question) ? '' : $question;
    }
}
