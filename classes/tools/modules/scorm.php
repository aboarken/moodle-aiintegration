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
 * SCORM packages.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scorm extends handler {
    #[\Override]
    public function type(): string {
        return 'scorm';
    }

    #[\Override]
    public function display_name(): string {
        return 'SCORM package';
    }

    #[\Override]
    public function purpose(): string {
        return 'A SCORM activity plays a SCORM or AICC learning package, a .zip file made with an authoring tool, and '
            . 'records the results. This tool does not write SCORM content; it adds an existing package to the course. '
            . 'Moodle checks the package first, and nothing is created if it is not a valid package. The package cannot '
            . 'be replaced through these tools afterwards, only in Moodle.';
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
        return packages::schema('zip', 'SCORM');
    }

    #[\Override]
    public function defaults(): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/scorm/lib.php');
        require_once($CFG->dirroot . '/mod/scorm/locallib.php');

        $config = get_config('scorm');
        // The values Moodle's SCORM form submits when nothing is changed.
        return [
            'scormtype' => SCORM_TYPE_LOCAL, 'packageurl' => '', 'updatefreq' => SCORM_UPDATE_NEVER, 'popup' => 0,
            'width' => $config->framewidth ?? 100, 'height' => $config->frameheight ?? 500,
            'skipview' => $config->skipview ?? 0, 'hidebrowse' => $config->hidebrowse ?? 0,
            'displaycoursestructure' => $config->displaycoursestructure ?? 0, 'hidetoc' => $config->hidetoc ?? 0,
            'nav' => $config->nav ?? 1, 'navpositionleft' => $config->navpositionleft ?? -100,
            'navpositiontop' => $config->navpositiontop ?? -100, 'displayattemptstatus' => $config->displayattemptstatus ?? 1,
            'timeopen' => 0, 'timeclose' => 0, 'grademethod' => GRADESCOES, 'maxgrade' => $config->maxgrade ?? 100,
            'maxattempt' => $config->maxattempt ?? 0, 'whatgrade' => $config->whatgrade ?? 0,
            'forcenewattempt' => $config->forcenewattempt ?? 0, 'lastattemptlock' => $config->lastattemptlock ?? 0,
            'forcecompleted' => $config->forcecompleted ?? 0, 'masteryoverride' => $config->masteryoverride ?? 1,
            'auto' => $config->auto ?? 0, 'displayactivityname' => $config->displayactivityname ?? 1,
            'autocommit' => $config->autocommit ?? 0,
        ];
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        $package = packages::check($settings, 'zip', $context);
        return [[], function (\stdClass $info) use ($package) {
            global $CFG, $USER;
            require_once($CFG->dirroot . '/mod/scorm/locallib.php');

            $info->packagefile = packages::to_draft($package);
            // The check Moodle's own SCORM form makes on the uploaded file, before anything is created.
            $files = get_file_storage()->get_area_files(
                \context_user::instance($USER->id)->id,
                'user',
                'draft',
                $info->packagefile,
                'id',
                false
            );
            $errors = scorm_validate_package(reset($files));
            if ($errors) {
                throw new tool_exception('invalid_package', 'This is not a SCORM package Moodle can use, so no activity was '
                    . 'created. ' . trim(strip_tags(implode(' ', $errors))));
            }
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
        $instance = $DB->get_field('course_modules', 'instance', ['id' => $cmid]);
        if (!$DB->record_exists('scorm_scoes', ['scorm' => $instance])) {
            throw new tool_exception('invalid_package', 'Moodle found nothing to play in this SCORM package, so no activity '
                . 'was created.');
        }
    }
}
