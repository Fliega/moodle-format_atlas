@format @format_atlas @javascript @accessibility
Feature: Rules, details and preview of an atlas course
  In order to build a course quickly
  As a teacher
  I need help with sections, activities and rules

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tara      | Teacher  |
      | student1 | Ann       | Lee      |
      | student2 | Ben       | Ross     |
    And the following "courses" exist:
      | fullname      | shortname | format | numsections | enablecompletion | initsections |
      | Science A & B | C1        | atlas  | 3           | 1                | 1            |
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

  Scenario: Adding and removing a rule between sections
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I turn editing mode on
    And the ".format-atlas-root" "css_element" should meet accessibility standards with "best-practice" extra tests
    When I click on "More tools" "button" in the ".atlas-dock" "css_element"
    And I click on "Add a rule" "button"
    And I set the field "First section" to "Section 1"
    And I set the field "Section that opens" to "Section 2"
    And I click on "Save changes" "button" in the ".modal" "css_element"
    Then I should see "Section 2" in the ".atlas-rules" "css_element"
    And I should see "all activities are done" in the ".atlas-rules" "css_element"
    When I click on ".atlas-rule-remove" "css_element"
    And I click on "Delete" "button" in the ".modal.show" "css_element"
    Then I should not see "Section 2" in the ".atlas-rules" "css_element"

  Scenario: Looking at the course as an invented learner
    Given I am on the "C1" "Course" page logged in as "teacher1"
    When I click on "See as" "text" in the ".atlas-tools" "css_element"
    And I click on "Learner who struggles" "link"
    Then I should see "This is a preview"
    And ".atlas-card" "css_element" should exist
    When I click on "Leave the preview" "link"
    Then I should not see "This is a preview"
