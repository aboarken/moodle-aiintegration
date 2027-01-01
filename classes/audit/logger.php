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

namespace local_aiintegration\audit;

use local_aiintegration\config;

/**
 * Writes the audit log.
 *
 * Records identify who did what to which object. They never contain token secrets or payload data.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class logger {
    /** @var string Database table. */
    public const TABLE = 'local_aiintegration_audit';

    /** @var string[] Columns a caller may set, with the maximum length of the text ones. */
    private const FIELDS = [
        'userid' => 0, 'tokenid' => 0, 'tokenhint' => 20, 'eventtype' => 30, 'toolname' => 100, 'opclass' => 10,
        'contextid' => 0, 'courseid' => 0, 'objecttype' => 50, 'objectid' => 0, 'status' => 20, 'errorcode' => 100,
        'duration' => 0, 'ip' => 45, 'client' => 255, 'argsummary' => -1,
    ];

    /** @var string Argument names whose numeric values are never recorded. */
    private const SENSITIVE = '/token|secret|password|passwd|credential|authori[sz]ation|content|body|text|message|'
        . 'description|summary|intro|feedback|grade|answer|file|data/i';

    /**
     * @var string The only argument names whose text is recorded: short labels that say what was acted on.
     *
     * Everything else that is text (content, messages, feedback, questions, and any argument this list does not
     * know, including those of third-party tools) is recorded as its length only.
     */
    private const LABELS = '/^(query|name|full_name|short_name|id_number|name_contains|file_name|type|tool|status|'
        . 'visibility|role|scope|group_mode|from|to|[a-z_]*_format|[a-z_]*_date)$/';

    /**
     * Write an audit record. Security events are always recorded; tool calls only when auditing is enabled.
     *
     * @param array $data Values keyed by column name. eventtype and status are required.
     * @return int|null Id of the record, or null when nothing was written.
     */
    public static function log(array $data): ?int {
        global $DB;

        if (($data['eventtype'] ?? '') === 'tool_call' && !config::is_on('auditenabled')) {
            return null;
        }
        $record = new \stdClass();
        foreach (self::FIELDS as $field => $length) {
            $value = $data[$field] ?? null;
            if ($value === null) {
                $record->$field = null;
            } else if ($length === 0) {
                $record->$field = (int) $value;
            } else if ($length > 0) {
                $record->$field = \core_text::substr(clean_param((string) $value, PARAM_TEXT), 0, $length);
            } else {
                $record->$field = (string) $value;
            }
        }
        $record->timecreated = time();
        return $DB->insert_record(self::TABLE, $record);
    }

    /**
     * Reduce tool arguments to a small summary that is safe to keep.
     *
     * Identifiers, flags and short option values are kept. Anything that could carry payload or secrets is
     * replaced by its type and size.
     *
     * @param array $arguments Arguments as received.
     * @return string JSON.
     */
    public static function summarise_arguments(array $arguments): string {
        $summary = [];
        foreach (array_slice($arguments, 0, 30, true) as $name => $value) {
            $name = \core_text::substr(clean_param((string) $name, PARAM_ALPHANUMEXT), 0, 50);
            if (is_int($value) || is_bool($value) || $value === null) {
                $summary[$name] = $value;
            } else if (is_float($value)) {
                $summary[$name] = preg_match(self::SENSITIVE, $name) ? '[number]' : $value;
            } else if (is_string($value)) {
                $length = \core_text::strlen($value);
                if (!preg_match(self::LABELS, $name) || $length > 100) {
                    $summary[$name] = '[string:' . $length . ']';
                } else {
                    $summary[$name] = clean_param($value, PARAM_TEXT);
                }
            } else if (is_array($value)) {
                $summary[$name] = '[array:' . count($value) . ']';
            } else {
                $summary[$name] = '[' . gettype($value) . ']';
            }
        }
        return json_encode($summary, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * The most recent audit records of one user.
     *
     * @param int $userid User id.
     * @param int $limit Maximum number of records.
     * @return \stdClass[]
     */
    public static function get_recent_for_user(int $userid, int $limit = 10): array {
        global $DB;
        return array_values($DB->get_records(self::TABLE, ['userid' => $userid], 'timecreated DESC, id DESC', '*', 0, $limit));
    }

    /**
     * Delete records older than the retention period.
     *
     * @return int Number of records deleted.
     */
    public static function cleanup(): int {
        global $DB;

        $days = config::get_int('auditretention');
        if ($days <= 0) {
            return 0;
        }
        $params = ['cutoff' => time() - $days * DAYSECS];
        $count = $DB->count_records_select(self::TABLE, 'timecreated < :cutoff', $params);
        $DB->delete_records_select(self::TABLE, 'timecreated < :cutoff', $params);
        return $count;
    }
}
