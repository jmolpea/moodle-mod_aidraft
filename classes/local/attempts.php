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
 * Creates, looks up and deletes attempts, and stores the template a participant uploads.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\local;

/**
 * Attempts of the participants and the template each one is built on.
 */
class attempts {
    /** @var string The participant is still working on the draft. */
    public const STATUS_INPROGRESS = 'inprogress';

    /** @var string The participant accepted a draft: the attempt is closed. */
    public const STATUS_ACCEPTED = 'accepted';

    /** @var string The participant has to upload a template (after rejecting a draft or the recognised sections). */
    public const PHASE_UPLOAD = 'upload';

    /** @var string The participant has to confirm the sections recognised in the template. */
    public const PHASE_CONFIRM = 'confirm';

    /** @var string The AI owes the questions about decisions. */
    public const PHASE_PENDINGQUESTIONS = 'pendingquestions';

    /** @var string The participant has to explain their decisions. */
    public const PHASE_DECISIONS = 'decisions';

    /** @var string The AI owes a draft, or the rest of one. */
    public const PHASE_PENDINGDRAFT = 'pendingdraft';

    /** @var string The participant reads the draft and accepts it, asks for changes or rejects it. */
    public const PHASE_REVIEW = 'review';

    /** @var string A draft was accepted. */
    public const PHASE_ACCEPTED = 'accepted';

    /**
     * The latest attempt of a user in an activity.
     *
     * @param int $instanceid Activity id.
     * @param int $userid User id.
     * @return \stdClass|null
     */
    public static function latest(int $instanceid, int $userid): ?\stdClass {
        global $DB;
        $records = $DB->get_records(
            'aidraft_attempts',
            ['aidraftid' => $instanceid, 'userid' => $userid],
            'attempt DESC',
            '*',
            0,
            1
        );
        return $records ? reset($records) : null;
    }

    /**
     * Tells whether a user may start a new attempt.
     *
     * @param \stdClass $instance Activity record.
     * @param int $userid User id.
     * @return bool
     */
    public static function can_start(\stdClass $instance, int $userid): bool {
        global $DB;
        $params = ['aidraftid' => $instance->id, 'userid' => $userid];
        if ($DB->record_exists('aidraft_attempts', $params + ['status' => self::STATUS_INPROGRESS])) {
            return false;
        }
        if ((int)$instance->maxattempts === 0) {
            return true;
        }
        return $DB->count_records('aidraft_attempts', $params) < (int)$instance->maxattempts;
    }

    /**
     * Language of the document of a new attempt.
     *
     * @param \stdClass $instance Activity record.
     * @return string Language code.
     */
    public static function lang_for(\stdClass $instance): string {
        return $instance->langmode === 'fixed' ? (string)$instance->fixedlang : current_language();
    }

    /**
     * The blocks of the empty template of an activity, used to tell its own
     * text apart from what a participant wrote.
     *
     * @param \context_module $context Module context.
     * @return string[]
     */
    public static function blank_blocks(\context_module $context): array {
        $fs = get_file_storage();
        $blocks = [];
        foreach ($fs->get_area_files($context->id, 'mod_aidraft', 'template', 0, 'filename', false) as $file) {
            $blocks = array_merge($blocks, sections::blocks_of($file));
        }
        return $blocks;
    }

    /**
     * Stores the template a participant uploaded, split into its sections,
     * and leaves the attempt waiting for the participant to confirm them.
     *
     * The first upload starts the attempt. A later upload, after rejecting a
     * draft or the recognised sections, replaces the answers of the same
     * attempt and keeps its versions.
     *
     * @param \stdClass $instance Activity record.
     * @param \stdClass $cm Course module.
     * @param int $userid User id.
     * @param string[] $blocks Blocks of the uploaded file, see sections::blocks_of().
     * @return \stdClass The attempt.
     */
    public static function submit_template(\stdClass $instance, \stdClass $cm, int $userid, array $blocks): \stdClass {
        global $DB;
        $context = \context_module::instance($cm->id);
        $limit = max(1000, (int)(get_config('mod_aidraft', 'maxtemplatechars') ?: 60000));
        $templatesections = structure::template_sections((int)$instance->id);
        $split = sections::split($blocks, $templatesections, self::blank_blocks($context));
        if (sections::is_empty($split['whole'])) {
            throw new \moodle_exception('error_templateempty', 'mod_aidraft');
        }

        $attempt = self::latest((int)$instance->id, $userid);
        $open = $attempt && $attempt->status === self::STATUS_INPROGRESS;
        if ($open && !in_array($attempt->phase, [self::PHASE_UPLOAD, self::PHASE_CONFIRM], true)) {
            throw new \moodle_exception('error_wrongphase', 'mod_aidraft');
        }
        $now = time();
        $transaction = $DB->start_delegated_transaction();
        $started = false;
        if (!$open) {
            if (!self::can_start($instance, $userid)) {
                throw new \moodle_exception('error_noattemptsleft', 'mod_aidraft');
            }
            $attempt = (object)[
                'aidraftid' => $instance->id,
                'userid' => $userid,
                'attempt' => $attempt ? $attempt->attempt + 1 : 1,
                'status' => self::STATUS_INPROGRESS,
                'lang' => self::lang_for($instance),
                'tokensin' => 0,
                'tokensout' => 0,
                'timestarted' => $now,
                'timeaccepted' => 0,
            ];
            $attempt->id = $DB->insert_record('aidraft_attempts', $attempt);
            $started = true;
        }

        $DB->delete_records('aidraft_answers', ['attemptid' => $attempt->id]);
        $flagged = prompt_guard::looks_like_injection($split['whole']);
        if ($split['found']) {
            $order = 0;
            foreach ($templatesections as $section) {
                $part = $split['sections'][(int)$section->id];
                $DB->insert_record('aidraft_answers', (object)[
                    'attemptid' => $attempt->id,
                    'templatesectionid' => $section->id,
                    'title' => $section->title,
                    'content' => \core_text::substr($part['content'], 0, $limit),
                    'found' => $part['found'] ? 1 : 0,
                    'sortorder' => ++$order,
                ]);
            }
        } else {
            // No title was recognised: the whole text is used, and the participant is told.
            $DB->insert_record('aidraft_answers', (object)[
                'attemptid' => $attempt->id,
                'templatesectionid' => null,
                'title' => null,
                'content' => \core_text::substr($split['whole'], 0, $limit),
                'found' => 1,
                'sortorder' => 1,
            ]);
        }
        $attempt->phase = self::PHASE_CONFIRM;
        $attempt->wholetext = $split['found'] ? 0 : 1;
        $attempt->flagged = (!empty($attempt->flagged) || $flagged) ? 1 : 0;
        $attempt->timemodified = $now;
        $DB->update_record('aidraft_attempts', $attempt);
        $transaction->allow_commit();

        if ($started) {
            $event = \mod_aidraft\event\attempt_started::create([
                'objectid' => $attempt->id,
                'context' => $context,
                'relateduserid' => $userid,
            ]);
            $event->trigger();
        }
        return $DB->get_record('aidraft_attempts', ['id' => $attempt->id], '*', MUST_EXIST);
    }

    /**
     * Deletes attempts with everything that hangs from them.
     *
     * @param int[] $attemptids Attempt ids.
     * @param \context_module|null $context Module context, to delete the uploaded files too.
     */
    public static function delete(array $attemptids, ?\context_module $context = null): void {
        global $DB;
        if (empty($attemptids)) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($attemptids, SQL_PARAMS_NAMED);
        $DB->delete_records_select('aidraft_versions', "attemptid $insql", $params);
        $DB->delete_records_select('aidraft_decisions', "attemptid $insql", $params);
        $DB->delete_records_select('aidraft_answers', "attemptid $insql", $params);
        $DB->delete_records_select('aidraft_attempts', "id $insql", $params);
        if ($context !== null) {
            $fs = get_file_storage();
            foreach ($attemptids as $attemptid) {
                $fs->delete_area_files($context->id, 'mod_aidraft', 'submission', $attemptid);
            }
        }
    }
}
