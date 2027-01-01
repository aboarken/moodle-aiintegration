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
 * H5P activities, created from an H5P package.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class h5pactivity extends handler {
    #[\Override]
    public function type(): string {
        return 'h5pactivity';
    }

    #[\Override]
    public function display_name(): string {
        return 'H5P activity';
    }

    #[\Override]
    public function purpose(): string {
        return 'An H5P activity shows interactive content (a quiz, an interactive video, a presentation and so on) from '
            . 'an H5P package, a .h5p file made with an H5P editor. This tool does not write H5P content; it adds an '
            . 'existing package to the course. Moodle checks the package when the activity is created, and the activity '
            . 'is not created if the package is invalid or needs an H5P content type this site does not have. The '
            . 'package cannot be replaced through these tools afterwards, only in Moodle.';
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
        return packages::schema('h5p', 'H5P');
    }

    #[\Override]
    public function defaults(): array {
        $factory = new \core_h5p\factory();
        $core = $factory->get_core();
        // The values Moodle's H5P activity form submits when nothing is changed.
        return [
            'displayoptions' => \core_h5p\helper::get_display_options($core, \core_h5p\helper::decode_display_options($core)),
            'enabletracking' => 1,
            'grademethod' => \mod_h5pactivity\local\manager::GRADEHIGHESTATTEMPT,
            'reviewmode' => \mod_h5pactivity\local\manager::REVIEWCOMPLETION,
            'grade' => 100,
        ];
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        $package = packages::check($settings, 'h5p', $context);
        return [[], function (\stdClass $info) use ($package) {
            $info->packagefile = packages::to_draft($package);
        }];
    }

    #[\Override]
    public function describe(array $settings): array {
        return isset($settings['package_url']) ? ['package_from' => $settings['package_url']]
            : ['package' => $settings['package']['name'] ?? ''];
    }

    #[\Override]
    public function after_create(int $cmid, \stdClass $info): void {
        $context = \context_module::instance($cmid);
        $files = get_file_storage()->get_area_files($context->id, 'mod_h5pactivity', 'package', 0, 'id', false);
        $file = reset($files);
        if (!$file) {
            throw new tool_exception('invalid_package', 'Moodle did not store the H5P package.');
        }
        // Have Moodle unpack and validate the package now, as it would when the first person opens the activity.
        $url = \moodle_url::make_pluginfile_url($context->id, 'mod_h5pactivity', 'package', 0, '/', $file->get_filename());
        $factory = new \core_h5p\factory();
        $config = \core_h5p\helper::decode_display_options($factory->get_core(), $info->displayoptions);
        $messages = new \stdClass();
        [, $h5pid] = \core_h5p\api::create_content_from_pluginfile_url($url->out(false), $config, $factory, $messages, true);
        if (!$h5pid) {
            $errors = [];
            foreach ((array) $factory->get_framework()->getMessages('error') as $error) {
                $errors[] = trim(strip_tags(is_object($error) ? ($error->message ?? '') : (string) $error));
            }
            throw new tool_exception('invalid_package', 'Moodle could not use this H5P package, so no activity was created. '
                . implode(' ', array_slice(array_filter($errors), 0, 5)));
        }
    }
}
