# Phase 4 report: third-party plugins

(The brief split this into Phase 4, the framework, and Phase 5, the administrator interface. Both are done here.)

## What was built

- **Discovery** of every installed plugin with its possible routes.
- **Web service function bridge:** any plugin's external functions become tools after approval, with schemas
  converted from Moodle's own parameter descriptions. No code in the plugin is needed.
- **Adapter SDK:** a small public API (`local_aiintegration\adapter`) with base classes and helpers, discovered from
  a class in any plugin's `aiintegration` namespace, so adapters can ship separately from this plugin.
- **AI Plugin and Tool Manager:** overview and per-plugin review, approval per tool, "always confirm", an additional
  capability, self-test, errors, switching off and rejecting.
- **After plugin changes:** changed definitions are withheld, incompatible adapters are switched off and retested,
  administrators are notified; a failing adapter only loses its own tools.
- **Example adapter plugin** with tests, and a developer guide.

## Verification

| Check | Result |
|---|---|
| PHPUnit on Moodle 5.3 and 4.5 locally | 113 tests pass on both; the example plugin's 2 tests pass on both |
| Real third-party plugin: Attendance installed on real 4.5 and 5.3 sites, reviewed and approved in a browser, tools called through the official SDK client | Pass on both |
| Example adapter approved in a browser and used through the SDK client | Pass on both |
| Self-check of all tool definitions outside PHPUnit | Pass |

## Not verified

- Only one third-party plugin (Attendance) was tried, and only four of its eight functions were called.
- Plugin upgrade handling was tested by simulating version and definition changes, not by upgrading a real plugin.
- The notification to administrators was checked in tests, not received in a real mailbox.
- With many approved functions the tool list grows; its effect on AI clients was not measured.
- Performance: approved web service functions are loaded on every request and are not cached.

## Decisions taken that you may want to change

- **Plugins that ship with Moodle can be approved too** (hidden by default in the overview). This opens, with the
  administrator's explicit approval, core activity types that have no built-in tools here, such as quiz.
- **Tools that change data start unticked** when a plugin is first reviewed.
- **A changed definition withholds only that tool**, not the whole plugin.
- **The toolset of a plugin is the plugin itself**, and users can limit a token to it.
- **The adapter API is declared stable at version 1.** Changing it later means bumping that number.
