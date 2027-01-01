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

namespace local_aiintegration\oauth;

use local_aiintegration\audit\logger;
use local_aiintegration\config;
use local_aiintegration\permission\engine;
use local_aiintegration\token\manager;

/**
 * The token and revocation endpoint logic.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class token_service {
    /**
     * Handle a token request.
     *
     * @param array $post Form parameters of the request.
     * @return array The token response.
     * @throws oauth_exception When the request is refused.
     */
    public static function handle(array $post): array {
        if (!config::oauth_enabled()) {
            throw new oauth_exception('temporarily_unavailable', 'Sign-in for AI assistants is not enabled on this site.', 503);
        }
        $string = fn(string $name): string => is_string($post[$name] ?? null) ? $post[$name] : '';
        $client = client_registry::find($string('client_id'));
        if (!$client) {
            throw new oauth_exception('invalid_client', 'Unknown client.', 401);
        }
        if ($string('resource') !== '' && !metadata::is_our_resource($string('resource'))) {
            throw new oauth_exception('invalid_target', 'The resource parameter does not name this MCP server.');
        }
        switch ($string('grant_type')) {
            case 'authorization_code':
                return self::exchange_code($client, $string('code'), $string('redirect_uri'), $string('code_verifier'));
            case 'refresh_token':
                return self::refresh($client, $string('refresh_token'));
            default:
                throw new oauth_exception('unsupported_grant_type', 'Supported grant types: authorization_code, refresh_token.');
        }
    }

    /**
     * Exchange an authorization code for tokens.
     *
     * @param \stdClass $client The client record.
     * @param string $code The authorization code.
     * @param string $redirecturi The redirect URI of the authorization request.
     * @param string $verifier The PKCE code verifier.
     * @return array The token response.
     * @throws oauth_exception When the code cannot be exchanged.
     */
    private static function exchange_code(\stdClass $client, string $code, string $redirecturi, string $verifier): array {
        global $DB;

        $invalid = new oauth_exception('invalid_grant', 'The authorization code is invalid, expired or already used.');
        $record = $code === '' ? null : $DB->get_record('local_aiintegration_oacode', ['codehash' => hash('sha256', $code)]);
        if (!$record || $record->oauthclientid != $client->id) {
            throw $invalid;
        }
        if ($record->timeused) {
            // A code presented twice means it leaked. Withdraw what was issued for it.
            if ($record->tokenid) {
                $DB->set_field_select(
                    manager::TABLE,
                    'timerevoked',
                    time(),
                    'id = :id AND timerevoked = 0',
                    ['id' => $record->tokenid]
                );
                self::log('oauth_code_replay', $record->userid, $record->tokenid);
            }
            throw $invalid;
        }
        // Claim the code before anything else, so that two simultaneous requests cannot both use it.
        $DB->execute(
            'UPDATE {local_aiintegration_oacode} SET timeused = :now WHERE id = :id AND timeused = 0',
            ['now' => time(), 'id' => $record->id]
        );
        if ($record->timeexpires < time() || $record->redirecturi !== $redirecturi) {
            throw $invalid;
        }
        if (
            !preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier)
                || !hash_equals($record->codechallenge, self::base64url(hash('sha256', $verifier, true)))
        ) {
            throw $invalid;
        }
        $user = $DB->get_record('user', ['id' => $record->userid]);
        if (!$user || !engine::can_use($user)) {
            throw new oauth_exception('access_denied', 'This account cannot connect AI assistants.');
        }

        [$token, $access, $refresh] = manager::issue_oauth(
            $user,
            $client,
            $record->scope,
            array_filter(explode(',', (string) $record->toolsets))
        );
        $DB->set_field('local_aiintegration_oacode', 'tokenid', $token->id, ['id' => $record->id]);
        client_registry::touch($client);
        return self::response($token, $access, $refresh);
    }

    /**
     * Exchange a refresh token for a new access token and a new refresh token.
     *
     * @param \stdClass $client The client record.
     * @param string $refresh The refresh token.
     * @return array The token response.
     * @throws oauth_exception When the refresh token cannot be used.
     */
    private static function refresh(\stdClass $client, string $refresh): array {
        global $DB;

        $invalid = new oauth_exception('invalid_grant', 'The refresh token is invalid, expired or revoked.');
        if (!preg_match('/^mar_[A-Za-z0-9_-]{43}$/', $refresh)) {
            throw $invalid;
        }
        $hash = hash('sha256', $refresh);
        $reused = $DB->get_record(manager::TABLE, ['prevrefreshhash' => $hash]);
        if ($reused) {
            // An already-replaced refresh token came back: either it leaked or the client is confused. End the grant.
            if (!$reused->timerevoked) {
                $DB->set_field(manager::TABLE, 'timerevoked', time(), ['id' => $reused->id]);
                self::log('oauth_refresh_reuse', $reused->userid, $reused->id);
            }
            throw $invalid;
        }
        $token = $DB->get_record(manager::TABLE, ['refreshhash' => $hash]);
        if (!$token || $token->oauthclientid != $client->id || $token->timerevoked || $token->refreshexpires <= time()) {
            throw $invalid;
        }
        $user = $DB->get_record('user', ['id' => $token->userid]);
        if (!$user || !engine::can_use($user)) {
            throw $invalid;
        }
        [$token, $access, $newrefresh] = manager::rotate_oauth($token);
        client_registry::touch($client);
        return self::response($token, $access, $newrefresh);
    }

    /**
     * Revoke a token (RFC 7009). Unknown tokens are ignored, as the specification requires.
     *
     * @param array $post Form parameters: token, and optionally client_id.
     */
    public static function revoke(array $post): void {
        global $DB;

        $value = is_string($post['token'] ?? null) ? $post['token'] : '';
        if ($value === '') {
            throw new oauth_exception('invalid_request', 'token is required.');
        }
        $hash = hash('sha256', $value);
        $token = $DB->get_record_select(
            manager::TABLE,
            '(tokenhash = :h1 OR refreshhash = :h2) AND oauthclientid IS NOT NULL',
            ['h1' => $hash, 'h2' => $hash]
        );
        if ($token && !$token->timerevoked) {
            $DB->set_field(manager::TABLE, 'timerevoked', time(), ['id' => $token->id]);
            self::log('token_revoked', $token->userid, $token->id);
        }
    }

    /**
     * Build a token response.
     *
     * @param \stdClass $token The token record.
     * @param string $access The access token.
     * @param string $refresh The refresh token.
     * @return array
     */
    private static function response(\stdClass $token, string $access, string $refresh): array {
        return [
            'access_token' => $access,
            'token_type' => 'Bearer',
            'expires_in' => max(1, $token->timeexpires - time()),
            'refresh_token' => $refresh,
            'scope' => $token->scope === manager::SCOPE_WRITE
                ? metadata::SCOPE_READ . ' ' . metadata::SCOPE_WRITE : metadata::SCOPE_READ,
        ];
    }

    /**
     * Record a security event about a token.
     *
     * @param string $type Event type.
     * @param int $userid Owner of the token.
     * @param int $tokenid The token.
     */
    private static function log(string $type, int $userid, int $tokenid): void {
        logger::log(['eventtype' => $type, 'userid' => $userid, 'tokenid' => $tokenid, 'status' => 'success',
            'ip' => getremoteaddr('')]);
    }

    /**
     * Base64url without padding.
     *
     * @param string $bytes Raw bytes.
     * @return string
     */
    private static function base64url(string $bytes): string {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
