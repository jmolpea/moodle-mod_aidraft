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
 * Report of an activity for teachers.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use mod_aidraft\local\report;

$id = required_param('id', PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'aidraft');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/aidraft:viewreports', $context);
$instance = $DB->get_record('aidraft', ['id' => $cm->instance], '*', MUST_EXIST);

$url = new moodle_url('/mod/aidraft/report.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(format_string($instance->name) . ': ' . get_string('report', 'mod_aidraft'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$event = \mod_aidraft\event\report_viewed::create(['context' => $context]);
$event->trigger();

$groupid = (int)groups_get_activity_group($cm, true);
$rows = report::rows($instance, $cm, $context, $groupid);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report', 'mod_aidraft'), 3);
groups_print_activity_menu($cm, $url);
echo $OUTPUT->render_from_template('mod_aidraft/report', ['rows' => $rows, 'hasrows' => !empty($rows)]);
echo $OUTPUT->footer();
