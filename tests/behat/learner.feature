@format @format_atlas @javascript @accessibility
Feature: Learning in an atlas course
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

  Scenario: The next step, the views and a reading aid stay as chosen
    Given I am on the "C1" "Course" page logged in as "student1"
    Then I should see "Start with" in the ".atlas-hero" "css_element"
    And I should see "Read tables" in the ".atlas-hero" "css_element"
    And I should see "Practise joins" in the ".atlas-grid" "css_element"
    And the ".format-atlas-root" "css_element" should meet accessibility standards with "best-practice" extra tests
    When I click on "Timeline" "link" in the ".atlas-lensbar" "css_element"
    Then I should see "Section 2" in the "[data-lens=timeline]" "css_element"
    When I click on "Syllabus" "link" in the ".atlas-lensbar" "css_element"
    Then I should see "Final report" in the "[data-lens=syllabus]" "css_element"
    And the ".format-atlas-root" "css_element" should meet accessibility standards with "best-practice" extra tests
    When I click on "Reading aids" "text" in the ".atlas-tools" "css_element"
    And I click on "Strong contrast" "checkbox"
    And I reload the page
    Then I should see "Final report" in the "[data-lens=syllabus]" "css_element"
    And the "class" attribute of "[data-atlas=root]" "css_element" should contain "contrast"

  Scenario: Working through activities in the focus view
    Given I am on the "C1" "Course" page logged in as "student1"
    When I click on "Focus" "link" in the ".atlas-lensbar" "css_element"
    Then I should see "Tables hold rows" in the ".atlas-focus" "css_element"
    And the ".format-atlas-root" "css_element" should meet accessibility standards with "best-practice" extra tests
    When I click on "[data-atlas-action=mark]" "css_element"
    And I click on "Practise joins" "link" in the ".atlas-steps" "css_element"
    Then I should see "Join two tables" in the ".atlas-focus" "css_element"
    And ".atlas-steps .is-done" "css_element" should exist

  Scenario: Searching with the keyboard
    Given I am on the "C1" "Course" page logged in as "student1"
    When I click on "Search the course" "button"
    And I set the field "Section, activity, topic or tool" to "bayes"
    Then I should see "Bayes networks" in the "#atlas-palette-list" "css_element"
    And I should not see "Final report" in the "#atlas-palette-list" "css_element"
    When I press the enter key
    Then I should see "Prior and data"
