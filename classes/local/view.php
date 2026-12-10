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
 * Prepares what the pages of the activity show.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\local;

/**
 * Turns an attempt into the data of the templates. The page and the web
 * services use the same data, so the screen is the same whether the server
 * or the browser renders it.
 */
class view {
    /** @var string[] Steps shown to the participant, in order. */
    protected const STEPS = ['upload', 'confirm', 'decisions', 'review', 'accepted'];

    /**
     * The step of the participant for a phase of the attempt.
     *
     * @param string $phase Phase.
     * @return string One of STEPS.
     */
    protected static function step_of(string $phase): string {
        $map = [
            attempts::PHASE_UPLOAD => 'upload',
            attempts::PHASE_CONFIRM => 'confirm',
            attempts::PHASE_PENDINGQUESTIONS => 'decisions',
            attempts::PHASE_DECISIONS => 'decisions',
            attempts::PHASE_PENDINGDRAFT => 'review',
            attempts::PHASE_REVIEW => 'review',
            attempts::PHASE_ACCEPTED => 'accepted',
        ];
        return $map[$phase] ?? 'upload';
    }

    /**
     * The list of steps, with the current one marked.
     *
     * @param string $phase Phase of the attempt, or upload when there is none.
     * @param bool $hasdecisions Whether the activity asks about decisions.
     * @return array[]
     */
    public static function steps(string $phase, bool $hasdecisions): array {
        $current = self::step_of($phase);
        $names = array_values(array_filter(
            self::STEPS,
            static fn(string $step): bool => $hasdecisions || $step !== 'decisions'
        ));
        $position = array_search($current, $names, true);
        $steps = [];
        foreach ($names as $index => $name) {
            $steps[] = [
                'number' => $index + 1,
                'label' => get_string('step_' . $name, 'mod_aidraft'),
                'current' => $index === $position,
                'done' => $index < $position || $phase === attempts::PHASE_ACCEPTED,
            ];
        }
        return $steps;
    }

    /**
     * A version, ready for the templates.
     *
     * @param \stdClass $version Version record.
     * @param \stdClass|null $base Version it was changed from, to tell whether anything changed.
     * @return array
     */
    public static function version(\stdClass $version, ?\stdClass $base = null): array {
        $sections = [];
        foreach (drafter::sections_of($version) as $index => $section) {
            $sections[] = [
                'number' => $index + 1,
                'title' => $section['title'],
                'text' => $section['text'],
                'haswarnings' => !empty($section['warnings']),
                'warnings' => implode(', ', $section['warnings']),
            ];
        }
        $ischange = $version->origin === drafter::ORIGIN_CHANGE;
        return [
            'id' => (int)$version->id,
            'number' => (int)$version->version,
            'sections' => $sections,
            'request' => (string)$version->request,
            'hasrequest' => trim((string)$version->request) !== '',
            'note' => (string)$version->note,
            'hasnote' => trim((string)$version->note) !== '',
            'nochanges' => $ischange && $base !== null && $base->content === $version->content,
        ];
    }

    /**
     * The row of a version in the history.
     *
     * @param \stdClass $version Version record.
     * @param \stdClass $current Version the participant is looking at.
     * @param bool $canrestore Whether earlier versions can be brought back.
     * @return array
     */
    public static function history_row(\stdClass $version, \stdClass $current, bool $canrestore): array {
        $iscurrent = (int)$version->id === (int)$current->id;
        $origin = get_string('origin_' . $version->origin, 'mod_aidraft', (int)$version->baseversion);
        $request = trim((string)$version->request);
        return [
            'number' => (int)$version->version,
            'label' => get_string('version_n', 'mod_aidraft', (int)$version->version),
            'date' => userdate($version->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
            'origin' => $origin,
            'request' => $request,
            'hasrequest' => $request !== '',
            'note' => (string)$version->note,
            'hasnote' => trim((string)$version->note) !== '',
            'iscurrent' => $iscurrent,
            'isaccepted' => $version->status === drafter::VERSION_ACCEPTED,
            'canrestore' => $canrestore && !$iscurrent,
            'cancompare' => !$iscurrent,
            'docxurl' => self::download_url($version, 'docx'),
            'pdfurl' => self::download_url($version, 'pdf'),
        ];
    }

    /**
     * URL to download a version.
     *
     * @param \stdClass $version Version record.
     * @param string $format docx or pdf.
     * @return string
     */
    public static function download_url(\stdClass $version, string $format): string {
        return (new \moodle_url('/mod/aidraft/download.php', ['version' => $version->id, 'format' => $format]))->out(false);
    }

    /**
     * The sections recognised in the template of an attempt.
     *
     * @param drafter $drafter Attempt.
     * @return array[]
     */
    public static function recognised(drafter $drafter): array {
        $required = [];
        foreach (structure::template_sections((int)$drafter->instance()->id) as $section) {
            $required[(int)$section->id] = !empty($section->required);
        }
        $rows = [];
        foreach ($drafter->answers() as $answer) {
            $whole = $answer->title === null;
            $content = trim((string)$answer->content);
            $isrequired = !$whole && ($required[(int)$answer->templatesectionid] ?? false);
            $found = !empty($answer->found);
            if (!$found) {
                $status = get_string('section_notfound', 'mod_aidraft');
            } else if ($content === '') {
                $status = get_string('section_empty', 'mod_aidraft');
            } else {
                $status = get_string('section_recognised', 'mod_aidraft');
            }
            $rows[] = [
                'title' => $whole ? get_string('section_wholetext', 'mod_aidraft') : (string)$answer->title,
                'required' => $isrequired,
                'content' => $content,
                'hascontent' => $content !== '',
                'ok' => $found && $content !== '',
                'problem' => $isrequired && (!$found || $content === ''),
                'status' => $status,
            ];
        }
        return $rows;
    }

    /**
     * Everything the participant's page shows for an attempt.
     *
     * @param drafter $drafter Attempt.
     * @param string $error Message to show when the last action failed.
     * @return array
     */
    public static function state(drafter $drafter, string $error = ''): array {
        $attempt = $drafter->attempt();
        $instance = $drafter->instance();
        $cm = $drafter->cm();
        $phase = (string)$attempt->phase;
        $hasdecisions = (int)$instance->decisionquestions > 0;

        $state = [
            'attemptid' => (int)$attempt->id,
            'cmid' => (int)$cm->id,
            'phase' => $phase,
            'error' => $error,
            'haserror' => $error !== '',
            'steps' => self::steps($phase, $hasdecisions),
            'isupload' => $phase === attempts::PHASE_UPLOAD,
            'isconfirm' => $phase === attempts::PHASE_CONFIRM,
            'isworking' => $drafter->is_pending(),
            'isdecisions' => $phase === attempts::PHASE_DECISIONS,
            'isreview' => $phase === attempts::PHASE_REVIEW,
            'isaccepted' => $phase === attempts::PHASE_ACCEPTED,
            'watermark' => structure::WATERMARK,
            'workingtext' => '',
            'hasprogress' => false,
            'progressdone' => 0,
            'progresstotal' => 0,
            'progresspercent' => 0,
            'recognised' => [],
            'wholetext' => !empty($attempt->wholetext),
            'problems' => '',
            'hasproblems' => false,
            'questions' => [],
            'hasversion' => false,
            'history' => [],
            'hashistory' => false,
            'canrequest' => false,
            'revisions' => '',
            'maxinput' => drafter::MAX_INPUT_CHARS,
            'docxurl' => '',
            'pdfurl' => '',
            'closingmessage' => trim((string)$instance->closingmessage),
            'nexturl' => '',
            'nextname' => '',
            'newattempturl' => '',
        ];

        if ($state['isconfirm']) {
            $state['recognised'] = self::recognised($drafter);
            $problems = $drafter->problems();
            $state['hasproblems'] = !empty($problems);
            $state['problems'] = implode(', ', $problems);
        }

        if ($state['isworking']) {
            if ($phase === attempts::PHASE_PENDINGQUESTIONS) {
                $state['workingtext'] = get_string('working_questions', 'mod_aidraft');
            } else {
                [$done, $total] = $drafter->progress();
                $state['hasprogress'] = $total > 0;
                $state['progressdone'] = $done;
                $state['progresstotal'] = $total;
                $state['progresspercent'] = $total > 0 ? (int)round(100 * $done / $total) : 0;
                $state['workingtext'] = get_string('working_draft', 'mod_aidraft', (object)[
                    'done' => min($done + 1, max(1, $total)),
                    'total' => $total,
                ]);
            }
        }

        if ($state['isdecisions']) {
            foreach ($drafter->decisions() as $decision) {
                $state['questions'][] = [
                    'number' => (int)$decision->questionnumber,
                    'question' => (string)$decision->question,
                    'explanation' => (string)$decision->explanation,
                ];
            }
        }

        $versions = $drafter->versions();
        if (($state['isreview'] || $state['isaccepted']) && $versions) {
            $bynumber = [];
            foreach ($versions as $version) {
                $bynumber[(int)$version->version] = $version;
            }
            $current = end($versions);
            if ($state['isaccepted'] && $attempt->acceptedversionid) {
                foreach ($versions as $version) {
                    if ((int)$version->id === (int)$attempt->acceptedversionid) {
                        $current = $version;
                    }
                }
            }
            $state['hasversion'] = true;
            $state['version'] = self::version($current, $bynumber[(int)$current->baseversion] ?? null);
            $state['docxurl'] = self::download_url($current, 'docx');
            $state['pdfurl'] = self::download_url($current, 'pdf');
            foreach (array_reverse($versions) as $version) {
                $state['history'][] = self::history_row($version, $current, $state['isreview']);
            }
            $state['hashistory'] = count($versions) > 1;
            if ($state['isreview']) {
                $state['canrequest'] = $drafter->can_request_change();
                $max = (int)$instance->maxrevisions;
                if ($max > 0) {
                    $state['revisions'] = get_string('revisions_left', 'mod_aidraft', (object)[
                        'left' => max(0, $max - $drafter->revisions_used()),
                        'max' => $max,
                    ]);
                }
            }
        }

        if ($state['isaccepted']) {
            $next = self::next_activity($instance, (int)$attempt->userid);
            $state['nexturl'] = $next['url'];
            $state['nextname'] = $next['name'];
            if (attempts::can_start($instance, (int)$attempt->userid)) {
                $state['newattempturl'] = (new \moodle_url('/mod/aidraft/view.php', ['id' => $cm->id, 'new' => 1]))->out(false);
            }
        }
        return $state;
    }

    /**
     * The activity the participant is sent to after accepting a draft.
     *
     * @param \stdClass $instance Activity record.
     * @param int $userid User id.
     * @return string[] ['url' => string, 'name' => string], both empty when there is none the user can open.
     */
    public static function next_activity(\stdClass $instance, int $userid): array {
        $none = ['url' => '', 'name' => ''];
        if (empty($instance->nextcmid)) {
            return $none;
        }
        $cms = get_fast_modinfo($instance->course, $userid)->get_cms();
        $cm = $cms[$instance->nextcmid] ?? null;
        if ($cm === null || !$cm->uservisible || $cm->url === null) {
            return $none;
        }
        return ['url' => $cm->url->out(false), 'name' => $cm->get_formatted_name()];
    }
}
