@format @format_atlas @javascript @accessibility
Feature: Setting up an atlas course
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

  Scenario: Setting up sections from an outline
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I turn editing mode on
    When I click on "Set up the course" "button" in the ".atlas-dock" "css_element"
    And I click on "Continue" "button" in the ".modal" "css_element"
    And I set the field "atlas-outline" to multiline:
      """
      Week 1: Cells and tissue
      - Read chapter one
      - Discuss cells
      Week 2: Genes
      - Essay on genes
      """
    And I click on "Continue" "button" in the ".modal" "css_element"
    Then I should see "Cells and tissue" in the ".modal" "css_element"
    And I should see "Essay on genes" in the ".modal" "css_element"
    When I click on "Set up the course" "button" in the ".modal-footer" "css_element"
    And I wait until ".modal.show" "css_element" does not exist
    And I am on "Science A & B" course homepage
    Then I should see "Cells and tissue"
    And I should see "Essay on genes"
    And I should see "Read tables"

  Scenario: Adding a sequence and the details of a section
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I turn editing mode on
    When I click on "Add a sequence" "button" in the "#section-3" "css_element"
    And I click on "Seminar" "text" in the ".modal" "css_element"
    And I click on "Save changes" "button" in the ".modal" "css_element"
    Then I should see "Positions and replies" in the "#section-3" "css_element"
    When I click on "Cover and details" "button" in the "#section-1" "css_element"
    And I set the field "Learning outcomes" to "Join two tables & explain why"
    And I click on "Save changes" "button" in the ".modal" "css_element"
    And I wait until ".modal.show" "css_element" does not exist
    And I turn editing mode off
    And I click on "Questions and more" "button" in the ".atlas-card:nth-child(1)" "css_element"
    Then I should see "Join two tables & explain why" in the ".atlas-drawer" "css_element"
