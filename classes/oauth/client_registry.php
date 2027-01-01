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

/**
 * The OAuth clients (AI applications) known to the authorization server.
 *
 * Clients are public clients identified either by an id issued through dynamic registration or by the URL
 * of a client metadata document. Everything a client says about itself is untrusted and only displayed.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client_registry {
    /** @var string Database table. */
    public const TABLE = 'local_aiintegration_oaclient';

    /** @var int How long a fetched client metadata document is trusted, in seconds. */
    private const CIMD_TTL = 3600;

    /** @var int Largest client metadata document accepted, in bytes. */
    private const MAX_DOCUMENT = 65536;

    /** @var string[] URI schemes that can never be redirect targets. */
    private const FORBIDDEN_SCHEMES = ['javascript', 'data', 'file', 'vbscript', 'blob', 'about', 'ftp', 'ws', 'wss'];

    /**
     * Register a client dynamically (RFC 7591).
     *
     * @param array $metadata Client metadata as sent by the client.
     * @param string $ip Address of the registrant.
     * @return \stdClass The client record.
     * @throws oauth_exception When registration is off or the metadata is unacceptable.
     */
    public static function register(array $metadata, string $ip): \stdClass {
        global $DB;

        if (!config::is_on('oauthdcr')) {
            throw new oauth_exception('access_denied', 'Dynamic client registration is not enabled on this site.', 403);
        }
        $uris = self::clean_redirect_uris($metadata['redirect_uris'] ?? null);
        $method = $metadata['token_endpoint_auth_method'] ?? 'none';
        if ($method !== 'none') {
            throw new oauth_exception(
                'invalid_client_metadata',
                'Only public clients are supported: token_endpoint_auth_method must be "none".'
            );
        }
        $grants = $metadata['grant_types'] ?? ['authorization_code'];
        if (
            !is_array($grants) || array_diff($grants, ['authorization_code', 'refresh_token'])
                || !in_array('authorization_code', $grants, true)
        ) {
            throw new oauth_exception(
                'invalid_client_metadata',
                'grant_types may only contain authorization_code and refresh_token.'
            );
        }
        $responses = $metadata['response_types'] ?? ['code'];
        if ($responses !== ['code']) {
            throw new oauth_exception('invalid_client_metadata', 'response_types must be ["code"].');
        }

        $clientid = 'mac_' . rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        $now = time();
        $record = (object) [
            'clientidhash' => hash('sha256', $clientid),
            'clientid' => $clientid,
            'source' => 'dcr',
            'name' => self::clean_name($metadata['client_name'] ?? null),
            'redirecturis' => json_encode($uris, JSON_UNESCAPED_SLASHES),
            'registrationip' => \core_text::substr($ip, 0, 45),
            'timecreated' => $now,
            'timemodified' => $now,
            'timelastused' => null,
        ];
        $record->id = $DB->insert_record(self::TABLE, $record);
        return $record;
    }

    /**
     * Find a client by its identifier, fetching its metadata document when the identifier is a URL.
     *
     * @param string $clientid The client_id parameter.
     * @return \stdClass|null The client record, or null when the client is unknown or unacceptable.
     */
    public static function find(string $clientid): ?\stdClass {
        global $DB;

        if ($clientid === '' || strlen($clientid) > 2000) {
            return null;
        }
        $record = $DB->get_record(self::TABLE, ['clientidhash' => hash('sha256', $clientid)]);
        if ($record && $record->clientid !== $clientid) {
            return null;
        }
        if (!self::is_metadata_document_url($clientid)) {
            return $record && $record->source === 'dcr' ? $record : null;
        }
        if (!config::is_on('oauthcimd')) {
            return null;
        }
        if ($record && $record->timemodified > time() - self::CIMD_TTL) {
            return $record;
        }
        $document = self::fetch_metadata_document($clientid);
        if ($document === null) {
            return null;
        }
        $now = time();
        $values = [
            'name' => self::clean_name($document['client_name']),
            'redirecturis' => json_encode($document['redirect_uris'], JSON_UNESCAPED_SLASHES),
            'timemodified' => $now,
        ];
        if ($record) {
            $DB->update_record(self::TABLE, (object) (['id' => $record->id] + $values));
            return (object) array_merge((array) $record, $values);
        }
        $record = (object) ([
            'clientidhash' => hash('sha256', $clientid),
            'clientid' => $clientid,
            'source' => 'cimd',
            'registrationip' => null,
            'timecreated' => $now,
            'timelastused' => null,
        ] + $values);
        $record->id = $DB->insert_record(self::TABLE, $record);
        return $record;
    }

    /**
     * Whether a client identifier has the form of a client metadata document URL: https with a path.
     *
     * @param string $clientid The client identifier.
     * @return bool
     */
    public static function is_metadata_document_url(string $clientid): bool {
        $parts = parse_url($clientid);
        return is_array($parts) && ($parts['scheme'] ?? '') === 'https' && !empty($parts['host'])
            && !empty($parts['path']) && $parts['path'] !== '/' && !isset($parts['fragment'])
            && !isset($parts['user']) && !isset($parts['pass']);
    }

    /**
     * Fetch and validate a client metadata document.
     *
     * Moodle's HTTP client refuses hosts and ports the site's security settings block, which prevents this
     * from being used to reach internal addresses.
     *
     * @param string $url The document URL, which is also the client identifier.
     * @return array|null The validated document, or null when it cannot be used.
     */
    private static function fetch_metadata_document(string $url): ?array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $curl = new \curl();
        $body = $curl->get($url, null, [
            'CURLOPT_TIMEOUT' => 5,
            'CURLOPT_CONNECTTIMEOUT' => 5,
            'CURLOPT_FOLLOWLOCATION' => false,
            'CURLOPT_MAXREDIRS' => 0,
        ]);
        $info = $curl->get_info();
        if (
            $curl->get_errno() || (int) ($info['http_code'] ?? 0) !== 200 || !is_string($body)
                || strlen($body) > self::MAX_DOCUMENT
        ) {
            return null;
        }
        $document = json_decode($body, true);
        if (
            !is_array($document) || ($document['client_id'] ?? null) !== $url
                || !is_string($document['client_name'] ?? null)
        ) {
            return null;
        }
        try {
            $document['redirect_uris'] = self::clean_redirect_uris($document['redirect_uris'] ?? null);
        } catch (oauth_exception $e) {
            return null;
        }
        return $document;
    }

    /**
     * Validate a list of redirect URIs.
     *
     * @param mixed $uris The redirect_uris value.
     * @return string[]
     * @throws oauth_exception When the list is missing or contains an unacceptable URI.
     */
    private static function clean_redirect_uris($uris): array {
        if (!is_array($uris) || !$uris || count($uris) > 20) {
            throw new oauth_exception('invalid_redirect_uri', 'redirect_uris must list between 1 and 20 URIs.');
        }
        foreach ($uris as $uri) {
            if (!is_string($uri) || !self::is_acceptable_redirect_uri($uri)) {
                throw new oauth_exception('invalid_redirect_uri', 'A redirect URI is not acceptable. Use https, '
                    . 'http on a loopback address, or an application-specific scheme, without a fragment.');
            }
        }
        return array_values(array_unique($uris));
    }

    /**
     * Whether a URI may be used as a redirect target at all.
     *
     * @param string $uri The URI.
     * @return bool
     */
    public static function is_acceptable_redirect_uri(string $uri): bool {
        $forbidden = '/[\s<>"\\\\^\x60{|}\x00-\x1f]/';
        if ($uri === '' || strlen($uri) > 2000 || preg_match($forbidden, $uri) || strpos($uri, '#') !== false) {
            return false;
        }
        if (!preg_match('/^([a-zA-Z][a-zA-Z0-9+.-]*):/', $uri, $matches)) {
            return false;
        }
        $scheme = strtolower($matches[1]);
        if (in_array($scheme, self::FORBIDDEN_SCHEMES, true)) {
            return false;
        }
        if ($scheme === 'https' || $scheme === 'http') {
            $parts = parse_url($uri);
            if (empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
                return false;
            }
            return $scheme === 'https' || self::is_loopback($parts['host']);
        }
        // An application-specific scheme of a native client.
        return true;
    }

    /**
     * Whether a redirect URI presented in a request is one the client registered.
     *
     * Matching is exact, except that the port of a loopback address may differ, as native clients pick a free
     * port at run time (RFC 8252).
     *
     * @param \stdClass $client The client record.
     * @param string $uri The redirect_uri parameter.
     * @return bool
     */
    public static function redirect_uri_matches(\stdClass $client, string $uri): bool {
        if (!self::is_acceptable_redirect_uri($uri)) {
            return false;
        }
        $registered = json_decode($client->redirecturis, true) ?: [];
        if (in_array($uri, $registered, true)) {
            return true;
        }
        $given = parse_url($uri);
        if (($given['scheme'] ?? '') !== 'http' || !self::is_loopback($given['host'] ?? '')) {
            return false;
        }
        unset($given['port']);
        foreach ($registered as $candidate) {
            $parts = parse_url($candidate);
            if (is_array($parts) && ($parts['scheme'] ?? '') === 'http' && self::is_loopback($parts['host'] ?? '')) {
                unset($parts['port']);
                if ($parts == $given) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Whether a host is a loopback address.
     *
     * @param string $host Host name or address.
     * @return bool
     */
    private static function is_loopback(string $host): bool {
        return in_array(strtolower($host), ['localhost', '127.0.0.1', '[::1]', '::1'], true);
    }

    /**
     * Tidy a self-reported client name for display.
     *
     * @param mixed $name The client_name value.
     * @return string
     */
    private static function clean_name($name): string {
        $name = is_string($name) ? trim(clean_param($name, PARAM_TEXT)) : '';
        $name = \core_text::substr(preg_replace('/\s+/', ' ', $name), 0, 100);
        return $name === '' ? 'Unnamed application' : $name;
    }

    /**
     * Record that a client was just used.
     *
     * @param \stdClass $client The client record.
     */
    public static function touch(\stdClass $client): void {
        global $DB;
        $DB->set_field(self::TABLE, 'timelastused', time(), ['id' => $client->id]);
    }

    /**
     * Delete expired authorization codes, and clients that hold no token and have not been used for a month.
     *
     * @return int Number of clients deleted.
     */
    public static function cleanup(): int {
        global $DB;

        $DB->delete_records_select('local_aiintegration_oacode', 'timeexpires < :cutoff', ['cutoff' => time() - DAYSECS]);
        $cutoff = time() - 30 * DAYSECS;
        $select = 'timecreated < :c1 AND (timelastused IS NULL OR timelastused < :c2)
               AND NOT EXISTS (SELECT 1 FROM {local_aiintegration_token} t WHERE t.oauthclientid = {' . self::TABLE . '}.id)
               AND NOT EXISTS (SELECT 1 FROM {local_aiintegration_oacode} c WHERE c.oauthclientid = {' . self::TABLE . '}.id)';
        $params = ['c1' => $cutoff, 'c2' => $cutoff];
        $count = $DB->count_records_select(self::TABLE, $select, $params);
        $DB->delete_records_select(self::TABLE, $select, $params);
        return $count;
    }
}
