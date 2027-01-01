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
use local_aiintegration\ratelimit\limiter;

/**
 * Shared plumbing of the OAuth endpoints that answer with JSON.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class http {
    /**
     * Send a JSON response and stop.
     *
     * These endpoints use no cookies, so any origin may read them; browser-based clients depend on that.
     *
     * @param int $status HTTP status.
     * @param array|null $body JSON body, or null for none.
     * @param array $headers Extra headers.
     */
    public static function respond(int $status, ?array $body, array $headers = []): void {
        http_response_code($status);
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, MCP-Protocol-Version');
        header('Cache-Control: no-store');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        foreach ($headers as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($body !== null) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    /**
     * Common checks at the start of a JSON endpoint: preflight, method, availability and rate limit.
     *
     * @param string[] $methods Allowed HTTP methods.
     * @param string $bucket Rate limit bucket name.
     * @param int $limit Requests per minute allowed from one address.
     */
    public static function start(array $methods, string $bucket, int $limit): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if ($method === 'OPTIONS') {
            self::respond(204, null);
        }
        if (!in_array($method, $methods, true)) {
            self::respond(
                405,
                ['error' => 'invalid_request', 'error_description' => 'Method not allowed.'],
                ['Allow' => implode(', ', $methods)]
            );
        }
        if (!config::oauth_enabled()) {
            self::respond(404, ['error' => 'temporarily_unavailable',
                'error_description' => 'Sign-in for AI assistants is not enabled on this site.']);
        }
        if (config::is_on('requirehttps') && !is_https()) {
            self::respond(403, ['error' => 'invalid_request', 'error_description' => 'HTTPS is required.']);
        }
        $wait = limiter::hit('oauth_' . $bucket . ':' . getremoteaddr('0.0.0.0'), $limit);
        if ($wait) {
            self::respond(
                429,
                ['error' => 'temporarily_unavailable', 'error_description' => 'Too many requests.'],
                ['Retry-After' => (string) $wait]
            );
        }
    }

    /**
     * The parameters of a POST request, from a form body or a JSON body.
     *
     * @param bool $json Whether the body is JSON instead of a form.
     * @return array
     */
    public static function body(bool $json = false): array {
        if (!$json) {
            // phpcs:ignore moodle.Security.Superglobals -- OAuth form parameters are validated individually by the callers.
            return array_filter($_POST, 'is_string');
        }
        $raw = (string) file_get_contents('php://input', false, null, 0, 65537);
        $decoded = strlen($raw) > 65536 ? null : json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}
