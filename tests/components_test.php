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

namespace local_aiintegration;

use local_aiintegration\audit\logger;
use local_aiintegration\execution\schema_validator;
use local_aiintegration\execution\tool_exception;
use local_aiintegration\ratelimit\limiter;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\ratelimit\limiter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\execution\schema_validator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\audit\logger::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\config::class)]
/**
 * Tests for the small building blocks: rate limiter, schema validator, audit logger and settings.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\ratelimit\limiter
 * @covers     \local_aiintegration\execution\schema_validator
 * @covers     \local_aiintegration\audit\logger
 * @covers     \local_aiintegration\config
 */
final class components_test extends \advanced_testcase {
    public function test_rate_limiter_windows(): void {
        $this->resetAfterTest();
        $now = 1800000000 - (1800000000 % 60) + 10;

        $this->assertSame(0, limiter::peek('a', 2, $now));
        $this->assertSame(0, limiter::hit('a', 2, $now));
        $this->assertSame(0, limiter::hit('a', 2, $now + 1));
        $this->assertSame(49, limiter::peek('a', 2, $now + 1));
        $this->assertSame(48, limiter::hit('a', 2, $now + 2));
        // Other buckets are independent.
        $this->assertSame(0, limiter::hit('b', 2, $now + 2));
        // The next window starts fresh.
        $this->assertSame(0, limiter::hit('a', 2, $now + 50));
        // A limit of zero disables limiting.
        for ($i = 0; $i < 10; $i++) {
            $this->assertSame(0, limiter::hit('c', 0, $now));
        }
    }

    public function test_schema_validator_accepts_and_applies_defaults(): void {
        $schema = [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1],
                'mode' => ['type' => 'string', 'enum' => ['a', 'b'], 'default' => 'a'],
                'flag' => ['type' => 'boolean', 'default' => false],
                'tags' => ['type' => 'array', 'maxItems' => 2, 'items' => ['type' => 'string', 'minLength' => 1]],
                'when' => ['type' => ['string', 'null']],
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
        $this->assertSame(['id' => 3, 'mode' => 'a', 'flag' => false], schema_validator::validate(['id' => 3], $schema));
        $value = ['id' => 3, 'mode' => 'b', 'flag' => true, 'tags' => ['x', 'y'], 'when' => null];
        $this->assertSame($value, schema_validator::validate($value, $schema));
        // An empty JSON object decodes to an empty array and is still an object.
        $this->assertSame([], schema_validator::validate([], ['type' => 'object', 'properties' => []]));
    }

    public function test_schema_validator_rejects(): void {
        $schema = [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
                'mode' => ['type' => 'string', 'enum' => ['a', 'b']],
                'tags' => ['type' => 'array', 'maxItems' => 2, 'items' => ['type' => 'string', 'minLength' => 1]],
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
        $invalid = [
            [],
            ['id' => '3'],
            ['id' => 3.5],
            ['id' => 0],
            ['id' => 11],
            ['id' => true],
            ['id' => 3, 'mode' => 'c'],
            ['id' => 3, 'mode' => ['a']],
            ['id' => 3, 'tags' => 'x'],
            ['id' => 3, 'tags' => ['x', 'y', 'z']],
            ['id' => 3, 'tags' => ['']],
            ['id' => 3, 'tags' => ['a' => 'x']],
            ['id' => 3, 'unknown' => 1],
            [1, 2],
        ];
        foreach ($invalid as $index => $value) {
            try {
                schema_validator::validate($value, $schema);
                $this->fail('Value ' . $index . ' should have been rejected: ' . json_encode($value));
            } catch (tool_exception $e) {
                $this->assertSame('invalid_arguments', $e->errorcode);
                $this->assertStringStartsWith('Invalid arguments: ', $e->getMessage());
            }
        }
    }

    public function test_audit_argument_summary_keeps_identifiers_and_drops_payload(): void {
        $summary = json_decode(logger::summarise_arguments([
            'course_id' => 12,
            'include_descriptions' => true,
            'visibility' => 'hidden',
            'name' => str_repeat('n', 150),
            'content' => 'Top secret essay text',
            'message_body' => 'Dear student',
            'grade' => 87.5,
            'api_token' => 'mai_abcdef',
            'password' => 'hunter2',
            'ids' => [1, 2, 3],
            'nothing' => null,
            'question' => 'What is 2 + 2?',
            'remark' => 'Was ill',
            'anything_else' => 'x',
            'start_date' => '2030-01-01T00:00:00Z',
        ]), true);
        $this->assertSame([
            'course_id' => 12,
            'include_descriptions' => true,
            'visibility' => 'hidden',
            'name' => '[string:150]',
            'content' => '[string:21]',
            'message_body' => '[string:12]',
            'grade' => '[number]',
            'api_token' => '[string:10]',
            'password' => '[string:7]',
            'ids' => '[array:3]',
            'nothing' => null,
            'question' => '[string:14]',
            'remark' => '[string:7]',
            'anything_else' => '[string:1]',
            'start_date' => '2030-01-01T00:00:00Z',
        ], $summary);
    }

    public function test_audit_retention(): void {
        global $DB;
        $this->resetAfterTest();

        $recent = logger::log(['eventtype' => 'auth_failure', 'status' => 'denied', 'ip' => '192.0.2.1']);
        $old = logger::log(['eventtype' => 'auth_failure', 'status' => 'denied']);
        $DB->set_field(logger::TABLE, 'timecreated', time() - 200 * DAYSECS, ['id' => $old]);

        set_config('auditretention', 0, 'local_aiintegration');
        $this->assertSame(0, logger::cleanup());
        set_config('auditretention', 180, 'local_aiintegration');
        $this->assertSame(1, logger::cleanup());
        $this->assertEquals([$recent], $DB->get_fieldset_select(logger::TABLE, 'id', '1 = 1'));

        // Over-long values are truncated instead of failing the request being audited.
        $id = logger::log(['eventtype' => 'tool_call', 'status' => 'success', 'toolname' => str_repeat('t', 300),
            'client' => str_repeat('c', 400)]);
        $this->assertSame(100, strlen($DB->get_field(logger::TABLE, 'toolname', ['id' => $id])));
    }

    public function test_settings_defaults(): void {
        $this->resetAfterTest();

        $this->assertFalse(config::is_on('enabled'), 'The integration must be off until an administrator enables it.');
        $this->assertTrue(config::is_on('requirehttps'));
        $this->assertFalse(config::is_on('allowsiteadmins'));
        $this->assertSame(8, config::default_validity());
        $this->assertSame([1, 2, 4, 8, 12, 24, 48, 72], config::validity_options());
        $this->assertTrue(config::is_validity_allowed(72));
        $this->assertFalse(config::is_validity_allowed(73));
        $this->assertFalse(config::is_validity_allowed(3));

        set_config('validityoptions', '4,24', 'local_aiintegration');
        $this->assertSame(4, config::default_validity(), 'A default that is no longer offered falls back to the shortest.');
        set_config('ipallowlist', "192.0.2.1\n 198.51.100.0/24 ,203.0.113.9", 'local_aiintegration');
        $this->assertSame('192.0.2.1,198.51.100.0/24,203.0.113.9', config::get_list('ipallowlist'));
        $this->assertStringEndsWith('/local/aiintegration/mcp.php', config::endpoint_url()->out(false));
    }

    public function test_settings_page_loads_with_every_setting(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $page = admin_get_root(true, true)->locate('local_aiintegration');
        $this->assertInstanceOf(\admin_settingpage::class, $page);
        $names = array_map(fn($setting) => $setting->name, array_values((array) $page->settings));
        foreach (array_keys(config::DEFAULTS) as $name) {
            $this->assertContains($name, $names, "Setting $name is missing from the settings page.");
        }
        // A fresh installation starts with the default toolsets, not with every toolset there is.
        $setting = current(array_filter((array) $page->settings, fn($candidate) => $candidate->name === 'enabledtoolsets'));
        $default = array_keys(array_filter($setting->get_defaultsetting()));
        $this->assertEqualsCanonicalizing(explode(',', config::DEFAULTS['enabledtoolsets']), $default);
        $this->assertNotContains('backup', $default);

        // Without the manage capability the page is not available.
        $this->setUser($this->getDataGenerator()->create_user());
        $page = admin_get_root(true, true)->locate('local_aiintegration');
        $this->assertTrue($page === null || !$page->check_access());
    }

    public function test_every_language_string_that_is_used_exists(): void {
        global $CFG;

        $root = $CFG->dirroot . '/local/aiintegration';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $manager = get_string_manager();
        $checked = 0;
        foreach ($files as $file) {
            $path = $file->getPathname();
            if (
                strpos($path, '/examples/') !== false || strpos($path, '/tests/') !== false
                    || !preg_match('/\.(php|mustache)$/', $path)
            ) {
                continue;
            }
            $source = file_get_contents($path);
            $used = [];
            // Calls with a literal identifier, in PHP and in templates. Identifiers built at run time are not covered.
            preg_match_all(
                '/(?:get_string|new lang_string|string_exists)\(\s*\'([\w:]+)\'\s*(?:,\s*(?:\'(\w+)\'|(\$plugin)))?\s*[,)]/',
                $source,
                $php,
                PREG_SET_ORDER
            );
            foreach ($php as $index => $match) {
                // The settings and the forms keep the component in a variable called $plugin.
                if (!empty($match[3])) {
                    $php[$index][2] = 'local_aiintegration';
                }
            }
            preg_match_all('/\{\{#str\}\}\s*([\w:]+)\s*(?:,\s*(\w+))?\s*(?:,|\{\{\/str\}\})/', $source, $mustache, PREG_SET_ORDER);
            foreach (array_merge($php, $mustache) as $match) {
                $used[] = [$match[1], !empty($match[2]) ? $match[2] : 'core'];
            }
            foreach ($used as [$identifier, $component]) {
                if (in_array($component, ['plugin', 'a'], true)) {
                    continue;
                }
                $component = $component === 'moodle' ? 'core' : $component;
                $this->assertTrue(
                    $manager->string_exists($identifier, $component),
                    "String '$identifier' of '$component' is used in " . substr($path, strlen($root)) . ' but does not exist.'
                );
                $checked++;
            }
        }
        $this->assertGreaterThan(150, $checked);
    }
}
