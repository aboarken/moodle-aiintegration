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

namespace local_aiintegration\mcp;

use local_aiintegration\audit\logger;
use local_aiintegration\auth\auth_exception;
use local_aiintegration\auth\authenticator;
use local_aiintegration\config;
use local_aiintegration\ratelimit\limiter;
use local_aiintegration\token\manager;

/**
 * MCP transport layer: the Streamable HTTP endpoint.
 *
 * Handles everything that happens before a JSON-RPC message is interpreted: origin validation, method and
 * size checks, authentication and rate limiting.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class endpoint {
    /** @var int Application error code used for transport-level rejections. */
    private const TRANSPORT_ERROR = -32000;

    /**
     * Handle a request.
     *
     * @param http_request $request The request.
     * @return http_response
     */
    public static function handle(http_request $request): http_response {
        try {
            return self::process($request);
        } catch (\Throwable $e) {
            debugging('local_aiintegration endpoint failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return server::error(500, null, server::INTERNAL_ERROR, 'Internal error.');
        }
    }

    /**
     * Run the transport checks and pass the message on.
     *
     * @param http_request $request The request.
     * @return http_response
     */
    private static function process(http_request $request): http_response {
        if (!config::is_on('enabled')) {
            return self::reject($request, 503, 'disabled', 'The AI integration is not enabled on this site.');
        }

        // Origin validation protects browser users against DNS rebinding and cross-site requests.
        $cors = [];
        $origin = $request->header('origin');
        if ($origin !== null) {
            if (!self::is_origin_allowed($origin)) {
                return self::reject($request, 403, 'origin', 'Origin not allowed.');
            }
            $cors = [
                'Access-Control-Allow-Origin' => $origin,
                'Vary' => 'Origin',
                'Access-Control-Allow-Methods' => 'POST, OPTIONS',
                'Access-Control-Allow-Headers' => 'Authorization, Content-Type, Accept, MCP-Protocol-Version, '
                    . 'Mcp-Method, Mcp-Name, Mcp-Session-Id',
                'Access-Control-Expose-Headers' => 'WWW-Authenticate, Retry-After',
                'Access-Control-Max-Age' => '600',
            ];
        }
        if ($request->method === 'OPTIONS') {
            return new http_response(204, null, $cors + ['Allow' => 'POST, OPTIONS']);
        }
        if ($request->method !== 'POST') {
            // No server-initiated streams and no sessions, so GET and DELETE have nothing to act on.
            $response = server::error(405, null, self::TRANSPORT_ERROR, 'Method not allowed. Use POST.');
            $response->headers = $cors + ['Allow' => 'POST, OPTIONS'];
            return $response;
        }
        if (config::is_on('requirehttps') && !$request->ishttps) {
            return self::reject($request, 403, 'https', 'HTTPS is required.', $cors);
        }
        if ($request->contentlength > config::get_int('maxpayload')) {
            return self::reject($request, 413, 'payload', 'Request body too large.', $cors);
        }
        $contenttype = strtolower(trim(explode(';', (string) $request->header('content-type'))[0]));
        if ($contenttype !== 'application/json') {
            return self::reject($request, 415, 'contenttype', 'Content-Type must be application/json.', $cors);
        }

        // Authentication, with a brake on repeated failures from one address.
        $failurelimit = config::get_int('ratelimitauthfail');
        $wait = limiter::peek('authfail:' . $request->ip, $failurelimit);
        if ($wait) {
            return self::reject($request, 429, 'authfail_limit', 'Too many failed attempts.', $cors + ['Retry-After' => $wait]);
        }
        try {
            $identity = authenticator::authenticate($request);
        } catch (auth_exception $e) {
            limiter::hit('authfail:' . $request->ip, $failurelimit);
            logger::log([
                'eventtype' => 'auth_failure',
                'userid' => $e->token->userid ?? null,
                'tokenid' => $e->token->id ?? null,
                'tokenhint' => $e->token->tokenhint ?? null,
                'status' => 'denied',
                'errorcode' => $e->reason,
                'ip' => $request->ip,
            ]);
            // One response for every cause, so a caller cannot tell a wrong token from an expired one.
            $challenge = 'Bearer realm="Moodle AI Integration"';
            if (config::oauth_enabled()) {
                // Tells OAuth-capable clients where to find the authorization server (RFC 9728). Clients request
                // exactly the scopes named here, so both are named; the user then chooses on the consent page,
                // where read-only is preselected.
                $challenge .= ', resource_metadata="' . config::oauth_url('resource') . '"'
                    . ', scope="' . \local_aiintegration\oauth\metadata::SCOPE_READ . ' '
                    . \local_aiintegration\oauth\metadata::SCOPE_WRITE . '"';
            }
            if ($e->reason !== 'missing') {
                $challenge .= ', error="invalid_token"';
            }
            $response = server::error(401, null, self::TRANSPORT_ERROR, 'Unauthorized. Provide a valid access token '
                . 'in the Authorization header using the Bearer scheme.');
            $response->headers = $cors + ['WWW-Authenticate' => $challenge];
            return $response;
        }

        $identity->client = $identity->token->lastclient;
        $wait = max(
            limiter::hit('token:' . $identity->token->id, config::get_int('ratelimittoken')),
            limiter::hit('user:' . $identity->user->id, config::get_int('ratelimituser'))
        );
        if ($wait) {
            logger::log([
                'eventtype' => 'rate_limited',
                'userid' => $identity->user->id,
                'tokenid' => $identity->token->id,
                'tokenhint' => $identity->token->tokenhint,
                'status' => 'denied',
                'errorcode' => 'rate_limited',
                'ip' => $request->ip,
                'client' => $identity->client,
            ]);
            $response = server::error(429, null, self::TRANSPORT_ERROR, 'Rate limit exceeded. Retry after '
                . $wait . ' seconds.');
            $response->headers = $cors + ['Retry-After' => (string) $wait];
            return $response;
        }

        $response = server::handle($request, $identity);
        manager::touch($identity->token, $request->ip, $identity->client);
        $response->headers = $cors + $response->headers;
        return $response;
    }

    /**
     * Whether a browser origin may call the endpoint: the site itself, or one the administrator listed.
     *
     * @param string $origin Value of the Origin header.
     * @return bool
     */
    public static function is_origin_allowed(string $origin): bool {
        global $CFG;

        $origin = rtrim(strtolower($origin), '/');
        $site = parse_url($CFG->wwwroot);
        $siteorigin = strtolower($site['scheme'] . '://' . $site['host'] . (isset($site['port']) ? ':' . $site['port'] : ''));
        if ($origin === $siteorigin) {
            return true;
        }
        $allowed = array_map(fn($o) => rtrim(strtolower($o), '/'), explode(',', config::get_list('allowedorigins')));
        return in_array($origin, $allowed, true);
    }

    /**
     * Reject a request before authentication and record it as a security event.
     *
     * @param http_request $request The request.
     * @param int $status HTTP status.
     * @param string $reason Reason code for the audit log.
     * @param string $message Message for the caller.
     * @param array $headers Response headers.
     * @return http_response
     */
    private static function reject(
        http_request $request,
        int $status,
        string $reason,
        string $message,
        array $headers = []
    ): http_response {
        if ($reason !== 'disabled') {
            logger::log([
                'eventtype' => 'request_rejected',
                'status' => 'denied',
                'errorcode' => $reason,
                'ip' => $request->ip,
            ]);
        }
        $response = server::error($status, null, self::TRANSPORT_ERROR, $message);
        $response->headers = array_map('strval', $headers);
        return $response;
    }
}
