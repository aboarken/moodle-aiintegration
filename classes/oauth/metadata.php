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
 * The discovery documents of the OAuth authorization server and of the MCP endpoint as a protected resource.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class metadata {
    /** @var string Scope for read-only access. */
    public const SCOPE_READ = 'moodle:read';

    /** @var string Scope for read and write access. */
    public const SCOPE_WRITE = 'moodle:write';

    /**
     * Authorization server metadata (RFC 8414), also served in the OpenID Connect discovery location.
     *
     * @return array
     */
    public static function authorization_server(): array {
        $issuer = config::oauth_issuer();
        $document = [
            'issuer' => $issuer,
            'authorization_endpoint' => config::oauth_url('authorize'),
            'token_endpoint' => config::oauth_url('token'),
            'revocation_endpoint' => config::oauth_url('revoke'),
            'scopes_supported' => [self::SCOPE_READ, self::SCOPE_WRITE],
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'revocation_endpoint_auth_methods_supported' => ['none'],
            'authorization_response_iss_parameter_supported' => true,
            'client_id_metadata_document_supported' => config::is_on('oauthcimd'),
            'service_documentation' => 'https://modelcontextprotocol.io/',
            // This server is not an OpenID provider and issues no ID tokens. The members below exist only because
            // clients that find this document through the OpenID discovery location require them to be present.
            'jwks_uri' => $issuer . '/jwks',
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => ['RS256'],
        ];
        if (config::is_on('oauthdcr')) {
            $document['registration_endpoint'] = config::oauth_url('register');
        }
        return $document;
    }

    /**
     * Protected resource metadata (RFC 9728) for the MCP endpoint.
     *
     * @return array
     */
    public static function protected_resource(): array {
        return [
            'resource' => config::endpoint_url()->out(false),
            'authorization_servers' => [config::oauth_issuer()],
            'scopes_supported' => [self::SCOPE_READ, self::SCOPE_WRITE],
            'bearer_methods_supported' => ['header'],
            'resource_name' => 'Moodle AI Integration',
        ];
    }

    /**
     * Whether a resource indicator sent by a client names this site's MCP endpoint.
     *
     * @param string $resource The resource parameter.
     * @return bool
     */
    public static function is_our_resource(string $resource): bool {
        $normalise = function (string $url): string {
            $parts = parse_url(trim($url));
            if (empty($parts['scheme']) || empty($parts['host']) || isset($parts['fragment'])) {
                return '';
            }
            return strtolower($parts['scheme'] . '://' . $parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '')
                . rtrim($parts['path'] ?? '', '/');
        };
        $given = $normalise($resource);
        return $given !== '' && $given === $normalise(config::endpoint_url()->out(false));
    }
}
