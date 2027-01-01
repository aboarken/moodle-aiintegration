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

namespace local_aiintegration\provider;

use local_aiintegration\adapter\adapter;
use local_aiintegration\bridge\read_function;
use local_aiintegration\bridge\write_function;
use local_aiintegration\registry\tool;

/**
 * Plugins as providers of tools: discovery, administrator approval, compatibility and failure isolation.
 *
 * A provider is a plugin together with a route: "bridge" exposes the plugin's own external functions,
 * "adapter" exposes tools written for this platform. Nothing a provider offers reaches an AI client until
 * an administrator has approved it, tool by tool, and a tool whose definition changed afterwards is held
 * back until it is approved again.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manager {
    /** @var string Database table. */
    public const TABLE = 'local_aiintegration_provider';

    /** @var string Route: the plugin's external functions. */
    public const ROUTE_BRIDGE = 'bridge';

    /** @var string Route: an adapter written for this platform. */
    public const ROUTE_ADAPTER = 'adapter';

    /** @var string Discovered, not reviewed yet. */
    public const STATUS_PENDING = 'pending';

    /** @var string Approved by an administrator. */
    public const STATUS_APPROVED = 'approved';

    /** @var string Rejected by an administrator. */
    public const STATUS_REJECTED = 'rejected';

    /** @var string Approved earlier, switched off for now. */
    public const STATUS_DISABLED = 'disabled';

    /** @var string[]|null Adapter classes registered by tests. */
    private static ?array $testadapters = null;

    /** @var array|null Tools of approved providers, loaded once per request. */
    private static ?array $active = null;

    /**
     * Forget what was loaded for this request. Called after any change, and between tests.
     */
    public static function reset(): void {
        self::$active = null;
    }

    /**
     * Register adapter classes. For automated tests only.
     *
     * @param string[]|null $classes Adapter class names, or null to remove them again.
     */
    public static function set_test_adapters(?array $classes): void {
        if (!PHPUNIT_TEST) {
            throw new \coding_exception('Test adapters can only be registered in PHPUnit tests.');
        }
        self::$testadapters = $classes;
        self::reset();
    }

    /**
     * The adapters present on the site, keyed by the plugin they integrate.
     *
     * An adapter that cannot be loaded is skipped; it never affects anything else.
     *
     * @return adapter[]
     */
    public static function adapters(): array {
        $classes = array_keys(\core_component::get_component_classes_in_namespace(null, 'aiintegration'));
        $classes = array_merge($classes, self::$testadapters ?? []);
        $adapters = [];
        foreach ($classes as $class) {
            try {
                if (!is_subclass_of($class, adapter::class) || (new \ReflectionClass($class))->isAbstract()) {
                    continue;
                }
                $adapter = new $class();
                $component = clean_param($adapter->component(), PARAM_COMPONENT);
                if ($component !== '' && !isset($adapters[$component])) {
                    $adapters[$component] = $adapter;
                }
            } catch (\Throwable $e) {
                debugging('local_aiintegration: adapter ' . $class . ' could not be loaded: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        ksort($adapters);
        return $adapters;
    }

    /**
     * Information about an installed plugin.
     *
     * @param string $component Frankenstyle component name.
     * @return \core\plugininfo\base|null Null when no such plugin is installed.
     */
    public static function plugin_info(string $component): ?\core\plugininfo\base {
        $info = \core_plugin_manager::instance()->get_plugin_info($component);
        return $info && $info->versiondb ? $info : null;
    }

    /**
     * Every installed plugin with what it could offer, for the administrator's overview.
     *
     * @return \stdClass[] One entry per plugin and route, plus one entry per add-on plugin that has no route at all.
     */
    public static function discover(): array {
        global $DB;

        $functions = $DB->get_records_sql_menu('SELECT component, COUNT(1) FROM {external_functions} GROUP BY component');
        $adapters = self::adapters();
        $records = [];
        foreach ($DB->get_records(self::TABLE) as $record) {
            $records[$record->component . '/' . $record->route] = $record;
        }
        $entries = [];
        foreach (\core_plugin_manager::instance()->get_plugins() as $plugins) {
            foreach ($plugins as $plugin) {
                $component = $plugin->component;
                if ($component === 'local_aiintegration' || !$plugin->versiondb) {
                    continue;
                }
                $base = [
                    'component' => $component,
                    'name' => $plugin->displayname,
                    'type' => $plugin->type,
                    'version' => (string) $plugin->versiondb,
                    'standard' => $plugin->is_standard(),
                    'pluginenabled' => $plugin->is_enabled() !== false,
                ];
                $routes = [];
                if (!empty($functions[$component])) {
                    $routes[self::ROUTE_BRIDGE] = (int) $functions[$component];
                }
                if (isset($adapters[$component])) {
                    $routes[self::ROUTE_ADAPTER] = null;
                }
                foreach ($routes as $route => $count) {
                    $entries[] = (object) ($base + [
                        'route' => $route,
                        'functions' => $count,
                        'record' => $records[$component . '/' . $route] ?? null,
                    ]);
                }
                if (!$routes && !$plugin->is_standard()) {
                    // An add-on with nothing to connect to: it needs an adapter.
                    $entries[] = (object) ($base + ['route' => null, 'functions' => null, 'record' => null]);
                }
            }
        }
        usort($entries, fn($a, $b) => [$a->standard, $a->component, (string) $a->route] <=> [$b->standard, $b->component,
            (string) $b->route]);
        return $entries;
    }

    /**
     * All tools a provider offers, whether approved or not.
     *
     * @param string $component The plugin.
     * @param string $route bridge or adapter.
     * @return tool[] Keyed by tool name.
     * @throws \moodle_exception When the provider does not exist or its tools are not acceptable.
     */
    public static function provider_tools(string $component, string $route): array {
        global $DB;

        if (!self::plugin_info($component)) {
            throw new \moodle_exception('error:providernotfound', 'local_aiintegration');
        }
        $tools = [];
        if ($route === self::ROUTE_BRIDGE) {
            foreach ($DB->get_records('external_functions', ['component' => $component], 'name', 'id, name') as $function) {
                $info = \core_external\external_api::external_function_info($function->name, IGNORE_MISSING);
                if ($info && read_function::is_exposable($info)) {
                    $tools[$info->name] = $info->type === 'write' ? new write_function($info) : new read_function($info);
                }
            }
            return $tools;
        }
        $adapter = self::adapters()[$component] ?? null;
        if ($route !== self::ROUTE_ADAPTER || !$adapter) {
            throw new \moodle_exception('error:providernotfound', 'local_aiintegration');
        }
        foreach ($adapter->tools() as $tool) {
            if (!$tool instanceof tool) {
                throw new \coding_exception('An adapter tool must extend the adapter tool classes.');
            }
            $name = $tool->name();
            if (!preg_match('/^[a-z][a-z0-9_]{2,63}$/', $name) || strpos($name, $component . '_') !== 0) {
                throw new \coding_exception('Adapter tool names must start with "' . $component . '_": ' . s($name));
            }
            if (isset($tools[$name])) {
                throw new \coding_exception('Duplicate adapter tool name: ' . s($name));
            }
            $tools[$name] = $tool;
        }
        return $tools;
    }

    /**
     * A fingerprint of a tool definition, to notice when it changes after approval.
     *
     * @param tool $tool The tool.
     * @return string
     */
    public static function definition_hash(tool $tool): string {
        return hash('sha256', json_encode([$tool->name(), $tool->title(), $tool->description(), $tool->input_schema(),
            $tool->output_schema(), $tool->operation_class()]));
    }

    /**
     * The stored record of a provider.
     *
     * @param string $component The plugin.
     * @param string $route bridge or adapter.
     * @return \stdClass|null
     */
    public static function get(string $component, string $route): ?\stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['component' => $component, 'route' => $route]) ?: null;
    }

    /**
     * The per-tool settings of a provider record.
     *
     * @param \stdClass|null $record Provider record.
     * @return array Tool name => ['enabled' => bool, 'sensitive' => bool, 'hash' => string].
     */
    public static function tool_settings(?\stdClass $record): array {
        $settings = $record ? json_decode((string) $record->toolsettings, true) : null;
        return is_array($settings) ? $settings : [];
    }

    /**
     * Approve a provider with a choice of tools. The definitions as they are now are what is approved.
     *
     * @param string $component The plugin.
     * @param string $route bridge or adapter.
     * @param string[] $enabled Names of the tools to offer.
     * @param string[] $sensitive Names of the tools to treat as sensitive whatever they declare.
     * @param string|null $requiredcapability Additional capability users need, or null for none.
     * @return \stdClass The provider record.
     * @throws \moodle_exception When the provider or the capability does not exist.
     */
    public static function approve(
        string $component,
        string $route,
        array $enabled,
        array $sensitive = [],
        ?string $requiredcapability = null
    ): \stdClass {
        $requiredcapability = trim((string) $requiredcapability);
        if ($requiredcapability !== '' && !get_capability_info($requiredcapability)) {
            throw new \moodle_exception('error:unknowncapability', 'local_aiintegration', '', s($requiredcapability));
        }
        $settings = [];
        foreach (self::provider_tools($component, $route) as $name => $tool) {
            $settings[$name] = [
                'enabled' => in_array($name, $enabled, true),
                'sensitive' => in_array($name, $sensitive, true),
                'hash' => self::definition_hash($tool),
            ];
        }
        return self::save($component, $route, [
            'status' => self::STATUS_APPROVED,
            'approvedversion' => (string) self::plugin_info($component)->versiondb,
            'toolsettings' => json_encode($settings),
            'requiredcapability' => $requiredcapability !== '' ? $requiredcapability : null,
            'incompatible' => (int) !self::is_compatible($component, $route),
            'lasterror' => null,
            'lasterrortime' => null,
        ]);
    }

    /**
     * Change the status of a provider: reject it, switch it off, or switch an approved one back on.
     *
     * @param string $component The plugin.
     * @param string $route bridge or adapter.
     * @param string $status One of the STATUS_ constants.
     * @return \stdClass The provider record.
     */
    public static function set_status(string $component, string $route, string $status): \stdClass {
        if (!in_array($status, [self::STATUS_PENDING, self::STATUS_APPROVED, self::STATUS_REJECTED, self::STATUS_DISABLED], true)) {
            throw new \coding_exception('Unknown provider status.');
        }
        if ($status === self::STATUS_APPROVED && !self::tool_settings(self::get($component, $route))) {
            throw new \coding_exception('A provider is approved through approve(), with a choice of tools.');
        }
        return self::save($component, $route, ['status' => $status]);
    }

    /**
     * Create or update a provider record.
     *
     * @param string $component The plugin.
     * @param string $route bridge or adapter.
     * @param array $values Column values.
     * @return \stdClass The provider record.
     */
    private static function save(string $component, string $route, array $values): \stdClass {
        global $DB, $USER;

        $values += ['timemodified' => time(), 'usermodified' => $USER->id ?? null];
        $record = self::get($component, $route);
        if ($record) {
            $DB->update_record(self::TABLE, (object) (['id' => $record->id] + $values));
        } else {
            $DB->insert_record(self::TABLE, (object) ($values + ['component' => $component, 'route' => $route,
                'status' => self::STATUS_PENDING, 'incompatible' => 0]));
        }
        self::reset();
        return self::get($component, $route);
    }

    /**
     * Whether a provider can work with the installed version of its plugin.
     *
     * @param string $component The plugin.
     * @param string $route bridge or adapter.
     * @return bool
     */
    public static function is_compatible(string $component, string $route): bool {
        $plugin = self::plugin_info($component);
        if (!$plugin || $plugin->is_enabled() === false) {
            return false;
        }
        if ($route === self::ROUTE_BRIDGE) {
            return true;
        }
        $adapter = self::adapters()[$component] ?? null;
        if (!$adapter) {
            return false;
        }
        try {
            [$lowest, $highest] = $adapter->supported_versions() + [0, null];
        } catch (\Throwable $e) {
            return false;
        }
        $version = (int) $plugin->versiondb;
        return $version >= (int) $lowest && ($highest === null || $version <= (int) $highest);
    }

    /**
     * The tools of all approved providers that may be offered right now, keyed by tool name.
     *
     * Left out: tools that are not enabled, tools whose definition changed since approval, providers that are
     * not compatible with the installed plugin version, and providers whose code fails. A failure is recorded
     * against its provider and never affects the other tools.
     *
     * @return array Tool name => ['tool' => tool, 'capability' => string|null, 'component' => string].
     */
    public static function active_tools(): array {
        global $DB;

        if (self::$active !== null) {
            return self::$active;
        }
        $active = [];
        foreach ($DB->get_records(self::TABLE, ['status' => self::STATUS_APPROVED], 'component, route') as $record) {
            try {
                if (!self::is_compatible($record->component, $record->route)) {
                    continue;
                }
                $settings = self::tool_settings($record);
                foreach (self::provider_tools($record->component, $record->route) as $name => $tool) {
                    $setting = $settings[$name] ?? null;
                    if (
                        !$setting || empty($setting['enabled']) || isset($active[$name])
                            || !hash_equals((string) $setting['hash'], self::definition_hash($tool))
                    ) {
                        continue;
                    }
                    if (!empty($setting['sensitive'])) {
                        $tool->force_sensitive();
                    }
                    // Building the definition here catches broken tools before they can break the tool list.
                    json_encode($tool->definition(), JSON_THROW_ON_ERROR);
                    $active[$name] = ['tool' => $tool, 'capability' => $record->requiredcapability ?: null,
                        'component' => $record->component];
                }
            } catch (\Throwable $e) {
                $active = array_filter($active, fn($entry) => $entry['component'] !== $record->component);
                self::record_error($record, $e->getMessage());
            }
        }
        self::$active = $active;
        return $active;
    }

    /**
     * The plugins whose approved tools a token may be limited to.
     *
     * @return string[] Component names.
     */
    public static function active_components(): array {
        return array_values(array_unique(array_column(self::active_tools(), 'component')));
    }

    /**
     * Note a failure of a provider, for the administrator.
     *
     * @param \stdClass $record Provider record.
     * @param string $message What went wrong.
     */
    public static function record_error(\stdClass $record, string $message): void {
        global $DB;

        // One write per hour at most, so a broken provider does not cost a database write on every request.
        if (!empty($record->lasterrortime) && $record->lasterrortime > time() - HOURSECS) {
            return;
        }
        $DB->update_record(self::TABLE, (object) [
            'id' => $record->id,
            'lasterror' => \core_text::substr(clean_param($message, PARAM_TEXT), 0, 1000),
            'lasterrortime' => time(),
        ]);
    }

    /**
     * Test a provider: load its tools, build every definition, check compatibility and run the adapter's own test.
     *
     * @param string $component The plugin.
     * @param string $route bridge or adapter.
     * @return array [bool ok, string[] messages]
     */
    public static function self_test(string $component, string $route): array {
        $messages = [];
        $ok = true;
        try {
            $tools = self::provider_tools($component, $route);
            foreach ($tools as $name => $tool) {
                try {
                    $definition = $tool->definition();
                    json_encode($definition, JSON_THROW_ON_ERROR);
                    if (($definition['inputSchema']['type'] ?? '') !== 'object') {
                        throw new \coding_exception('The input schema is not an object.');
                    }
                } catch (\Throwable $e) {
                    $ok = false;
                    $messages[] = $name . ': ' . clean_param($e->getMessage(), PARAM_TEXT);
                }
            }
            $messages[] = count($tools) . ' tool definitions loaded.';
            if (!self::is_compatible($component, $route)) {
                $ok = false;
                $messages[] = 'The installed plugin version is not supported, or the plugin is disabled.';
            }
            if ($route === self::ROUTE_ADAPTER) {
                foreach (self::adapters()[$component]->self_test() as $problem) {
                    $ok = false;
                    $messages[] = clean_param((string) $problem, PARAM_TEXT);
                }
            }
        } catch (\Throwable $e) {
            $ok = false;
            $messages[] = clean_param($e->getMessage(), PARAM_TEXT);
        }
        self::save($component, $route, ['lasttest' => time(), 'lasttestok' => (int) $ok,
            'lasttestresult' => implode("\n", $messages)]);
        return [$ok, $messages];
    }

    /**
     * Re-examine every approved provider after plugins may have changed: update compatibility, count tools whose
     * definition changed, retest, and tell the administrators about new problems.
     *
     * @return string[] Problems found, as sent to the administrators.
     */
    public static function refresh(): array {
        global $DB;

        self::reset();
        $problems = [];
        foreach ($DB->get_records(self::TABLE, ['status' => self::STATUS_APPROVED], 'component, route') as $record) {
            $plugin = self::plugin_info($record->component);
            $version = $plugin ? (string) $plugin->versiondb : '';
            $compatible = self::is_compatible($record->component, $record->route);
            $changed = 0;
            try {
                $settings = self::tool_settings($record);
                foreach (self::provider_tools($record->component, $record->route) as $name => $tool) {
                    if (!empty($settings[$name]['enabled']) && $settings[$name]['hash'] !== self::definition_hash($tool)) {
                        $changed++;
                    }
                }
            } catch (\Throwable $e) {
                $compatible = false;
            }
            $versionchanged = $version !== (string) $record->approvedversion;
            if ($versionchanged || !$compatible) {
                // A new plugin version means the integration is tested again.
                [$testok] = self::self_test($record->component, $record->route);
                $compatible = $compatible && $testok;
            }
            $wasbroken = (bool) $record->incompatible;
            $DB->update_record(self::TABLE, (object) ['id' => $record->id, 'incompatible' => (int) !$compatible,
                'approvedversion' => $compatible && !$changed ? $version : $record->approvedversion]);
            if (!$compatible && !$wasbroken) {
                $problems[] = get_string('provider:problem_incompatible', 'local_aiintegration', $record->component);
            } else if ($changed && $versionchanged) {
                $problems[] = get_string(
                    'provider:problem_changed',
                    'local_aiintegration',
                    (object) ['component' => $record->component, 'count' => $changed]
                );
            }
        }
        self::reset();
        if ($problems) {
            self::notify_administrators($problems);
        }
        return $problems;
    }

    /**
     * Send a notification about provider problems to everyone who can manage the integration.
     *
     * @param string[] $problems The problems.
     */
    private static function notify_administrators(array $problems): void {
        $recipients = get_users_by_capability(\context_system::instance(), 'local/aiintegration:manage') + get_admins();
        $url = new \moodle_url('/local/aiintegration/admin/providers.php');
        foreach ($recipients as $user) {
            $message = new \core\message\message();
            $message->component = 'local_aiintegration';
            $message->name = 'providerissue';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $user;
            $message->subject = get_string('provider:problem_subject', 'local_aiintegration');
            $message->fullmessage = implode("\n", $problems) . "\n\n" . $url->out(false);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = '<ul><li>' . implode('</li><li>', array_map('s', $problems)) . '</li></ul>';
            $message->smallmessage = reset($problems);
            $message->notification = 1;
            $message->contexturl = $url->out(false);
            $message->contexturlname = get_string('providers', 'local_aiintegration');
            message_send($message);
        }
    }
}
