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
 * OAuth authorization endpoint: the page where a signed-in user approves or refuses an AI application.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_aiintegration\oauth\authorization;
use local_aiintegration\oauth\oauth_exception;
use local_aiintegration\oauth\redirect_exception;
use local_aiintegration\permission\engine;
use local_aiintegration\token\manager;

require(__DIR__ . '/../../../config.php');

// The parameters OAuth defines for an authorization request. Anything else is ignored.
$names = ['response_type', 'client_id', 'redirect_uri', 'scope', 'state', 'code_challenge', 'code_challenge_method',
    'resource'];
$params = [];
foreach ($names as $name) {
    $value = optional_param($name, null, PARAM_RAW);
    if ($value !== null) {
        $params[$name] = $value;
    }
}

$url = new moodle_url('/local/aiintegration/oauth/authorize.php', $params);
$PAGE->set_url($url);
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('login');
$PAGE->set_title(get_string('oauth:title', 'local_aiintegration'));
$PAGE->set_heading(get_string('oauth:title', 'local_aiintegration'));

// Sign in the normal Moodle way first, including single sign-on and multi-factor authentication.
require_login(null, false);

// Send the browser back to the client. Moodle's redirect() only accepts web addresses, while native
// applications are reached through their own URI schemes.
$leave = function (string $location): void {
    \core\session\manager::write_close();
    header('Location: ' . $location, true, 302);
    exit;
};
$fail = function (string $message) use ($OUTPUT): void {
    echo $OUTPUT->header();
    echo $OUTPUT->notification($message, \core\output\notification::NOTIFY_ERROR, false);
    echo $OUTPUT->footer();
    exit;
};

try {
    $request = authorization::parse_request($params);
} catch (redirect_exception $e) {
    $leave($e->url());
} catch (oauth_exception $e) {
    $fail(get_string('oauth:error', 'local_aiintegration', s($e->getMessage())));
}

$reason = isguestuser() ? 'guest' : engine::reason_user_cannot_use($USER);
if ($reason !== null) {
    $fail(get_string('error:cannotuse_' . $reason, 'local_aiintegration'));
}
if (\core\session\manager::is_loggedinas()) {
    $fail(get_string('error:loginas', 'local_aiintegration'));
}

if (data_submitted()) {
    require_sesskey();
    if (optional_param('allow', null, PARAM_RAW) !== null) {
        $scope = optional_param('access', manager::SCOPE_READ, PARAM_ALPHA);
        $leave(authorization::approve($request, $USER, $scope));
    }
    $leave(authorization::error_redirect($request, 'access_denied', 'The user refused the request.'));
}

$target = parse_url($request->redirecturi);
$hidden = [];
foreach ($params as $name => $value) {
    $hidden[] = ['name' => $name, 'value' => $value];
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_aiintegration/authorize', [
    'action' => (new moodle_url('/local/aiintegration/oauth/authorize.php'))->out(false),
    'sesskey' => sesskey(),
    'hidden' => $hidden,
    'clientname' => $request->client->name,
    'returnsto' => in_array($target['scheme'] ?? '', ['http', 'https'], true)
        ? $target['host'] . (isset($target['port']) ? ':' . $target['port'] : '')
        : ($target['scheme'] ?? '') . '://',
    'username' => fullname($USER),
    'sitename' => format_string($SITE->fullname),
    'canwrite' => $request->scope === manager::SCOPE_WRITE,
    'days' => \local_aiintegration\config::get_int('oauthgrantlifetime'),
    'manageurl' => (new moodle_url('/local/aiintegration/index.php'))->out(false),
]);
echo $OUTPUT->footer();
