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
 * An HTTP response produced by the MCP endpoint.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class http_response {
    /** @var int HTTP status code. */
    public int $status;

    /** @var string[] Header values keyed by header name. */
    public array $headers;

    /** @var array|null JSON body before encoding, or null for an empty body. */
    public ?array $json;

    /**
     * Constructor.
     *
     * @param int $status HTTP status code.
     * @param array|null $json Body to encode as JSON, or null for none.
     * @param array $headers Extra headers.
     */
    public function __construct(int $status, ?array $json = null, array $headers = []) {
        $this->status = $status;
        $this->json = $json;
        $this->headers = $headers;
    }

    /**
     * The encoded body.
     *
     * @return string
     */
    public function body(): string {
        if ($this->json === null) {
            return '';
        }
        return json_encode($this->json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    /**
     * Send the response to the client.
     */
    public function send(): void {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        if ($this->json !== null) {
            header('Content-Type: application/json; charset=utf-8');
            echo $this->body();
        }
    }
}
