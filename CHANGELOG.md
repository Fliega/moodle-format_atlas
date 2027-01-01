# Changelog

All notable changes to this project are documented in this file. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project uses
[semantic versioning](https://semver.org/spec/v2.0.0.html).

## 1.1.1

### Fixed

- *Learners in my care* showed an empty list to people who look after nobody. They now get the message that they have no
  permission. Managers still see the empty list, because their right counts for everybody.

## 1.1.0

### Changed

- Moodle 5.0 is the lowest supported version. Moodle 4.5 checks closed subsections for the person who is logged in, so insights
  about other people could be wrong there. Version 1.0.1 stays available for Moodle 4.5.

### Fixed

- Messages to other systems were sent without checking the certificate of the receiver. It is now checked; a receiver with an
  own certificate needs it in `curl.cainfo` of PHP.
- When the login had ended, a question, an answer, a note for the live session or an outline was lost, because the page for the
  login opened. The text now stays in the field, with a message. After a login in another tab it can be sent.
- After a login, *Next term*, *Master course* and *Live session* showed an error about a missing parameter.
- A question, a vote or a signal that was sent a second time after a lost connection was stored twice or taken back.
- The countdown to the next activity took learners away from a view they had just chosen or a question they were writing.
- The screen for the room did not update any more after the network had been away for a moment.
- A double click or two presses of Ctrl+K opened two windows. Closing the panel during a request showed a false network error.
- The setup and the brain refresh showed technical errors instead of a sentence.
- A section that a teacher had hidden kept the sections after it closed when the rule asked for mastery or a test.
- Groups used only for messages appeared among the teams and in the insights.
- People without the right to see grades saw the average grade and a risk made of it in the insights.
- After a move to the next term that removes the work of learners, a confirmation from the last term still counted.
- The readiness check named only one of several pages with the same name.
- Minutes set by hand did not arrive in linked courses.
- *Split into two sections* took activities out of their subsection.
- Links were lost when a setup outline was improved by AI, and long review questions lost text after a "<".

## 1.0.1

### Fixed

- Audit log: the column with details showed internal names such as "byother: 1". It now uses words. The stored entries and their
  seal are unchanged.
- Course search: Enter or an arrow key without a result caused a script error in Moodle's own menu code.
- Courses without progress tracking said "There is nothing to do at the moment." The banner is now left out there. The focus
  view of a course without activities says that there is no activity to open yet.

## 1.0.0

First release, for Moodle 4.5 to 5.3.

### Added

- Six views of one course: cards, syllabus, timeline, focus, skill map and topics. The last view used is kept for each
  learner.
- Setup from a pasted outline, a Word file or a PDF, or from what is already in the course; activity sequences for five
  kinds of teaching; a workload bar for all sections.
- Rules between sections: a section opens after completion, after a level of mastery, after a test or for a cohort.
- Mastery estimates from quiz answers, review cards from the own quiz answers, and hints to earlier material after a weak
  result.
- Questions with official answers, study pods, signals to teachers, study streaks and a course recap.
- Insights with a reminder to learners who have stopped, a readiness check, moving a course to the next term, and a live
  screen with a timer.
- Master courses that keep sections of linked courses up to date, a sealed audit log, and learner records with a code for
  checking.
- Reading aids, a calendar feed, messages to Slack, Teams and other systems, and a course view for the Moodle App.
