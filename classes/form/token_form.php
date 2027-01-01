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

use local_aiintegration\config;
use local_aiintegration\token\manager;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for generating a personal access token.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class token_form extends \moodleform {
    /**
     * Define the form.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('text', 'name', get_string('tokenname', 'local_aiintegration'), ['maxlength' => 255, 'size' => 40]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', get_string('required'), 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $mform->addHelpButton('name', 'tokenname', 'local_aiintegration');

        $options = [];
        foreach (config::validity_options() as $hours) {
            $options[$hours] = get_string('numhours', 'core', $hours);
        }
        if (config::is_on('allowcustomvalidity')) {
            $options[0] = get_string('customvalidity', 'local_aiintegration');
        }
        $mform->addElement('select', 'validity', get_string('validity', 'local_aiintegration'), $options);
        $mform->setDefault('validity', config::default_validity());

        if (config::is_on('allowcustomvalidity')) {
            $mform->addElement('text', 'customhours', get_string(
                'customhours',
                'local_aiintegration',
                config::get_int('maxvalidity')
            ), ['size' => 5]);
            $mform->setType('customhours', PARAM_INT);
            $mform->hideIf('customhours', 'validity', 'neq', 0);
        }

        $mform->addElement('select', 'scope', get_string('scope', 'local_aiintegration'), [
            manager::SCOPE_READ => get_string('scope_read', 'local_aiintegration'),
            manager::SCOPE_WRITE => get_string('scope_write', 'local_aiintegration'),
        ]);
        $mform->setDefault('scope', manager::SCOPE_READ);
        $mform->addHelpButton('scope', 'scope', 'local_aiintegration');

        $toolsets = [];
        foreach (\local_aiintegration\registry\registry::enabled_toolsets() as $toolset) {
            $toolsets[$toolset] = get_string('toolset_' . $toolset, 'local_aiintegration');
        }
        if ($toolsets) {
            $select = $mform->addElement('select', 'toolsets', get_string('toolsets', 'local_aiintegration'), $toolsets);
            $select->setMultiple(true);
            $mform->addHelpButton('toolsets', 'toolsets', 'local_aiintegration');
            $mform->setAdvanced('toolsets');
        }

        $mform->addElement('text', 'iprestriction', get_string('iprestriction', 'local_aiintegration'), ['size' => 40]);
        $mform->setType('iprestriction', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('iprestriction', 'iprestriction', 'local_aiintegration');
        $mform->setAdvanced('iprestriction');

        $this->add_action_buttons(false, get_string('generatetoken', 'local_aiintegration'));
    }

    /**
     * Validate the submission.
     *
     * @param array $data Submitted values.
     * @param array $files Submitted files.
     * @return array Errors keyed by element name.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        if (trim($data['name'] ?? '') === '') {
            $errors['name'] = get_string('required');
        }
        if (!config::is_validity_allowed(self::hours($data))) {
            $field = empty($data['validity']) ? 'customhours' : 'validity';
            $errors[$field] = get_string('error:invalidvalidity', 'local_aiintegration');
        }
        try {
            manager::normalise_ip_list($data['iprestriction'] ?? '');
        } catch (\moodle_exception $e) {
            $errors['iprestriction'] = $e->getMessage();
        }
        return $errors;
    }

    /**
     * The validity, in hours, a submission asks for.
     *
     * @param array $data Submitted values.
     * @return int
     */
    public static function hours(array $data): int {
        $validity = (int) ($data['validity'] ?? 0);
        return $validity > 0 ? $validity : (int) ($data['customhours'] ?? 0);
    }
}
