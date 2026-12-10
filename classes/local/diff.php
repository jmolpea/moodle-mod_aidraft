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
 * Compares two texts word by word.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\local;

/**
 * A small word diff, to show what changed between two versions of a section.
 */
class diff {
    /** @var int Largest table of comparisons built; beyond it the texts are shown whole. */
    protected const MAX_CELLS = 600000;

    /**
     * Compares two texts.
     *
     * @param string $old Earlier text.
     * @param string $new Later text.
     * @return array[] Segments in reading order, each ['type' => same|removed|added, 'text' => string].
     */
    public static function words(string $old, string $new): array {
        if ($old === $new) {
            return $old === '' ? [] : [['type' => 'same', 'text' => $old]];
        }
        $a = self::tokens($old);
        $b = self::tokens($new);
        $n = count($a);
        $m = count($b);
        if ($n === 0 || $m === 0 || $n * $m > self::MAX_CELLS) {
            return array_values(array_filter([
                $old !== '' ? ['type' => 'removed', 'text' => $old] : null,
                $new !== '' ? ['type' => 'added', 'text' => $new] : null,
            ]));
        }

        // Longest common subsequence, filled from the end.
        $table = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $table[$i][$j] = $a[$i] === $b[$j]
                    ? $table[$i + 1][$j + 1] + 1
                    : max($table[$i + 1][$j], $table[$i][$j + 1]);
            }
        }

        $segments = [];
        $add = static function (string $type, string $text) use (&$segments): void {
            $last = count($segments) - 1;
            if ($last >= 0 && $segments[$last]['type'] === $type) {
                $segments[$last]['text'] .= $text;
            } else {
                $segments[] = ['type' => $type, 'text' => $text];
            }
        };
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $add('same', $a[$i]);
                $i++;
                $j++;
            } else if ($table[$i + 1][$j] >= $table[$i][$j + 1]) {
                $add('removed', $a[$i++]);
            } else {
                $add('added', $b[$j++]);
            }
        }
        while ($i < $n) {
            $add('removed', $a[$i++]);
        }
        while ($j < $m) {
            $add('added', $b[$j++]);
        }
        return $segments;
    }

    /**
     * Cuts a text into words, each with the white space that follows it.
     *
     * @param string $text Text.
     * @return string[]
     */
    protected static function tokens(string $text): array {
        preg_match_all('/\s*\S+\s*/u', $text, $matches);
        return $matches[0];
    }
}
