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
 * Every user's access tokens and connections, for administrators who may revoke them.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_aiintegration\token\manager;

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_aiintegration_tokens');

$pageurl = new moodle_url('/local/aiintegration/admin/tokens.php');
$revoke = optional_param('revoke', 0, PARAM_INT);
$revokeuser = optional_param('revokeuser', 0, PARAM_INT);
if ($revoke || $revokeuser) {
    require_sesskey();
    // The manager checks that the acting user may revoke other people's tokens.
    $count = $revoke ? (int) manager::revoke($revoke, $USER->id) : manager::revoke_all($revokeuser, $USER->id);
    redirect(
        $pageurl,
        get_string('tokens:revoked', 'local_aiintegration', $count),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$page = optional_param('page', 0, PARAM_INT);
$perpage = 50;
$now = time();
$active = 't.timerevoked = 0 AND (t.timeexpires > :now1 OR (t.oauthclientid IS NOT NULL AND t.refreshexpires > :now2))';
$params = ['now1' => $now, 'now2' => $now];
$total = $DB->count_records_sql("SELECT COUNT(1) FROM {local_aiintegration_token} t WHERE $active", $params);
$names = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
$records = $DB->get_records_sql(
    "SELECT t.id, t.userid, t.name, t.scope, t.toolsets, t.timecreated, t.timeexpires, t.refreshexpires, t.timelastused,
            t.lastip, t.lastclient, t.oauthclientid, u.username, $names
       FROM {local_aiintegration_token} t
       JOIN {user} u ON u.id = t.userid
      WHERE $active
   ORDER BY t.timelastused DESC, t.id DESC",
    $params,
    $page * $perpage,
    $perpage
);

$format = get_string('strftimedatetimeshort', 'langconfig');
$rows = [];
foreach ($records as $record) {
    $rows[] = [
        'user' => fullname($record) . ' (' . $record->username . ')',
        'userurl' => (new moodle_url('/user/profile.php', ['id' => $record->userid]))->out(false),
        'name' => format_string($record->name),
        'kind' => get_string($record->oauthclientid ? 'oauth:connectedapp' : 'tokens:personal', 'local_aiintegration'),
        'scope' => get_string('scope_' . $record->scope . '_short', 'local_aiintegration'),
        'created' => userdate($record->timecreated, $format),
        'ends' => userdate(max($record->timeexpires, (int) $record->refreshexpires), $format),
        'lastused' => $record->timelastused ? userdate($record->timelastused, $format) : get_string('never'),
        'lastclient' => (string) $record->lastclient,
        'lastip' => (string) $record->lastip,
        'revokeurl' => (new moodle_url($pageurl, ['revoke' => $record->id, 'sesskey' => sesskey()]))->out(false),
        'revokeuserurl' => (new moodle_url($pageurl, ['revokeuser' => $record->userid, 'sesskey' => sesskey()]))->out(false),
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('tokens', 'local_aiintegration'));
echo $OUTPUT->render_from_template('local_aiintegration/tokens', ['rows' => $rows, 'hasrows' => !empty($rows), 'total' => $total]);
echo $OUTPUT->paging_bar($total, $page, $perpage, $pageurl);
echo $OUTPUT->footer();
