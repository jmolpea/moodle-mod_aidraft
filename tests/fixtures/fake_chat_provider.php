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
 * Scripted AI provider for the tests of mod_aidraft.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @copyright  2026 RSMAX Consulting (portions adapted from mod_criticalcoach)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_aidraft\ai\api_exception;
use mod_aidraft\ai\chat_provider;
use mod_aidraft\ai\result;
use mod_aidraft\local\prompts;

/**
 * An AI that needs no network.
 *
 * It recognises the task at the end of each prompt and gives a fixed answer
 * of the right shape. PHPUnit tests can queue other answers, or failures, and
 * read the prompts it received. Behat scenarios always talk to this class.
 *
 * Its automatic draft of a section is the text of the participant for that
 * section, unchanged, so nothing in it comes from anywhere else.
 *
 * Two markers in the participant's text change its behaviour, so a Behat
 * scenario can steer it without touching PHP: a text containing [aidown]
 * makes every call fail, and a change request containing [refuse] is answered
 * with a note and no changes. A change request that names "section N" changes
 * that section; otherwise the first one.
 */
class mod_aidraft_fake_chat_provider implements chat_provider {
    /** @var array Answers to give before the automatic ones: strings, or exceptions to throw. */
    public static array $queue = [];

    /** @var array Calls received: ['system' => string, 'user' => string, 'options' => array, 'userid' => int]. */
    public static array $calls = [];

    /**
     * Forgets the queue and the calls.
     */
    public static function reset(): void {
        self::$queue = [];
        self::$calls = [];
    }

    /**
     * The task of each call received, in order.
     *
     * @return string[] One of questions, section, change or unknown per call.
     */
    public static function tasks(): array {
        return array_map(static fn(array $call): string => self::task_of($call['user']), self::$calls);
    }

    /**
     * Every prompt received, system and user parts together.
     *
     * @return string
     */
    public static function everything_sent(): string {
        return implode("\n", array_map(static fn(array $call): string => $call['system'] . "\n" . $call['user'], self::$calls));
    }

    /**
     * Names the task a prompt asks for.
     *
     * @param string $prompt User message of the call.
     * @return string
     */
    protected static function task_of(string $prompt): string {
        $map = [
            prompts::TASK_CHANGE => 'change',
            prompts::TASK_SECTION => 'section',
            prompts::TASK_QUESTIONS => 'questions',
        ];
        foreach ($map as $needle => $task) {
            if (strpos($prompt, $needle) !== false) {
                return $task;
            }
        }
        return 'unknown';
    }

    /**
     * The text between the delimiter lines of a block of a prompt.
     *
     * @param string $prompt User message of the call.
     * @param string $name Name of the block.
     * @return string
     */
    public static function block(string $prompt, string $name): string {
        $pattern = '/=== ' . preg_quote($name, '/') . ' START ===\n(.*?)\n=== ' . preg_quote($name, '/') . ' END ===/s';
        return preg_match($pattern, $prompt, $match) ? $match[1] : '';
    }

    #[\Override]
    public function chat(array $messages, array $options = [], int $userid = 0): result {
        $system = '';
        $user = '';
        foreach ($messages as $message) {
            if ($message['role'] === 'system') {
                $system .= $message['content'];
            } else {
                $user .= $message['content'];
            }
        }
        self::$calls[] = ['system' => $system, 'user' => $user, 'options' => $options, 'userid' => $userid];

        if (!empty(self::$queue)) {
            $next = array_shift(self::$queue);
            if ($next instanceof \Throwable) {
                throw $next;
            }
            return new result((string)$next, 10, 5);
        }
        if (strpos($user, '[aidown]') !== false) {
            throw new api_exception(503, 'The fake AI is down');
        }
        return new result($this->automatic($user), 10, 5);
    }

    /**
     * The fixed answer for a task.
     *
     * @param string $prompt User message of the call.
     * @return string
     */
    protected function automatic(string $prompt): string {
        switch (self::task_of($prompt)) {
            case 'questions':
                preg_match('/' . preg_quote(prompts::TASK_QUESTIONS, '/') . ' (\d+) question/', $prompt, $match);
                $questions = [];
                $fixed = [
                    'Why did you choose what you included in your template?',
                    'What did you leave out of your template, and why?',
                    'Why did you put the parts of your template in that order?',
                ];
                for ($i = 0; $i < max(1, (int)($match[1] ?? 1)); $i++) {
                    $questions[] = $fixed[$i % count($fixed)];
                }
                return json_encode(['questions' => $questions]);
            case 'section':
                // The words of the participant, without the titles of the template sections.
                $template = self::block($prompt, 'PARTICIPANT TEMPLATE');
                $lines = array_filter(
                    explode("\n", $template),
                    static fn(string $line): bool => !preg_match('/^(\[.*\]|\(The participant left.*\))$/', trim($line))
                        && trim($line) !== ''
                );
                return implode("\n\n", $lines);
            case 'change':
                $request = self::block($prompt, 'CHANGE REQUEST');
                if (strpos($request, '[refuse]') !== false) {
                    return json_encode(['changes' => [], 'note' => 'I cannot add information you have not given.']);
                }
                $section = preg_match('/section (\d+)/i', $request, $match) ? (int)$match[1] : 1;
                $text = 'Changed as requested: ' . trim(preg_replace('/\s+/', ' ', $request));
                return json_encode(['changes' => [['section' => $section, 'text' => $text]], 'note' => '']);
        }
        return '';
    }
}
