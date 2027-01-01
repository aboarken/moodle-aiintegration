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
 * Plugin and Tool Manager: every installed plugin and what it offers to AI assistants.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_aiintegration\provider\manager;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_aiintegration_providers');

$showall = optional_param('all', 0, PARAM_BOOL);
$rows = [];
foreach (manager::discover() as $entry) {
    $record = $entry->record;
    // Plugins shipped with Moodle are listed only on request or once someone has acted on them.
    if ($entry->standard && !$record && !$showall) {
        continue;
    }
    $settings = manager::tool_settings($record);
    $enabled = count(array_filter($settings, fn($setting) => !empty($setting['enabled'])));
    $status = $record ? $record->status : ($entry->route ? manager::STATUS_PENDING : 'noroute');
    $compatible = null;
    if ($entry->route) {
        $compatible = manager::is_compatible($entry->component, $entry->route);
    }
    $rows[] = [
        'name' => $entry->name,
        'component' => $entry->component,
        'type' => $entry->type,
        'version' => $entry->version,
        'installed' => get_string(
            $entry->pluginenabled ? 'provider:installed_enabled' : 'provider:installed_disabled',
            'local_aiintegration'
        ),
        'route' => $entry->route ? get_string('provider:route_' . $entry->route, 'local_aiintegration') : '',
        'functions' => $entry->functions,
        'status' => get_string('provider:status_' . $status, 'local_aiintegration'),
        'approved' => $status === manager::STATUS_APPROVED,
        'tools' => $record && $settings ? $enabled . ' / ' . count($settings) : '',
        'compatible' => $compatible === null ? '' : get_string($compatible ? 'yes' : 'no'),
        'incompatible' => $compatible === false,
        'lasttest' => $record && $record->lasttest
            ? userdate($record->lasttest, get_string('strftimedatetimeshort', 'langconfig')) . ' – '
                . get_string($record->lasttestok ? 'provider:test_passed' : 'provider:test_failed', 'local_aiintegration')
            : '',
        'haserror' => $record && !empty($record->lasterror),
        'reviewurl' => $entry->route ? (new moodle_url(
            '/local/aiintegration/admin/provider.php',
            ['component' => $entry->component, 'route' => $entry->route]
        ))->out(false) : '',
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('providers', 'local_aiintegration'));
echo $OUTPUT->render_from_template('local_aiintegration/providers', [
    'rows' => $rows,
    'hasrows' => !empty($rows),
    'showall' => $showall,
    'toggleurl' => (new moodle_url('/local/aiintegration/admin/providers.php', ['all' => (int) !$showall]))->out(false),
]);
echo $OUTPUT->footer();
