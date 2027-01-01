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

namespace local_aiintegration\bridge;

use core_external\external_description;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Converts the parameter and return descriptions of Moodle external functions to JSON Schema.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schema_converter {
    /** @var int Deepest structure that is converted; deeper levels are described loosely. */
    private const MAX_DEPTH = 12;

    /**
     * Convert a description.
     *
     * @param external_description|null $description The description; null means "nothing".
     * @param bool $input True for parameters (strict objects), false for return values.
     * @param int $depth Current nesting depth.
     * @return array JSON Schema.
     */
    public static function convert(?external_description $description, bool $input = true, int $depth = 0): array {
        if ($description === null) {
            return ['type' => 'null'];
        }
        if ($depth > self::MAX_DEPTH) {
            return [];
        }
        if ($description instanceof external_value) {
            $schema = ['type' => self::value_type($description->type)];
        } else if ($description instanceof external_single_structure) {
            $properties = [];
            $required = [];
            foreach ($description->keys as $name => $member) {
                $properties[$name] = self::convert($member, $input, $depth + 1);
                if ($member->required == VALUE_REQUIRED) {
                    $required[] = (string) $name;
                }
            }
            $schema = ['type' => 'object', 'properties' => $properties ?: new \stdClass()];
            if ($required) {
                $schema['required'] = $required;
            }
            if ($input) {
                $schema['additionalProperties'] = false;
            }
        } else if ($description instanceof external_multiple_structure) {
            $schema = ['type' => 'array', 'items' => self::convert($description->content, $input, $depth + 1)];
        } else {
            return [];
        }
        if (!$input && $description instanceof external_value) {
            // Moodle lets any returned value be null unless the function says otherwise.
            $schema['type'] = [$schema['type'], 'null'];
        }
        if (is_string($description->desc) && trim($description->desc) !== '') {
            // Written by the plugin's developers; shown to the administrator before approval.
            $schema['description'] = \core_text::substr(trim(clean_param($description->desc, PARAM_TEXT)), 0, 500);
        }
        if (
            $input && $description->required == VALUE_DEFAULT && $description->default !== null
                && !$description instanceof external_single_structure
        ) {
            $schema['default'] = $description->default;
        }
        return $schema;
    }

    /**
     * The JSON type of a Moodle parameter type.
     *
     * @param string $type A PARAM_ constant.
     * @return string
     */
    private static function value_type(string $type): string {
        switch ($type) {
            case PARAM_INT:
                return 'integer';
            case PARAM_FLOAT:
            case PARAM_LOCALISEDFLOAT:
                return 'number';
            case PARAM_BOOL:
                return 'boolean';
            default:
                return 'string';
        }
    }
}
