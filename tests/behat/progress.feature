@format @format_atlas @javascript @accessibility
Feature: Progress and records of a learner
  In order to find my way through a course
  As a learner
  I can switch between views and see what to do next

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

  Scenario: A section opens when the one before is finished
    Given the following "format_atlas > rules" exist:
      | course | source | target |
      | C1     | 1      | 2      |
    When I am on the "C1" "Course" page logged in as "student1"
    Then I should see "Locked" in the ".atlas-card:nth-child(2)" "css_element"
    And I should see "Opens when all activities of" in the ".atlas-card:nth-child(2)" "css_element"
    And I should not see "Bayes networks"
    When "student1" has finished section "1" of atlas course "C1"
    And I reload the page
    Then I should see "Bayes networks" in the ".atlas-card:nth-child(2)" "css_element"
    And I should see "Done" in the ".atlas-card:nth-child(1)" "css_element"
    And I should see "Go on with" in the ".atlas-hero" "css_element"
    When I click on "Skill map" "link" in the ".atlas-lensbar" "css_element"
    Then ".atlas-map" "css_element" should be visible
    And the ".format-atlas-root" "css_element" should meet accessibility standards with "best-practice" extra tests

  Scenario: A learner record is issued, checked with its code and withdrawn
    Given "student1" has finished section "1" of atlas course "C1"
    And I am on the "C1" "format_atlas > Record" page logged in as "student1"
    And I should see "Section 1" in the ".atlas-page" "css_element"
    And I should not see "Section 2" in the ".atlas-page" "css_element"
    And the ".format-atlas-root" "css_element" should meet accessibility standards with "best-practice" extra tests
    When I press "Issue as JSON"
    And I reload the page
    And I click on "form.atlas-panel a" "css_element"
    Then I should see "Ann Lee" in the ".atlas-page" "css_element"
    And I should see "Section 1" in the ".atlas-page" "css_element"
    And the ".format-atlas-root" "css_element" should meet accessibility standards with "best-practice" extra tests
    When I am on the "C1" "format_atlas > Record" page
    And I press "Withdraw"
    Then I should see "The record was withdrawn"
    And "form.atlas-panel" "css_element" should not exist
    When I am on the "C1" "format_atlas > Recap" page
    Then I should see "Course recap"
    And the ".format-atlas-root" "css_element" should meet accessibility standards with "best-practice" extra tests
