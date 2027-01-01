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

/**
 * Administrator settings for local_aiintegration.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use local_aiintegration\config;

// Oversight pages live under Reports, which exists for everyone who may see any report.
$ADMIN->add('reports', new admin_category('local_aiintegration_reports', new lang_string('pluginname', 'local_aiintegration')));
$ADMIN->add('local_aiintegration_reports', new admin_externalpage(
    'local_aiintegration_dashboard',
    new lang_string('dashboard', 'local_aiintegration'),
    new moodle_url('/local/aiintegration/admin/dashboard.php'),
    'local/aiintegration:manage'
));
$ADMIN->add('local_aiintegration_reports', new admin_externalpage(
    'local_aiintegration_audit',
    new lang_string('audit', 'local_aiintegration'),
    new moodle_url('/local/aiintegration/admin/audit.php'),
    'local/aiintegration:viewaudit'
));
$ADMIN->add('local_aiintegration_reports', new admin_externalpage(
    'local_aiintegration_tokens',
    new lang_string('tokens', 'local_aiintegration'),
    new moodle_url('/local/aiintegration/admin/tokens.php'),
    'local/aiintegration:managealltokens'
));

// The local plugins category only exists for users who can configure the site.
if ($hassiteconfig) {
    $settings = new admin_settingpage(
        'local_aiintegration',
        new lang_string('pluginname', 'local_aiintegration'),
        'local/aiintegration:manage'
    );
    $ADMIN->add('localplugins', $settings);
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_aiintegration_providers',
        new lang_string('providers', 'local_aiintegration'),
        new moodle_url('/local/aiintegration/admin/providers.php'),
        'local/aiintegration:manage'
    ));

    if ($ADMIN->fulltree) {
        $plugin = 'local_aiintegration';
        $text = function (string $name, string $type = PARAM_INT) use ($settings, $plugin) {
            $settings->add(new admin_setting_configtext(
                "$plugin/$name",
                new lang_string("setting:$name", $plugin),
                new lang_string("setting:{$name}_desc", $plugin),
                config::DEFAULTS[$name],
                $type
            ));
        };
        $checkbox = function (string $name) use ($settings, $plugin) {
            $settings->add(new admin_setting_configcheckbox(
                "$plugin/$name",
                new lang_string("setting:$name", $plugin),
                new lang_string("setting:{$name}_desc", $plugin),
                config::DEFAULTS[$name]
            ));
        };

        // General.
        $settings->add(new admin_setting_heading(
            "$plugin/general",
            new lang_string('settings:general', $plugin),
            new lang_string('settings:general_desc', $plugin, config::endpoint_url()->out(false))
        ));
        $checkbox('enabled');
        $text('maxpayload');
        $text('maxpagesize');
        $toolsets = [];
        foreach (\local_aiintegration\registry\registry::OPTIONAL_TOOLSETS as $toolset) {
            $toolsets[$toolset] = new lang_string("toolset_$toolset", $plugin);
        }
        $settings->add(new admin_setting_configmulticheckbox(
            "$plugin/enabledtoolsets",
            new lang_string('setting:enabledtoolsets', $plugin),
            new lang_string('setting:enabledtoolsets_desc', $plugin),
            array_fill_keys(explode(',', config::DEFAULTS['enabledtoolsets']), 1),
            $toolsets
        ));

        // Tokens.
        $settings->add(new admin_setting_heading("$plugin/tokens", new lang_string('settings:tokens', $plugin), ''));
        $hours = [];
        foreach ([1, 2, 4, 8, 12, 24, 48, 72] as $hour) {
            $hours[$hour] = new lang_string('numhours', 'core', $hour);
        }
        $settings->add(new admin_setting_configmulticheckbox(
            "$plugin/validityoptions",
            new lang_string('setting:validityoptions', $plugin),
            new lang_string('setting:validityoptions_desc', $plugin),
            array_fill_keys(array_keys($hours), 1),
            $hours
        ));
        $settings->add(new admin_setting_configselect(
            "$plugin/defaultvalidity",
            new lang_string('setting:defaultvalidity', $plugin),
            new lang_string('setting:defaultvalidity_desc', $plugin),
            config::DEFAULTS['defaultvalidity'],
            $hours
        ));
        $checkbox('allowcustomvalidity');
        $text('maxvalidity');
        $text('maxtokens');
        $settings->add(new admin_setting_configselect(
            "$plugin/limitpolicy",
            new lang_string('setting:limitpolicy', $plugin),
            new lang_string('setting:limitpolicy_desc', $plugin),
            config::DEFAULTS['limitpolicy'],
            [
                'refuse' => new lang_string('setting:limitpolicy_refuse', $plugin),
                'revokeoldest' => new lang_string('setting:limitpolicy_revokeoldest', $plugin),
            ]
        ));
        $text('tokenretention');

        // Changes.
        $settings->add(new admin_setting_heading("$plugin/changes", new lang_string('settings:changes', $plugin), ''));
        $checkbox('confirmwrites');
        $checkbox('strictconfirm');
        $text('bulkbatchsize');
        $text('maxuploadbytes');
        $text('allowedfileextensions', PARAM_TEXT);
        $checkbox('allowpackageurl');
        $text('maxpackagebytes');

        // Sign-in through OAuth.
        $settings->add(new admin_setting_heading(
            "$plugin/oauth",
            new lang_string('settings:oauth', $plugin),
            new lang_string('settings:oauth_desc', $plugin, config::oauth_issuer())
        ));
        $checkbox('oauthenabled');
        $checkbox('oauthcimd');
        $checkbox('oauthdcr');
        $text('oauthaccesslifetime');
        $text('oauthgrantlifetime');

        // Security.
        $settings->add(new admin_setting_heading("$plugin/security", new lang_string('settings:security', $plugin), ''));
        $checkbox('requirehttps');
        $checkbox('allowsiteadmins');
        $settings->add(new admin_setting_configiplist(
            "$plugin/ipallowlist",
            new lang_string('setting:ipallowlist', $plugin),
            new lang_string('setting:ipallowlist_desc', $plugin),
            config::DEFAULTS['ipallowlist']
        ));
        $settings->add(new admin_setting_configtextarea(
            "$plugin/allowedorigins",
            new lang_string('setting:allowedorigins', $plugin),
            new lang_string('setting:allowedorigins_desc', $plugin),
            config::DEFAULTS['allowedorigins'],
            PARAM_RAW_TRIMMED
        ));
        $text('ratelimittoken');
        $text('ratelimituser');
        $text('ratelimitauthfail');
        $checkbox('auditenabled');
        $text('auditretention');
    }
}
