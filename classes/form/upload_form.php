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
 * Form a participant uploads the filled-in template with.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aidraft\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');
require_once($CFG->dirroot . '/mod/aidraft/lib.php');

/**
 * Upload of the filled-in template.
 */
class upload_form extends \moodleform {
    /**
     * Defines the form.
     */
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id', $this->_customdata['cmid']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'new', empty($this->_customdata['new']) ? 0 : 1);
        $mform->setType('new', PARAM_BOOL);
        $mform->addElement(
            'filemanager',
            'templatefile',
            get_string('upload_file', 'mod_aidraft'),
            null,
            aidraft_submission_options()
        );
        $mform->addRule('templatefile', null, 'required', null, 'client');
        $mform->addHelpButton('templatefile', 'upload_file', 'mod_aidraft');
        $this->add_action_buttons(false, get_string('upload_submit', 'mod_aidraft'));
    }
}
