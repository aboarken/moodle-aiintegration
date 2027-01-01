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

use local_aiintegration\config;
use local_aiintegration\permission\engine;
use local_aiintegration\token\manager;

/**
 * The authorization endpoint logic: validating a request, and turning the user's decision into a redirect.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class authorization {
    /** @var int Lifetime of an authorization code in seconds. */
    public const CODE_LIFETIME = 300;

    /**
     * Validate an authorization request.
     *
     * When the client or the redirect URI cannot be trusted the error must be shown to the user and never
     * redirected; such errors are thrown as invalid_client or invalid_redirect_uri. Later errors carry
     * a request object so the caller can redirect them back to the client.
     *
     * @param array $params Query parameters of the request.
     * @return \stdClass Validated request: client, redirecturi, state, codechallenge, scope, resource.
     * @throws oauth_exception For errors to show to the user.
     * @throws redirect_exception For errors to send back to the client.
     */
    public static function parse_request(array $params): \stdClass {
        if (!config::oauth_enabled()) {
            throw new oauth_exception('temporarily_unavailable', 'Sign-in for AI assistants is not enabled on this site.', 503);
        }
        $string = fn(string $name): string => is_string($params[$name] ?? null) ? $params[$name] : '';

        $client = client_registry::find($string('client_id'));
        if (!$client) {
            throw new oauth_exception('invalid_client', 'The application is not known to this site.');
        }
        $redirecturi = $string('redirect_uri');
        if ($redirecturi === '' || !client_registry::redirect_uri_matches($client, $redirecturi)) {
            throw new oauth_exception(
                'invalid_redirect_uri',
                'The application asked to return to an address it has not registered.'
            );
        }
        $request = (object) [
            'client' => $client,
            'redirecturi' => $redirecturi,
            'state' => $string('state'),
            'codechallenge' => $string('code_challenge'),
            'scope' => manager::SCOPE_READ,
            'resource' => $string('resource'),
        ];
        if (strlen($request->state) > 1000) {
            $request->state = '';
            throw new redirect_exception($request, 'invalid_request', 'state is too long.');
        }
        if ($string('response_type') !== 'code') {
            throw new redirect_exception($request, 'unsupported_response_type', 'Only response_type=code is supported.');
        }
        if (!preg_match('/^[A-Za-z0-9_-]{43,128}$/', $request->codechallenge) || $string('code_challenge_method') !== 'S256') {
            throw new redirect_exception($request, 'invalid_request', 'PKCE with code_challenge_method=S256 is required.');
        }
        if ($request->resource !== '' && !metadata::is_our_resource($request->resource)) {
            throw new redirect_exception($request, 'invalid_target', 'The resource parameter does not name this MCP server.');
        }
        $scopes = preg_split('/\s+/', $string('scope'), -1, PREG_SPLIT_NO_EMPTY);
        if (in_array(metadata::SCOPE_WRITE, $scopes, true)) {
            $request->scope = manager::SCOPE_WRITE;
        }
        return $request;
    }

    /**
     * Record the user's approval and build the redirect that hands the authorization code to the client.
     *
     * @param \stdClass $request The validated request.
     * @param \stdClass $user The approving user.
     * @param string $scope The access the user granted: read or write. Never more than was requested.
     * @param string[] $toolsets Toolsets the user limited the access to; empty for all.
     * @return string Redirect URL.
     * @throws oauth_exception When the user may not use the integration.
     */
    public static function approve(\stdClass $request, \stdClass $user, string $scope, array $toolsets = []): string {
        global $DB;

        if (\core\session\manager::is_loggedinas() || !engine::can_use($user)) {
            throw new oauth_exception('access_denied', 'This account cannot connect AI assistants.', 403);
        }
        if ($scope !== manager::SCOPE_WRITE || $request->scope !== manager::SCOPE_WRITE) {
            $scope = manager::SCOPE_READ;
        }
        $toolsets = array_values(array_intersect(\local_aiintegration\registry\registry::OPTIONAL_TOOLSETS, $toolsets));

        $code = 'mao_' . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $DB->insert_record('local_aiintegration_oacode', (object) [
            'codehash' => hash('sha256', $code),
            'oauthclientid' => $request->client->id,
            'userid' => $user->id,
            'redirecturi' => $request->redirecturi,
            'codechallenge' => $request->codechallenge,
            'scope' => $scope,
            'toolsets' => $toolsets ? implode(',', $toolsets) : null,
            'resource' => $request->resource !== '' ? $request->resource : null,
            'tokenid' => null,
            'timeused' => 0,
            'timeexpires' => time() + self::CODE_LIFETIME,
        ]);
        return self::redirect_url($request, ['code' => $code]);
    }

    /**
     * Build the redirect that reports an error, such as the user's refusal, to the client.
     *
     * @param \stdClass $request The request, validated at least as far as the redirect URI.
     * @param string $error OAuth error code.
     * @param string $description Explanation.
     * @return string Redirect URL.
     */
    public static function error_redirect(\stdClass $request, string $error, string $description): string {
        return self::redirect_url($request, ['error' => $error, 'error_description' => $description]);
    }

    /**
     * Append response parameters, the state and the issuer to the client's redirect URI.
     *
     * @param \stdClass $request The request.
     * @param array $params Response parameters.
     * @return string
     */
    private static function redirect_url(\stdClass $request, array $params): string {
        if ($request->state !== '') {
            $params['state'] = $request->state;
        }
        $params['iss'] = config::oauth_issuer();
        $separator = strpos($request->redirecturi, '?') === false ? '?' : '&';
        return $request->redirecturi . $separator . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }
}
