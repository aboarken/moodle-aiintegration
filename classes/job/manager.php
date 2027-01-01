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

namespace local_aiintegration\job;

use local_aiintegration\execution\tool_exception;

/**
 * Long-running operations that run in the background as the user who asked for them.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manager {
    /** @var string Database table. */
    public const TABLE = 'local_aiintegration_job';

    /** @var string[] Job type name => class. */
    private const TYPES = ['backup_course' => backup_course::class, 'restore_course' => restore_course::class];

    /**
     * Queue a job.
     *
     * @param string $type Job type.
     * @param array $params Parameters, already checked by the tool that queues the job.
     * @param \local_aiintegration\auth\identity $identity Who asked for it.
     * @param int|null $courseid Course the job concerns.
     * @return \stdClass The job record.
     */
    public static function queue(
        string $type,
        array $params,
        \local_aiintegration\auth\identity $identity,
        ?int $courseid
    ): \stdClass {
        global $DB;

        if (!isset(self::TYPES[$type])) {
            throw new \coding_exception('Unknown job type.');
        }
        $job = (object) [
            'userid' => $identity->user->id,
            'tokenid' => $identity->token->id,
            'type' => $type,
            'params' => json_encode($params),
            'status' => 'queued',
            'result' => null,
            'courseid' => $courseid,
            'timecreated' => time(),
            'timestarted' => null,
            'timefinished' => null,
        ];
        $job->id = $DB->insert_record(self::TABLE, $job);

        $task = new \local_aiintegration\task\run_job();
        $task->set_custom_data(['jobid' => $job->id]);
        // The task runs as the user, so their own permissions apply at that moment too.
        $task->set_userid($identity->user->id);
        \core\task\manager::queue_adhoc_task($task);
        return $job;
    }

    /**
     * Run a queued job. Called by the background task.
     *
     * @param int $jobid The job.
     */
    public static function run(int $jobid): void {
        global $DB, $USER;

        $job = $DB->get_record(self::TABLE, ['id' => $jobid]);
        if (!$job || $job->status !== 'queued') {
            return;
        }
        $DB->update_record(self::TABLE, (object) ['id' => $job->id, 'status' => 'running', 'timestarted' => time()]);
        $status = 'done';
        try {
            $user = $DB->get_record('user', ['id' => $job->userid, 'deleted' => 0, 'suspended' => 0], '*', MUST_EXIST);
            if ($USER->id != $user->id) {
                throw new \coding_exception('The job must run as the user who queued it.');
            }
            if (!\local_aiintegration\permission\engine::can_use($user)) {
                throw new tool_exception('access_denied', 'The user may no longer use the AI integration.', 'denied');
            }
            $class = self::TYPES[$job->type];
            $result = (new $class())->run(json_decode($job->params, true) ?: []);
        } catch (tool_exception $e) {
            $status = 'failed';
            $result = ['error' => $e->errorcode, 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            $status = 'failed';
            $result = ['error' => 'internal_error', 'message' => 'The job failed inside Moodle.'];
            debugging('local_aiintegration job ' . $job->id . ' failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        $DB->update_record(self::TABLE, (object) ['id' => $job->id, 'status' => $status, 'result' => json_encode($result),
            'timefinished' => time()]);
        \local_aiintegration\audit\logger::log([
            'eventtype' => 'job_finished',
            'userid' => $job->userid,
            'tokenid' => $job->tokenid,
            'toolname' => $job->type,
            'courseid' => $job->courseid,
            'objecttype' => 'job',
            'objectid' => $job->id,
            'status' => $status === 'done' ? 'success' : 'error',
            'errorcode' => $status === 'done' ? null : ($result['error'] ?? 'error'),
        ]);
    }

    /**
     * A job of a user, for reporting its state.
     *
     * @param int $jobid The job.
     * @param int $userid The user asking, who must own it.
     * @return \stdClass|null
     */
    public static function get_for_user(int $jobid, int $userid): ?\stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['id' => $jobid, 'userid' => $userid]) ?: null;
    }

    /**
     * Delete jobs that finished more than 30 days ago.
     *
     * @return int Number deleted.
     */
    public static function cleanup(): int {
        global $DB;
        $params = ['cutoff' => time() - 30 * DAYSECS];
        $count = $DB->count_records_select(self::TABLE, 'timecreated < :cutoff', $params);
        $DB->delete_records_select(self::TABLE, 'timecreated < :cutoff', $params);
        return $count;
    }
}
