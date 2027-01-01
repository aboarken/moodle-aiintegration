@local @local_aiintegration
Feature: Oversight and control of AI integrations
  In order to keep control of what AI assistants can do on my site
  As an administrator
  I need to see every token and every action, revoke tokens, and approve plugins tool by tool

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Tessa     | Teacher  | teacher1@example.com |
    And the following "courses" exist:
      | fullname    | shortname |
      | Biology 101 | BIO101    |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | BIO101 | editingteacher |
    And the following config values are set as admin:
      | enabled | 1 | local_aiintegration |
    And I log in as "teacher1"
    And I visit "/local/aiintegration/index.php"
    And I set the field "Name" to "Classroom assistant"
    And I press "Generate token"
    And I log out

  Scenario: An administrator sees a user's token in the reports and revokes it
    Given I log in as "admin"
    When I visit "/local/aiintegration/admin/dashboard.php"
    Then I should see "AI integration dashboard"
    When I visit "/local/aiintegration/admin/audit.php"
    Then I should see "AI integration audit log"
    And I should see "Tessa Teacher"
    When I visit "/local/aiintegration/admin/tokens.php"
    Then I should see "Tessa Teacher"
    And I should see "Classroom assistant"
    When I follow "Revoke"
    Then I should not see "Classroom assistant"
    # The owner sees that it was revoked.
    When I log out
    And I log in as "teacher1"
    And I visit "/local/aiintegration/index.php"
    Then I should see "Revoked"

  Scenario: A teacher is not offered the administration pages
    Given I log in as "teacher1"
    When I visit "/local/aiintegration/index.php"
    Then I should see "Classroom assistant"
    And I should not see "AI integration dashboard"
    And I should not see "AI integration tokens of all users"

  Scenario: A plugin offers nothing until an administrator approves its tools
    Given I log in as "admin"
    When I visit "/local/aiintegration/admin/provider.php?component=mod_forum&route=bridge"
    Then I should see "Read each description carefully"
    And I should see "Not reviewed"
    And I should see "mod_forum_get_forums_by_courses"
    # Tools that change data start unticked.
    And the field "Offer mod_forum_add_discussion" matches value "0"
    When I set the field "Offer mod_forum_get_forums_by_courses" to "1"
    And I set the field "Offer mod_forum_add_discussion" to "0"
    And I press "Approve the ticked tools"
    Then I should see "Approved"
    And I should not see "Not reviewed"
    And the field "Offer mod_forum_get_forums_by_courses" matches value "1"
    And the field "Offer mod_forum_add_discussion" matches value "0"
    When I press "Reject"
    Then I should see "Rejected"
