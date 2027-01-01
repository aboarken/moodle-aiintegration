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

namespace local_aiintegration\tools;

use local_aiintegration\config;
use local_aiintegration\execution\tool_exception;

/**
 * Content packages (H5P, SCORM): taking one from the request or fetching it from a link, and checking it.
 *
 * A package is a zip archive of a megabyte or more, which an AI assistant usually cannot send inside a request.
 * When the administrator allows it, a package can therefore be named by an https link, and this server downloads
 * it through Moodle's own HTTP client, which enforces the site's list of blocked hosts and allowed ports.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class packages {
    /**
     * JSON Schema properties for the two ways of supplying a package.
     *
     * @param string $extension File extension of the package type, without the dot.
     * @param string $what Name of the package type for descriptions.
     * @return array
     */
    public static function schema(string $extension, string $what): array {
        return [
            'package' => [
                'type' => 'object',
                'description' => 'The ' . $what . ' package itself (a .' . $extension . ' file), base64 encoded. Only for small '
                    . 'packages: the site limits the size of uploads. Give either this or package_url.',
                'properties' => [
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'File name.'],
                    'content_base64' => ['type' => 'string', 'minLength' => 1, 'description' => 'File content, base64 encoded.'],
                ],
                'required' => ['name', 'content_base64'],
                'additionalProperties' => false,
            ],
            'package_url' => [
                'type' => 'string', 'maxLength' => 2000,
                'description' => 'An https link to the ' . $what . ' package (a .' . $extension . ' file) that the Moodle server '
                    . 'can download without signing in. Only available when the site administrator has allowed fetching '
                    . 'packages from links. Give either this or package.',
            ],
        ];
    }

    /**
     * Check how a package is supplied, without downloading or storing anything.
     *
     * @param array $settings Tool arguments holding package or package_url.
     * @param string $extension Required file extension, without the dot.
     * @param \context $context Where the package will be used, for the upload limit.
     * @return array A descriptor for to_draft(): source, name, and content or url.
     * @throws tool_exception When the package is not acceptable.
     */
    public static function check(array $settings, string $extension, \context $context): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        if (isset($settings['package']) === isset($settings['package_url'])) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: give exactly one of package and package_url.');
        }
        if (isset($settings['package'])) {
            $name = self::clean_name($settings['package']['name'], [$extension]);
            $data = base64_decode($settings['package']['content_base64'], true);
            if ($data === false || $data === '') {
                throw new tool_exception('invalid_file', 'The content of ' . $name . ' is not valid base64.');
            }
            $limit = min(max(0, config::get_int('maxuploadbytes')), (int) get_user_max_upload_file_size($context));
            if (strlen($data) > $limit) {
                throw new tool_exception('invalid_file', $name . ' is too large to upload: ' . strlen($data) . ' bytes. The limit '
                    . 'is ' . $limit . ' bytes. Larger packages have to be given as package_url, if the site allows that, or '
                    . 'uploaded in Moodle.');
            }
            self::require_zip($data, $name);
            return ['source' => 'upload', 'name' => $name, 'content' => $data, 'zip' => true];
        }

        return self::check_url($settings['package_url'], [$extension]) + ['zip' => true];
    }

    /**
     * Check a link to a file, without downloading anything.
     *
     * @param string $link The link as given.
     * @param string[] $extensions File extensions that are acceptable, without the dot.
     * @return array A descriptor for to_draft(): source, name and url.
     * @throws tool_exception When fetching is not allowed or the link is not acceptable.
     */
    public static function check_url(string $link, array $extensions): array {
        if (!config::is_on('allowpackageurl')) {
            throw new tool_exception('package_url_not_allowed', 'This site does not allow fetching files from links. Send '
                . 'the file itself if it is small enough, or upload it in Moodle.');
        }
        $url = trim($link);
        $parts = parse_url($url);
        if (
            !$parts || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user'])
                || clean_param($url, PARAM_URL) !== $url
        ) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: the link must be a plain https link.');
        }
        $name = self::clean_name(rawurldecode(basename($parts['path'] ?? '')), $extensions);
        // Moodle's list of blocked hosts and allowed ports, checked again by its HTTP client when the link is fetched.
        if ((new \curl())->get_security()->url_is_blocked($url)) {
            throw new tool_exception('package_url_blocked', 'This site does not allow fetching from that address.', 'denied');
        }
        return ['source' => 'url', 'name' => $name, 'url' => $url];
    }

    /**
     * Put a checked package in a new draft area of the current user, downloading it first if it was given as a link.
     *
     * @param array $package Descriptor returned by check().
     * @return int Draft item id.
     * @throws tool_exception When the package cannot be fetched, is not a zip archive, or is rejected by the antivirus.
     */
    public static function to_draft(array $package): int {
        if ($package['source'] === 'url') {
            $package['content'] = self::fetch($package['url'], $package['name'], !empty($package['zip']));
        }
        return content::store_draft([['name' => $package['name'], 'content' => $package['content'],
            'size' => strlen($package['content'])]]);
    }

    /**
     * Download a package.
     *
     * @param string $url An https link that passed check().
     * @param string $name File name, for messages.
     * @param bool $zip Whether the result has to be a zip archive.
     * @return string The content.
     * @throws tool_exception When the download fails or the result is not acceptable.
     */
    private static function fetch(string $url, string $name, bool $zip): string {
        $limit = max(1, config::get_int('maxpackagebytes'));
        // Moodle's HTTP client: it refuses blocked hosts and ports. Redirects are not followed, so the address that
        // was checked is the address that is fetched.
        $curl = new \curl();
        $content = $curl->get($url, [], [
            'CURLOPT_FOLLOWLOCATION' => 0,
            'CURLOPT_MAXREDIRS' => 0,
            'CURLOPT_PROTOCOLS' => CURLPROTO_HTTPS,
            'CURLOPT_MAXFILESIZE' => $limit,
            'CURLOPT_CONNECTTIMEOUT' => 15,
            'CURLOPT_TIMEOUT' => 120,
        ]);
        $status = (int) ($curl->get_info()['http_code'] ?? 0);
        // Responses that Moodle's unit tests put in place of the network carry no status.
        $mocked = defined('PHPUNIT_TEST') && PHPUNIT_TEST && $status === 0;
        if ($curl->get_errno() || !is_string($content) || (!$mocked && $status !== 200)) {
            throw new tool_exception('package_not_fetched', 'The package could not be downloaded from that link'
                . ($status ? ' (HTTP status ' . $status . ')' : '') . '. The link must answer directly, without signing in '
                . 'and without a redirect.');
        }
        if (strlen($content) > $limit) {
            throw new tool_exception('invalid_file', 'The package at that link is larger than the ' . $limit . ' bytes this '
                . 'site accepts.');
        }
        if ($zip) {
            self::require_zip($content, $name);
        } else if (content::looks_like_program($content)) {
            throw new tool_exception('invalid_file', 'The content of ' . $name . ' looks like a program or script and is not '
                . 'accepted.');
        }
        return $content;
    }

    /**
     * Clean a file name and require one of the acceptable extensions.
     *
     * @param string $name The name as given.
     * @param string[] $extensions Acceptable extensions, without the dot.
     * @return string
     * @throws tool_exception When the name is not acceptable.
     */
    private static function clean_name(string $name, array $extensions): string {
        $clean = clean_param($name, PARAM_FILE);
        if (
            $clean === '' || $clean !== trim($name) || !in_array(
                strtolower(pathinfo($clean, PATHINFO_EXTENSION)),
                $extensions,
                true
            )
        ) {
            throw new tool_exception('invalid_file', 'The file must have a simple name ending in .' . implode(' or .', $extensions)
                . '.');
        }
        return $clean;
    }

    /**
     * Require content to be a zip archive, which both package types are.
     *
     * @param string $content The content.
     * @param string $name File name, for the message.
     * @throws tool_exception When it is not.
     */
    private static function require_zip(string $content, string $name): void {
        if (strncmp($content, "PK\x03\x04", 4) !== 0) {
            throw new tool_exception('invalid_file', $name . ' is not a package: its content is not a zip archive.');
        }
    }
}
