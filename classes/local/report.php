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
 * Data of the teacher report.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\local;

/**
 * Lists the participants of an activity with the state of their latest attempt,
 * and decides which participants a teacher may see.
 */
class report {
    /**
     * Tells whether the current user may see the data of a participant.
     *
     * With separate groups, a teacher without access to all groups only sees the
     * members of their own groups. Every page and file of the report asks here.
     *
     * @param \stdClass|\cm_info $cm Course module.
     * @param \context_module $context Module context.
     * @param int $userid Participant.
     * @return bool
     */
    public static function can_see_user($cm, \context_module $context, int $userid): bool {
        global $USER;
        if (groups_get_activity_groupmode($cm) != SEPARATEGROUPS || has_capability('moodle/site:accessallgroups', $context)) {
            return true;
        }
        $mine = groups_get_all_groups($cm->course, $USER->id, $cm->groupingid, 'g.id');
        $theirs = groups_get_all_groups($cm->course, $userid, $cm->groupingid, 'g.id');
        return !empty(array_intersect_key($mine, $theirs));
    }

    /**
     * The state of an attempt, as the report names it.
     *
     * @param \stdClass|null $attempt Attempt record, or null when the participant has none.
     * @param int $versions Complete versions of the draft in the attempt.
     * @return string notstarted, uploaded, inreview or accepted.
     */
    public static function status(?\stdClass $attempt, int $versions): string {
        if ($attempt === null) {
            return 'notstarted';
        }
        if ($attempt->status === attempts::STATUS_ACCEPTED) {
            return 'accepted';
        }
        return $versions > 0 ? 'inreview' : 'uploaded';
    }

    /**
     * Rows of the report: every participant with the state of their latest attempt.
     *
     * @param \stdClass $instance Activity record.
     * @param \stdClass|\cm_info $cm Course module.
     * @param \context_module $context Module context.
     * @param int $groupid Group to show, 0 for all the groups the user may see.
     * @return array Rows for the report template.
     */
    public static function rows(\stdClass $instance, $cm, \context_module $context, int $groupid): array {
        global $DB;
        $userfields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $fields = 'u.id, ' . $userfields;
        $users = get_enrolled_users($context, 'mod/aidraft:submit', $groupid, $fields, 'u.lastname, u.firstname');
        if (empty($users)) {
            return [];
        }
        $viewfullnames = has_capability('moodle/site:viewfullnames', $context);

        [$insql, $params] = $DB->get_in_or_equal(array_keys($users), SQL_PARAMS_NAMED);
        $params['instanceid'] = $instance->id;
        $latest = [];
        $attempts = $DB->get_records_select(
            'aidraft_attempts',
            "aidraftid = :instanceid AND userid $insql",
            $params,
            'attempt ASC'
        );
        foreach ($attempts as $attempt) {
            $latest[$attempt->userid] = $attempt;
        }
        $versions = $DB->get_records_sql_menu(
            "SELECT v.attemptid, COUNT(v.id)
               FROM {aidraft_versions} v
               JOIN {aidraft_attempts} a ON a.id = v.attemptid
              WHERE a.aidraftid = ? AND v.status <> ?
           GROUP BY v.attemptid",
            [$instance->id, drafter::VERSION_GENERATING]
        );

        $rows = [];
        foreach ($users as $user) {
            if (!self::can_see_user($cm, $context, (int)$user->id)) {
                continue;
            }
            $attempt = $latest[$user->id] ?? null;
            $count = $attempt ? (int)($versions[$attempt->id] ?? 0) : 0;
            $date = '';
            if ($attempt) {
                $format = get_string('strftimedatetimeshort', 'langconfig');
                $date = userdate($attempt->timeaccepted ?: $attempt->timemodified, $format);
            }
            $rows[] = [
                'fullname' => fullname($user, $viewfullnames),
                'status' => get_string('status_' . self::status($attempt, $count), 'mod_aidraft'),
                'versions' => $attempt ? $count : '',
                'date' => $date,
                'flagged' => $attempt && !empty($attempt->flagged),
                'attempturl' => $attempt
                    ? (new \moodle_url('/mod/aidraft/attempt.php', ['id' => $attempt->id]))->out(false)
                    : '',
            ];
        }
        return $rows;
    }
}
