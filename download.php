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
 * Downloads a version of a draft as Word or PDF, always with the watermark.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use mod_aidraft\export\docx_writer;
use mod_aidraft\export\pdf_writer;
use mod_aidraft\local\drafter;
use mod_aidraft\local\report;
use mod_aidraft\local\structure;

$versionid = required_param('version', PARAM_INT);
$format = required_param('format', PARAM_ALPHA);

$version = $DB->get_record('aidraft_versions', ['id' => $versionid], '*', MUST_EXIST);
$attempt = $DB->get_record('aidraft_attempts', ['id' => $version->attemptid], '*', MUST_EXIST);
[$course, $cm] = get_course_and_cm_from_instance($attempt->aidraftid, 'aidraft');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/aidraft:view', $context);

// A draft belongs to its participant. Anyone else needs the report capability and, with separate groups, a shared group.
if ((int)$attempt->userid !== (int)$USER->id) {
    require_capability('mod/aidraft:viewreports', $context);
    if (!report::can_see_user($cm, $context, (int)$attempt->userid)) {
        throw new moodle_exception('error_groupaccess', 'mod_aidraft');
    }
}
if ($version->status === drafter::VERSION_GENERATING || !in_array($format, ['docx', 'pdf'], true)) {
    throw new moodle_exception('error_versionnotfound', 'mod_aidraft');
}

$sections = drafter::sections_of($version);
// The file name says nothing about the person, the course or any institution.
$filename = 'draft-v' . (int)$version->version . '.' . $format;

$event = \mod_aidraft\event\draft_downloaded::create([
    'objectid' => $version->id,
    'context' => $context,
    'relateduserid' => $attempt->userid,
    'other' => ['attemptid' => (int)$attempt->id, 'format' => $format],
]);
$event->trigger();
\core\session\manager::write_close();

if ($format === 'docx') {
    $path = docx_writer::build($sections, structure::WATERMARK, (string)$attempt->lang);
    send_temp_file($path, $filename);
}
$content = pdf_writer::build($sections, structure::WATERMARK);
send_file($content, $filename, 0, 0, true, true, 'application/pdf');
