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

namespace local_aiintegration\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Filter form of the audit log.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class audit_filter_form extends \moodleform {
    /**
     * Define the form.
     */
    protected function definition() {
        $mform = $this->_form;
        $plugin = 'local_aiintegration';

        $mform->addElement('header', 'filterheader', get_string('audit:filter', $plugin));
        $mform->setExpanded('filterheader', false);

        $mform->addElement('text', 'userid', get_string('audit:filter_userid', $plugin), ['size' => 8]);
        $mform->setType('userid', PARAM_INT);
        $mform->addElement('text', 'courseid', get_string('audit:filter_courseid', $plugin), ['size' => 8]);
        $mform->setType('courseid', PARAM_INT);
        $mform->addElement('text', 'tool', get_string('audit:filter_tool', $plugin), ['size' => 30]);
        $mform->setType('tool', PARAM_ALPHANUMEXT);
        $mform->addHelpButton('tool', 'audit:filter_tool', $plugin);
        $mform->addElement('text', 'client', get_string('audit:client', $plugin), ['size' => 30]);
        $mform->setType('client', PARAM_TEXT);

        $any = ['' => get_string('any')];
        $mform->addElement('select', 'status', get_string('audit:status', $plugin), $any + [
            'success' => get_string('auditstatus_success', $plugin),
            'error' => get_string('auditstatus_error', $plugin),
            'denied' => get_string('auditstatus_denied', $plugin),
            'preview' => get_string('auditstatus_preview', $plugin),
        ]);
        $mform->addElement('select', 'opclass', get_string('audit:opclass', $plugin), $any + [
            'read' => get_string('provider:class_read', $plugin),
            'write' => get_string('provider:class_write', $plugin),
            'sensitive' => get_string('provider:class_sensitive', $plugin),
        ]);
        $mform->addElement('advcheckbox', 'security', get_string('audit:filter_security', $plugin));
        $mform->addElement('date_time_selector', 'from', get_string('audit:from', $plugin), ['optional' => true]);
        $mform->addElement('date_time_selector', 'to', get_string('audit:to', $plugin), ['optional' => true]);

        $this->add_action_buttons(false, get_string('audit:filter_apply', $plugin));
    }
}
