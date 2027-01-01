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

use local_aiintegration\execution\tool_exception;

/**
 * What the two bridge tool classes share: describing and calling one Moodle external function.
 *
 * External functions are the supported public API of a plugin. Each validates its own parameters and
 * checks the current user's access; the bridge adds administrator approval, scopes, rate limits,
 * confirmation and auditing around that, and never calls anything else in the plugin.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait function_trait {
    /** @var \stdClass External function information from Moodle. */
    private \stdClass $info;

    /**
     * Constructor.
     *
     * @param \stdClass $info External function information, as returned by external_function_info().
     */
    public function __construct(\stdClass $info) {
        $this->info = $info;
    }

    /**
     * Whether an external function may be offered at all.
     *
     * @param \stdClass $info External function information.
     * @return bool
     */
    public static function is_exposable(\stdClass $info): bool {
        return !empty($info->loginrequired) && empty($info->deprecated) && !empty($info->parameters_desc)
            && preg_match('/^[a-z][a-z0-9_]{2,63}$/', $info->name);
    }

    /**
     * Tool name: the name of the external function.
     *
     * @return string
     */
    public function name(): string {
        return $this->info->name;
    }

    /**
     * Short title derived from the function name.
     *
     * @return string
     */
    public function title(): string {
        return ucfirst(str_replace('_', ' ', preg_replace(
            '/^' . preg_quote($this->info->component, '/') . '_/',
            '',
            $this->info->name
        )));
    }

    /**
     * Description from the plugin, with a note on where the tool comes from.
     *
     * @return string
     */
    public function description(): string {
        $text = trim(clean_param((string) $this->info->description, PARAM_TEXT));
        return ($text !== '' ? rtrim($text, '.') . '. ' : '') . 'This is the web service function "' . $this->info->name
            . '" of the Moodle plugin ' . $this->info->component . ', called as the current user; the plugin itself checks '
            . 'what that user may do.';
    }

    /**
     * The toolset is the plugin the function belongs to.
     *
     * @return string
     */
    public function toolset(): string {
        return $this->info->component;
    }

    /**
     * JSON Schema of the function parameters.
     *
     * @return array
     */
    public function input_schema(): array {
        $schema = schema_converter::convert($this->info->parameters_desc, true);
        $schema['type'] = 'object';
        return $schema;
    }

    /**
     * JSON Schema of the result.
     *
     * @return array
     */
    public function output_schema(): array {
        $returns = schema_converter::convert($this->info->returns_desc, false);
        if ($this->returns_object()) {
            // A function that returns a structure: that structure is the result.
            return $returns;
        }
        // Anything else (a list, a single value, nothing) is returned under "result", as results must be objects.
        return ['type' => 'object', 'properties' => ['result' => $returns], 'required' => ['result']];
    }

    /**
     * Call the function as the current user.
     *
     * @param array $arguments Arguments, already validated against the input schema.
     * @return array The structured result.
     * @throws tool_exception When the function reports an error.
     */
    private function call(array $arguments): array {
        $info = $this->info;
        try {
            // The same three steps Moodle's web service servers perform: validate, call, clean the return value.
            $parameters = \core_external\external_api::validate_parameters($info->parameters_desc, $arguments);
            $result = call_user_func_array([$info->classname, $info->methodname], array_values($parameters));
            if ($info->returns_desc !== null) {
                $result = \core_external\external_api::clean_returnvalue($info->returns_desc, $result);
            }
        } catch (tool_exception $e) {
            throw $e;
        } catch (\moodle_exception $e) {
            $code = clean_param((string) $e->errorcode, PARAM_ALPHANUMEXT) ?: 'error';
            $denied = $e instanceof \required_capability_exception || $e instanceof \require_login_exception
                || in_array($code, ['nopermissions', 'requireloginerror', 'notingroup', 'cannotviewprofile'], true);
            // The localised message without debugging details, as the user would see it in Moodle.
            $module = $e->module ?: 'error';
            $message = get_string_manager()->string_exists($e->errorcode, $module)
                ? get_string($e->errorcode, $module, $e->a) : 'The plugin reported the error "' . $code . '".';
            throw new tool_exception(
                'plugin_' . $code,
                \core_text::substr(
                    trim(html_entity_decode(strip_tags((string) $message), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                    0,
                    500
                ),
                $denied ? 'denied' : 'error'
            );
        }
        if ($this->returns_object() && is_array($result)) {
            return $result;
        }
        return ['result' => $result ?? null];
    }

    /**
     * Whether the function declares that it returns a structure with named members.
     *
     * @return bool
     */
    private function returns_object(): bool {
        return $this->info->returns_desc instanceof \core_external\external_single_structure;
    }
}
