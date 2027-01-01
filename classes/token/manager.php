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

namespace local_aiintegration\token;

use local_aiintegration\config;
use local_aiintegration\permission\engine;
use local_aiintegration\registry\registry;
use local_aiintegration\audit\logger;

/**
 * Creation, verification and revocation of personal access tokens.
 *
 * Tokens are 256 bits of randomness, so a single SHA-256 is an appropriate, indexable hash.
 * The plaintext exists only in the return value of {@see self::create()}.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manager {
    /** @var string Recognisable prefix, so that leaked tokens can be found by secret scanners. */
    public const PREFIX = 'mai_';

    /** @var string Token may only call read tools. */
    public const SCOPE_READ = 'read';

    /** @var string Token may call read and write tools. */
    public const SCOPE_WRITE = 'write';

    /** @var string Database table. */
    public const TABLE = 'local_aiintegration_token';

    /** @var string Pattern every token matches. */
    private const PATTERN = '/^mai_[A-Za-z0-9_-]{43}$/';

    /**
     * Hash a token for storage and lookup.
     *
     * @param string $plaintext The token.
     * @return string 64 hexadecimal characters.
     */
    public static function hash(string $plaintext): string {
        return hash('sha256', $plaintext);
    }

    /**
     * Create a token for a user.
     *
     * @param \stdClass $user Full record of the owner.
     * @param string $name Label chosen by the owner.
     * @param int $validityhours How long the token is valid.
     * @param string $scope One of the SCOPE_ constants.
     * @param string|null $iprestriction Optional list of addresses or subnets the token may be used from.
     * @param string[] $toolsets Toolsets to limit the token to. Empty means every toolset the site offers.
     * @return array [\stdClass record, string plaintext]. This is the only time the plaintext is available.
     * @throws \moodle_exception When the user may not have a token or the request breaks the token policy.
     */
    public static function create(
        \stdClass $user,
        string $name,
        int $validityhours,
        string $scope,
        ?string $iprestriction = null,
        array $toolsets = []
    ): array {
        global $DB;

        if (\core\session\manager::is_loggedinas()) {
            throw new \moodle_exception('error:loginas', 'local_aiintegration');
        }
        $reason = engine::reason_user_cannot_use($user);
        if ($reason !== null) {
            throw new \moodle_exception('error:cannotuse_' . $reason, 'local_aiintegration');
        }
        if (!in_array($scope, [self::SCOPE_READ, self::SCOPE_WRITE], true)) {
            throw new \moodle_exception('error:invalidscope', 'local_aiintegration');
        }
        if (!config::is_validity_allowed($validityhours)) {
            throw new \moodle_exception('error:invalidvalidity', 'local_aiintegration');
        }
        $name = trim(\core_text::substr(clean_param($name, PARAM_TEXT), 0, 255));
        if ($name === '') {
            throw new \moodle_exception('error:namerequired', 'local_aiintegration');
        }
        $iprestriction = self::normalise_ip_list($iprestriction);
        $selectable = array_keys(registry::selectable_toolsets());
        if (array_diff($toolsets, registry::OPTIONAL_TOOLSETS, $selectable)) {
            throw new \moodle_exception('error:invalidtoolset', 'local_aiintegration');
        }
        $toolsets = array_values(array_intersect(array_unique(array_merge(registry::OPTIONAL_TOOLSETS, $selectable)), $toolsets));

        $now = time();
        $max = config::get_int('maxtokens');
        $active = self::get_active_tokens($user->id);
        if ($max > 0 && count($active) >= $max) {
            if (config::get('limitpolicy') !== 'revokeoldest') {
                throw new \moodle_exception('error:toomanytokens', 'local_aiintegration', '', $max);
            }
            // Oldest first; revoke as many as needed to make room for one more.
            usort($active, fn($a, $b) => $a->timecreated <=> $b->timecreated ?: $a->id <=> $b->id);
            foreach (array_slice($active, 0, count($active) - $max + 1) as $old) {
                self::revoke($old->id, $user->id);
            }
        }

        $plaintext = self::random_token(self::PREFIX);
        $record = (object) [
            'userid' => $user->id,
            'name' => $name,
            'tokenhash' => self::hash($plaintext),
            'tokenhint' => substr($plaintext, 0, 8) . '...' . substr($plaintext, -4),
            'scope' => $scope,
            'toolsets' => $toolsets ? implode(',', $toolsets) : null,
            'iprestriction' => $iprestriction,
            'timecreated' => $now,
            'timeexpires' => $now + $validityhours * HOURSECS,
            'timerevoked' => 0,
            'timelastused' => null,
            'lastip' => null,
            'lastclient' => null,
        ];
        $record->id = $DB->insert_record(self::TABLE, $record);

        logger::log([
            'eventtype' => 'token_created',
            'userid' => $user->id,
            'tokenid' => $record->id,
            'tokenhint' => $record->tokenhint,
            'status' => 'success',
        ]);
        \local_aiintegration\event\token_created::create([
            'objectid' => $record->id,
            'context' => \context_user::instance($user->id),
            'relateduserid' => $user->id,
            'other' => ['scope' => $scope, 'timeexpires' => $record->timeexpires],
        ])->trigger();

        return [$record, $plaintext];
    }

    /**
     * Find the token record matching a presented token.
     *
     * The caller decides whether the token is still usable; see {@see self::status()}.
     *
     * @param string $plaintext The presented token.
     * @return \stdClass|null The record, or null when the token is malformed or unknown.
     */
    public static function find(string $plaintext): ?\stdClass {
        global $DB;

        if (!preg_match(self::PATTERN, $plaintext)) {
            return null;
        }
        $hash = self::hash($plaintext);
        $record = $DB->get_record(self::TABLE, ['tokenhash' => $hash]);
        if (!$record || !hash_equals($record->tokenhash, $hash)) {
            return null;
        }
        return $record;
    }

    /**
     * The state of a token.
     *
     * @param \stdClass $token Token record.
     * @param int|null $now Time to evaluate at, defaults to now.
     * @return string active, revoked or expired.
     */
    public static function status(\stdClass $token, ?int $now = null): string {
        $now = $now ?? time();
        if (!empty($token->timerevoked)) {
            return 'revoked';
        }
        if ($token->timeexpires <= $now) {
            return 'expired';
        }
        return 'active';
    }

    /**
     * The state of a token as its owner should see it. A connection made through OAuth stays active while
     * it can still be refreshed, even though each access token is short-lived.
     *
     * @param \stdClass $token Token record.
     * @param int|null $now Time to evaluate at, defaults to now.
     * @return string active, revoked or expired.
     */
    public static function connection_status(\stdClass $token, ?int $now = null): string {
        $now = $now ?? time();
        if (empty($token->oauthclientid) || !empty($token->timerevoked)) {
            return self::status($token, $now);
        }
        return max($token->timeexpires, (int) $token->refreshexpires) > $now ? 'active' : 'expired';
    }

    /**
     * Issue the tokens of a new OAuth authorisation.
     *
     * @param \stdClass $user The user who approved the client.
     * @param \stdClass $client The OAuth client record.
     * @param string $scope read or write.
     * @param string[] $toolsets Toolsets to limit the tokens to; empty for all.
     * @return array [\stdClass record, string access token, string refresh token]
     */
    public static function issue_oauth(\stdClass $user, \stdClass $client, string $scope, array $toolsets = []): array {
        global $DB;

        $now = time();
        $access = self::random_token(self::PREFIX);
        $refresh = self::random_token('mar_');
        $toolsets = array_values(array_intersect(registry::OPTIONAL_TOOLSETS, $toolsets));
        $record = (object) [
            'userid' => $user->id,
            'name' => $client->name,
            'tokenhash' => self::hash($access),
            'tokenhint' => substr($access, 0, 8) . '...' . substr($access, -4),
            'scope' => $scope === self::SCOPE_WRITE ? self::SCOPE_WRITE : self::SCOPE_READ,
            'toolsets' => $toolsets ? implode(',', $toolsets) : null,
            'iprestriction' => null,
            'timecreated' => $now,
            'timeexpires' => $now + max(1, config::get_int('oauthaccesslifetime')) * MINSECS,
            'timerevoked' => 0,
            'timelastused' => null,
            'lastip' => null,
            'lastclient' => null,
            'oauthclientid' => $client->id,
            'refreshhash' => self::hash($refresh),
            'prevrefreshhash' => null,
            'refreshexpires' => $now + max(1, config::get_int('oauthgrantlifetime')) * DAYSECS,
        ];
        $record->id = $DB->insert_record(self::TABLE, $record);

        logger::log([
            'eventtype' => 'token_created',
            'userid' => $user->id,
            'tokenid' => $record->id,
            'tokenhint' => $record->tokenhint,
            'client' => $client->name,
            'status' => 'success',
        ]);
        \local_aiintegration\event\token_created::create([
            'objectid' => $record->id,
            'context' => \context_user::instance($user->id),
            'userid' => $user->id,
            'relateduserid' => $user->id,
            'other' => ['scope' => $record->scope, 'timeexpires' => $record->refreshexpires],
        ])->trigger();
        return [$record, $access, $refresh];
    }

    /**
     * Replace the access token and the refresh token of an OAuth authorisation. The authorisation keeps its
     * original end date; the previous refresh token is remembered only to detect its reuse.
     *
     * @param \stdClass $token The token record.
     * @return array [\stdClass record, string access token, string refresh token]
     */
    public static function rotate_oauth(\stdClass $token): array {
        global $DB;

        $now = time();
        $access = self::random_token(self::PREFIX);
        $refresh = self::random_token('mar_');
        $token->prevrefreshhash = $token->refreshhash;
        $token->refreshhash = self::hash($refresh);
        $token->tokenhash = self::hash($access);
        $token->tokenhint = substr($access, 0, 8) . '...' . substr($access, -4);
        $token->timeexpires = min($now + max(1, config::get_int('oauthaccesslifetime')) * MINSECS, $token->refreshexpires);
        $DB->update_record(self::TABLE, $token);
        return [$token, $access, $refresh];
    }

    /**
     * Generate a token: a prefix followed by 256 bits of randomness.
     *
     * @param string $prefix Prefix identifying the kind of token.
     * @return string
     */
    private static function random_token(string $prefix): string {
        return $prefix . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /**
     * Revoke a token. Takes effect on the next request made with it.
     *
     * @param int $tokenid Token id.
     * @param int $actinguserid The user asking for the revocation.
     * @return bool True when the token was revoked, false when it was already revoked.
     * @throws \moodle_exception When the token does not exist or the acting user may not revoke it.
     */
    public static function revoke(int $tokenid, int $actinguserid): bool {
        global $DB;

        $token = $DB->get_record(self::TABLE, ['id' => $tokenid]);
        $allowed = $token && ($token->userid == $actinguserid
            || has_capability('local/aiintegration:managealltokens', \context_system::instance(), $actinguserid));
        if (!$allowed) {
            // Same error whether the token is missing or belongs to someone else.
            throw new \moodle_exception('error:tokennotfound', 'local_aiintegration');
        }
        if (!empty($token->timerevoked)) {
            return false;
        }
        $DB->set_field(self::TABLE, 'timerevoked', time(), ['id' => $token->id]);

        logger::log([
            'eventtype' => 'token_revoked',
            'userid' => $actinguserid,
            'tokenid' => $token->id,
            'tokenhint' => $token->tokenhint,
            'status' => 'success',
        ]);
        \local_aiintegration\event\token_revoked::create([
            'objectid' => $token->id,
            'context' => \context_user::instance($token->userid),
            'userid' => $actinguserid,
            'relateduserid' => $token->userid,
        ])->trigger();
        return true;
    }

    /**
     * Revoke every active token of a user.
     *
     * @param int $userid Owner.
     * @param int $actinguserid The user asking for the revocation.
     * @return int Number of tokens revoked.
     */
    public static function revoke_all(int $userid, int $actinguserid): int {
        $count = 0;
        foreach (self::get_active_tokens($userid) as $token) {
            $count += (int) self::revoke($token->id, $actinguserid);
        }
        return $count;
    }

    /**
     * Personal tokens of a user that are neither revoked nor expired. Connections made through OAuth are not counted.
     *
     * @param int $userid Owner.
     * @return \stdClass[]
     */
    public static function get_active_tokens(int $userid): array {
        global $DB;
        return array_values($DB->get_records_select(
            self::TABLE,
            'userid = :userid AND timerevoked = 0 AND timeexpires > :now AND oauthclientid IS NULL',
            ['userid' => $userid, 'now' => time()],
            'timecreated DESC, id DESC'
        ));
    }

    /**
     * All tokens of a user that have not been cleaned up yet, newest first. The hash is not returned.
     *
     * @param int $userid Owner.
     * @return \stdClass[]
     */
    public static function get_user_tokens(int $userid): array {
        global $DB;
        return array_values($DB->get_records(
            self::TABLE,
            ['userid' => $userid],
            'timecreated DESC, id DESC',
            'id, userid, name, tokenhint, scope, toolsets, iprestriction, timecreated, timeexpires, timerevoked,
             timelastused, lastip, lastclient, oauthclientid, refreshexpires'
        ));
    }

    /**
     * Record that a token was just used.
     *
     * @param \stdClass $token Token record.
     * @param string $ip Source address.
     * @param string|null $client Self-reported client name, if known.
     */
    public static function touch(\stdClass $token, string $ip, ?string $client): void {
        global $DB;

        $update = (object) ['id' => $token->id, 'timelastused' => time(), 'lastip' => \core_text::substr($ip, 0, 45)];
        if ($client !== null && $client !== '') {
            $update->lastclient = $client;
        }
        $DB->update_record(self::TABLE, $update);
    }

    /**
     * Delete tokens that expired or were revoked longer ago than the retention period.
     *
     * @return int Number of tokens deleted.
     */
    public static function cleanup(): int {
        global $DB;

        $cutoff = time() - max(0, config::get_int('tokenretention')) * DAYSECS;
        $select = '(timeexpires < :cutoff1 AND (refreshexpires IS NULL OR refreshexpires < :cutoff3))
                OR (timerevoked > 0 AND timerevoked < :cutoff2)';
        $params = ['cutoff1' => $cutoff, 'cutoff2' => $cutoff, 'cutoff3' => $cutoff];
        $count = $DB->count_records_select(self::TABLE, $select, $params);
        $DB->delete_records_select(self::TABLE, $select, $params);
        return $count;
    }

    /**
     * Validate and tidy a list of addresses or subnets supplied by a user.
     *
     * @param string|null $list Addresses separated by commas or white space.
     * @return string|null Comma separated list, or null for no restriction.
     * @throws \moodle_exception When an entry is not an address or subnet.
     */
    public static function normalise_ip_list(?string $list): ?string {
        $items = preg_split('/[\s,]+/', (string) $list, -1, PREG_SPLIT_NO_EMPTY);
        if (!$items) {
            return null;
        }
        foreach ($items as $item) {
            if (
                !\core\ip_utils::is_ip_address($item) && !\core\ip_utils::is_ipv4_range($item)
                    && !\core\ip_utils::is_ipv6_range($item)
            ) {
                throw new \moodle_exception('error:invalidip', 'local_aiintegration', '', s($item));
            }
        }
        return implode(',', $items);
    }
}
