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

use local_aiintegration\audit\logger;
use local_aiintegration\auth\identity;
use local_aiintegration\registry\tool;

/**
 * Runs a tool call: validation, execution, error mapping and auditing.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class executor {
    /**
     * Run a tool.
     *
     * @param tool $tool The tool, already resolved through the registry for this identity.
     * @param array $arguments Arguments as received from the client.
     * @param identity $identity Who the call acts as.
     * @return array [bool success, array structured data]. On failure the data holds error and message.
     */
    public static function run(tool $tool, array $arguments, identity $identity): array {
        global $DB;

        $start = microtime(true);
        $intransaction = $DB->is_transaction_started();
        $result = null;
        $status = 'success';
        $errorcode = null;
        $message = null;

        try {
            // Defence in depth: the registry already hides write tools from read-only credentials.
            if ($tool->operation_class() !== tool::OP_READ && !$identity->can_write()) {
                throw new tool_exception('read_only_token', 'This access token is read-only.', 'denied');
            }
            $validated = schema_validator::validate($arguments, $tool->input_schema());
            $result = $tool->execute($validated, $identity);
        } catch (tool_exception $e) {
            $status = $e->status;
            $errorcode = $e->errorcode;
            $message = $e->getMessage();
        } catch (\required_capability_exception | \require_login_exception $e) {
            $status = 'denied';
            $errorcode = 'access_denied';
            $message = 'The target does not exist or you do not have permission for this operation.';
        } catch (\Throwable $e) {
            // Never pass internal details to the client; keep them in the server log for administrators.
            $status = 'error';
            $errorcode = $e instanceof \moodle_exception ? 'moodle_' . $e->errorcode : 'internal_error';
            $message = 'The operation failed inside Moodle and nothing was returned. Error code: ' . $errorcode . '.';
            debugging('local_aiintegration tool ' . $tool->name() . ' failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        if ($status !== 'success' && !$intransaction && $DB->is_transaction_started()) {
            // The tool failed inside a transaction it opened. Undo it now, so the audit record below is kept.
            $DB->force_transaction_rollback();
        }

        $duration = (int) round((microtime(true) - $start) * 1000);
        logger::log([
            'eventtype' => 'tool_call',
            'userid' => $identity->user->id,
            'tokenid' => $identity->token->id,
            'tokenhint' => $identity->token->tokenhint,
            'toolname' => $tool->name(),
            'opclass' => $tool->operation_class(),
            'contextid' => $result->contextid ?? null,
            'courseid' => $result->courseid ?? null,
            'objecttype' => $result->objecttype ?? null,
            'objectid' => $result->objectid ?? null,
            'status' => $status,
            'errorcode' => $errorcode,
            'duration' => $duration,
            'ip' => $identity->ip,
            'client' => $identity->client,
            'argsummary' => logger::summarise_arguments($arguments),
        ]);
        $context = !empty($result->contextid) ? \context::instance_by_id($result->contextid, IGNORE_MISSING) : null;
        \local_aiintegration\event\tool_executed::create([
            'context' => $context ?: \context_system::instance(),
            'userid' => $identity->user->id,
            'other' => ['toolname' => $tool->name(), 'status' => $status, 'opclass' => $tool->operation_class()],
        ])->trigger();

        if ($status === 'success') {
            return [true, $result->data];
        }
        return [false, ['error' => $errorcode, 'message' => $message]];
    }
}
