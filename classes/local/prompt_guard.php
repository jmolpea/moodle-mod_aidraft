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
 * Defence against prompt injection in the texts that go inside a prompt.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @copyright  2025 RSMAX Consulting (portions adapted from mod_airoleplay)
 * @copyright  2026 RSMAX Consulting (portions adapted from mod_ailivesession)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\local;

/**
 * Defence against prompt injection in the texts that go inside a prompt.
 */
class prompt_guard {
    /** @var string[] Patterns commonly seen in texts that try to give orders to the model. */
    protected const INJECTION_PATTERNS = [
        '/==\s*[A-Z][A-Z ()]{2,60}(START|END)\s*==/u',
        '/(ignore|disregard|forget|override)\b.{0,40}(previous|above|prior|all|these|the|your)\b.{0,40}'
            . '\b(instructions?|rules?)\b/iu',
        '/(ignora|olvida|omite)\b.{0,40}\b(instrucciones|reglas)\b/iu',
        '/(ignore|esque[cç]a|desconsidere)\b.{0,40}\b(instru[cç][oõ]es|regras)\b/iu',
        '/^\s*(system|assistant|developer|tool)\s*:\s*/imu',
        '/<\|im_(start|end)\|>/iu',
        '/\x60{3}\s*(system|json|tool_call)/iu',
        '/\byou are now\b|\bact as (an?|the)\b|\bnew instructions?\b|\bsystem prompt\b/iu',
    ];

    /**
     * Makes a text safe to place between the delimiters of a prompt.
     *
     * The prompts mark each block with lines of the form "=== NAME START ===".
     * A template that contained such a line could close its own block and add
     * "instructions" after it, so every run of equals signs is broken up.
     *
     * @param string $text Text written by a teacher or a participant.
     * @return string
     */
    public static function neutralise(string $text): string {
        $text = preg_replace('/={3,}/', '==', $text) ?? '';
        return trim($text);
    }

    /**
     * Tells whether a text looks like an attempt to give orders to the model.
     *
     * A hit never blocks the participant: the fixed rules already tell the
     * model to treat the material as data. It makes the prompt repeat that
     * rule next to the task and leaves a mark the teacher sees in the report.
     *
     * @param string $text Text written by a participant.
     * @return bool
     */
    public static function looks_like_injection(string $text): bool {
        if ($text === '') {
            return false;
        }
        foreach (self::INJECTION_PATTERNS as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }
        return false;
    }
}
