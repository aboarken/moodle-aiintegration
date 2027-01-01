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

namespace local_aiintegration\execution;

/**
 * Validates tool arguments against the subset of JSON Schema that tool definitions use.
 *
 * Supported keywords: type (including a list of types), properties, required, additionalProperties,
 * enum, minimum, maximum, minLength, maxLength, items, minItems, maxItems and default.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schema_validator {
    /**
     * Validate a value and apply defaults.
     *
     * @param mixed $value The value, as decoded from JSON with associative arrays.
     * @param array $schema The schema.
     * @param string $path Where the value sits, for error messages.
     * @return mixed The value with defaults applied.
     * @throws tool_exception When the value does not conform.
     */
    public static function validate($value, array $schema, string $path = 'arguments') {
        if (isset($schema['type'])) {
            $types = (array) $schema['type'];
            $matched = false;
            foreach ($types as $type) {
                if (self::is_type($value, $type)) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                throw self::error($path . ' must be of type ' . implode(' or ', $types) . '.');
            }
        }
        if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) {
            throw self::error($path . ' must be one of: ' . implode(', ', array_map('json_encode', $schema['enum'])) . '.');
        }
        if (is_int($value) || is_float($value)) {
            if (isset($schema['minimum']) && $value < $schema['minimum']) {
                throw self::error($path . ' must be at least ' . $schema['minimum'] . '.');
            }
            if (isset($schema['maximum']) && $value > $schema['maximum']) {
                throw self::error($path . ' must be at most ' . $schema['maximum'] . '.');
            }
        }
        if (is_string($value)) {
            $length = \core_text::strlen($value);
            if (isset($schema['minLength']) && $length < $schema['minLength']) {
                throw self::error($path . ' must be at least ' . $schema['minLength'] . ' characters long.');
            }
            if (isset($schema['maxLength']) && $length > $schema['maxLength']) {
                throw self::error($path . ' must be at most ' . $schema['maxLength'] . ' characters long.');
            }
        }
        if (
            is_array($value) && self::is_type($value, 'object') && (isset($schema['properties'])
                || isset($schema['required']) || isset($schema['additionalProperties']))
        ) {
            $value = self::validate_object($value, $schema, $path);
        } else if (is_array($value) && self::is_type($value, 'array')) {
            if (isset($schema['minItems']) && count($value) < $schema['minItems']) {
                throw self::error($path . ' must contain at least ' . $schema['minItems'] . ' items.');
            }
            if (isset($schema['maxItems']) && count($value) > $schema['maxItems']) {
                throw self::error($path . ' must contain at most ' . $schema['maxItems'] . ' items.');
            }
            if (isset($schema['items'])) {
                foreach ($value as $index => $item) {
                    $value[$index] = self::validate($item, $schema['items'], $path . '[' . $index . ']');
                }
            }
        }
        return $value;
    }

    /**
     * Validate the members of an object.
     *
     * @param array $value The object as an associative array.
     * @param array $schema The schema.
     * @param string $path Where the value sits, for error messages.
     * @return array The object with defaults applied.
     * @throws tool_exception When the object does not conform.
     */
    private static function validate_object(array $value, array $schema, string $path): array {
        $properties = $schema['properties'] ?? [];
        foreach ($schema['required'] ?? [] as $name) {
            if (!array_key_exists($name, $value)) {
                throw self::error('Missing required property ' . $path . '.' . $name . '.');
            }
        }
        if (($schema['additionalProperties'] ?? true) === false) {
            $unknown = array_diff(array_keys($value), array_keys($properties));
            if ($unknown) {
                $names = implode(', ', array_map(fn($n) => clean_param((string) $n, PARAM_ALPHANUMEXT), $unknown));
                throw self::error('Unknown property in ' . $path . ': ' . $names . '. Allowed properties: '
                    . implode(', ', array_keys($properties)) . '.');
            }
        }
        if (is_array($schema['additionalProperties'] ?? null)) {
            // Properties that are not named in the schema all follow one schema.
            foreach (array_diff_key($value, $properties) as $name => $extra) {
                $label = \core_text::substr(clean_param((string) $name, PARAM_TEXT), 0, 50);
                $value[$name] = self::validate($extra, $schema['additionalProperties'], $path . '.' . $label);
            }
        }
        foreach ($properties as $name => $propertyschema) {
            if (array_key_exists($name, $value)) {
                $value[$name] = self::validate($value[$name], $propertyschema, $path . '.' . $name);
            } else if (array_key_exists('default', $propertyschema)) {
                $value[$name] = $propertyschema['default'];
            }
        }
        return $value;
    }

    /**
     * Whether a decoded JSON value has a JSON Schema type.
     *
     * @param mixed $value The value.
     * @param string $type JSON Schema type name.
     * @return bool
     */
    private static function is_type($value, string $type): bool {
        switch ($type) {
            case 'string':
                return is_string($value);
            case 'integer':
                return is_int($value) || (is_float($value) && floor($value) == $value && abs($value) < PHP_INT_MAX);
            case 'number':
                return is_int($value) || is_float($value);
            case 'boolean':
                return is_bool($value);
            case 'null':
                return $value === null;
            case 'array':
                return is_array($value) && array_is_list($value);
            case 'object':
                // An empty JSON object and an empty JSON array both decode to an empty PHP array.
                return is_array($value) && (!$value || !array_is_list($value));
            default:
                return false;
        }
    }

    /**
     * Build the exception for a validation failure.
     *
     * @param string $message What is wrong.
     * @return tool_exception
     */
    private static function error(string $message): tool_exception {
        return new tool_exception('invalid_arguments', 'Invalid arguments: ' . $message);
    }
}
