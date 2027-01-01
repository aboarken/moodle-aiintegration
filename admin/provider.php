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
 * Plugin and Tool Manager: review, approve and test the tools of one plugin.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_aiintegration\provider\manager;
use local_aiintegration\registry\tool;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$component = required_param('component', PARAM_COMPONENT);
$route = required_param('route', PARAM_ALPHA);

admin_externalpage_setup('local_aiintegration_providers');
$listurl = new moodle_url('/local/aiintegration/admin/providers.php');
$url = new moodle_url('/local/aiintegration/admin/provider.php', ['component' => $component, 'route' => $route]);
$PAGE->set_url($url);
$PAGE->navbar->add($component);

$plugin = manager::plugin_info($component);
if (!$plugin || !in_array($route, [manager::ROUTE_BRIDGE, manager::ROUTE_ADAPTER], true)) {
    throw new moodle_exception('error:providernotfound', 'local_aiintegration');
}

$loaderror = null;
$tools = [];
try {
    $tools = manager::provider_tools($component, $route);
} catch (Throwable $e) {
    $loaderror = $e->getMessage();
}

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '') {
    require_sesskey();
    $done = 'provider:saved';
    if ($action === 'approve') {
        $enabled = array_keys(array_filter(optional_param_array('enabled', [], PARAM_BOOL)));
        $sensitive = array_keys(array_filter(optional_param_array('sensitive', [], PARAM_BOOL)));
        try {
            manager::approve($component, $route, $enabled, $sensitive, optional_param('requiredcapability', '', PARAM_CAPABILITY));
        } catch (moodle_exception $e) {
            redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
    } else if ($action === 'reject') {
        manager::set_status($component, $route, manager::STATUS_REJECTED);
    } else if ($action === 'disable') {
        manager::set_status($component, $route, manager::STATUS_DISABLED);
    } else if ($action === 'test') {
        [$ok] = manager::self_test($component, $route);
        $done = $ok ? 'provider:test_passed' : 'provider:test_failed';
    }
    redirect(
        $url,
        get_string($done, 'local_aiintegration'),
        null,
        $done === 'provider:test_failed' ? \core\output\notification::NOTIFY_ERROR : \core\output\notification::NOTIFY_SUCCESS
    );
}

$record = manager::get($component, $route);
$settings = manager::tool_settings($record);
$status = $record ? $record->status : manager::STATUS_PENDING;
$rows = [];
foreach ($tools as $name => $tool) {
    $setting = $settings[$name] ?? null;
    $changed = $setting && $setting['hash'] !== manager::definition_hash($tool);
    $class = $tool->operation_class();
    $rows[] = [
        'name' => $name,
        'title' => $tool->title(),
        'description' => $tool->description(),
        'class' => get_string('provider:class_' . $class, 'local_aiintegration'),
        'iswrite' => $class !== tool::OP_READ,
        'issensitive' => $class === tool::OP_SENSITIVE,
        // Unreviewed tools: read tools start ticked, tools that change data start unticked.
        'enabled' => $setting ? !empty($setting['enabled']) && !$changed : $class === tool::OP_READ,
        'sensitive' => $setting ? !empty($setting['sensitive']) : false,
        'changed' => $changed,
        'isnew' => $record && $settings && !$setting,
        'schema' => json_encode($tool->input_schema(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->heading($plugin->displayname . ' (' . $component . ')');
echo $OUTPUT->render_from_template('local_aiintegration/provider', [
    'action' => $url->out(false),
    'listurl' => $listurl->out(false),
    'sesskey' => sesskey(),
    'component' => $component,
    'route' => get_string('provider:route_' . $route, 'local_aiintegration'),
    'routehelp' => get_string('provider:route_' . $route . '_help', 'local_aiintegration'),
    'version' => $plugin->versiondb,
    'approvedversion' => $record->approvedversion ?? '',
    'status' => get_string('provider:status_' . $status, 'local_aiintegration'),
    'approved' => $status === manager::STATUS_APPROVED,
    'compatible' => manager::is_compatible($component, $route),
    'requiredcapability' => $record->requiredcapability ?? '',
    'loaderror' => $loaderror,
    'lasterror' => $record->lasterror ?? '',
    'lasterrortime' => !empty($record->lasterrortime)
        ? userdate($record->lasterrortime, get_string('strftimedatetimeshort', 'langconfig')) : '',
    'lasttest' => !empty($record->lasttest) ? userdate($record->lasttest, get_string('strftimedatetimeshort', 'langconfig')) : '',
    'lasttestok' => !empty($record->lasttestok),
    'lasttestresult' => $record->lasttestresult ?? '',
    'tools' => $rows,
    'hastools' => !empty($rows),
    'haschanged' => (bool) array_filter($rows, fn($row) => $row['changed'] || $row['isnew']),
]);
echo $OUTPUT->footer();
