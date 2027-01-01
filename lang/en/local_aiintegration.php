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
 * English strings for local_aiintegration.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['actionapproved'] = 'Approved. Tell your assistant to continue.';
$string['actionexpired'] = 'This request is no longer waiting.';
$string['actionrejected'] = 'Rejected.';
$string['activity_what'] = 'Tool or event';
$string['aiintegration:manage'] = 'Configure the AI integration';
$string['aiintegration:managealltokens'] = 'Revoke AI integration tokens of other users';
$string['aiintegration:use'] = 'Connect an AI assistant and act through it';
$string['aiintegration:viewaudit'] = 'View the AI integration audit log';
$string['aiintegrations'] = 'AI Integrations';
$string['approve'] = 'Approve';
$string['auditstatus_denied'] = 'Denied';
$string['auditstatus_error'] = 'Failed';
$string['auditstatus_preview'] = 'Previewed';
$string['auditstatus_success'] = 'Success';
$string['cachedef_ratelimit'] = 'Request counters for rate limiting';
$string['client'] = 'Client';
$string['connect'] = 'Connect an AI assistant';
$string['connect_clients'] = 'Access tokens work with MCP clients that let you set an Authorization header for a remote (HTTP) server. Clients that only offer sign-in through OAuth cannot be connected yet.';
$string['connect_config'] = 'Many clients accept a configuration like the following. Replace the placeholder with your token.';
$string['connect_desc'] = 'In your AI assistant, add a remote MCP server (Streamable HTTP) with this URL, and send your access token in the Authorization header using the Bearer scheme.';
$string['copied'] = 'Copied to clipboard';
$string['copytoken'] = 'Copy token';
$string['copyurl'] = 'Copy URL';
$string['created'] = 'Created';
$string['customhours'] = 'Hours (at most {$a})';
$string['customvalidity'] = 'Custom';
$string['error:cannotuse_authdisabled'] = 'Your sign-in method does not allow access to AI integrations.';
$string['error:cannotuse_deleted'] = 'This account cannot use AI integrations.';
$string['error:cannotuse_disabled'] = 'AI integrations are not enabled on this site.';
$string['error:cannotuse_guest'] = 'Guests cannot use AI integrations.';
$string['error:cannotuse_nocapability'] = 'You do not have permission to use AI integrations.';
$string['error:cannotuse_siteadmin'] = 'AI integrations are not available to site administrators on this site.';
$string['error:cannotuse_suspended'] = 'This account cannot use AI integrations.';
$string['error:cannotuse_unconfirmed'] = 'This account cannot use AI integrations.';
$string['error:invalidip'] = '"{$a}" is not an IP address or subnet.';
$string['error:invalidscope'] = 'Unknown token scope.';
$string['error:invalidtoolset'] = 'Unknown toolset.';
$string['error:invalidvalidity'] = 'This validity is not allowed.';
$string['error:loginas'] = 'Tokens cannot be created or revoked while you are logged in as another user.';
$string['error:namerequired'] = 'Give the token a name.';
$string['error:tokennotfound'] = 'Token not found.';
$string['error:toomanytokens'] = 'You already have the maximum number of active tokens ({$a}). Revoke one first.';
$string['event:token_created'] = 'AI integration token created';
$string['event:token_revoked'] = 'AI integration token revoked';
$string['event:tool_executed'] = 'AI integration tool executed';
$string['eventtype_auth_failure'] = 'Authentication failed';
$string['eventtype_confirmation_approved'] = 'Operation approved';
$string['eventtype_confirmation_rejected'] = 'Operation rejected';
$string['eventtype_oauth_code_replay'] = 'Authorisation code used twice';
$string['eventtype_oauth_refresh_reuse'] = 'Refresh token used twice';
$string['eventtype_rate_limited'] = 'Rate limit reached';
$string['eventtype_request_rejected'] = 'Request rejected';
$string['eventtype_token_created'] = 'Token created';
$string['eventtype_token_revoked'] = 'Token revoked';
$string['eventtype_tool_call'] = 'Tool call';
$string['expires'] = 'Expires';
$string['generatetoken'] = 'Generate token';
$string['intro'] = 'Connect an AI assistant to Moodle so that it can work in Moodle on your behalf. The assistant can only do what you are allowed to do yourself. You never need to give it your password.';
$string['iprestriction'] = 'Restrict to IP addresses';
$string['iprestriction_help'] = 'Optional. A list of IP addresses or subnets, separated by commas, from which this token may be used. Leave empty for no restriction.';
$string['lastused'] = 'Last used';
$string['newtoken'] = 'Your new access token';
$string['newtoken_desc'] = 'Copy it now. It is shown only this once and cannot be retrieved later. Treat it like a password.';
$string['noactivity'] = 'No activity yet.';
$string['notokens'] = 'You have no tokens.';
$string['oauth:access_read'] = 'Read-only: it can look things up but never change anything';
$string['oauth:access_write'] = 'Read and write: it can also make changes you are allowed to make';
$string['oauth:allow'] = 'Allow';
$string['oauth:application'] = 'Application';
$string['oauth:connectedapp'] = 'Connected app';
$string['oauth:duration'] = 'The connection lasts up to {$a} days. You can end it at any time under Preferences > AI Integrations.';
$string['oauth:error'] = 'This request cannot be completed: {$a}';
$string['oauth:heading'] = 'Connect {$a} to your Moodle account?';
$string['oauth:intro'] = 'An application is asking to work in {$a->site} on behalf of {$a->user}. It will be able to do only what you are allowed to do yourself, and it will never see your password.';
$string['oauth:returnsto'] = 'Sends you back to';
$string['oauth:selfreported'] = 'name supplied by the application, not verified';
$string['oauth:title'] = 'Connect an AI assistant';
$string['oauth:warning'] = 'Only continue if you started this yourself from an AI assistant you trust. If you did not expect this page, choose Cancel.';
$string['pendingactions'] = 'Waiting for your approval';
$string['pendingactions_desc'] = 'An AI assistant asked to do the following. Nothing happens until you approve.';
$string['pluginname'] = 'AI Integration (MCP)';
$string['privacy:metadata:audit'] = 'Audit log of actions performed through AI assistants and of related security events.';
$string['privacy:metadata:audit:argsummary'] = 'A redacted summary of the arguments of the tool call: identifiers and option values, never content.';
$string['privacy:metadata:audit:client'] = 'The name the AI client reported.';
$string['privacy:metadata:audit:courseid'] = 'The course the action took place in.';
$string['privacy:metadata:audit:eventtype'] = 'The kind of event.';
$string['privacy:metadata:audit:ip'] = 'The IP address the request came from.';
$string['privacy:metadata:audit:status'] = 'Whether the action succeeded.';
$string['privacy:metadata:audit:timecreated'] = 'When the event happened.';
$string['privacy:metadata:audit:toolname'] = 'The tool that was called.';
$string['privacy:metadata:audit:userid'] = 'The user the AI assistant acted for.';
$string['privacy:metadata:oacode'] = 'Authorisation codes issued while an AI application is being connected. They are kept for a few minutes.';
$string['privacy:metadata:oacode:scope'] = 'The access the user granted.';
$string['privacy:metadata:oacode:timeexpires'] = 'When the code expires.';
$string['privacy:metadata:oacode:userid'] = 'The user who approved the application.';
$string['privacy:metadata:token'] = 'Personal access tokens for AI assistants. Only a hash of each token is stored.';
$string['privacy:metadata:token:iprestriction'] = 'IP addresses the token is restricted to.';
$string['privacy:metadata:token:lastclient'] = 'The name reported by the AI client that last used the token.';
$string['privacy:metadata:token:lastip'] = 'The IP address the token was last used from.';
$string['privacy:metadata:token:name'] = 'The name the user gave the token.';
$string['privacy:metadata:token:oauthclientid'] = 'The application the token was issued to, when the connection was made by signing in.';
$string['privacy:metadata:token:refreshexpires'] = 'When a connection made by signing in ends.';
$string['privacy:metadata:token:scope'] = 'Whether the token is read-only or read and write.';
$string['privacy:metadata:token:timecreated'] = 'When the token was created.';
$string['privacy:metadata:token:timeexpires'] = 'When the token expires.';
$string['privacy:metadata:token:timelastused'] = 'When the token was last used.';
$string['privacy:metadata:token:timerevoked'] = 'When the token was revoked.';
$string['privacy:metadata:token:tokenhint'] = 'The first and last characters of the token, used to recognise it.';
$string['privacy:metadata:token:userid'] = 'The owner of the token.';
$string['privacy:path:audit'] = 'Activity';
$string['privacy:path:tokens'] = 'Access tokens';
$string['recentactivity'] = 'Recent activity';
$string['reject'] = 'Reject';
$string['revoke'] = 'Revoke';
$string['revokeconfirm'] = 'Revoke the token "{$a}"? Any AI assistant using it will lose access immediately.';
$string['scope'] = 'Access';
$string['scope_help'] = 'A read-only token lets the assistant look things up but never change anything. A read and write token also lets it make changes you are allowed to make. Choose read-only unless you need more.';
$string['scope_read'] = 'Read-only (recommended)';
$string['scope_read_short'] = 'Read-only';
$string['scope_write'] = 'Read and write';
$string['scope_write_short'] = 'Read and write';
$string['setting:allowcustomvalidity'] = 'Allow custom validity';
$string['setting:allowcustomvalidity_desc'] = 'Let users enter their own validity in hours, up to the maximum below.';
$string['setting:allowedfileextensions'] = 'Allowed file types for uploads';
$string['setting:allowedfileextensions_desc'] = 'Comma separated file extensions an AI assistant may upload.';
$string['setting:allowedorigins'] = 'Allowed browser origins';
$string['setting:allowedorigins_desc'] = 'Origins of browser-based AI clients that may call the endpoint, one per line, for example https://client.example.com. Requests from this site\'s own origin and requests without an Origin header (non-browser clients) are always accepted; any other origin is refused.';
$string['setting:allowsiteadmins'] = 'Allow site administrators';
$string['setting:allowsiteadmins_desc'] = 'Site administrators bypass every permission check in Moodle, so a token belonging to one gives an AI assistant unrestricted access. Leave this off unless you have a specific need.';
$string['setting:auditenabled'] = 'Record tool calls';
$string['setting:auditenabled_desc'] = 'Record every tool call in the audit log. Security events such as failed authentication are always recorded.';
$string['setting:auditretention'] = 'Audit retention (days)';
$string['setting:auditretention_desc'] = 'Audit records older than this are deleted. Use 0 to keep them indefinitely.';
$string['setting:confirmwrites'] = 'Confirm every change';
$string['setting:confirmwrites_desc'] = 'Require a preview and the user\'s confirmation for every change an AI assistant makes, not only for sensitive ones such as deleting, enrolling and posting.';
$string['setting:defaultvalidity'] = 'Default token validity';
$string['setting:defaultvalidity_desc'] = 'Preselected when a user generates a token. Must be one of the allowed validity choices.';
$string['setting:enabled'] = 'Enable AI integration';
$string['setting:enabled_desc'] = 'When off, the endpoint refuses every request and users cannot generate tokens.';
$string['setting:enabledtoolsets'] = 'Enabled toolsets';
$string['setting:enabledtoolsets_desc'] = 'Groups of tools that AI assistants may use. Tools of a toolset that is switched off are not offered to anyone. Each tool still checks the Moodle permissions of the user on every call.';
$string['setting:ipallowlist'] = 'Allowed IP addresses';
$string['setting:ipallowlist_desc'] = 'If set, AI clients can only connect from these addresses or subnets. Leave empty for no restriction.';
$string['setting:limitpolicy'] = 'When the token limit is reached';
$string['setting:limitpolicy_desc'] = 'What happens when a user at the limit generates another token.';
$string['setting:limitpolicy_refuse'] = 'Refuse the new token';
$string['setting:limitpolicy_revokeoldest'] = 'Revoke the oldest token';
$string['setting:maxpagesize'] = 'Maximum page size';
$string['setting:maxpagesize_desc'] = 'The largest number of items a tool returns in one call.';
$string['setting:maxpayload'] = 'Maximum request size (bytes)';
$string['setting:maxpayload_desc'] = 'Larger requests are refused before they are read.';
$string['setting:maxtokens'] = 'Maximum active tokens per user';
$string['setting:maxtokens_desc'] = 'Use 0 for no limit.';
$string['setting:maxuploadbytes'] = 'Maximum uploaded file size (bytes)';
$string['setting:maxuploadbytes_desc'] = 'Largest file an AI assistant may upload. Files travel base64 encoded inside the request, so the maximum request size must be about 40% larger than this.';
$string['setting:maxvalidity'] = 'Maximum custom validity (hours)';
$string['setting:maxvalidity_desc'] = 'Upper limit when custom validity is allowed.';
$string['setting:oauthaccesslifetime'] = 'Access token lifetime (minutes)';
$string['setting:oauthaccesslifetime_desc'] = 'How long each access token issued through sign-in is valid. The application renews it automatically while the connection lasts.';
$string['setting:oauthcimd'] = 'Accept client metadata documents';
$string['setting:oauthcimd_desc'] = 'Let applications identify themselves by the web address of a metadata document, which this site fetches. Addresses blocked by the site\'s HTTP security settings are never fetched.';
$string['setting:oauthdcr'] = 'Allow dynamic client registration';
$string['setting:oauthdcr_desc'] = 'Let applications register themselves without an administrator. Many AI assistants need this. Registration alone grants nothing: a user must still sign in and approve.';
$string['setting:oauthenabled'] = 'Enable sign-in for AI assistants (OAuth)';
$string['setting:oauthenabled_desc'] = 'Let users connect an AI assistant by signing in to Moodle and approving it, instead of copying an access token. Needed by assistants that cannot send a pasted token.';
$string['setting:oauthgrantlifetime'] = 'Connection lifetime (days)';
$string['setting:oauthgrantlifetime_desc'] = 'After this time the user has to sign in and approve the application again.';
$string['setting:ratelimitauthfail'] = 'Failed authentications per minute, per IP address';
$string['setting:ratelimitauthfail_desc'] = 'After this many failed attempts in a minute, further requests from the address are refused until the minute ends. Use 0 for no limit.';
$string['setting:ratelimittoken'] = 'Requests per minute, per token';
$string['setting:ratelimittoken_desc'] = 'Use 0 for no limit.';
$string['setting:ratelimituser'] = 'Requests per minute, per user';
$string['setting:ratelimituser_desc'] = 'Across all tokens of the user. Use 0 for no limit.';
$string['setting:requirehttps'] = 'Require HTTPS';
$string['setting:requirehttps_desc'] = 'Refuse requests that do not arrive over HTTPS. Only turn this off on a development site.';
$string['setting:strictconfirm'] = 'Approve sensitive operations in Moodle';
$string['setting:strictconfirm_desc'] = 'Sensitive operations wait until the user approves them on their AI Integrations page in Moodle. Without this, the assistant shows the preview and confirms on the user\'s word, which relies on the assistant behaving correctly.';
$string['setting:tokenretention'] = 'Keep expired tokens (days)';
$string['setting:tokenretention_desc'] = 'Expired and revoked tokens stay listed for the user for this many days, then they are deleted.';
$string['setting:validityoptions'] = 'Allowed token validity';
$string['setting:validityoptions_desc'] = 'The validity choices offered to users.';
$string['settings:changes'] = 'Changes made by AI assistants';
$string['settings:general'] = 'General';
$string['settings:general_desc'] = 'MCP endpoint (Streamable HTTP): <code>{$a}</code><br>Nobody can connect until the integration is enabled here and the user holds the capability "Connect an AI assistant and act through it".';
$string['settings:oauth'] = 'Sign-in for AI assistants (OAuth)';
$string['settings:oauth_desc'] = 'Authorization server issuer: <code>{$a}</code><br>Applications discover it from the MCP endpoint. Some older applications look for discovery documents at the root of the site; see the installation guide for the optional web server rule.';
$string['settings:security'] = 'Security';
$string['settings:tokens'] = 'Access tokens';
$string['status_active'] = 'Active';
$string['status_expired'] = 'Expired';
$string['status_revoked'] = 'Revoked';
$string['task:cleanup'] = 'Delete old AI integration tokens and audit records';
$string['timeremaining'] = '{$a} left';
$string['tokenid'] = 'Identifier';
$string['tokenname'] = 'Name';
$string['tokenname_help'] = 'A label to help you recognise the token later, for example the name of the AI assistant or device you use it with.';
$string['tokenrevoked'] = 'Token revoked.';
$string['toolset_calendar'] = 'Calendar';
$string['toolset_communication'] = 'Posting and messaging';
$string['toolset_completion'] = 'Completion';
$string['toolset_content'] = 'Creating and editing activities';
$string['toolset_courses'] = 'Courses and activities';
$string['toolset_grades'] = 'Grades';
$string['toolset_users'] = 'Participants and groups';
$string['toolsets'] = 'Limit to toolsets';
$string['toolsets_help'] = 'Optional. Select the groups of tools this token may use. Leave empty to allow every toolset the site offers. Limiting a token reduces what an assistant can reach if the token is misused.';
$string['validity'] = 'Valid for';
$string['yourtokenplaceholder'] = 'YOUR_TOKEN';
$string['yourtokens'] = 'Your access tokens';
