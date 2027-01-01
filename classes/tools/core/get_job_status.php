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

namespace local_aiintegration\tools\core;

use local_aiintegration\auth\identity;
use local_aiintegration\execution\tool_exception;
use local_aiintegration\execution\tool_result;
use local_aiintegration\registry\tool;
use local_aiintegration\tools\helper;

/**
 * Tool: the state of a background job.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_job_status extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_get_job_status';
    }

    #[\Override]
    public function title(): string {
        return 'Get background job status';
    }

    #[\Override]
    public function description(): string {
        return 'Reports the state of a background job started by the current user with another tool, such as '
            . 'moodle_backup_course: queued, running, done or failed, with the result once it is done or the reason if it '
            . 'failed. Jobs are picked up by Moodle\'s scheduler, usually within a minute or two; if a job is still '
            . 'queued or running, wait a little before asking again rather than polling in a loop.';
    }

    #[\Override]
    public function toolset(): string {
        return 'backup';
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'job_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the job.'],
            ],
            'required' => ['job_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'job_id' => ['type' => 'integer'],
                'type' => ['type' => 'string'],
                'status' => ['type' => 'string', 'enum' => ['queued', 'running', 'done', 'failed']],
                'created' => ['type' => 'string'],
                'finished' => helper::date_schema('When the job ended.'),
                'result' => ['type' => ['object', 'null'], 'description' => 'The outcome when done, the error when failed.'],
            ],
            'required' => ['job_id', 'type', 'status', 'created', 'finished', 'result'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        // Only the user's own jobs exist as far as they are concerned.
        $job = \local_aiintegration\job\manager::get_for_user((int) $arguments['job_id'], (int) $identity->user->id);
        if (!$job) {
            throw new tool_exception('job_not_found', 'Job ' . (int) $arguments['job_id'] . ' does not exist.', 'denied');
        }
        $result = $job->result !== null ? json_decode($job->result, true) : null;
        return (new tool_result([
            'job_id' => (int) $job->id,
            'type' => $job->type,
            'status' => $job->status,
            'created' => helper::iso_date($job->timecreated),
            'finished' => helper::iso_date($job->timefinished),
            'result' => $result ?: null,
        ]))->with_target(
            \context_user::instance($identity->user->id),
            $job->courseid ? (int) $job->courseid : null,
            'job',
            (int) $job->id
        );
    }
}
