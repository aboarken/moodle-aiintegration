@local @local_aiintegration
Feature: Personal access tokens for AI assistants
  In order to let an AI assistant work in Moodle on my behalf
  As a teacher
  I need to generate, see once, and revoke my own access tokens

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Tessa     | Teacher  | teacher1@example.com |
      | student1 | Sam       | Student  | student1@example.com |
    And the following "courses" exist:
      | fullname    | shortname |
      | Biology 101 | BIO101    |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | BIO101 | editingteacher |
      | student1 | BIO101 | student        |
    And the following config values are set as admin:
      | enabled | 1 | local_aiintegration |

  Scenario: A teacher generates a token, sees it once, and revokes it
    Given I log in as "teacher1"
    When I follow "Preferences" in the user menu
    And I follow "AI Integrations"
    Then I should see "You have no tokens."
    When I set the field "Name" to "My laptop"
    And I press "Generate token"
    Then I should see "Your new access token"
    And I should see "It is shown only this once"
    And I should see "My laptop"
    And I should see "Read-only"
    And I should see "Active"
    And I should not see "You have no tokens."
    # The token itself is never shown again.
    When I visit "/local/aiintegration/index.php"
    Then I should not see "Your new access token"
    And I should see "My laptop"
    When I follow "Revoke"
    Then I should see "Any AI assistant using it will lose access immediately"
    When I press "Continue"
    Then I should see "Token revoked."
    And I should see "Revoked"

  Scenario: A token needs a name
    Given I log in as "teacher1"
    And I visit "/local/aiintegration/index.php"
    When I set the field "Name" to ""
    And I press "Generate token"
    Then I should see "Required"
    And I should see "You have no tokens."
    And I should not see "Your new access token"

  Scenario: A student is told that they may not use AI integrations
    Given I log in as "student1"
    When I visit "/local/aiintegration/index.php"
    Then I should see "You do not have permission to use AI integrations."
    And I should not see "Generate token"

  Scenario: Nobody can generate a token while the integration is switched off
    Given the following config values are set as admin:
      | enabled | 0 | local_aiintegration |
    And I log in as "teacher1"
    When I visit "/local/aiintegration/index.php"
    Then I should not see "Generate token"
