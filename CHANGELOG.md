# Changelog

All notable changes to this project are documented in this file. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project uses
[semantic versioning](https://semver.org/spec/v2.0.0.html).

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
