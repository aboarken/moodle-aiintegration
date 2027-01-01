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
 * Administrator dashboard of the AI integration.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_aiintegration\config;
use local_aiintegration\registry\registry;
use local_aiintegration\report\stats;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_aiintegration_dashboard');

$now = time();
$week = $now - 7 * DAYSECS;
$usage = stats::usage($week);
$day = stats::usage($now - DAYSECS);
$month = stats::usage($now - 30 * DAYSECS);
$credentials = stats::credentials($now);
$providers = stats::providers();
$security = stats::security($week);
$format = get_string('strftimedatetimeshort', 'langconfig');
$auditurl = new moodle_url('/local/aiintegration/admin/audit.php');

$daily = stats::daily(14, $now);
$chart = new \core\chart_bar();
$chart->set_labels(array_keys($daily));
$chart->add_series(new \core\chart_series(get_string('dashboard:calls', 'local_aiintegration'), array_column($daily, 'calls')));
$chart->add_series(new \core\chart_series(
    get_string('dashboard:problems', 'local_aiintegration'),
    array_column($daily, 'problems')
));

$toptools = [];
foreach (stats::top_tools($week) as $name => $calls) {
    $toptools[] = ['name' => $name, 'calls' => $calls,
        'url' => (new moodle_url($auditurl, ['tool' => $name]))->out(false)];
}
$topusers = [];
foreach (stats::top_users($week) as $record) {
    $user = \core_user::get_user($record->userid);
    $topusers[] = ['name' => $user ? fullname($user) : $record->userid, 'calls' => (int) $record->calls,
        'url' => (new moodle_url($auditurl, ['userid' => $record->userid]))->out(false)];
}
$events = [];
foreach ($security['recent'] as $record) {
    $key = 'eventtype_' . $record->eventtype;
    $events[] = [
        'time' => userdate($record->timecreated, $format),
        'what' => get_string_manager()->string_exists($key, 'local_aiintegration')
            ? get_string($key, 'local_aiintegration') : $record->eventtype,
        'detail' => (string) $record->errorcode,
        'ip' => (string) $record->ip,
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('dashboard', 'local_aiintegration'));
echo $OUTPUT->render_from_template('local_aiintegration/dashboard', [
    'enabled' => config::is_on('enabled'),
    'oauth' => config::oauth_enabled(),
    'endpoint' => config::endpoint_url()->out(false),
    'toolsets' => implode(', ', array_map(
        fn($toolset) => get_string('toolset_' . $toolset, 'local_aiintegration'),
        registry::enabled_toolsets()
    )),
    'toolcount' => count(registry::all()),
    'strict' => config::is_on('strictconfirm'),
    'credentials' => $credentials,
    'day' => $day,
    'week' => $usage,
    'month' => $month,
    'errorrate' => $usage['calls'] ? round(100 * $usage['failed'] / $usage['calls'], 1) : 0,
    'chart' => $OUTPUT->render($chart),
    'toptools' => $toptools,
    'hastoptools' => !empty($toptools),
    'topusers' => $topusers,
    'hastopusers' => !empty($topusers),
    'providers' => $providers,
    'securitytotal' => array_sum($security['counts']),
    'events' => $events,
    'hasevents' => !empty($events),
    'settingsurl' => (new moodle_url('/admin/settings.php', ['section' => 'local_aiintegration']))->out(false),
    'providersurl' => (new moodle_url('/local/aiintegration/admin/providers.php'))->out(false),
    'tokensurl' => (new moodle_url('/local/aiintegration/admin/tokens.php'))->out(false),
    'auditurl' => $auditurl->out(false),
    'securityurl' => (new moodle_url($auditurl, ['security' => 1]))->out(false),
]);
echo $OUTPUT->footer();
