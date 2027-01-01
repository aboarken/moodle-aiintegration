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

use local_aiintegration\auth\identity;
use local_aiintegration\config;
use local_aiintegration\registry\tool;

/**
 * Preview-then-confirm for operations that need it.
 *
 * A confirmation id is single-use, short-lived, and bound to the user, the credential, the tool and the exact
 * arguments that were previewed. In strict mode it additionally has to be approved by the user in Moodle.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class confirmation {
    /** @var string Database table. */
    public const TABLE = 'local_aiintegration_confirm';

    /** @var int Lifetime of a confirmation in seconds. */
    public const LIFETIME = 300;

    /** @var int Lifetime when the user has to approve in Moodle, in seconds. */
    public const LIFETIME_STRICT = 900;

    /** @var int Waiting for the user to approve in Moodle. */
    public const PENDING = 0;

    /** @var int Usable. */
    public const APPROVED = 1;

    /** @var int Rejected by the user in Moodle. */
    public const REJECTED = 2;

    /**
     * Whether calls to a tool have to be previewed and confirmed.
     *
     * @param tool $tool The tool.
     * @return bool
     */
    public static function required_for(tool $tool): bool {
        $class = $tool->opclass();
        return $class === tool::OP_SENSITIVE || ($class === tool::OP_WRITE && config::is_on('confirmwrites'));
    }

    /**
     * Whether confirmations of a tool must be approved in the Moodle interface.
     *
     * @param tool $tool The tool.
     * @return bool
     */
    public static function is_strict_for(tool $tool): bool {
        return config::is_on('strictconfirm') && $tool->opclass() === tool::OP_SENSITIVE;
    }

    /**
     * Record a previewed operation and issue its confirmation id.
     *
     * @param identity $identity Who previewed.
     * @param tool $tool The tool.
     * @param array $arguments The validated arguments that were previewed.
     * @param array $preview Description of the change.
     * @return array [string confirmation id, bool whether approval in Moodle is required, int lifetime in seconds]
     */
    public static function create(identity $identity, tool $tool, array $arguments, array $preview): array {
        global $DB;

        $strict = self::is_strict_for($tool);
        $lifetime = $strict ? self::LIFETIME_STRICT : self::LIFETIME;
        $id = 'mcf_' . rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        $now = time();
        $DB->insert_record(self::TABLE, (object) [
            'idhash' => hash('sha256', $id),
            'userid' => $identity->user->id,
            'tokenid' => $identity->token->id,
            'toolname' => $tool->name(),
            'argshash' => self::hash_arguments($arguments),
            'preview' => json_encode($preview, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
            'approved' => $strict ? self::PENDING : self::APPROVED,
            'timecreated' => $now,
            'timeexpires' => $now + $lifetime,
            'timeused' => 0,
        ]);
        return [$id, $strict, $lifetime];
    }

    /**
     * Use up a confirmation id. Succeeds once, and only for the same user, credential, tool and arguments.
     *
     * @param string $id The confirmation id presented.
     * @param identity $identity Who is confirming.
     * @param tool $tool The tool being called.
     * @param array $arguments The validated arguments of this call.
     * @throws tool_exception When the confirmation cannot be used.
     */
    public static function consume(string $id, identity $identity, tool $tool, array $arguments): void {
        global $DB;

        $invalid = new tool_exception('confirmation_invalid', 'This confirmation_id is not valid for this call. It may have '
            . 'expired, been used already, or the arguments differ from the ones that were previewed. Call the tool again '
            . 'without confirmation_id to get a new preview, and show it to the user.', 'denied');
        $record = $DB->get_record(self::TABLE, ['idhash' => hash('sha256', $id)]);
        if (
            !$record || $record->userid != $identity->user->id || $record->tokenid != $identity->token->id
                || $record->toolname !== $tool->name() || $record->timeused || $record->timeexpires < time()
                || !hash_equals($record->argshash, self::hash_arguments($arguments))
        ) {
            throw $invalid;
        }
        if ($record->approved == self::REJECTED) {
            throw new tool_exception('confirmation_rejected', 'The user rejected this operation in Moodle. Do not retry it '
                . 'unless the user asks again.', 'denied');
        }
        if ($record->approved != self::APPROVED) {
            throw new tool_exception(
                'confirmation_pending',
                'The user has not approved this operation yet. Ask them to open '
                . 'Preferences > AI Integrations in Moodle and approve it, then call again with the same confirmation_id.',
                'denied'
            );
        }
        // Claim it atomically, so that two simultaneous calls cannot both go ahead. The preview, which can quote what
        // is about to be sent or stored, is not kept once it has served its purpose.
        $DB->execute(
            'UPDATE {' . self::TABLE . "} SET timeused = :now, preview = '' WHERE id = :id AND timeused = 0",
            ['now' => time(), 'id' => $record->id]
        );
        if ($DB->get_field(self::TABLE, 'timeused', ['id' => $record->id]) == 0) {
            throw $invalid;
        }
    }

    /**
     * Operations of a user that are waiting for approval in Moodle.
     *
     * @param int $userid The user.
     * @return \stdClass[]
     */
    public static function get_pending(int $userid): array {
        global $DB;
        return array_values($DB->get_records_select(
            self::TABLE,
            'userid = :userid AND approved = :pending AND timeused = 0 AND timeexpires > :now',
            ['userid' => $userid, 'pending' => self::PENDING, 'now' => time()],
            'timecreated'
        ));
    }

    /**
     * Approve or reject a pending operation in the Moodle interface.
     *
     * @param int $recordid Id of the confirmation record.
     * @param int $userid The deciding user, who must be its owner.
     * @param bool $approve True to approve, false to reject.
     * @return bool Whether a pending operation was decided.
     */
    public static function decide(int $recordid, int $userid, bool $approve): bool {
        global $DB;

        $record = $DB->get_record(self::TABLE, ['id' => $recordid, 'userid' => $userid]);
        if (!$record || $record->approved != self::PENDING || $record->timeused || $record->timeexpires < time()) {
            return false;
        }
        $DB->set_field(self::TABLE, 'approved', $approve ? self::APPROVED : self::REJECTED, ['id' => $record->id]);
        if (!$approve) {
            $DB->set_field(self::TABLE, 'preview', '', ['id' => $record->id]);
        }
        \local_aiintegration\audit\logger::log([
            'eventtype' => $approve ? 'confirmation_approved' : 'confirmation_rejected',
            'userid' => $userid,
            'tokenid' => $record->tokenid,
            'toolname' => $record->toolname,
            'status' => 'success',
        ]);
        return true;
    }

    /**
     * Delete confirmations that have expired. An id that is gone is refused exactly like one that was used.
     *
     * @return int Number deleted.
     */
    public static function cleanup(): int {
        global $DB;
        $params = ['cutoff' => time()];
        $count = $DB->count_records_select(self::TABLE, 'timeexpires < :cutoff', $params);
        $DB->delete_records_select(self::TABLE, 'timeexpires < :cutoff', $params);
        return $count;
    }

    /**
     * A hash of arguments that does not depend on the order of object members.
     *
     * @param array $arguments The arguments.
     * @return string
     */
    public static function hash_arguments(array $arguments): string {
        $sort = function (&$value) use (&$sort) {
            if (is_array($value)) {
                if (!array_is_list($value)) {
                    ksort($value);
                }
                foreach ($value as &$item) {
                    $sort($item);
                }
            }
        };
        $sort($arguments);
        return hash('sha256', json_encode($arguments, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
