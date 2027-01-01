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

use local_aiintegration\execution\tool_exception;
use local_aiintegration\tools\packages;

/**
 * IMS content packages.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class imscp extends handler {
    #[\Override]
    public function type(): string {
        return 'imscp';
    }

    #[\Override]
    public function display_name(): string {
        return 'IMS content package';
    }

    #[\Override]
    public function purpose(): string {
        return 'An IMS content package shows a set of linked pages made with another tool and exported as an IMS '
            . 'content package, a .zip file with an imsmanifest.xml. This tool adds an existing package to the course; '
            . 'nothing is created if Moodle finds no table of contents in it. The package cannot be replaced through '
            . 'these tools afterwards, only in Moodle.';
    }

    #[\Override]
    public function toolset(): string {
        return 'moreactivities';
    }

    #[\Override]
    public function supports_update(): bool {
        return false;
    }

    #[\Override]
    public function settings_schema(): array {
        return packages::schema('zip', 'IMS content');
    }

    #[\Override]
    public function defaults(): array {
        return ['keepold' => -1];
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        $package = packages::check($settings, 'zip', $context);
        return [[], function (\stdClass $info) use ($package) {
            // The field of Moodle's own form that holds the uploaded package.
            $info->package = packages::to_draft($package);
        }];
    }

    #[\Override]
    public function describe(array $settings): array {
        return isset($settings['package_url']) ? ['package_from' => $settings['package_url']]
            : ['package' => $settings['package']['name'] ?? ''];
    }

    #[\Override]
    public function after_create(int $cmid, \stdClass $info): void {
        global $DB;
        $structure = $DB->get_field('imscp', 'structure', ['id' => $DB->get_field('course_modules', 'instance', ['id' => $cmid])]);
        if (empty($structure) || !@unserialize_array($structure)) {
            throw new tool_exception('invalid_package', 'Moodle found no table of contents in this package, so no activity was '
                . 'created. It has to be an IMS content package with an imsmanifest.xml.');
        }
    }
}
