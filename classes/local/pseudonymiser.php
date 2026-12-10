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
 * Replaces personal identifiers with placeholders before a text is sent to the AI.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @copyright  2026 RSMAX Consulting (portions adapted from mod_ailivesession)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\local;

/**
 * Keeps the identity of the participant inside the site.
 *
 * Before a text leaves for the AI provider, the name and the e-mail address
 * of the participant, and any other e-mail address, are replaced by
 * placeholders such as [[P1]] and [[EMAIL2]]. The answer of the model comes
 * back through restore(), which puts the real values where the placeholders
 * are. The provider therefore never receives those values, and the draft the
 * participant reads is complete.
 *
 * It is a best effort on what Moodle knows about the user: a name written in
 * another form (a nickname, a misspelling) cannot be recognised.
 */
class pseudonymiser {
    /** @var string Pattern of an e-mail address. */
    protected const EMAIL = '/[A-Z0-9._%+-]+@[A-Z0-9-]+(?:\.[A-Z0-9-]+)*\.[A-Z]{2,}/iu';

    /** @var bool Whether anything is replaced at all. */
    protected bool $enabled;

    /** @var string[] Names of the participant, longest first. */
    protected array $names = [];

    /** @var string[] Placeholder => real value. */
    protected array $map = [];

    /** @var string[] Kind and lower-case value => placeholder. */
    protected array $seen = [];

    /** @var int[] Placeholders handed out, by kind. */
    protected array $counters = ['P' => 0, 'EMAIL' => 0];

    /**
     * Constructor.
     *
     * @param \stdClass|null $user User whose identity is hidden; null hides e-mail addresses only.
     * @param bool|null $enabled Whether to replace anything; null reads the site setting.
     */
    public function __construct(?\stdClass $user, ?bool $enabled = null) {
        $setting = get_config('mod_aidraft', 'pseudonymise');
        $this->enabled = $enabled ?? ($setting === false || !empty($setting));
        if (!$this->enabled || $user === null) {
            return;
        }
        $first = trim((string)($user->firstname ?? ''));
        $last = trim((string)($user->lastname ?? ''));
        $candidates = [];
        if ($first !== '' && $last !== '') {
            $candidates = [$first . ' ' . $last, $last . ' ' . $first, $last . ', ' . $first];
        }
        foreach (['alternatename', 'username', 'idnumber'] as $field) {
            $candidates[] = trim((string)($user->$field ?? ''));
        }
        // A single surname is hidden when it is long enough not to be an ordinary word.
        if (\core_text::strlen($last) >= 5) {
            $candidates[] = $last;
        }
        $candidates = array_filter(array_unique($candidates), static fn(string $c): bool => \core_text::strlen($c) >= 4);
        // Longest first, so "Ada Lovelace" wins over "Lovelace".
        usort($candidates, static fn(string $a, string $b): int => \core_text::strlen($b) <=> \core_text::strlen($a));
        $this->names = array_values($candidates);
        $email = trim((string)($user->email ?? ''));
        if ($email !== '') {
            $this->placeholder('EMAIL', $email);
        }
    }

    /**
     * The placeholder of a value, created the first time the value is seen.
     *
     * @param string $kind P for a name, EMAIL for an address.
     * @param string $value Real value.
     * @return string
     */
    protected function placeholder(string $kind, string $value): string {
        $key = $kind . '|' . \core_text::strtolower($value);
        if (!isset($this->seen[$key])) {
            $this->counters[$kind]++;
            $placeholder = '[[' . $kind . $this->counters[$kind] . ']]';
            $this->seen[$key] = $placeholder;
            $this->map[$placeholder] = $value;
        }
        return $this->seen[$key];
    }

    /**
     * Replaces the identifiers in a text that is about to leave the site.
     *
     * @param string $text Text.
     * @return string
     */
    public function mask(string $text): string {
        if (!$this->enabled || $text === '') {
            return $text;
        }
        // A text that already contains something shaped like a placeholder must not be restored later as a real value.
        $text = preg_replace('/\[\[((?:P|EMAIL)\d+)\]\]/u', '[ [$1] ]', $text) ?? $text;
        $text = preg_replace_callback(
            self::EMAIL,
            fn(array $match): string => $this->placeholder('EMAIL', $match[0]),
            $text
        ) ?? $text;
        foreach ($this->names as $name) {
            // Whole words only: a surname such as "Sol" must not change "solution".
            $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($name, '/') . '(?![\p{L}\p{N}])/iu';
            $text = preg_replace_callback(
                $pattern,
                fn(array $match): string => $this->placeholder('P', $match[0]),
                $text
            ) ?? $text;
        }
        return $text;
    }

    /**
     * Puts the real values back in a text written by the model.
     *
     * @param string $text Text with placeholders.
     * @return string
     */
    public function restore(string $text): string {
        if (!$this->enabled || empty($this->map)) {
            return $text;
        }
        return strtr($text, $this->map);
    }
}
