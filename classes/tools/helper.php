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

/**
 * Formatting helpers shared by tools.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class helper {
    /** @var int Longest free-text value returned in one field. */
    public const MAX_TEXT = 2000;

    /**
     * A short Moodle string (a name or title) as plain text, with filters applied.
     *
     * @param string|null $text The stored value.
     * @param \context $context Context the value belongs to.
     * @return string
     */
    public static function plain_string(?string $text, \context $context): string {
        $formatted = format_string((string) $text, true, ['context' => $context, 'escape' => false]);
        return trim(html_entity_decode(strip_tags($formatted), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Rich text (a description or summary) as plain text, truncated to a safe size.
     *
     * @param string|null $text The stored value.
     * @param int|string|null $format The stored text format.
     * @param \context $context Context the value belongs to.
     * @return string
     */
    public static function plain_text(?string $text, $format, \context $context): string {
        if ($text === null || trim($text) === '') {
            return '';
        }
        $html = format_text($text, $format ?? FORMAT_HTML, ['context' => $context, 'para' => false]);
        // Keep the wording exactly as written; html_to_text() would restyle it (upper-case headings and bold).
        $html = preg_replace('#<(script|style)\b.*?</\1>#is', '', $html);
        $html = preg_replace('#<br\s*/?>|</(p|div|li|tr|h[1-6]|blockquote)>#i', "\n", $html);
        $plain = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = trim(preg_replace(['/[ \t\x{00A0}]+/u', '/ ?\n ?/', '/\n{3,}/'], [' ', "\n", "\n\n"], $plain));
        if (\core_text::strlen($plain) > self::MAX_TEXT) {
            $plain = \core_text::substr($plain, 0, self::MAX_TEXT) . ' [truncated]';
        }
        return $plain;
    }

    /**
     * A timestamp as an ISO 8601 UTC string.
     *
     * @param int|string|null $timestamp Unix timestamp; zero and null mean "not set".
     * @return string|null
     */
    public static function iso_date($timestamp): ?string {
        return empty($timestamp) ? null : gmdate('Y-m-d\TH:i:s\Z', (int) $timestamp);
    }

    /**
     * JSON Schema for an optional ISO 8601 date.
     *
     * @param string $description What the date is.
     * @return array
     */
    public static function date_schema(string $description): array {
        return ['type' => ['string', 'null'], 'description' => $description . ' ISO 8601 in UTC, or null when not set.'];
    }
}
