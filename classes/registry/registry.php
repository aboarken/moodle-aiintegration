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

namespace local_aiintegration\registry;

use local_aiintegration\auth\identity;
use local_aiintegration\config;

/**
 * Knows which tools exist and which of them a given credential may see.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class registry {
    /** @var string[] Classes of the tools built into the plugin. */
    private const CORE_TOOLS = [
        \local_aiintegration\tools\core\get_current_user::class,
        \local_aiintegration\tools\core\list_my_courses::class,
        \local_aiintegration\tools\core\search_courses::class,
        \local_aiintegration\tools\core\get_course::class,
        \local_aiintegration\tools\core\get_course_contents::class,
        \local_aiintegration\tools\core\list_categories::class,
        \local_aiintegration\tools\core\get_activity::class,
        \local_aiintegration\tools\core\list_course_participants::class,
        \local_aiintegration\tools\core\list_course_groups::class,
        \local_aiintegration\tools\core\list_grade_items::class,
        \local_aiintegration\tools\core\get_user_grades::class,
        \local_aiintegration\tools\core\list_item_grades::class,
        \local_aiintegration\tools\core\list_calendar_events::class,
        \local_aiintegration\tools\core\get_activity_completion::class,
        \local_aiintegration\tools\core\list_course_completion::class,
        \local_aiintegration\tools\core\create_page::class,
        \local_aiintegration\tools\core\create_url::class,
        \local_aiintegration\tools\core\create_label::class,
        \local_aiintegration\tools\core\create_file::class,
        \local_aiintegration\tools\core\create_folder::class,
        \local_aiintegration\tools\core\create_assignment::class,
        \local_aiintegration\tools\core\create_forum::class,
        \local_aiintegration\tools\core\update_activity::class,
        \local_aiintegration\tools\core\move_activity::class,
        \local_aiintegration\tools\core\delete_activity::class,
        \local_aiintegration\tools\core\create_course::class,
        \local_aiintegration\tools\core\update_course::class,
        \local_aiintegration\tools\core\delete_course::class,
        \local_aiintegration\tools\core\create_section::class,
        \local_aiintegration\tools\core\update_section::class,
        \local_aiintegration\tools\core\delete_section::class,
        \local_aiintegration\tools\core\search_users::class,
        \local_aiintegration\tools\core\enrol_user::class,
        \local_aiintegration\tools\core\unenrol_user::class,
        \local_aiintegration\tools\core\create_group::class,
        \local_aiintegration\tools\core\update_group::class,
        \local_aiintegration\tools\core\delete_group::class,
        \local_aiintegration\tools\core\set_group_members::class,
        \local_aiintegration\tools\core\post_forum_discussion::class,
        \local_aiintegration\tools\core\run_bulk::class,
        \local_aiintegration\tools\core\get_courses_report::class,
        \local_aiintegration\tools\core\backup_course::class,
        \local_aiintegration\tools\core\get_job_status::class,
        \local_aiintegration\tools\core\update_grade::class,
        \local_aiintegration\tools\core\list_assignment_submissions::class,
        \local_aiintegration\tools\core\get_assignment_submission::class,
        \local_aiintegration\tools\core\grade_assignment_submission::class,
        \local_aiintegration\tools\core\list_forum_discussions::class,
        \local_aiintegration\tools\core\get_forum_discussion::class,
        \local_aiintegration\tools\core\reply_forum_post::class,
        \local_aiintegration\tools\core\send_message::class,
        \local_aiintegration\tools\core\list_course_files::class,
        \local_aiintegration\tools\core\get_file_text::class,
        \local_aiintegration\tools\core\create_quiz::class,
        \local_aiintegration\tools\core\add_quiz_question::class,
        \local_aiintegration\tools\core\list_quiz_questions::class,
        \local_aiintegration\tools\core\list_quiz_attempts::class,
        \local_aiintegration\tools\core\create_book::class,
        \local_aiintegration\tools\core\add_book_chapter::class,
        \local_aiintegration\tools\core\create_choice::class,
        \local_aiintegration\tools\core\create_glossary::class,
        \local_aiintegration\tools\core\add_glossary_entry::class,
        \local_aiintegration\tools\core\copy_course::class,
        \local_aiintegration\tools\core\list_course_competencies::class,
        \local_aiintegration\tools\core\list_learning_plans::class,
        \local_aiintegration\tools\core\list_course_log::class,
        \local_aiintegration\tools\core\create_lesson::class,
        \local_aiintegration\tools\core\add_lesson_page::class,
        \local_aiintegration\tools\core\create_feedback::class,
        \local_aiintegration\tools\core\add_feedback_question::class,
        \local_aiintegration\tools\core\create_database::class,
        \local_aiintegration\tools\core\add_database_field::class,
        \local_aiintegration\tools\core\add_database_entry::class,
        \local_aiintegration\tools\core\create_wiki::class,
        \local_aiintegration\tools\core\save_wiki_page::class,
        \local_aiintegration\tools\core\create_workshop::class,
        \local_aiintegration\tools\core\add_workshop_criteria::class,
        \local_aiintegration\tools\core\switch_workshop_phase::class,
        \local_aiintegration\tools\core\create_h5p::class,
        \local_aiintegration\tools\core\create_scorm::class,
        \local_aiintegration\tools\core\create_grouping::class,
        \local_aiintegration\tools\core\set_grouping_groups::class,
        \local_aiintegration\tools\core\delete_grouping::class,
        \local_aiintegration\tools\core\create_calendar_event::class,
        \local_aiintegration\tools\core\update_calendar_event::class,
        \local_aiintegration\tools\core\delete_calendar_event::class,
        \local_aiintegration\tools\core\list_enrolment_methods::class,
        \local_aiintegration\tools\core\set_enrolment_method_status::class,
        \local_aiintegration\tools\core\add_self_enrolment::class,
        \local_aiintegration\tools\core\list_badges::class,
        \local_aiintegration\tools\core\award_badge::class,
        \local_aiintegration\tools\core\create_grade_category::class,
        \local_aiintegration\tools\core\create_grade_item::class,
        \local_aiintegration\tools\core\restore_course::class,
        \local_aiintegration\tools\core\add_course_competency::class,
        \local_aiintegration\tools\core\remove_course_competency::class,
        \local_aiintegration\tools\core\rate_course_competency::class,
        \local_aiintegration\tools\core\create_imscp::class,
        \local_aiintegration\tools\core\remove_quiz_question::class,
        \local_aiintegration\tools\core\allocate_workshop_reviews::class,
        \local_aiintegration\tools\core\calculate_workshop_grades::class,
        \local_aiintegration\tools\core\create_user::class,
        \local_aiintegration\tools\core\update_user::class,
        \local_aiintegration\tools\core\assign_role::class,
        \local_aiintegration\tools\core\unassign_role::class,
        \local_aiintegration\tools\core\list_activity_items::class,
        \local_aiintegration\tools\core\delete_activity_item::class,
        \local_aiintegration\tools\core\update_book_chapter::class,
        \local_aiintegration\tools\core\list_backup_files::class,
        \local_aiintegration\tools\core\list_cohorts::class,
        \local_aiintegration\tools\core\add_cohort_enrolment::class,
        \local_aiintegration\tools\core\create_learning_plan::class,
        \local_aiintegration\tools\core\get_site_summary::class,
    ];

    /** @var string The toolset that is always available. */
    public const TOOLSET_CORE = 'core';

    /** @var string[] Toolsets an administrator can switch on and off, and a user can limit a token to. */
    public const OPTIONAL_TOOLSETS = ['courses', 'content', 'users', 'communication', 'grades', 'calendar', 'completion',
        'bulk', 'assessment', 'moreactivities', 'backup', 'competencies', 'reports', 'courseadmin',
        'useradmin'];

    /** @var tool[]|null Extra tools registered for tests. */
    private static ?array $testtools = null;

    /**
     * Every tool the plugin knows, keyed by name, in a deterministic order.
     *
     * @param bool $withplugins Whether to include the tools of approved plugins, which needs the database.
     * @return tool[]
     */
    public static function all(bool $withplugins = true): array {
        $tools = [];
        foreach (self::CORE_TOOLS as $class) {
            $tool = new $class();
            $tools[$tool->name()] = $tool;
        }
        foreach (self::$testtools ?? [] as $tool) {
            $tools[$tool->name()] = $tool;
        }
        // Tools of plugins an administrator approved. A built-in tool always wins a name clash.
        foreach ($withplugins ? \local_aiintegration\provider\manager::active_tools() : [] as $name => $entry) {
            if (!isset($tools[$name])) {
                $tools[$name] = $entry['tool'];
            }
        }
        ksort($tools);
        return $tools;
    }

    /**
     * The tools a credential may see. Used for both listing and lookup, so a tool that is not listed
     * cannot be called.
     *
     * @param identity $identity Who is asking.
     * @return tool[] Keyed by name.
     */
    public static function available_to(identity $identity): array {
        $tools = [];
        $provided = \local_aiintegration\provider\manager::active_tools();
        foreach (self::all() as $name => $tool) {
            if ($tool->opclass() !== tool::OP_READ && !$identity->can_write()) {
                continue;
            }
            if (!self::is_toolset_enabled($tool->toolset()) || !$identity->allows_toolset($tool->toolset())) {
                continue;
            }
            if (!$tool->is_listed_for($identity)) {
                continue;
            }
            $extra = $provided[$name]['capability'] ?? null;
            if ($extra !== null && !\local_aiintegration\permission\engine::has_capability_anywhere($extra, $identity->user)) {
                continue;
            }
            $tools[$name] = $tool;
        }
        return $tools;
    }

    /**
     * Whether the administrator has a toolset switched on.
     *
     * @param string $toolset Toolset name.
     * @return bool
     */
    public static function is_toolset_enabled(string $toolset): bool {
        if ($toolset === self::TOOLSET_CORE || (PHPUNIT_TEST && $toolset === 'test')) {
            return true;
        }
        // The toolset of an approved plugin is the plugin itself; approval is what switches it on.
        if (in_array($toolset, \local_aiintegration\provider\manager::active_components(), true)) {
            return true;
        }
        return in_array($toolset, self::enabled_toolsets(), true);
    }

    /**
     * The optional toolsets the administrator has switched on.
     *
     * @return string[]
     */
    public static function enabled_toolsets(): array {
        $enabled = explode(',', (string) config::get('enabledtoolsets'));
        return array_values(array_intersect(self::OPTIONAL_TOOLSETS, $enabled));
    }

    /**
     * The toolsets a token can be limited to: the enabled built-in ones and the approved plugins.
     *
     * @return string[] Toolset name => display name.
     */
    public static function selectable_toolsets(): array {
        $toolsets = [];
        foreach (self::enabled_toolsets() as $toolset) {
            $toolsets[$toolset] = get_string('toolset_' . $toolset, 'local_aiintegration');
        }
        foreach (\local_aiintegration\provider\manager::active_components() as $component) {
            $plugin = \local_aiintegration\provider\manager::plugin_info($component);
            $toolsets[$component] = get_string('toolset_plugin', 'local_aiintegration', $plugin ? $plugin->displayname
                : $component);
        }
        return $toolsets;
    }

    /**
     * Find one tool a credential may call.
     *
     * @param string $name Tool name.
     * @param identity $identity Who is asking.
     * @return tool|null Null when the tool does not exist or is not available to this credential.
     */
    public static function find(string $name, identity $identity): ?tool {
        return self::available_to($identity)[$name] ?? null;
    }

    /**
     * Register additional tools. For automated tests only.
     *
     * @param tool[]|null $tools Tools to add, or null to remove them again.
     */
    public static function set_test_tools(?array $tools): void {
        if (!PHPUNIT_TEST) {
            throw new \coding_exception('Test tools can only be registered in PHPUnit tests.');
        }
        self::$testtools = $tools;
    }
}
