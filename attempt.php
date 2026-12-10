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
 * An attempt of a participant, as a teacher reads it from the report.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use mod_aidraft\local\drafter;
use mod_aidraft\local\report;
use mod_aidraft\local\structure;
use mod_aidraft\local\view;

$id = required_param('id', PARAM_INT);

$attempt = $DB->get_record('aidraft_attempts', ['id' => $id], '*', MUST_EXIST);
$instance = $DB->get_record('aidraft', ['id' => $attempt->aidraftid], '*', MUST_EXIST);
[$course, $cm] = get_course_and_cm_from_instance($instance->id, 'aidraft');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/aidraft:viewreports', $context);
if (!report::can_see_user($cm, $context, (int)$attempt->userid)) {
    throw new moodle_exception('error_groupaccess', 'mod_aidraft');
}

$PAGE->set_url(new moodle_url('/mod/aidraft/attempt.php', ['id' => $attempt->id]));
$PAGE->set_title(format_string($instance->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$event = \mod_aidraft\event\attempt_viewed::create([
    'objectid' => $attempt->id,
    'context' => $context,
    'relateduserid' => $attempt->userid,
]);
$event->trigger();

$user = core_user::get_user($attempt->userid, '*', MUST_EXIST);
$drafter = new drafter($attempt, $instance, $cm->get_course_module_record());

$fs = get_file_storage();
$files = [];
foreach ($fs->get_area_files($context->id, 'mod_aidraft', 'submission', $attempt->id, 'filename', false) as $file) {
    $fileurl = moodle_url::make_pluginfile_url(
        $context->id,
        'mod_aidraft',
        'submission',
        $attempt->id,
        '/',
        $file->get_filename(),
        true
    );
    $files[] = ['name' => $file->get_filename(), 'url' => $fileurl->out(false)];
}

$decisions = [];
foreach ($drafter->decisions() as $decision) {
    $decisions[] = [
        'number' => (int)$decision->questionnumber,
        'question' => (string)$decision->question,
        'explanation' => (string)$decision->explanation,
    ];
}

$versions = [];
$records = $drafter->versions();
$last = $records ? end($records) : null;
foreach (array_reverse($records) as $version) {
    $row = view::history_row($version, $last, false);
    $row['sections'] = view::version($version)['sections'];
    $row['open'] = $version->status === drafter::VERSION_ACCEPTED || (!$attempt->acceptedversionid && $row['iscurrent']);
    $versions[] = $row;
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_aidraft/attempt', [
    'fullname' => fullname($user, has_capability('moodle/site:viewfullnames', $context)),
    'reporturl' => (new moodle_url('/mod/aidraft/report.php', ['id' => $cm->id]))->out(false),
    'status' => get_string('status_' . report::status($attempt, count($records)), 'mod_aidraft'),
    'attemptnumber' => (int)$attempt->attempt,
    'started' => userdate($attempt->timestarted),
    'accepted' => $attempt->timeaccepted ? userdate($attempt->timeaccepted) : '',
    'flagged' => !empty($attempt->flagged),
    'wholetext' => !empty($attempt->wholetext),
    'files' => $files,
    'recognised' => view::recognised($drafter),
    'hasdecisions' => !empty($decisions),
    'decisions' => $decisions,
    'hasversions' => !empty($versions),
    'watermark' => structure::WATERMARK,
    'versions' => $versions,
]);
echo $OUTPUT->footer();
