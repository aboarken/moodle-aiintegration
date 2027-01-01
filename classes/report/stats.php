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

namespace local_aiintegration\report;

use local_aiintegration\provider\manager as providers;

/**
 * Figures for the administrator dashboard, and the filter of the audit log.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stats {
    /** @var string[] Audit event types that are security events. */
    public const SECURITY_EVENTS = ['auth_failure', 'rate_limited', 'request_rejected', 'oauth_code_replay',
        'oauth_refresh_reuse', 'confirmation_rejected'];

    /**
     * Counts of credentials by state.
     *
     * @param int|null $now Current time, for tests.
     * @return array active_tokens, active_connections, expired, revoked, users.
     */
    public static function credentials(?int $now = null): array {
        global $DB;

        $now = $now ?? time();
        $table = '{local_aiintegration_token}';
        $active = 'timerevoked = 0 AND (timeexpires > :now1 OR (oauthclientid IS NOT NULL AND refreshexpires > :now2))';
        $params = ['now1' => $now, 'now2' => $now];
        return [
            'active_tokens' => $DB->count_records_sql(
                "SELECT COUNT(1) FROM $table WHERE oauthclientid IS NULL AND $active",
                $params
            ),
            'active_connections' => $DB->count_records_sql(
                "SELECT COUNT(1) FROM $table WHERE oauthclientid IS NOT NULL AND $active",
                $params
            ),
            'expired' => $DB->count_records_sql("SELECT COUNT(1) FROM $table WHERE timerevoked = 0 AND NOT ($active)", $params),
            'revoked' => $DB->count_records_sql("SELECT COUNT(1) FROM $table WHERE timerevoked > 0"),
            'users' => $DB->count_records_sql("SELECT COUNT(DISTINCT userid) FROM $table WHERE $active", $params),
        ];
    }

    /**
     * Tool call figures since a point in time.
     *
     * @param int $since Start of the period.
     * @return array calls, failed, denied, clients, users.
     */
    public static function usage(int $since): array {
        global $DB;

        $where = "eventtype = 'tool_call' AND timecreated >= :since";
        $params = ['since' => $since];
        $bystatus = $DB->get_records_sql_menu(
            "SELECT status, COUNT(1) FROM {local_aiintegration_audit} WHERE $where GROUP BY status",
            $params
        );
        return [
            'calls' => array_sum($bystatus),
            'failed' => (int) ($bystatus['error'] ?? 0),
            'denied' => (int) ($bystatus['denied'] ?? 0),
            'clients' => $DB->count_records_sql(
                "SELECT COUNT(DISTINCT client) FROM {local_aiintegration_audit} WHERE $where AND client IS NOT NULL",
                $params
            ),
            'users' => $DB->count_records_sql(
                "SELECT COUNT(DISTINCT userid) FROM {local_aiintegration_audit} WHERE $where",
                $params
            ),
        ];
    }

    /**
     * Tool calls per day, oldest first, including days without any.
     *
     * @param int $days Number of days, ending today.
     * @param int|null $now Current time, for tests.
     * @return array Date label => ['calls' => int, 'problems' => int].
     */
    public static function daily(int $days, ?int $now = null): array {
        global $DB;

        $now = $now ?? time();
        $start = usergetmidnight($now) - ($days - 1) * DAYSECS;
        $series = [];
        for ($day = 0; $day < $days; $day++) {
            $series[userdate($start + $day * DAYSECS, '%d %b')] = ['calls' => 0, 'problems' => 0];
        }
        $records = $DB->get_recordset_select(
            'local_aiintegration_audit',
            "eventtype = 'tool_call' AND timecreated >= :since",
            ['since' => $start],
            '',
            'id, status, timecreated'
        );
        foreach ($records as $record) {
            $label = userdate($record->timecreated, '%d %b');
            if (isset($series[$label])) {
                $series[$label]['calls']++;
                $series[$label]['problems'] += (int) in_array($record->status, ['error', 'denied'], true);
            }
        }
        $records->close();
        return $series;
    }

    /**
     * The most used tools since a point in time.
     *
     * @param int $since Start of the period.
     * @param int $limit How many.
     * @return array Tool name => number of calls.
     */
    public static function top_tools(int $since, int $limit = 10): array {
        global $DB;
        return array_map('intval', $DB->get_records_sql_menu(
            "SELECT toolname, COUNT(1) AS calls FROM {local_aiintegration_audit}
              WHERE eventtype = 'tool_call' AND timecreated >= :since AND toolname IS NOT NULL
           GROUP BY toolname ORDER BY calls DESC, toolname",
            ['since' => $since],
            0,
            $limit
        ));
    }

    /**
     * The most active users since a point in time.
     *
     * @param int $since Start of the period.
     * @param int $limit How many.
     * @return \stdClass[] Records with userid and calls.
     */
    public static function top_users(int $since, int $limit = 10): array {
        global $DB;
        return array_values($DB->get_records_sql(
            "SELECT userid, COUNT(1) AS calls FROM {local_aiintegration_audit}
              WHERE eventtype = 'tool_call' AND timecreated >= :since AND userid IS NOT NULL
           GROUP BY userid ORDER BY calls DESC, userid",
            ['since' => $since],
            0,
            $limit
        ));
    }

    /**
     * Security events since a point in time.
     *
     * @param int $since Start of the period.
     * @param int $limit How many recent events to return.
     * @return array ['counts' => event type => count, 'recent' => audit records].
     */
    public static function security(int $since, int $limit = 10): array {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal(self::SECURITY_EVENTS, SQL_PARAMS_NAMED, 'ev');
        $params['since'] = $since;
        return [
            'counts' => array_map('intval', $DB->get_records_sql_menu(
                "SELECT eventtype, COUNT(1) FROM {local_aiintegration_audit}
                  WHERE eventtype $insql AND timecreated >= :since GROUP BY eventtype ORDER BY eventtype",
                $params
            )),
            'recent' => array_values($DB->get_records_select(
                'local_aiintegration_audit',
                "eventtype $insql AND timecreated >= :since",
                $params,
                'timecreated DESC, id DESC',
                '*',
                0,
                $limit
            )),
        ];
    }

    /**
     * Plugin integrations by state.
     *
     * @return array addons, approved, notreviewed, needadapter, failing.
     */
    public static function providers(): array {
        $counts = ['addons' => [], 'approved' => 0, 'notreviewed' => 0, 'needadapter' => 0, 'failing' => 0];
        foreach (providers::discover() as $entry) {
            if (!$entry->standard) {
                $counts['addons'][$entry->component] = true;
            }
            $record = $entry->record;
            if ($entry->route === null) {
                $counts['needadapter']++;
            } else if (!$record && !$entry->standard) {
                $counts['notreviewed']++;
            } else if ($record && $record->status === providers::STATUS_APPROVED) {
                $counts['approved']++;
                if ($record->incompatible || !empty($record->lasterror) || $record->lasttestok === '0') {
                    $counts['failing']++;
                }
            } else if ($record && $record->status === providers::STATUS_PENDING) {
                $counts['notreviewed']++;
            }
        }
        $counts['addons'] = count($counts['addons']);
        return $counts;
    }

    /**
     * Build the WHERE clause of the audit log from filter values.
     *
     * @param array $filters Any of: userid, courseid, tool, client, opclass, status, eventtype, security, from, to.
     * @return array [string SQL condition, array parameters]
     */
    public static function audit_filter(array $filters): array {
        global $DB;

        $where = ['1 = 1'];
        $params = [];
        foreach (['userid', 'courseid'] as $field) {
            if (!empty($filters[$field])) {
                $where[] = "a.$field = :$field";
                $params[$field] = (int) $filters[$field];
            }
        }
        foreach (['opclass', 'status', 'eventtype'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $where[] = "a.$field = :$field";
                $params[$field] = clean_param($filters[$field], PARAM_ALPHANUMEXT);
            }
        }
        // Tool names start with the plugin they come from, so one filter serves for tool and for plugin.
        foreach (['tool' => 'toolname', 'client' => 'client'] as $filter => $field) {
            if (isset($filters[$filter]) && trim($filters[$filter]) !== '') {
                $where[] = $DB->sql_like("a.$field", ":$filter", false);
                $params[$filter] = '%' . $DB->sql_like_escape(trim($filters[$filter])) . '%';
            }
        }
        if (!empty($filters['security'])) {
            [$insql, $inparams] = $DB->get_in_or_equal(self::SECURITY_EVENTS, SQL_PARAMS_NAMED, 'sec');
            $where[] = "a.eventtype $insql";
            $params += $inparams;
        }
        if (!empty($filters['from'])) {
            $where[] = 'a.timecreated >= :timefrom';
            $params['timefrom'] = (int) $filters['from'];
        }
        if (!empty($filters['to'])) {
            $where[] = 'a.timecreated <= :timeto';
            $params['timeto'] = (int) $filters['to'];
        }
        return [implode(' AND ', $where), $params];
    }
}
