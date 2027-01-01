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
use local_aiintegration\tools\content;

/**
 * Assignments.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign extends handler {
    #[\Override]
    public function type(): string {
        return 'assign';
    }

    #[\Override]
    public function display_name(): string {
        return 'assignment';
    }

    #[\Override]
    public function purpose(): string {
        return 'An assignment collects work from students, as typed text or uploaded files, for the teacher to grade.';
    }

    #[\Override]
    public function settings_schema(): array {
        $date = fn(string $what) => ['type' => ['string', 'null'], 'maxLength' => 40,
            'description' => $what . ' ISO 8601, for example 2027-03-01T23:59:00Z. Null or omitted for none.'];
        return [
            'open_date' => $date('When students can start submitting.'),
            'due_date' => $date('When the work is due; later submissions are marked late.'),
            'cutoff_date' => $date('After this, submissions are no longer accepted.'),
            'max_grade' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1000,
                'description' => 'Maximum grade in points. 0 means the assignment is not graded. Default 100.'],
            'online_text' => ['type' => 'boolean', 'description' => 'Students can type their answer. Default true.'],
            'file_submissions' => ['type' => 'boolean', 'description' => 'Students can upload files. Default true.'],
            'max_files' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20,
                'description' => 'How many files a student may upload. Default 1.'],
        ];
    }

    #[\Override]
    public function defaults(): array {
        return [
            'alwaysshowdescription' => 1, 'submissiondrafts' => 0, 'requiresubmissionstatement' => 0,
            'sendnotifications' => 0, 'sendstudentnotifications' => 1, 'sendlatenotifications' => 0, 'duedate' => 0,
            'allowsubmissionsfromdate' => 0, 'grade' => 100, 'cutoffdate' => 0, 'gradingduedate' => 0,
            'teamsubmission' => 0, 'requireallteammemberssubmit' => 0, 'teamsubmissiongroupingid' => 0,
            'blindmarking' => 0, 'attemptreopenmethod' => 'none', 'maxattempts' => -1, 'markingworkflow' => 0,
            'markingallocation' => 0, 'markinganonymous' => 0, 'activityformat' => 0, 'timelimit' => 0,
            'submissionattachments' => 0,
            'assignsubmission_onlinetext_enabled' => 1, 'assignsubmission_file_enabled' => 1,
            'assignsubmission_file_maxfiles' => 1, 'assignsubmission_file_maxsizebytes' => 0,
            'assignfeedback_comments_enabled' => 1,
        ];
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        $data = [];
        $map = ['open_date' => 'allowsubmissionsfromdate', 'due_date' => 'duedate', 'cutoff_date' => 'cutoffdate'];
        foreach ($map as $setting => $field) {
            if (array_key_exists($setting, $settings)) {
                $data[$field] = content::date($settings[$setting], $setting);
            }
        }
        $open = $data['allowsubmissionsfromdate'] ?? 0;
        $due = $data['duedate'] ?? 0;
        $cutoff = $data['cutoffdate'] ?? 0;
        if (($open && $due && $due < $open) || ($due && $cutoff && $cutoff < $due) || ($open && $cutoff && $cutoff < $open)) {
            throw new tool_exception(
                'invalid_arguments',
                'Invalid arguments: the dates must be in the order open_date, due_date, cutoff_date.'
            );
        }
        if (array_key_exists('max_grade', $settings)) {
            $data['grade'] = (int) $settings['max_grade'];
        }
        if (array_key_exists('online_text', $settings)) {
            $data['assignsubmission_onlinetext_enabled'] = (int) $settings['online_text'];
        }
        if (array_key_exists('file_submissions', $settings)) {
            $data['assignsubmission_file_enabled'] = (int) $settings['file_submissions'];
        }
        if (array_key_exists('max_files', $settings)) {
            $data['assignsubmission_file_maxfiles'] = (int) $settings['max_files'];
        }
        return [$data, null];
    }

    #[\Override]
    public function complete_for_update(\stdClass $info, \context $context): void {
        self::carry_over_plugin_settings($info, $context);
    }

    /**
     * Fill in the current state of the submission and feedback plugins.
     *
     * Moodle's assignment update switches off every plugin whose "enabled" value is missing from the data,
     * because it expects the complete settings form. Anything the caller did not set is therefore copied
     * from the assignment as it is now.
     *
     * @param \stdClass $info The module data about to be saved.
     * @param \context $context The module context.
     */
    private static function carry_over_plugin_settings(\stdClass $info, \context $context): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        $assign = new \assign($context, null, null);
        $carry = function (string $name, $value) use ($info) {
            if (!isset($info->$name)) {
                $info->$name = $value;
            }
        };
        foreach (array_merge($assign->get_submission_plugins(), $assign->get_feedback_plugins()) as $plugin) {
            $prefix = $plugin->get_subtype() . '_' . $plugin->get_type() . '_';
            $carry($prefix . 'enabled', (int) $plugin->is_enabled());
        }
        $file = $assign->get_submission_plugin_by_type('file');
        if ($file) {
            $carry('assignsubmission_file_maxfiles', (int) $file->get_config('maxfilesubmissions'));
            $carry('assignsubmission_file_maxsizebytes', (int) $file->get_config('maxsubmissionsizebytes'));
            $carry('assignsubmission_file_filetypes', (string) $file->get_config('filetypeslist'));
        }
        $text = $assign->get_submission_plugin_by_type('onlinetext');
        if ($text) {
            $carry('assignsubmission_onlinetext_wordlimit', (int) $text->get_config('wordlimit'));
            $carry('assignsubmission_onlinetext_wordlimit_enabled', (int) $text->get_config('wordlimitenabled'));
        }
        $comments = $assign->get_feedback_plugin_by_type('comments');
        if ($comments) {
            $carry('assignfeedback_comments_commentinline', (int) $comments->get_config('commentinline'));
        }
    }
}
