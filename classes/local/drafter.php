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
 * The engine of an attempt: questions about decisions, drafts, change requests, versions and acceptance.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\local;

use mod_aidraft\ai\api_exception;
use mod_aidraft\ai\factory;
use mod_aidraft\rag\retriever;

/**
 * Runs an attempt.
 *
 * The server decides the flow and what a draft may contain; the model only
 * writes text. Three things are therefore guaranteed whatever the model does:
 * an output section whose template sections are empty carries the marker for
 * missing information, a change request cannot alter a section the model did
 * not return, and a paragraph that takes a figure or wording from the example
 * documents never reaches a draft.
 *
 * The AI is always called before anything is written to the database, so a
 * failed call leaves the attempt as it was and can simply be repeated.
 */
class drafter {
    /** @var int Longest explanation or change request, in characters. */
    public const MAX_INPUT_CHARS = 4000;

    /** @var string Version written from the template for the first time. */
    public const ORIGIN_INITIAL = 'initial';

    /** @var string Version that applies a change request. */
    public const ORIGIN_CHANGE = 'change';

    /** @var string Version written from a template uploaded after rejecting a draft. */
    public const ORIGIN_REUPLOAD = 'reupload';

    /** @var string Copy of an earlier version the participant went back to. */
    public const ORIGIN_RESTORE = 'restore';

    /** @var string The version is being written, section by section. */
    public const VERSION_GENERATING = 'generating';

    /** @var string The version is complete. */
    public const VERSION_DRAFT = 'draft';

    /** @var string The participant accepted this version. */
    public const VERSION_ACCEPTED = 'accepted';

    /** @var \stdClass Attempt record. */
    protected \stdClass $attempt;

    /** @var \stdClass Activity record. */
    protected \stdClass $instance;

    /** @var \stdClass Course module record. */
    protected \stdClass $cm;

    /** @var pseudonymiser|null Hides the identity of the participant in what goes to the AI. */
    protected ?pseudonymiser $mask = null;

    /** @var string|null Text of every example fragment, read once per request. */
    protected ?string $exampletext = null;

    /** @var int Tokens of the requests made in this run. */
    protected int $tokensin = 0;

    /** @var int Tokens of the answers received in this run. */
    protected int $tokensout = 0;

    /**
     * Constructor.
     *
     * @param \stdClass $attempt Attempt record.
     * @param \stdClass $instance Activity record.
     * @param \stdClass $cm Course module record.
     */
    public function __construct(\stdClass $attempt, \stdClass $instance, \stdClass $cm) {
        $this->attempt = $attempt;
        $this->instance = $instance;
        $this->cm = $cm;
    }

    /**
     * Loads an attempt.
     *
     * @param int $attemptid Attempt id.
     * @return self
     */
    public static function load(int $attemptid): self {
        global $DB;
        $attempt = $DB->get_record('aidraft_attempts', ['id' => $attemptid], '*', MUST_EXIST);
        $instance = $DB->get_record('aidraft', ['id' => $attempt->aidraftid], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('aidraft', $instance->id, $instance->course, false, MUST_EXIST);
        return new self($attempt, $instance, $cm);
    }

    /**
     * Runs a change to the attempt while no other request can change it.
     *
     * Two tabs, or a double click, must not produce two versions.
     *
     * @param int $attemptid Attempt id.
     * @param callable $work Receives the drafter, freshly loaded, and returns the result.
     * @return mixed What the callable returns.
     */
    public static function locked(int $attemptid, callable $work) {
        $lockfactory = \core\lock\lock_config::get_lock_factory('mod_aidraft');
        $lock = $lockfactory->get_lock('attempt_' . $attemptid, 5);
        if (!$lock) {
            throw new \moodle_exception('error_busy', 'mod_aidraft');
        }
        try {
            return $work(self::load($attemptid));
        } finally {
            $lock->release();
        }
    }

    /**
     * The attempt.
     *
     * @return \stdClass
     */
    public function attempt(): \stdClass {
        return $this->attempt;
    }

    /**
     * The activity.
     *
     * @return \stdClass
     */
    public function instance(): \stdClass {
        return $this->instance;
    }

    /**
     * The course module.
     *
     * @return \stdClass
     */
    public function cm(): \stdClass {
        return $this->cm;
    }

    /**
     * Tells whether the AI owes something.
     *
     * @return bool
     */
    public function is_pending(): bool {
        return in_array($this->attempt->phase, [attempts::PHASE_PENDINGQUESTIONS, attempts::PHASE_PENDINGDRAFT], true);
    }

    /**
     * Stops unless the attempt is in one of the given phases.
     *
     * @param string ...$phases Phases in which the action is allowed.
     */
    protected function require_phase(string ...$phases): void {
        if (!in_array($this->attempt->phase, $phases, true)) {
            throw new \moodle_exception('error_wrongphase', 'mod_aidraft');
        }
    }

    /**
     * Moves the attempt to a phase.
     *
     * @param string $phase New phase.
     * @param array $fields Other fields of the attempt to change.
     */
    protected function set_phase(string $phase, array $fields = []): void {
        global $DB;
        $this->attempt->phase = $phase;
        foreach ($fields as $name => $value) {
            $this->attempt->$name = $value;
        }
        $this->attempt->tokensin += $this->tokensin;
        $this->attempt->tokensout += $this->tokensout;
        $this->tokensin = 0;
        $this->tokensout = 0;
        $this->attempt->timemodified = time();
        $DB->update_record('aidraft_attempts', $this->attempt);
    }

    // The material.

    /**
     * What the participant wrote in the template, by section.
     *
     * @return \stdClass[] Answer records in order.
     */
    public function answers(): array {
        global $DB;
        return array_values($DB->get_records('aidraft_answers', ['attemptid' => $this->attempt->id], 'sortorder, id'));
    }

    /**
     * The questions about decisions, with the explanations given so far.
     *
     * @return \stdClass[] Decision records in order.
     */
    public function decisions(): array {
        global $DB;
        return array_values($DB->get_records('aidraft_decisions', ['attemptid' => $this->attempt->id], 'questionnumber'));
    }

    /**
     * Required sections of the template that are missing or empty.
     *
     * @return string[] Titles.
     */
    public function problems(): array {
        if (!empty($this->attempt->wholetext)) {
            return [];
        }
        $required = [];
        foreach (structure::template_sections((int)$this->instance->id) as $section) {
            $required[(int)$section->id] = !empty($section->required);
        }
        $problems = [];
        foreach ($this->answers() as $answer) {
            $isrequired = $required[(int)$answer->templatesectionid] ?? false;
            if ($isrequired && (empty($answer->found) || trim((string)$answer->content) === '')) {
                $problems[] = (string)$answer->title;
            }
        }
        return $problems;
    }

    /**
     * The versions of the draft that are complete, oldest first.
     *
     * @return \stdClass[] Version records.
     */
    public function versions(): array {
        global $DB;
        $select = 'attemptid = ? AND status <> ?';
        return array_values($DB->get_records_select(
            'aidraft_versions',
            $select,
            [$this->attempt->id, self::VERSION_GENERATING],
            'version'
        ));
    }

    /**
     * The version the participant is looking at: the latest complete one.
     *
     * @return \stdClass|null
     */
    public function current(): ?\stdClass {
        $versions = $this->versions();
        return $versions ? end($versions) : null;
    }

    /**
     * The version that is being written, if any.
     *
     * @return \stdClass|null
     */
    public function generating(): ?\stdClass {
        global $DB;
        $params = ['attemptid' => $this->attempt->id, 'status' => self::VERSION_GENERATING];
        return $DB->get_record('aidraft_versions', $params) ?: null;
    }

    /**
     * The sections of a version.
     *
     * @param \stdClass $version Version record.
     * @return array[] Each with title (string), text (string) and warnings (string[]).
     */
    public static function sections_of(\stdClass $version): array {
        $sections = [];
        foreach ((array)json_decode((string)$version->content, true) as $section) {
            if (is_array($section)) {
                $sections[] = [
                    'title' => (string)($section['title'] ?? ''),
                    'text' => (string)($section['text'] ?? ''),
                    'warnings' => array_values(array_map('strval', (array)($section['warnings'] ?? []))),
                ];
            }
        }
        return $sections;
    }

    /**
     * A version as one plain text, titles included.
     *
     * @param \stdClass $version Version record.
     * @return string
     */
    public static function text_of(\stdClass $version): string {
        $parts = [];
        foreach (self::sections_of($version) as $section) {
            $parts[] = trim($section['title'] . "\n\n" . $section['text']);
        }
        return implode("\n\n", $parts);
    }

    /**
     * Number of change requests made in the attempt.
     *
     * @return int
     */
    public function revisions_used(): int {
        global $DB;
        return $DB->count_records('aidraft_versions', ['attemptid' => $this->attempt->id, 'origin' => self::ORIGIN_CHANGE]);
    }

    /**
     * Tells whether the participant may still ask for changes.
     *
     * @return bool
     */
    public function can_request_change(): bool {
        $max = (int)$this->instance->maxrevisions;
        return $max === 0 || $this->revisions_used() < $max;
    }

    /**
     * The object that hides the identity of the participant in the prompts.
     *
     * @return pseudonymiser
     */
    protected function mask(): pseudonymiser {
        if ($this->mask === null) {
            $user = \core_user::get_user((int)$this->attempt->userid) ?: null;
            $this->mask = new pseudonymiser($user);
        }
        return $this->mask;
    }

    /**
     * The template as it goes into a prompt.
     *
     * @param int[]|null $sectionids Template sections to include; null or empty for all of them.
     * @return string
     */
    protected function template_text(?array $sectionids = null): string {
        $parts = [];
        foreach ($this->answers() as $answer) {
            if ($answer->templatesectionid === null && $answer->title === null) {
                // Whole text: there are no sections to choose from.
                return (string)$answer->content;
            }
            if ($sectionids && !in_array((int)$answer->templatesectionid, $sectionids, true)) {
                continue;
            }
            $content = trim((string)$answer->content);
            $parts[] = '[' . $answer->title . "]\n" . ($content !== '' ? $content : '(The participant left this section empty.)');
        }
        return implode("\n\n", $parts);
    }

    /**
     * The explanations of the participant as they go into a prompt.
     *
     * @return string
     */
    protected function explanations_text(): string {
        $parts = [];
        foreach ($this->decisions() as $decision) {
            if (trim((string)$decision->explanation) !== '') {
                $parts[] = 'Question: ' . $decision->question . "\nExplanation of the participant: " . $decision->explanation;
            }
        }
        return implode("\n\n", $parts);
    }

    /**
     * Everything a figure of the draft may legitimately come from: what the
     * participant wrote and what the teacher configured.
     *
     * @param string $extra Text to add, such as a change request that is not stored yet.
     * @return string
     */
    protected function allowed_text(string $extra = ''): string {
        global $DB;
        $parts = [$extra];
        foreach ($this->answers() as $answer) {
            $parts[] = (string)$answer->title . "\n" . (string)$answer->content;
        }
        foreach ($this->decisions() as $decision) {
            $parts[] = (string)$decision->explanation;
        }
        $requests = $DB->get_fieldset_select(
            'aidraft_versions',
            'request',
            'attemptid = ? AND request IS NOT NULL',
            [$this->attempt->id]
        );
        $parts = array_merge($parts, array_map('strval', $requests));
        foreach (['doctype', 'voice', 'extrarules', 'pendingmarker', 'assumptionmarker'] as $field) {
            $parts[] = (string)($this->instance->$field ?? '');
        }
        foreach (structure::output_sections((int)$this->instance->id) as $section) {
            $parts[] = $section->title . "\n" . $section->guidance;
        }
        return implode("\n", $parts);
    }

    /**
     * The text of every example fragment of the activity.
     *
     * @return string
     */
    protected function example_text(): string {
        global $DB;
        if ($this->exampletext === null) {
            $contents = $DB->get_fieldset_select('aidraft_chunks', 'content', 'aidraftid = ?', [$this->instance->id]);
            $this->exampletext = implode("\n\n", $contents);
        }
        return $this->exampletext;
    }

    /**
     * The examples that go into the prompt of a section: all of them when
     * they fit, otherwise the fragments closest to the section.
     *
     * @param string $query Title of the section and what it must contain.
     * @return string
     */
    protected function examples_for(string $query): string {
        $config = get_config('mod_aidraft');
        $instanceid = (int)$this->instance->id;
        $chunks = retriever::everything($instanceid, max(1000, (int)($config->fullcontextchars ?? 60000)));
        if ($chunks === null) {
            $chunks = retriever::retrieve($instanceid, $query, max(1, (int)($config->retrievek ?? 6)));
        }
        $parts = [];
        foreach ($chunks as $chunk) {
            $parts[] = '[' . $chunk->document . "]\n" . $chunk->content;
        }
        return implode("\n\n", $parts);
    }

    /**
     * Calls the model and counts the tokens.
     *
     * @param string $prompt User message.
     * @param array $options Options of the call.
     * @return \mod_aidraft\ai\result
     */
    protected function ask(string $prompt, array $options = []): \mod_aidraft\ai\result {
        $messages = [
            ['role' => 'system', 'content' => prompts::system($this->instance, (string)$this->attempt->lang)],
            ['role' => 'user', 'content' => $prompt],
        ];
        $model = models::for_instance($this->instance);
        if ($model !== '') {
            $options['model'] = $model;
        }
        $result = factory::chat()->chat($messages, $options, (int)$this->attempt->userid);
        $this->tokensin += $result->tokensin;
        $this->tokensout += $result->tokensout;
        return $result;
    }

    // What the participant does.

    /**
     * The participant confirms the sections recognised in the template.
     */
    public function confirm(): void {
        global $DB;
        $this->require_phase(attempts::PHASE_CONFIRM);
        if ($this->problems()) {
            throw new \moodle_exception('error_requiredmissing', 'mod_aidraft');
        }
        $questions = max(0, min(3, (int)$this->instance->decisionquestions));
        $asked = $DB->record_exists('aidraft_decisions', ['attemptid' => $this->attempt->id]);
        // The decisions are explained once per attempt: a template uploaded again goes straight to the draft.
        $this->set_phase($questions > 0 && !$asked ? attempts::PHASE_PENDINGQUESTIONS : attempts::PHASE_PENDINGDRAFT);
    }

    /**
     * The participant goes back to upload another version of the template:
     * from the confirmation step, or by rejecting a draft.
     */
    public function back_to_upload(): void {
        $this->require_phase(attempts::PHASE_CONFIRM, attempts::PHASE_REVIEW);
        $this->set_phase(attempts::PHASE_UPLOAD);
    }

    /**
     * Stores the explanations of the participant.
     *
     * The explanations are recorded as they are. Nothing judges them.
     *
     * @param string[] $texts Explanation by question number.
     */
    public function submit_explanations(array $texts): void {
        global $DB;
        $this->require_phase(attempts::PHASE_DECISIONS);
        $decisions = $this->decisions();
        $clean = [];
        foreach ($decisions as $decision) {
            $text = trim((string)($texts[(int)$decision->questionnumber] ?? ''));
            if ($text === '') {
                throw new \moodle_exception('error_explanationempty', 'mod_aidraft');
            }
            $clean[$decision->id] = \core_text::substr($text, 0, self::MAX_INPUT_CHARS);
        }
        $now = time();
        $flagged = !empty($this->attempt->flagged);
        foreach ($clean as $id => $text) {
            $DB->update_record('aidraft_decisions', (object)['id' => $id, 'explanation' => $text, 'timeanswered' => $now]);
            $flagged = $flagged || prompt_guard::looks_like_injection($text);
        }
        $this->set_phase(attempts::PHASE_PENDINGDRAFT, ['flagged' => $flagged ? 1 : 0]);
    }

    /**
     * Applies a change request and stores the result as a new version.
     *
     * Only the sections the model returns can change; the others are copied
     * from the current version byte for byte.
     *
     * @param string $request What the participant wants to change.
     * @return \stdClass The new version.
     */
    public function request_change(string $request): \stdClass {
        global $DB;
        $this->require_phase(attempts::PHASE_REVIEW);
        $request = \core_text::substr(trim($request), 0, self::MAX_INPUT_CHARS);
        if ($request === '') {
            throw new \moodle_exception('error_requestempty', 'mod_aidraft');
        }
        if (!$this->can_request_change()) {
            throw new \moodle_exception('error_norevisionsleft', 'mod_aidraft');
        }
        $base = $this->current();
        $sections = self::sections_of($base);
        $suspicious = !empty($this->attempt->flagged) || prompt_guard::looks_like_injection($request);

        $numbered = [];
        foreach ($sections as $index => $section) {
            $numbered[] = '[' . ($index + 1) . '] ' . $section['title'] . "\n" . $section['text'];
        }
        $mask = $this->mask();
        $data = [
            'draft' => $mask->mask(implode("\n\n", $numbered)),
            'template' => $mask->mask($this->template_text()),
            'explanations' => $mask->mask($this->explanations_text()),
            'request' => $mask->mask($request),
            'suspicious' => $suspicious,
        ];
        $allowed = $this->allowed_text($request);
        $examples = $this->example_text();
        $pending = structure::pending_marker($this->instance);

        $answer = $this->changes_from($this->ask(prompts::change($data, $this->instance), ['json' => true]), $sections);
        $badfigures = [];
        $copied = false;
        foreach ($answer['changes'] as $text) {
            $check = draft_guard::examine($text, $allowed, $examples);
            $badfigures = array_merge($badfigures, $check['unverified']);
            $copied = $copied || $check['copied'];
        }
        if ($badfigures || $copied) {
            $data['retry'] = prompts::retry(array_unique($badfigures), $copied);
            $answer = $this->changes_from($this->ask(prompts::change($data, $this->instance), ['json' => true]), $sections);
        }

        foreach ($answer['changes'] as $index => $text) {
            if ($text === $sections[$index]['text']) {
                continue;
            }
            $enforced = draft_guard::enforce($text, $allowed, $examples, $pending);
            $sections[$index]['text'] = $enforced['text'];
            $sections[$index]['warnings'] = $enforced['warnings'];
        }

        $now = time();
        $version = (object)[
            'attemptid' => $this->attempt->id,
            'version' => $this->next_version_number(),
            'origin' => self::ORIGIN_CHANGE,
            'request' => $request,
            'note' => $answer['note'] !== '' ? $answer['note'] : null,
            'baseversion' => $base->version,
            'content' => json_encode($sections, JSON_UNESCAPED_UNICODE),
            'status' => self::VERSION_DRAFT,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $version->id = $DB->insert_record('aidraft_versions', $version);
        $this->set_phase(attempts::PHASE_REVIEW, ['flagged' => $suspicious ? 1 : 0]);
        $this->trigger_generated($version);
        return $version;
    }

    /**
     * Reads the answer to a change request.
     *
     * @param \mod_aidraft\ai\result $result Answer of the model.
     * @param array[] $sections Sections of the current version.
     * @return array ['changes' => [section index => new text], 'note' => string]
     * @throws api_exception When the answer is not the expected JSON.
     */
    protected function changes_from(\mod_aidraft\ai\result $result, array $sections): array {
        $json = $result->json();
        if ($json === null || !is_array($json['changes'] ?? [])) {
            throw new api_exception(200, 'The answer to a change request was not the expected JSON');
        }
        $mask = $this->mask();
        $changes = [];
        foreach (($json['changes'] ?? []) as $change) {
            if (!is_array($change)) {
                continue;
            }
            $index = (int)($change['section'] ?? 0) - 1;
            if (!isset($sections[$index])) {
                continue;
            }
            $text = draft_guard::clean($mask->restore((string)($change['text'] ?? '')), $sections[$index]['title']);
            if ($text !== '') {
                $changes[$index] = $text;
            }
        }
        $note = trim(preg_replace('/\s+/u', ' ', $mask->restore((string)($json['note'] ?? ''))) ?? '');
        return ['changes' => $changes, 'note' => \core_text::substr($note, 0, 500)];
    }

    /**
     * Brings an earlier version back as a new version.
     *
     * @param int $number Number of the version to go back to.
     * @return \stdClass The new version.
     */
    public function restore(int $number): \stdClass {
        global $DB;
        $this->require_phase(attempts::PHASE_REVIEW);
        $current = $this->current();
        $source = null;
        foreach ($this->versions() as $version) {
            if ((int)$version->version === $number) {
                $source = $version;
            }
        }
        if ($source === null || (int)$source->id === (int)$current->id) {
            throw new \moodle_exception('error_versionnotfound', 'mod_aidraft');
        }
        $now = time();
        $version = (object)[
            'attemptid' => $this->attempt->id,
            'version' => $this->next_version_number(),
            'origin' => self::ORIGIN_RESTORE,
            'request' => null,
            'note' => null,
            'baseversion' => $source->version,
            'content' => $source->content,
            'status' => self::VERSION_DRAFT,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $version->id = $DB->insert_record('aidraft_versions', $version);
        $this->set_phase(attempts::PHASE_REVIEW);
        $this->trigger_generated($version);
        return $version;
    }

    /**
     * The participant accepts the current version: it becomes the final
     * draft of the attempt.
     */
    public function accept(): void {
        global $CFG, $DB;
        $this->require_phase(attempts::PHASE_REVIEW);
        $version = $this->current();
        $now = time();
        $transaction = $DB->start_delegated_transaction();
        $DB->update_record('aidraft_versions', (object)[
            'id' => $version->id,
            'status' => self::VERSION_ACCEPTED,
            'timemodified' => $now,
        ]);
        $this->set_phase(attempts::PHASE_ACCEPTED, [
            'status' => attempts::STATUS_ACCEPTED,
            'acceptedversionid' => $version->id,
            'timeaccepted' => $now,
        ]);
        $transaction->allow_commit();

        $context = \context_module::instance($this->cm->id);
        $event = \mod_aidraft\event\draft_accepted::create([
            'objectid' => $version->id,
            'context' => $context,
            'relateduserid' => $this->attempt->userid,
            'other' => ['attemptid' => (int)$this->attempt->id, 'version' => (int)$version->version],
        ]);
        $event->trigger();

        require_once($CFG->libdir . '/completionlib.php');
        $course = get_course($this->instance->course);
        $completion = new \completion_info($course);
        if ($completion->is_enabled($this->cm) && !empty($this->instance->completionaccepted)) {
            $completion->update_state($this->cm, COMPLETION_COMPLETE, (int)$this->attempt->userid);
        }
    }

    // What the AI does.

    /**
     * Does the next piece of work the AI owes: the questions about
     * decisions, or one more section of the draft.
     *
     * A draft is written one section per call, so a long document never
     * depends on a single long answer, and the page can show the progress.
     */
    public function run_pending(): void {
        if ($this->attempt->phase === attempts::PHASE_PENDINGQUESTIONS) {
            $this->write_questions();
        } else if ($this->attempt->phase === attempts::PHASE_PENDINGDRAFT) {
            $this->write_next_section();
        }
    }

    /**
     * Progress of the draft that is being written.
     *
     * @return int[] [sections written, sections in total]
     */
    public function progress(): array {
        $total = count(structure::output_sections((int)$this->instance->id));
        $generating = $this->generating();
        return [$generating ? count(self::sections_of($generating)) : 0, $total];
    }

    /**
     * Asks the model which decisions the participant should explain.
     *
     * A question that is not a neutral question is replaced by a fixed one,
     * so the participant is never judged at this step.
     */
    protected function write_questions(): void {
        global $DB;
        $count = max(1, min(3, (int)$this->instance->decisionquestions));
        $suspicious = !empty($this->attempt->flagged);
        $prompt = prompts::questions($count, $this->mask()->mask($this->template_text()), $suspicious);
        $json = $this->ask($prompt, ['json' => true, 'max_tokens' => 600])->json();

        $questions = [];
        foreach ((array)($json['questions'] ?? []) as $question) {
            $question = is_string($question) ? draft_guard::question($this->mask()->restore($question)) : '';
            if ($question !== '' && !in_array($question, $questions, true)) {
                $questions[] = $question;
            }
        }
        $questions = array_slice($questions, 0, $count);
        foreach ($this->fallback_questions() as $fallback) {
            if (count($questions) >= $count) {
                break;
            }
            if (!in_array($fallback, $questions, true)) {
                $questions[] = $fallback;
            }
        }

        $now = time();
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('aidraft_decisions', ['attemptid' => $this->attempt->id]);
        foreach ($questions as $index => $question) {
            $DB->insert_record('aidraft_decisions', (object)[
                'attemptid' => $this->attempt->id,
                'questionnumber' => $index + 1,
                'question' => $question,
                'explanation' => null,
                'timecreated' => $now,
                'timeanswered' => 0,
            ]);
        }
        $this->set_phase(attempts::PHASE_DECISIONS);
        $transaction->allow_commit();
    }

    /**
     * Fixed, neutral questions used when the model gives none that can be shown.
     *
     * @return string[]
     */
    protected function fallback_questions(): array {
        $strings = get_string_manager();
        $lang = (string)$this->attempt->lang;
        $questions = [];
        foreach ($this->answers() as $answer) {
            if ($answer->title !== null && trim((string)$answer->content) !== '') {
                $questions[] = $strings->get_string('fallbackquestion_section', 'mod_aidraft', $answer->title, $lang);
            }
        }
        $questions[] = $strings->get_string('fallbackquestion_included', 'mod_aidraft', null, $lang);
        $questions[] = $strings->get_string('fallbackquestion_excluded', 'mod_aidraft', null, $lang);
        $questions[] = $strings->get_string('fallbackquestion_priority', 'mod_aidraft', null, $lang);
        return $questions;
    }

    /**
     * Writes the next section of the draft and, after the last one, shows
     * the draft to the participant.
     */
    protected function write_next_section(): void {
        global $DB;
        $outputs = array_values(structure::output_sections((int)$this->instance->id));
        if (empty($outputs)) {
            throw new \moodle_exception('error_nostructure', 'mod_aidraft');
        }
        $generating = $this->generating();
        $sections = $generating ? self::sections_of($generating) : [];
        $index = count($sections);
        if ($index < count($outputs)) {
            $sections[] = $this->write_section($outputs, $index, $sections);
        }
        $complete = count($sections) >= count($outputs);

        $now = time();
        $transaction = $DB->start_delegated_transaction();
        $record = (object)[
            'content' => json_encode($sections, JSON_UNESCAPED_UNICODE),
            'status' => $complete ? self::VERSION_DRAFT : self::VERSION_GENERATING,
            'timemodified' => $now,
        ];
        if ($generating) {
            $record->id = $generating->id;
            $DB->update_record('aidraft_versions', $record);
        } else {
            $previous = $this->current();
            $record->attemptid = $this->attempt->id;
            $record->version = $this->next_version_number();
            $record->origin = $previous ? self::ORIGIN_REUPLOAD : self::ORIGIN_INITIAL;
            $record->baseversion = null;
            $record->timecreated = $now;
            $record->id = $DB->insert_record('aidraft_versions', $record);
        }
        $this->set_phase($complete ? attempts::PHASE_REVIEW : attempts::PHASE_PENDINGDRAFT);
        $transaction->allow_commit();

        if ($complete) {
            $this->trigger_generated($DB->get_record('aidraft_versions', ['id' => $record->id], '*', MUST_EXIST));
        }
    }

    /**
     * Writes one section of the document.
     *
     * @param \stdClass[] $outputs Output sections of the activity, in order.
     * @param int $index Index of the section to write.
     * @param array[] $written Sections written so far.
     * @return array Section: title, text and warnings.
     */
    protected function write_section(array $outputs, int $index, array $written): array {
        $output = $outputs[$index];
        $pending = structure::pending_marker($this->instance);
        $section = ['title' => (string)$output->title, 'text' => $pending, 'warnings' => []];

        // The server, not the model, decides that a section without material is pending.
        if (empty($this->attempt->wholetext) && $output->sources) {
            $hasmaterial = false;
            foreach ($this->answers() as $answer) {
                if (in_array((int)$answer->templatesectionid, $output->sources, true) && trim((string)$answer->content) !== '') {
                    $hasmaterial = true;
                }
            }
            if (!$hasmaterial) {
                return $section;
            }
        }

        $outline = [];
        foreach ($outputs as $position => $other) {
            $outline[] = ($position + 1) . '. ' . $other->title;
        }
        $done = [];
        foreach ($written as $position => $previous) {
            $done[] = '[' . ($position + 1) . '] ' . $previous['title'] . "\n" . $previous['text'];
        }
        $mask = $this->mask();
        $data = [
            'number' => $index + 1,
            'total' => count($outputs),
            'title' => (string)$output->title,
            'guidance' => (string)$output->guidance,
            'outline' => $outline,
            'template' => $mask->mask($this->template_text($output->sources)),
            'explanations' => $mask->mask($this->explanations_text()),
            'examples' => $this->examples_for($output->title . ' ' . $output->guidance),
            'written' => $mask->mask(implode("\n\n", $done)),
            'suspicious' => !empty($this->attempt->flagged),
        ];
        $allowed = $this->allowed_text();
        $examples = $this->example_text();

        $text = $this->section_text($data, (string)$output->title);
        $check = draft_guard::examine($text, $allowed, $examples);
        if ($check['unverified'] || $check['leaks']) {
            $data['retry'] = prompts::retry($check['unverified'], $check['copied']);
            $text = $this->section_text($data, (string)$output->title);
        }
        $enforced = draft_guard::enforce($text, $allowed, $examples, $pending);
        $section['text'] = $enforced['text'];
        $section['warnings'] = $enforced['warnings'];
        return $section;
    }

    /**
     * Asks the model for the text of a section.
     *
     * @param array $data Data of the prompt, see prompts::section().
     * @param string $title Title of the section.
     * @return string
     * @throws api_exception When the model returns nothing usable.
     */
    protected function section_text(array $data, string $title): string {
        $result = $this->ask(prompts::section($data, $this->instance));
        $text = draft_guard::clean($this->mask()->restore($result->text), $title);
        if ($text === '') {
            throw new api_exception(200, 'The model returned an empty section');
        }
        return $text;
    }

    /**
     * Number of the next version of the attempt.
     *
     * @return int
     */
    protected function next_version_number(): int {
        global $DB;
        return 1 + (int)$DB->get_field('aidraft_versions', 'MAX(version)', ['attemptid' => $this->attempt->id]);
    }

    /**
     * Records that a version of the draft is ready.
     *
     * @param \stdClass $version Version record.
     */
    protected function trigger_generated(\stdClass $version): void {
        $event = \mod_aidraft\event\draft_generated::create([
            'objectid' => $version->id,
            'context' => \context_module::instance($this->cm->id),
            'relateduserid' => $this->attempt->userid,
            'other' => [
                'attemptid' => (int)$this->attempt->id,
                'version' => (int)$version->version,
                'origin' => (string)$version->origin,
            ],
        ]);
        $event->trigger();
    }
}
