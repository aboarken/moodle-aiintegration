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

namespace local_aiintegration\report;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/tablelib.php');

/**
 * The audit log as a sortable, pageable and downloadable table.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class audit_table extends \table_sql {
    /**
     * Constructor.
     *
     * @param array $filters Filter values, see stats::audit_filter().
     * @param \moodle_url $baseurl URL of the page, including the filters.
     */
    public function __construct(array $filters, \moodle_url $baseurl) {
        parent::__construct('local_aiintegration_audit');

        $columns = ['timecreated', 'userid', 'eventtype', 'toolname', 'opclass', 'status', 'errorcode', 'courseid',
            'objecttype', 'objectid', 'client', 'tokenhint', 'ip', 'duration', 'argsummary'];
        $this->define_columns($columns);
        $this->define_headers(array_map(fn($column) => get_string('audit:' . $column, 'local_aiintegration'), $columns));
        $this->define_baseurl($baseurl);
        $this->sortable(true, 'timecreated', SORT_DESC);
        $this->no_sorting('argsummary');
        $this->collapsible(false);
        $this->set_attribute('class', 'generaltable table-sm');

        [$where, $params] = stats::audit_filter($filters);
        $names = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $this->set_sql(
            "a.*, u.username, $names",
            '{local_aiintegration_audit} a LEFT JOIN {user} u ON u.id = a.userid',
            $where,
            $params
        );
        $this->set_count_sql("SELECT COUNT(1) FROM {local_aiintegration_audit} a WHERE $where", $params);
    }

    /**
     * Time column.
     *
     * @param \stdClass $row The record.
     * @return string
     */
    public function col_timecreated($row): string {
        return userdate($row->timecreated, get_string(
            $this->is_downloading() ? 'strftimedatetimeaccurate' : 'strftimedatetimeshort',
            'langconfig'
        ));
    }

    /**
     * User column.
     *
     * @param \stdClass $row The record.
     * @return string
     */
    public function col_userid($row): string {
        if (empty($row->userid)) {
            return '';
        }
        if (empty($row->username)) {
            return (string) $row->userid;
        }
        $label = fullname($row) . ' (' . $row->username . ')';
        if ($this->is_downloading()) {
            return $row->userid . ' ' . $label;
        }
        return \html_writer::link(new \moodle_url('/user/profile.php', ['id' => $row->userid]), s($label));
    }

    /**
     * Event type column.
     *
     * @param \stdClass $row The record.
     * @return string
     */
    public function col_eventtype($row): string {
        $key = 'eventtype_' . $row->eventtype;
        return get_string_manager()->string_exists($key, 'local_aiintegration')
            ? get_string($key, 'local_aiintegration') : s($row->eventtype);
    }

    /**
     * Status column.
     *
     * @param \stdClass $row The record.
     * @return string
     */
    public function col_status($row): string {
        $key = 'auditstatus_' . $row->status;
        return get_string_manager()->string_exists($key, 'local_aiintegration')
            ? get_string($key, 'local_aiintegration') : s($row->status);
    }

    /**
     * Course column.
     *
     * @param \stdClass $row The record.
     * @return string
     */
    public function col_courseid($row): string {
        if (empty($row->courseid)) {
            return '';
        }
        if ($this->is_downloading()) {
            return (string) $row->courseid;
        }
        return \html_writer::link(new \moodle_url('/course/view.php', ['id' => $row->courseid]), (int) $row->courseid);
    }

    /**
     * Any other column: escaped text.
     *
     * @param string $column Column name.
     * @param \stdClass $row The record.
     * @return string
     */
    public function other_cols($column, $row) {
        $value = (string) ($row->$column ?? '');
        return $this->is_downloading() ? $value : s($value);
    }
}
