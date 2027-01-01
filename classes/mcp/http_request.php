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

/**
 * The parts of an HTTP request the MCP endpoint needs, detached from PHP globals so they can be tested.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class http_request {
    /** @var string Upper-case HTTP method. */
    public string $method;

    /** @var string[] Header values keyed by lower-case header name. */
    public array $headers = [];

    /** @var string Raw request body. */
    public string $body;

    /** @var string Source address. */
    public string $ip;

    /** @var bool Whether the request arrived over HTTPS. */
    public bool $ishttps;

    /** @var int Declared or actual body length in bytes. */
    public int $contentlength;

    /**
     * Constructor.
     *
     * @param string $method HTTP method.
     * @param array $headers Header values keyed by header name, any case.
     * @param string $body Raw body.
     * @param string $ip Source address.
     * @param bool $ishttps Whether the request arrived over HTTPS.
     * @param int|null $contentlength Declared body length, defaults to the actual length.
     */
    public function __construct(
        string $method,
        array $headers = [],
        string $body = '',
        string $ip = '0.0.0.0',
        bool $ishttps = true,
        ?int $contentlength = null
    ) {
        $this->method = strtoupper($method);
        foreach ($headers as $name => $value) {
            $this->headers[strtolower($name)] = trim((string) $value);
        }
        $this->body = $body;
        $this->ip = $ip;
        $this->ishttps = $ishttps;
        $this->contentlength = $contentlength ?? strlen($body);
    }

    /**
     * Get a header.
     *
     * @param string $name Header name, any case.
     * @return string|null Null when the header was not sent.
     */
    public function header(string $name): ?string {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * Build the request from the PHP environment. The body is read only up to one byte past the limit.
     *
     * @param int $maxbody Maximum body size that will be accepted.
     * @return self
     */
    public static function from_globals(int $maxbody): self {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (strpos($key, 'HTTP_') === 0) {
                $headers[str_replace('_', '-', substr($key, 5))] = $value;
            }
        }
        foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $key => $name) {
            if (isset($_SERVER[$key])) {
                $headers[$name] = $_SERVER[$key];
            }
        }
        // Some server configurations hide the Authorization header from PHP.
        if (!isset($headers['AUTHORIZATION']) && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $headers['authorization'] = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }
        $declared = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : null;
        $body = '';
        if ($declared === null || $declared <= $maxbody) {
            $body = (string) file_get_contents('php://input', false, null, 0, $maxbody + 1);
        }
        return new self(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            $headers,
            $body,
            getremoteaddr('0.0.0.0'),
            is_https(),
            max($declared ?? 0, strlen($body))
        );
    }
}
