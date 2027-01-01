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
use local_aiintegration\execution\plan;
use local_aiintegration\execution\tool_exception;
use local_aiintegration\execution\tool_result;
use local_aiintegration\permission\engine;
use local_aiintegration\registry\write_tool;
use local_aiintegration\tools\content;
use local_aiintegration\tools\helper;

/**
 * Tool: run one of the tools that change Moodle several times, once per item.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_bulk extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_run_bulk';
    }

    #[\Override]
    public function title(): string {
        return 'Run a change in bulk';
    }

    #[\Override]
    public function description(): string {
        return 'Runs one of the other tools that change Moodle several times in one go, once for each set of arguments '
            . 'in "items": for example moodle_create_page in several courses, moodle_post_forum_discussion with course_id '
            . 'to announce something in several courses, or moodle_update_activity for many activities. Every item is '
            . 'checked against the user\'s permissions separately and handled on its own, so the result can be a partial '
            . 'success: it lists, per item, what was done or why it failed. The number of items per call is limited by '
            . 'the site. Always list the targets explicitly; there is no "all courses".';
    }

    #[\Override]
    public function toolset(): string {
        return 'bulk';
    }

    #[\Override]
    public function operation_class(): string {
        return self::OP_SENSITIVE;
    }

    #[\Override]
    public function is_idempotent(): bool {
        return false;
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'tool' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 64,
                    'description' => 'Name of the tool to run for each item. It must be a tool that changes Moodle.'],
                'items' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 100, 'items' => ['type' => 'object'],
                    'description' => 'One object of arguments per run, each exactly as that tool expects them.'],
                'stop_on_error' => ['type' => 'boolean', 'default' => false,
                    'description' => 'True to stop at the first item that fails; the remaining items are then skipped.'],
            ],
            'required' => ['tool', 'items'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'tool' => ['type' => 'string'],
                'total' => ['type' => 'integer'],
                'succeeded' => ['type' => 'integer'],
                'failed' => ['type' => 'integer'],
                'skipped' => ['type' => 'integer'],
                'results' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'index' => ['type' => 'integer', 'description' => 'Position of the item in "items", from 0.'],
                            'status' => ['type' => 'string', 'enum' => ['done', 'failed', 'skipped']],
                            'result' => ['type' => 'object', 'description' => 'What the tool returned, when done.'],
                            'error' => ['type' => 'string', 'description' => 'Error code, when failed.'],
                            'message' => ['type' => 'string', 'description' => 'Why it failed or was skipped.'],
                        ],
                        'required' => ['index', 'status'],
                    ],
                ],
            ],
            'required' => ['tool', 'total', 'succeeded', 'failed', 'skipped', 'results'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        $name = $arguments['tool'];
        // Only tools this credential could call directly, and never this tool itself.
        $tool = $name === $this->name() ? null : \local_aiintegration\registry\registry::find($name, $identity);
        if (!$tool instanceof write_tool) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: "' . clean_param($name, PARAM_ALPHANUMEXT)
                . '" is not a tool that changes Moodle, or is not available to you.');
        }
        $limit = max(1, \local_aiintegration\config::get_int('bulkbatchsize'));
        $items = $arguments['items'];
        if (count($items) > $limit) {
            throw new tool_exception('batch_too_large', 'At most ' . $limit . ' items can be processed per call; ' . count($items)
                . ' were given. Split the work into several calls.');
        }

        // Plan every item now: the same checks run again, item by item, when the change is made.
        $lines = [];
        $possible = 0;
        foreach ($items as $index => $item) {
            try {
                $lines[] = ['index' => $index, 'will' => $this->plan_item($tool, $item, $identity)->preview['action']];
                $possible++;
            } catch (tool_exception $e) {
                $lines[] = ['index' => $index, 'will_fail' => $e->getMessage()];
            }
        }
        if ($possible === 0) {
            throw new tool_exception('nothing_possible', 'None of the ' . count($items) . ' items can be carried out. First '
                . 'problem: ' . $lines[0]['will_fail']);
        }
        $preview = [
            'action' => 'Run ' . $tool->name() . ' ' . count($items) . ' times: ' . $possible . ' can go ahead, '
                . (count($items) - $possible) . ' cannot.',
            'items' => $lines,
        ];
        $stop = (bool) $arguments['stop_on_error'];
        return new plan($preview, function () use ($tool, $items, $identity, $stop) {
            $results = [];
            $counts = ['done' => 0, 'failed' => 0, 'skipped' => 0];
            $stopped = false;
            foreach ($items as $index => $item) {
                if ($stopped) {
                    $results[] = ['index' => $index, 'status' => 'skipped', 'message' => 'Skipped after an earlier item failed.'];
                    $counts['skipped']++;
                    continue;
                }
                $entry = $this->run_item($tool, $item, $identity, $index);
                $results[] = $entry;
                $counts[$entry['status']]++;
                $stopped = $stop && $entry['status'] === 'failed';
            }
            return new tool_result([
                'tool' => $tool->name(),
                'total' => count($items),
                'succeeded' => $counts['done'],
                'failed' => $counts['failed'],
                'skipped' => $counts['skipped'],
                'results' => $results,
            ]);
        });
    }

    /**
     * Validate one item and build its plan.
     *
     * @param write_tool $tool The tool to run.
     * @param mixed $item The item's arguments.
     * @param identity $identity Who the call acts as.
     * @return plan
     * @throws tool_exception When the item is not valid or not allowed.
     */
    private function plan_item(write_tool $tool, $item, identity $identity): plan {
        if (!is_array($item) || ($item && array_is_list($item))) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: each item must be an object.');
        }
        unset($item['confirmation_id']);
        try {
            $validated = \local_aiintegration\execution\schema_validator::validate($item, $tool->input_schema());
            return $tool->plan($validated, $identity);
        } catch (tool_exception $e) {
            throw $e;
        } catch (\required_capability_exception | \require_login_exception $e) {
            throw new tool_exception('access_denied', 'The target does not exist or you do not have permission.', 'denied');
        }
    }

    /**
     * Carry out one item and record it in the audit log.
     *
     * @param write_tool $tool The tool to run.
     * @param mixed $item The item's arguments.
     * @param identity $identity Who the call acts as.
     * @param int $index Position of the item.
     * @return array The entry for the result list.
     */
    private function run_item(write_tool $tool, $item, identity $identity, int $index): array {
        $start = microtime(true);
        $done = null;
        $entry = ['index' => $index, 'status' => 'done'];
        $status = 'success';
        try {
            $done = $this->plan_item($tool, $item, $identity)->commit();
            $entry['result'] = $done->data ?: new \stdClass();
        } catch (tool_exception $e) {
            $status = $e->status;
            $entry = ['index' => $index, 'status' => 'failed', 'error' => $e->errorcode, 'message' => $e->getMessage()];
        } catch (\Throwable $e) {
            $status = 'error';
            $code = $e instanceof \moodle_exception ? 'moodle_' . $e->errorcode : 'internal_error';
            $entry = ['index' => $index, 'status' => 'failed', 'error' => $code,
                'message' => 'The operation failed inside Moodle.'];
            debugging('local_aiintegration bulk item failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        \local_aiintegration\audit\logger::log([
            'eventtype' => 'tool_call',
            'userid' => $identity->user->id,
            'tokenid' => $identity->token->id,
            'tokenhint' => $identity->token->tokenhint,
            'toolname' => $tool->name(),
            'opclass' => $tool->opclass(),
            'contextid' => $done->contextid ?? null,
            'courseid' => $done->courseid ?? null,
            'objecttype' => $done->objecttype ?? null,
            'objectid' => $done->objectid ?? null,
            'status' => $status,
            'errorcode' => $entry['error'] ?? 'bulk_item',
            'duration' => (int) round((microtime(true) - $start) * 1000),
            'ip' => $identity->ip,
            'client' => $identity->client,
            'argsummary' => \local_aiintegration\audit\logger::summarise_arguments(is_array($item) ? $item : []),
        ]);
        return $entry;
    }
}
