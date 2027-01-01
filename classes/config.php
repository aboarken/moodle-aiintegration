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

namespace local_aiintegration;

/**
 * Typed access to the plugin settings, with the defaults in one place.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config {
    /** @var array Default value of every setting. */
    public const DEFAULTS = [
        'enabled' => 0,
        'requirehttps' => 1,
        'allowsiteadmins' => 0,
        'validityoptions' => '1,2,4,8,12,24,48,72',
        'defaultvalidity' => 8,
        'allowcustomvalidity' => 0,
        'maxvalidity' => 72,
        'maxtokens' => 5,
        'limitpolicy' => 'refuse',
        'ipallowlist' => '',
        'allowedorigins' => '',
        'ratelimittoken' => 60,
        'ratelimituser' => 120,
        'ratelimitauthfail' => 20,
        'maxpayload' => 1048576,
        'maxpagesize' => 50,
        'enabledtoolsets' => 'courses,content,users,communication,grades,calendar,completion,bulk',
        'bulkbatchsize' => 20,
        'confirmwrites' => 0,
        'strictconfirm' => 0,
        'maxuploadbytes' => 524288,
        'allowedfileextensions' => 'pdf,txt,md,csv,rtf,docx,xlsx,pptx,odt,ods,odp,png,jpg,jpeg,gif',
        'allowpackageurl' => 0,
        'maxpackagebytes' => 20971520,
        'tokenretention' => 30,
        'auditenabled' => 1,
        'auditretention' => 180,
        'oauthenabled' => 0,
        'oauthdcr' => 1,
        'oauthcimd' => 1,
        'oauthaccesslifetime' => 60,
        'oauthgrantlifetime' => 30,
    ];

    /**
     * Get a setting, falling back to its default when it has never been saved.
     *
     * @param string $name Setting name.
     * @return mixed
     */
    public static function get(string $name) {
        $value = get_config('local_aiintegration', $name);
        if ($value === false || $value === null) {
            return self::DEFAULTS[$name] ?? null;
        }
        return $value;
    }

    /**
     * Get a setting as an integer.
     *
     * @param string $name Setting name.
     * @return int
     */
    public static function get_int(string $name): int {
        return (int) self::get($name);
    }

    /**
     * Whether a boolean setting is on.
     *
     * @param string $name Setting name.
     * @return bool
     */
    public static function is_on(string $name): bool {
        return !empty(self::get($name));
    }

    /**
     * The token validity choices, in hours, that the administrator allows.
     *
     * @return int[]
     */
    public static function validity_options(): array {
        $options = array_filter(array_map('intval', explode(',', (string) self::get('validityoptions'))), fn($h) => $h > 0);
        $options = array_values(array_unique($options));
        sort($options);
        if (!$options) {
            $options = [self::DEFAULTS['defaultvalidity']];
        }
        return $options;
    }

    /**
     * The validity, in hours, preselected when generating a token.
     *
     * @return int
     */
    public static function default_validity(): int {
        $default = self::get_int('defaultvalidity');
        $options = self::validity_options();
        return in_array($default, $options, true) ? $default : $options[0];
    }

    /**
     * Whether a requested validity, in hours, is permitted.
     *
     * @param int $hours Requested validity.
     * @return bool
     */
    public static function is_validity_allowed(int $hours): bool {
        if ($hours < 1) {
            return false;
        }
        if (in_array($hours, self::validity_options(), true)) {
            return true;
        }
        return self::is_on('allowcustomvalidity') && $hours <= max(1, self::get_int('maxvalidity'));
    }

    /**
     * Turn a multi-line or comma separated setting into the comma separated form address_in_subnet() expects.
     *
     * @param string $name Setting name.
     * @return string Empty when no restriction is configured.
     */
    public static function get_list(string $name): string {
        $items = preg_split('/[\s,]+/', (string) self::get($name), -1, PREG_SPLIT_NO_EMPTY);
        return implode(',', $items);
    }

    /**
     * The URL of the MCP endpoint.
     *
     * @return \moodle_url
     */
    public static function endpoint_url(): \moodle_url {
        return new \moodle_url('/local/aiintegration/mcp.php');
    }

    /**
     * The OAuth issuer identifier of this site's authorization server.
     *
     * @return string
     */
    public static function oauth_issuer(): string {
        return (new \moodle_url('/local/aiintegration/oauth.php'))->out(false);
    }

    /**
     * The URL of an OAuth endpoint.
     *
     * @param string $name authorize, token, register, revoke or resource.
     * @return string
     */
    public static function oauth_url(string $name): string {
        return (new \moodle_url('/local/aiintegration/oauth/' . $name . '.php'))->out(false);
    }

    /**
     * Whether sign-in through OAuth is available.
     *
     * @return bool
     */
    public static function oauth_enabled(): bool {
        return self::is_on('enabled') && self::is_on('oauthenabled');
    }
}
