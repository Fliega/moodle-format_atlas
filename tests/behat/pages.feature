@format @format_atlas @javascript @accessibility
Feature: Pages for teachers and managers without barriers
  In order to run a course over many terms
  As a teacher or manager
  I can see where learners stop and what has to be done

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tara      | Teacher  |
      | student1 | Ann       | Lee      |
      | student2 | Ben       | Ross     |
    And the following "courses" exist:
      | fullname      | shortname | format | numsections | enablecompletion | initsections | auditlog |
      | Science A & B | C1        | atlas  | 3           | 1                | 1            | 1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "activities" exist:
      | activity | name           | course | section | completion | content          |
      | page     | Read tables    | C1     | 1       | 1          | Tables hold rows |
      | page     | Practise joins | C1     | 1       | 1          | Join two tables  |
      | page     | Bayes networks | C1     | 2       | 1          | Prior and data   |
      | assign   | Final report   | C1     | 3       | 1          |                  |

  Scenario: The pages of a teacher can be used without barriers
    When I am on the "C1" "format_atlas > Preflight" page logged in as "teacher1"
    Then I should see "Readiness check"
    And the ".format-atlas-root" "css_element" should meet accessibility standards with "best-practice" extra tests
    When I am on the "C1" "format_atlas > Rollover" page
    Then I should see "All dates of the course move by the same number of days."
    And the ".format-atlas-root" "css_element" should meet accessibility standards with "best-practice" extra tests
    When I am on the "C1" "format_atlas > Feed" page logged in as "student1"
    Then I should see "Keep this address to yourself."
    And the ".format-atlas-root" "css_element" should meet accessibility standards with "best-practice" extra tests

  Scenario: Master course and audit log for managers
    When I am on the "C1" "format_atlas > Blueprint" page logged in as "admin"
    Then I should see "Linked courses"
    And the ".atlas-page > .atlas-panel" "css_element" should meet accessibility standards with "best-practice" extra tests
    When I am on the "C1" "format_atlas > Audit" page
    Then I should see "Audit log"
    And the ".format-atlas-root" "css_element" should meet accessibility standards with "best-practice" extra tests
