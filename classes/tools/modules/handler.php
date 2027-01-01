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

namespace local_aiintegration\tools\modules;

/**
 * Describes how one activity type is created and edited through the tools.
 *
 * A handler maps a small, documented set of settings onto the data Moodle's module API expects. Settings
 * that are not listed keep the defaults Moodle itself would use.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class handler {
    /**
     * Module type, for example page.
     *
     * @return string
     */
    abstract public function type(): string;

    /**
     * What the activity is called in tool titles, for example "page".
     *
     * @return string
     */
    abstract public function display_name(): string;

    /**
     * One sentence for the tool description saying what this activity type is for.
     *
     * @return string
     */
    abstract public function purpose(): string;

    /**
     * JSON Schema properties of the type-specific settings.
     *
     * @return array
     */
    abstract public function settings_schema(): array;

    /**
     * Names of the settings that must be given when creating.
     *
     * @return string[]
     */
    public function required_settings(): array {
        return [];
    }

    /**
     * Whether the activity has a name and a description of its own. Labels do not.
     *
     * @return bool
     */
    public function has_name(): bool {
        return true;
    }

    /**
     * The toolset the tool that creates this activity type belongs to.
     *
     * @return string
     */
    public function toolset(): string {
        return 'content';
    }

    /**
     * Whether the description and the type-specific settings of existing activities can be changed.
     *
     * Moodle's module update expects the complete settings form of the type. Types for which this plugin does
     * not reproduce that form faithfully can be created, renamed, shown, hidden, moved and deleted, but not edited.
     *
     * @return bool
     */
    public function supports_update(): bool {
        return true;
    }

    /**
     * Validate the settings and work out the module data they translate to. Must not change anything.
     *
     * @param array $settings The settings given by the caller; only those present are to be applied.
     * @param bool $creating Whether the activity is being created.
     * @param \context $context Course context when creating, module context when updating.
     * @return array [array module data fields to set, \Closure|null to run just before saving]. The closure
     *     receives the module data object and may add fields that need storing something first, such as files.
     * @throws \local_aiintegration\execution\tool_exception When a setting is not valid.
     */
    abstract public function prepare(array $settings, bool $creating, \context $context): array;

    /**
     * Module data defaults for a new activity of this type, as Moodle's own forms would set them.
     *
     * @return array
     */
    public function defaults(): array {
        return [];
    }

    /**
     * Add to existing module data the values Moodle's update code expects from its settings form but that are
     * not columns of the module table, so that an update leaves everything the caller did not mention as it was.
     *
     * @param \stdClass $info The module data loaded from the database.
     * @param \context $context The module context.
     */
    public function complete_for_update(\stdClass $info, \context $context): void {
    }

    /**
     * Check a newly created activity, for types that can only be validated once they exist.
     *
     * When this throws, the activity is deleted again and the error is reported, so that a reported success always
     * means a working activity.
     *
     * @param int $cmid Course module id of the new activity.
     * @param \stdClass $info The module data it was created from.
     * @throws \local_aiintegration\execution\tool_exception When the activity is not usable.
     */
    public function after_create(int $cmid, \stdClass $info): void {
    }

    /**
     * Restore the display options a resource-like module keeps in one serialised column.
     *
     * @param \stdClass $info The module data loaded from the database.
     */
    protected static function restore_display_options(\stdClass $info): void {
        $options = empty($info->displayoptions) ? [] : (array) unserialize_array($info->displayoptions);
        foreach (['printintro', 'printlastmodified', 'popupwidth', 'popupheight', 'showsize', 'showtype', 'showdate'] as $name) {
            if (!isset($info->$name)) {
                $info->$name = $options[$name] ?? 0;
            }
        }
    }

    /**
     * Describe the settings for a preview, without any large values.
     *
     * @param array $settings The settings given by the caller.
     * @return array
     */
    public function describe(array $settings): array {
        $summary = [];
        foreach ($settings as $name => $value) {
            if (is_string($value) && \core_text::strlen($value) > 200) {
                $value = \core_text::substr($value, 0, 200) . '... [' . \core_text::strlen($value) . ' characters]';
            } else if (is_array($value)) {
                $value = '[' . count($value) . ' items]';
            }
            $summary[$name] = $value;
        }
        return $summary;
    }
}
