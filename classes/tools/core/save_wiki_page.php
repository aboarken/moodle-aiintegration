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
use local_aiintegration\tools\activities;
use local_aiintegration\tools\content;
use local_aiintegration\tools\helper;

/**
 * Tool: write a wiki page.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_wiki_page extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_save_wiki_page';
    }

    #[\Override]
    public function title(): string {
        return 'Write a wiki page';
    }

    #[\Override]
    public function description(): string {
        return 'Creates a page in a Wiki activity, or replaces the whole text of an existing page with the same title. '
            . 'The wiki keeps every earlier version, so a replaced text can be restored in Moodle. To link to another '
            . 'page, write its title in double square brackets, for example [[Glossary]]. Start with the page whose '
            . 'title is the wiki\'s first page title, or the wiki stays empty for visitors. In an individual wiki the '
            . 'page goes into the current user\'s own wiki. Wikis that use groups or a format other than HTML are not '
            . 'supported. Requires permission to create or edit pages; a page someone else is editing right now cannot '
            . 'be replaced.';
    }

    #[\Override]
    public function toolset(): string {
        return 'moreactivities';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['mod/wiki:editpage'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'wiki_cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the wiki.'],
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Title of the page.'],
            ] + content::text_arguments('content', 'The whole text of the page.'),
            'required' => ['wiki_cmid', 'title', 'content'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'page_id' => ['type' => 'integer'],
                'wiki_cmid' => ['type' => 'integer'],
                'created' => ['type' => 'boolean',
                    'description' => 'True for a new page, false when an existing one was replaced.'],
                'version' => ['type' => 'integer', 'description' => 'Version number of the page now.'],
                'url' => ['type' => 'string'],
            ],
            'required' => ['page_id', 'wiki_cmid', 'created', 'version', 'url'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/mod/wiki/locallib.php');

        [$wiki, $cm, $course, $context] = activities::resolve(
            (int) $arguments['wiki_cmid'],
            'wiki',
            'a wiki',
            'mod/wiki:viewpage',
            'view this wiki'
        );
        if (groups_get_activity_groupmode($cm) != NOGROUPS) {
            throw new tool_exception('wiki_not_supported', 'This wiki uses groups, which this tool does not support. Edit it '
                . 'in Moodle.');
        }
        if ($wiki->defaultformat !== 'html') {
            throw new tool_exception('wiki_not_supported', 'This wiki uses the ' . clean_param($wiki->defaultformat, PARAM_ALPHA)
                . ' format, which this tool does not support. Edit it in Moodle.');
        }
        $title = content::name($arguments['title'], 'title');
        $html = content::to_html($arguments['content'], $arguments['content_format']);
        if ($html === '') {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: content must not be empty.');
        }
        $owner = $wiki->wikimode === 'individual' ? (int) $USER->id : 0;
        $subwiki = wiki_get_subwiki_by_group($wiki->id, 0, $owner);
        $existing = $subwiki ? wiki_get_page_by_title($subwiki->id, $title) : false;
        engine::require_capability(
            $existing ? 'mod/wiki:editpage' : 'mod/wiki:createpage',
            $context,
            $existing ? 'edit pages of this wiki' : 'create pages in this wiki'
        );

        $preview = [
            'action' => ($existing ? 'Replace the text of the page "' : 'Create the page "') . $title . '" in the wiki "'
                . helper::plain_string($cm->name, $context) . '".',
            'content' => activities::excerpt($html),
            'can_be_undone' => $existing ? 'Yes: the wiki keeps the earlier version in the page history.' : 'The page can be '
                . 'deleted in Moodle by someone who manages the wiki.',
        ];
        $cmid = (int) $cm->id;
        $wikiid = (int) $wiki->id;
        $pageid = $existing ? (int) $existing->id : 0;
        return new plan($preview, function () use ($pageid, $wikiid, $owner, $title, $html, $cmid, $course, $context) {
            try {
                // The Wiki module's own web service functions: they check permissions and editing locks.
                if ($pageid) {
                    $id = (int) \mod_wiki_external::edit_page($pageid, $html)['pageid'];
                } else {
                    $id = (int) \mod_wiki_external::new_page($title, $html, 'html', null, $wikiid, $owner ?: null, 0)['pageid'];
                }
            } catch (\moodle_exception $e) {
                throw new tool_exception('page_not_saved', 'The wiki did not save the page (' . $e->errorcode . '). If someone '
                    . 'else is editing it, try again later.', 'denied');
            }
            $version = wiki_get_current_version($id);
            if (!$version) {
                throw new tool_exception('page_not_saved', 'The wiki did not save the page.');
            }
            return (new tool_result([
                'page_id' => $id,
                'wiki_cmid' => $cmid,
                'created' => !$pageid,
                'version' => (int) $version->version,
                'url' => (new \moodle_url('/mod/wiki/view.php', ['pageid' => $id]))->out(false),
            ]))->with_target($context, (int) $course->id, 'wiki_page', $id);
        });
    }
}
