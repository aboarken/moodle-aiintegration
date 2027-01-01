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

namespace local_aiintegration\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy API implementation.
 *
 * The plugin stores access tokens (hashed) and an audit log, both attached to the context of the user
 * they belong to.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the personal data stored.
     *
     * @param collection $collection The collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_aiintegration_token', [
            'userid' => 'privacy:metadata:token:userid',
            'name' => 'privacy:metadata:token:name',
            'tokenhint' => 'privacy:metadata:token:tokenhint',
            'scope' => 'privacy:metadata:token:scope',
            'iprestriction' => 'privacy:metadata:token:iprestriction',
            'timecreated' => 'privacy:metadata:token:timecreated',
            'timeexpires' => 'privacy:metadata:token:timeexpires',
            'timerevoked' => 'privacy:metadata:token:timerevoked',
            'timelastused' => 'privacy:metadata:token:timelastused',
            'lastip' => 'privacy:metadata:token:lastip',
            'lastclient' => 'privacy:metadata:token:lastclient',
            'oauthclientid' => 'privacy:metadata:token:oauthclientid',
            'refreshexpires' => 'privacy:metadata:token:refreshexpires',
        ], 'privacy:metadata:token');
        $collection->add_database_table('local_aiintegration_oacode', [
            'userid' => 'privacy:metadata:oacode:userid',
            'scope' => 'privacy:metadata:oacode:scope',
            'timeexpires' => 'privacy:metadata:oacode:timeexpires',
        ], 'privacy:metadata:oacode');
        $collection->add_database_table('local_aiintegration_job', [
            'userid' => 'privacy:metadata:job:userid',
            'type' => 'privacy:metadata:job:type',
            'result' => 'privacy:metadata:job:result',
            'timecreated' => 'privacy:metadata:job:timecreated',
        ], 'privacy:metadata:job');
        $collection->add_database_table('local_aiintegration_confirm', [
            'userid' => 'privacy:metadata:confirm:userid',
            'toolname' => 'privacy:metadata:confirm:toolname',
            'preview' => 'privacy:metadata:confirm:preview',
            'timecreated' => 'privacy:metadata:confirm:timecreated',
        ], 'privacy:metadata:confirm');
        $collection->add_database_table('local_aiintegration_audit', [
            'userid' => 'privacy:metadata:audit:userid',
            'eventtype' => 'privacy:metadata:audit:eventtype',
            'toolname' => 'privacy:metadata:audit:toolname',
            'courseid' => 'privacy:metadata:audit:courseid',
            'status' => 'privacy:metadata:audit:status',
            'ip' => 'privacy:metadata:audit:ip',
            'client' => 'privacy:metadata:audit:client',
            'argsummary' => 'privacy:metadata:audit:argsummary',
            'timecreated' => 'privacy:metadata:audit:timecreated',
        ], 'privacy:metadata:audit');
        return $collection;
    }

    /**
     * Contexts that hold data of a user.
     *
     * @param int $userid The user.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                 WHERE ctx.contextlevel = :level AND ctx.instanceid = :userid
                   AND (EXISTS (SELECT 1 FROM {local_aiintegration_token} t WHERE t.userid = ctx.instanceid)
                    OR EXISTS (SELECT 1 FROM {local_aiintegration_audit} a WHERE a.userid = ctx.instanceid))";
        $contextlist->add_from_sql($sql, ['level' => CONTEXT_USER, 'userid' => $userid]);
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist The list to add to.
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_user) {
            return;
        }
        $params = ['userid' => $context->instanceid];
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_aiintegration_token} WHERE userid = :userid', $params);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_aiintegration_audit} WHERE userid = :userid', $params);
    }

    /**
     * Export the data of a user.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_user || $context->instanceid != $userid) {
                continue;
            }
            $tokens = [];
            foreach ($DB->get_records('local_aiintegration_token', ['userid' => $userid], 'timecreated') as $token) {
                $tokens[] = [
                    'name' => $token->name,
                    'tokenhint' => $token->tokenhint,
                    'scope' => $token->scope,
                    'iprestriction' => $token->iprestriction,
                    'timecreated' => transform::datetime($token->timecreated),
                    'timeexpires' => transform::datetime($token->timeexpires),
                    'timerevoked' => $token->timerevoked ? transform::datetime($token->timerevoked) : null,
                    'timelastused' => $token->timelastused ? transform::datetime($token->timelastused) : null,
                    'lastip' => $token->lastip,
                    'lastclient' => $token->lastclient,
                    'connectedthroughoauth' => transform::yesno(!empty($token->oauthclientid)),
                    'refreshexpires' => $token->refreshexpires ? transform::datetime($token->refreshexpires) : null,
                ];
            }
            if ($tokens) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_aiintegration'), get_string('privacy:path:tokens', 'local_aiintegration')],
                    (object) ['tokens' => $tokens]
                );
            }
            $audit = [];
            foreach ($DB->get_records('local_aiintegration_audit', ['userid' => $userid], 'timecreated') as $record) {
                $audit[] = [
                    'eventtype' => $record->eventtype,
                    'toolname' => $record->toolname,
                    'courseid' => $record->courseid,
                    'status' => $record->status,
                    'errorcode' => $record->errorcode,
                    'ip' => $record->ip,
                    'client' => $record->client,
                    'argsummary' => $record->argsummary,
                    'timecreated' => transform::datetime($record->timecreated),
                ];
            }
            if ($audit) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_aiintegration'), get_string('privacy:path:audit', 'local_aiintegration')],
                    (object) ['records' => $audit]
                );
            }
        }
    }

    /**
     * Delete the data of everyone in a context.
     *
     * @param \context $context The context.
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        if ($context instanceof \context_user) {
            self::delete_user($context->instanceid);
        }
    }

    /**
     * Delete the data of a user.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_user && $context->instanceid == $userid) {
                self::delete_user($userid);
            }
        }
    }

    /**
     * Delete the data of several users in a context.
     *
     * @param approved_userlist $userlist The approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        $context = $userlist->get_context();
        if ($context instanceof \context_user && in_array($context->instanceid, $userlist->get_userids())) {
            self::delete_user($context->instanceid);
        }
    }

    /**
     * Delete everything stored about one user.
     *
     * @param int $userid The user.
     */
    private static function delete_user(int $userid): void {
        global $DB;
        $DB->delete_records('local_aiintegration_token', ['userid' => $userid]);
        $DB->delete_records('local_aiintegration_oacode', ['userid' => $userid]);
        $DB->delete_records('local_aiintegration_job', ['userid' => $userid]);
        $DB->delete_records('local_aiintegration_confirm', ['userid' => $userid]);
        $DB->delete_records('local_aiintegration_audit', ['userid' => $userid]);
    }
}
