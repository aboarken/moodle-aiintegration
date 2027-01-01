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
 * Audit log of everything done through AI assistants, with filters and download.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_aiintegration\form\audit_filter_form;
use local_aiintegration\report\audit_table;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_aiintegration_audit');

$download = optional_param('download', '', PARAM_ALPHA);
$names = ['userid' => PARAM_INT, 'courseid' => PARAM_INT, 'tool' => PARAM_ALPHANUMEXT, 'client' => PARAM_TEXT,
    'status' => PARAM_ALPHA, 'opclass' => PARAM_ALPHA, 'security' => PARAM_BOOL, 'from' => PARAM_INT, 'to' => PARAM_INT,
    'eventtype' => PARAM_ALPHANUMEXT];
$filters = [];
foreach ($names as $name => $type) {
    $value = optional_param($name, null, $type);
    if ($value !== null && $value !== '' && $value !== 0 && $value !== false) {
        $filters[$name] = $value;
    }
}

$pageurl = new moodle_url('/local/aiintegration/admin/audit.php');
$form = new audit_filter_form($pageurl, null, 'get');
if ($data = $form->get_data()) {
    // Submitted through the form: restart from the first page with exactly these filters.
    $filters = [];
    foreach (array_keys($names) as $name) {
        if (!empty($data->$name)) {
            $filters[$name] = $data->$name;
        }
    }
    redirect(new moodle_url($pageurl, $filters));
}
$form->set_data($filters);

$table = new audit_table($filters, new moodle_url($pageurl, $filters));
$table->is_downloading($download, 'ai-integration-audit-' . date('Ymd-His'), get_string('audit', 'local_aiintegration'));
if ($table->is_downloading()) {
    // The download has the same filters, no paging.
    $table->out(0, false);
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('audit', 'local_aiintegration'));
echo html_writer::tag('p', get_string('audit_desc', 'local_aiintegration'));
$form->display();
$table->out(50, false);
echo $OUTPUT->footer();
