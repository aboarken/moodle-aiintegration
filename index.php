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
 * AI Integrations: the page where a user manages their own access tokens.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_aiintegration\audit\logger;
use local_aiintegration\config;
use local_aiintegration\execution\confirmation;
use local_aiintegration\form\token_form;
use local_aiintegration\permission\engine;
use local_aiintegration\registry\registry;
use local_aiintegration\token\manager;

require(__DIR__ . '/../../config.php');

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('Guests cannot use AI integrations.');
}

$revoke = optional_param('revoke', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

$url = new moodle_url('/local/aiintegration/index.php');
$PAGE->set_url($url);
$PAGE->set_context(context_user::instance($USER->id));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('aiintegrations', 'local_aiintegration'));
$PAGE->set_heading(get_string('aiintegrations', 'local_aiintegration'));

$reason = engine::reason_user_cannot_use($USER);
$loggedinas = \core\session\manager::is_loggedinas();

// Revoking stays possible even when the user has lost access to the integration.
if ($revoke && !$loggedinas) {
    require_sesskey();
    $tokens = manager::get_user_tokens($USER->id);
    $target = current(array_filter($tokens, fn($t) => $t->id == $revoke));
    if (!$target) {
        throw new moodle_exception('error:tokennotfound', 'local_aiintegration');
    }
    if (!$confirm) {
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('revokeconfirm', 'local_aiintegration', format_string($target->name)),
            new moodle_url($url, ['revoke' => $revoke, 'confirm' => 1, 'sesskey' => sesskey()]),
            $url
        );
        echo $OUTPUT->footer();
        exit;
    }
    manager::revoke($revoke, $USER->id);
    redirect($url, get_string('tokenrevoked', 'local_aiintegration'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Approving or rejecting an operation an assistant previewed, when the site requires approval in Moodle.
$decide = optional_param('decide', 0, PARAM_INT);
if ($decide && !$loggedinas) {
    require_sesskey();
    $approve = optional_param('approve', 0, PARAM_BOOL);
    if (!confirmation::decide($decide, $USER->id, (bool) $approve)) {
        redirect($url, get_string('actionexpired', 'local_aiintegration'), null, \core\output\notification::NOTIFY_WARNING);
    }
    redirect(
        $url,
        get_string($approve ? 'actionapproved' : 'actionrejected', 'local_aiintegration'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$form = null;
if ($reason === null && !$loggedinas) {
    $form = new token_form($url);
    if ($data = $form->get_data()) {
        try {
            [, $plaintext] = manager::create(
                $USER,
                $data->name,
                token_form::hours((array) $data),
                $data->scope,
                $data->iprestriction ?? null,
                array_values((array) ($data->toolsets ?? []))
            );
        } catch (moodle_exception $e) {
            redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
        // Kept in the session only until the next page view, which shows it once and forgets it.
        $SESSION->local_aiintegration_newtoken = $plaintext;
        redirect($url);
    }
}

$newtoken = $SESSION->local_aiintegration_newtoken ?? null;
unset($SESSION->local_aiintegration_newtoken);

$now = time();
$toolsetnames = registry::selectable_toolsets();
foreach (registry::OPTIONAL_TOOLSETS as $toolset) {
    $toolsetnames += [$toolset => get_string('toolset_' . $toolset, 'local_aiintegration')];
}
$tokens = [];
foreach (manager::get_user_tokens($USER->id) as $token) {
    $status = manager::connection_status($token, $now);
    $isoauth = !empty($token->oauthclientid);
    $ends = $isoauth ? max($token->timeexpires, (int) $token->refreshexpires) : $token->timeexpires;
    $tokens[] = [
        'id' => $token->id,
        'name' => format_string($token->name),
        'hint' => $isoauth ? '' : $token->tokenhint,
        'isoauth' => $isoauth,
        'scope' => get_string('scope_' . $token->scope . '_short', 'local_aiintegration'),
        'toolsets' => implode(', ', array_map(
            fn($toolset) => $toolsetnames[$toolset] ?? $toolset,
            array_filter(explode(',', (string) $token->toolsets))
        )),
        'created' => userdate($token->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
        'expires' => userdate($ends, get_string('strftimedatetimeshort', 'langconfig')),
        'remaining' => $status === 'active' ? format_time($ends - $now) : '',
        'lastused' => $token->timelastused
            ? userdate($token->timelastused, get_string('strftimedatetimeshort', 'langconfig'))
            : get_string('never'),
        'lastclient' => s($token->lastclient ?? ''),
        'status' => get_string('status_' . $status, 'local_aiintegration'),
        'active' => $status === 'active',
        'revokeurl' => (new moodle_url($url, ['revoke' => $token->id, 'sesskey' => sesskey()]))->out(false),
    ];
}

$activity = [];
foreach (logger::get_recent_for_user($USER->id, 10) as $record) {
    $activity[] = [
        'time' => userdate($record->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
        'what' => s($record->toolname ?: get_string('eventtype_' . $record->eventtype, 'local_aiintegration')),
        'client' => s($record->client ?? ''),
        'status' => get_string('auditstatus_' . $record->status, 'local_aiintegration'),
        'success' => $record->status === 'success',
    ];
}

$pending = [];
foreach (confirmation::get_pending($USER->id) as $record) {
    $preview = json_decode($record->preview, true) ?: [];
    $details = [];
    foreach (array_diff_key($preview, ['action' => 1]) as $name => $value) {
        $details[] = [
            'name' => str_replace('_', ' ', $name),
            'value' => is_scalar($value) ? (string) (is_bool($value) ? ($value ? get_string('yes') : get_string('no')) : $value)
                : json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ];
    }
    $decideurl = new moodle_url($url, ['decide' => $record->id, 'sesskey' => sesskey()]);
    $pending[] = [
        'tool' => $record->toolname,
        'action' => $preview['action'] ?? $record->toolname,
        'details' => $details,
        'expires' => format_time($record->timeexpires - $now),
        'approveurl' => (new moodle_url($decideurl, ['approve' => 1]))->out(false),
        'rejecturl' => (new moodle_url($decideurl, ['approve' => 0]))->out(false),
    ];
}

$endpoint = config::endpoint_url()->out(false);
$context = [
    'available' => $reason === null,
    'unavailablereason' => $reason === null ? '' : get_string('error:cannotuse_' . $reason, 'local_aiintegration'),
    'loggedinas' => $loggedinas,
    'endpoint' => $endpoint,
    'newtoken' => $newtoken,
    'hasnewtoken' => $newtoken !== null,
    'pending' => $pending,
    'haspending' => !empty($pending),
    'tokens' => $tokens,
    'hastokens' => !empty($tokens),
    'activity' => $activity,
    'hasactivity' => !empty($activity),
    'formhtml' => $form ? $form->render() : '',
    'configexample' => json_encode([
        'mcpServers' => ['moodle' => [
            'type' => 'http',
            'url' => $endpoint,
            'headers' => ['Authorization' => 'Bearer ' . get_string('yourtokenplaceholder', 'local_aiintegration')],
        ]],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_aiintegration/index', $context);
echo $OUTPUT->footer();
