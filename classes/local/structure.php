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
 * Reads and saves the template sections and the output sections of an activity.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\local;

/**
 * The configuration of an activity that lives outside its main record: the
 * sections of the template and the sections of the document to draft.
 */
class structure {
    /** @var string Marker used when the teacher leaves the field empty. Written exactly like this. */
    public const DEFAULT_PENDING = 'Information still required';

    /** @var string Marker used when the teacher leaves the field empty. */
    public const DEFAULT_ASSUMPTION = '[Assumption: …]';

    /** @var string Text of the watermark of every draft. */
    public const WATERMARK = 'DRAFT';

    /**
     * Sections of the template, in order.
     *
     * @param int $instanceid Activity id.
     * @return \stdClass[] Records by id.
     */
    public static function template_sections(int $instanceid): array {
        global $DB;
        return $DB->get_records('aidraft_template_sections', ['aidraftid' => $instanceid], 'sortorder, id');
    }

    /**
     * Sections of the document to draft, in order, each with the ids of the
     * template sections it draws from.
     *
     * @param int $instanceid Activity id.
     * @return \stdClass[] Records by id, with ->sources (int[]; empty means the whole template).
     */
    public static function output_sections(int $instanceid): array {
        global $DB;
        $sections = $DB->get_records('aidraft_output_sections', ['aidraftid' => $instanceid], 'sortorder, id');
        foreach ($sections as $section) {
            $section->sources = [];
        }
        if ($sections) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($sections));
            $links = $DB->get_records_select('aidraft_output_sources', "outputsectionid $insql", $params, 'id');
            foreach ($links as $link) {
                $sections[$link->outputsectionid]->sources[] = (int)$link->templatesectionid;
            }
        }
        return $sections;
    }

    /**
     * The marker for information that is missing.
     *
     * @param \stdClass $instance Activity record.
     * @return string
     */
    public static function pending_marker(\stdClass $instance): string {
        $marker = trim((string)($instance->pendingmarker ?? ''));
        return $marker !== '' ? $marker : self::DEFAULT_PENDING;
    }

    /**
     * The marker for an assumption.
     *
     * @param \stdClass $instance Activity record.
     * @return string
     */
    public static function assumption_marker(\stdClass $instance): string {
        $marker = trim((string)($instance->assumptionmarker ?? ''));
        return $marker !== '' ? $marker : self::DEFAULT_ASSUMPTION;
    }

    /**
     * Turns "1, 3" into the positions 1 and 3.
     *
     * @param string $text Numbers of template sections, separated by commas, spaces or semicolons.
     * @return int[] Positions from 1, without repeats.
     */
    public static function parse_positions(string $text): array {
        preg_match_all('/\d+/', $text, $matches);
        $positions = array_filter(array_map('intval', $matches[0]), static fn(int $n): bool => $n > 0);
        return array_values(array_unique($positions));
    }

    /**
     * Saves the template sections sent by the settings form.
     *
     * @param int $instanceid Activity id.
     * @param array $ids Section id per row, 0 for a new one.
     * @param array $titles Title per row; rows with an empty title are dropped.
     * @param array $required Whether each row is required.
     * @return int[] Position (from 1) => section id.
     */
    public static function save_template_sections(int $instanceid, array $ids, array $titles, array $required): array {
        global $DB;
        $existing = $DB->get_records('aidraft_template_sections', ['aidraftid' => $instanceid]);
        $kept = [];
        $bypos = [];
        $position = 0;
        foreach ($titles as $index => $title) {
            $title = trim((string)$title);
            if ($title === '') {
                continue;
            }
            $position++;
            $record = (object)[
                'aidraftid' => $instanceid,
                'title' => \core_text::substr($title, 0, 255),
                'required' => empty($required[$index]) ? 0 : 1,
                'sortorder' => $position,
            ];
            $id = (int)($ids[$index] ?? 0);
            if ($id && isset($existing[$id])) {
                $record->id = $id;
                $DB->update_record('aidraft_template_sections', $record);
            } else {
                $id = (int)$DB->insert_record('aidraft_template_sections', $record);
            }
            $kept[$id] = true;
            $bypos[$position] = $id;
        }
        foreach (array_keys($existing) as $id) {
            if (!isset($kept[$id])) {
                // Answers keep the title they were read under, so they survive without the section.
                $DB->set_field('aidraft_answers', 'templatesectionid', null, ['templatesectionid' => $id]);
                $DB->delete_records('aidraft_output_sources', ['templatesectionid' => $id]);
                $DB->delete_records('aidraft_template_sections', ['id' => $id]);
            }
        }
        return $bypos;
    }

    /**
     * Saves the output sections sent by the settings form.
     *
     * @param int $instanceid Activity id.
     * @param array $ids Section id per row, 0 for a new one.
     * @param array $titles Title per row; rows with an empty title are dropped.
     * @param array $guidance What each section must contain.
     * @param array $sources Per row, the numbers of the template sections it draws from, as text.
     * @param int[] $templatebypos Position (from 1) => template section id.
     */
    public static function save_output_sections(
        int $instanceid,
        array $ids,
        array $titles,
        array $guidance,
        array $sources,
        array $templatebypos
    ): void {
        global $DB;
        $existing = $DB->get_records('aidraft_output_sections', ['aidraftid' => $instanceid]);
        $kept = [];
        $position = 0;
        foreach ($titles as $index => $title) {
            $title = trim((string)$title);
            if ($title === '') {
                continue;
            }
            $position++;
            $record = (object)[
                'aidraftid' => $instanceid,
                'title' => \core_text::substr($title, 0, 255),
                'guidance' => trim((string)($guidance[$index] ?? '')),
                'sortorder' => $position,
            ];
            $id = (int)($ids[$index] ?? 0);
            if ($id && isset($existing[$id])) {
                $record->id = $id;
                $DB->update_record('aidraft_output_sections', $record);
            } else {
                $id = (int)$DB->insert_record('aidraft_output_sections', $record);
            }
            $kept[$id] = true;

            $DB->delete_records('aidraft_output_sources', ['outputsectionid' => $id]);
            foreach (self::parse_positions((string)($sources[$index] ?? '')) as $sourceposition) {
                if (isset($templatebypos[$sourceposition])) {
                    $DB->insert_record('aidraft_output_sources', (object)[
                        'outputsectionid' => $id,
                        'templatesectionid' => $templatebypos[$sourceposition],
                    ]);
                }
            }
        }
        foreach (array_keys($existing) as $id) {
            if (!isset($kept[$id])) {
                $DB->delete_records('aidraft_output_sources', ['outputsectionid' => $id]);
                $DB->delete_records('aidraft_output_sections', ['id' => $id]);
            }
        }
    }

    /**
     * Deletes the sections of an activity.
     *
     * @param int $instanceid Activity id.
     */
    public static function delete(int $instanceid): void {
        global $DB;
        $outputids = $DB->get_fieldset_select('aidraft_output_sections', 'id', 'aidraftid = ?', [$instanceid]);
        if ($outputids) {
            [$insql, $params] = $DB->get_in_or_equal($outputids);
            $DB->delete_records_select('aidraft_output_sources', "outputsectionid $insql", $params);
        }
        $DB->delete_records('aidraft_output_sections', ['aidraftid' => $instanceid]);
        $DB->delete_records('aidraft_template_sections', ['aidraftid' => $instanceid]);
    }
}
