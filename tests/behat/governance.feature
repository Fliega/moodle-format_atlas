@format @format_atlas @javascript @accessibility
Feature: Pages for teachers and institutions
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

  Scenario: Insights and a reminder
    Given "student1" has finished section "1" of atlas course "C1"
    When I am on the "C1" "format_atlas > Insights" page logged in as "teacher1"
    Then I should see "Ann Lee" in the ".atlas-page" "css_element"
    And I should see "50 %" in the "Ann Lee" "table_row"
    And I should see "Section 2" in the "Ann Lee" "table_row"
    And the ".format-atlas-root" "css_element" should meet accessibility standards with "best-practice" extra tests
    When I click on "input[aria-label='Ben Ross']" "css_element"
    And I press "Send reminder"
    Then I should see "Sent: 1."
    When I click on "input[aria-label='Ben Ross']" "css_element"
    And I press "Send reminder"
    Then I should see "Sent: 0."

  Scenario Outline: After a long break teachers log in and are back at the form
    Given the following "users" exist:
      | username        | firstname | lastname |
      | marybrindlewood | Mary      | Brindle  |
    And the following "course enrolments" exist:
      | user            | course | role    |
      | marybrindlewood | C1     | manager |
    And I am on the "C1" "format_atlas > <page>" page logged in as "marybrindlewood"
    When the session of "marybrindlewood" ends for the atlas format
    And I press "<button>"
    And I set the field "Username" to "marybrindlewood"
    And I set the field "Password" to "marybrindlewood"
    And I press "Log in"
    Then the "value" attribute of "<button field>" "css_element" should contain "<button>"
    And I should not see "The course is ready for the next term."

    Examples:
      | page      | button                           | button field              |
      | Rollover  | Move the course to the next term | .mform input[type=submit] |
      | Blueprint | Link course                      | .mform input[type=submit] |

  Scenario: After a long break a teacher is back at the live session of the same section
    Given the following "users" exist:
      | username        | firstname | lastname |
      | marybrindlewood | Mary      | Brindle  |
    And the following "course enrolments" exist:
      | user            | course | role           |
      | marybrindlewood | C1     | editingteacher |
    And I am on the "C1" "format_atlas > Live" page logged in as "marybrindlewood"
    And I click on "Dates and links" "text"
    And I set the field "Link to join" to "https://example.org/room"
    When the session of "marybrindlewood" ends for the atlas format
    And I press "Save changes"
    And I set the field "Username" to "marybrindlewood"
    And I set the field "Password" to "marybrindlewood"
    And I press "Log in"
    And I click on "Dates and links" "text"
    Then the field "Link to join" does not match value "https://example.org/room"
    When I set the field "Link to join" to "https://example.org/room"
    And I press "Save changes"
    Then I should see "Changes saved"

  Scenario: Learners cannot open the pages of teachers
    When I am on the "C1" "Course" page logged in as "student1"
    Then I should not see "Insights"
    And I should not see "Readiness check"
    And I should not see "See as"

  Scenario Outline: The list of learners in care is closed for people who look after nobody
    Given the following "users" exist:
      | username |
      | newcomer |
    When I log in as "<user>"
    Then the list of learners in my care is refused

    Examples:
      | user     |
      | student1 |
      | teacher1 |
      | newcomer |
      | guest    |

  Scenario: A parent sees the child, and a manager an empty list
    Given the following "users" exist:
      | username | firstname | lastname |
      | parent1  | Pat       | Lee      |
      | manager1 | Max       | Moore    |
    And the following "roles" exist:
      | shortname | name   | context_user | format/atlas:viewmentorportal |
      | parent    | Parent | 1            | allow                         |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | parent1  | parent  | User         | student1  |
      | manager1 | manager | System       |           |
    When I log in as "parent1"
    And I visit "/course/format/atlas/mentor.php"
    Then I should see "Ann Lee" in the ".atlas-page" "css_element"
    And I should not see "Ben Ross"
    When I log out
    And I log in as "manager1"
    And I visit "/course/format/atlas/mentor.php"
    Then I should see "You look after nobody on this site."

  Scenario: Moving the course to the next term keeps the content
    Given "student1" has finished section "1" of atlas course "C1"
    When I am on the "C1" "format_atlas > Rollover" page logged in as "teacher1"
    And I click on "Work of learners" "checkbox"
    And I press "Move the course to the next term"
    Then I should not see "The course is ready for the next term."
    When I click on "I know that this cannot be undone" "checkbox"
    And I press "Move the course to the next term"
    Then I should see "The course is ready for the next term."
    When I am on the "C1" "Course" page logged in as "student1"
    Then I should see "Start with" in the ".atlas-hero" "css_element"
    And I should see "Read tables" in the ".atlas-hero" "css_element"
