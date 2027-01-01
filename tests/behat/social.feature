@format @format_atlas @javascript @accessibility
Feature: Questions, pods and signals of a section
  In order to get help with a section
  As a learner
  I can ask questions there and work with others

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

  Scenario: A question is asked, supported and answered
    Given I am on the "C1" "Course" page logged in as "student1"
    When I click on "Questions and more" "button" in the ".atlas-card:nth-child(1)" "css_element"
    Then I should see "No questions yet." in the ".atlas-drawer" "css_element"
    And the ".format-atlas-root" "css_element" should meet accessibility standards with "best-practice" extra tests
    When I click on "Ask a question" "text" in the ".atlas-drawer" "css_element"
    And I set the field "Your question" to "Why is p<0.05 & not 0.01?"
    And I click on "Send" "button" in the ".atlas-drawer" "css_element"
    Then I should see "Why is p<0.05 & not 0.01?" in the ".atlas-thread" "css_element"
    When I am on the "C1" "Course" page logged in as "student2"
    And I click on "Questions and more" "button" in the ".atlas-card:nth-child(1)" "css_element"
    And I click on ".atlas-vote" "css_element"
    Then I should see "1" in the "[data-atlas=votes]" "css_element"
    When I am on the "C1" "Course" page logged in as "teacher1"
    And I click on "Questions and more" "button" in the ".atlas-card:nth-child(1)" "css_element"
    And I click on "Answer" "text" in the ".atlas-thread details" "css_element"
    And I set the field "Answer of the teacher" to "It is a habit."
    And I click on "Save changes" "button" in the ".atlas-thread" "css_element"
    Then I should see "It is a habit." in the ".atlas-answer" "css_element"
    And the ".format-atlas-root" "css_element" should meet accessibility standards with "best-practice" extra tests

  Scenario: A question stays in the field when the login has ended
    Given I am on the "C1" "Course" page logged in as "student1"
    And I click on "Questions and more" "button" in the ".atlas-card:nth-child(1)" "css_element"
    And I click on "Ask a question" "text" in the ".atlas-drawer" "css_element"
    And I set the field "Your question" to "Is n<30 enough?"
    When the session of "student1" ends for the atlas format
    And I click on "Send" "button" in the ".atlas-drawer" "css_element"
    Then I should see "Your login has ended, and nothing was saved." in the ".atlas-drawer" "css_element"
    And the field "Your question" matches value "Is n<30 enough?"

  Scenario: Joining and leaving a pod
    Given I am on the "C1" "Course" page logged in as "student1"
    When I click on "Questions and more" "button" in the ".atlas-card:nth-child(1)" "css_element"
    And I click on "Join a pod" "button"
    Then I should see "Pod 1" in the ".atlas-drawer" "css_element"
    And I should see "Ann Lee" in the ".atlas-drawer" "css_element"
    When I click on "Leave the pod" "button"
    Then I should see "Join a pod" in the ".atlas-drawer" "css_element"

  Scenario: A signal is sent and taken back
    Given I am on the "C1" "Course" page logged in as "student1"
    When I click on "Questions and more" "button" in the ".atlas-card:nth-child(1)" "css_element"
    And I click on "Too dense" "button" in the ".atlas-drawer" "css_element"
    Then ".atlas-drawer [data-atlas-signal=dense][aria-pressed=true]" "css_element" should exist
    When I click on "Too dense" "button" in the ".atlas-drawer" "css_element"
    Then ".atlas-drawer [data-atlas-signal=dense][aria-pressed=false]" "css_element" should exist
