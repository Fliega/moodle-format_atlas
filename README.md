# Atlas course format for Moodle

A Moodle course format that shows one course in six views: cards, syllabus, timeline, focus, skill map and topics. It adds
learning paths with rules between sections, mastery tracking from quiz answers, spaced review, insights for teachers, and
master courses for institutions.

[![CI](https://github.com/Fliega/moodle-format_atlas/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-format_atlas/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-format_atlas?include_prereleases&label=release)](https://github.com/Fliega/moodle-format_atlas/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Which format fits](#which-course-format-fits) · [Compatibility](#compatibility) · [Installation](#installation) · [Guide](docs/GUIDE.md) ·
[Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Course page of a learner with the next activity, review questions and section cards](docs/screenshots/cards.png)

## Overview

Most course formats change how the sections of a course look. Atlas also uses what Moodle already knows about the course:
completion, grades, quiz answers, dates and groups. Learners see what to do next and what they are about to forget. Teachers
see which section holds people up. Institutions keep required sections the same in many courses.

This makes Atlas one of the most feature-rich course formats for Moodle. It works with ordinary sections and activities, so
the gradebook, reports, backups and the course index keep working. Most parts can be switched off for a course or for the
whole site.

## Features

### Learners

- Six views of the same course; the last one used is kept
- A banner with the next activity, or with the live session that is running
- Mastery of each section, estimated from quiz answers with Bayesian knowledge tracing
- Review questions from own quiz answers, timed with the FSRS method for spaced repetition
- After a weak quiz result, links to earlier activities on the same topic
- Questions to teachers, votes and study pods inside each section
- Grade forecast and pace planner in the syllabus
- Study streaks, study timer and a course recap that only the learner sees
- Reading aids: wider letters, reading ruler, strong contrast, no movement, one thing at a time
- Calendar feed with all dates of the course
- Course view in the Moodle App with cards, focus and skill map

### Teachers

- Course setup from a pasted outline, a Word file or a PDF, with a preview before anything is created
- Sequences of activities for flipped classrooms, lectures, seminars, laboratory sessions and work instructions
- Workload of every section, estimated from texts and quizzes
- Learning paths: a section opens after completion, mastery, a test or for a cohort
- Insights: where learners stop, who may fall behind, and a reminder to them
- Hints when many learners call a section too dense, with an offer to split it
- Live screen with timer and the points that learners find unclear
- Readiness check before a course opens, and a move of all dates to the next term
- Preview as an invented learner

### Institutions

- Master courses: required sections are kept up to date in linked courses and are locked there
- Audit log with sealed entries for completions, sign-offs and issued records
- Learner records as PDF or JSON with credits, skills (ESCO, SFIA, O*NET) and a code that others can check
- Credits in ECTS, CATS, Carnegie units, guided learning hours, CPD or CEU
- Read-only progress for parents, advisers and line managers
- Messages to Slack, Microsoft Teams and other systems

## Screenshots

| Skill map | Syllabus |
| --- | --- |
| ![Skill map with finished, open and locked sections](docs/screenshots/skill-map.png) | ![Syllabus with minutes, weights and credits](docs/screenshots/syllabus.png) |

| Focus | Insights |
| --- | --- |
| ![One activity with the study timer and the next step](docs/screenshots/focus.png) | ![Sections where learners stop and learners at risk](docs/screenshots/insights.png) |

**Workload and rules between sections, in editing mode**

![Workload of each section and the map of the rules](docs/screenshots/editing.png)

## Which course format fits

Three course formats by the same author cover different needs:

| You need | Format | What it offers | Moodle |
| --- | --- | --- | --- |
| Several views of one course, with insights for teachers | **Atlas** (this format) | Cards, syllabus, timeline, focus view and skill map; mastery and review questions from quiz answers; rules between sections; master courses and learner records | 4.5 to 5.3 |
| A map of sections that teachers draw, with prerequisites | [Skill Tree](https://github.com/Fliega/moodle-format_skilltree) | Auto-Build from an existing course, side-quests, testing out, experience points, tiers with badges, map templates, a source for custom reports | 4.5 to 5.3 |
| One path of activities with points and rewards | [Pathway Map](https://github.com/Fliega/moodle-format_pathway) | Experience points, levels, streaks, a review queue, study plans, an optional leaderboard, team challenges and a teacher dashboard | 5.0 to 5.3 |

They are separate plugins, and none of them needs another. Several can be installed on one site; each course uses one format.
Sections, activities, grades and completion stay when a course changes its format. Points, maps and settings of a format are
not carried over to another one. If only the look of the section list should change, formats such as Tiles, Grid or Onetopic
are enough.

## Compatibility

| | |
| --- | --- |
| Component | `format_atlas` |
| Install path | `course/format/atlas` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL, MariaDB and MySQL (tested) |
| Release | 1.0.1 (stable) |
| Dependencies | None. PDF outlines need Ghostscript; help from AI needs an AI provider set up in Moodle. |

## Quality

Figures of version 1.0.1, measured in December 2026. The rows about 300 learners, AI and the app are from version 1.0.0.

| What | How much |
| --- | --- |
| Unit tests | 95 tests with 611 checks, on Moodle 4.5 and 5.3, each on PostgreSQL, MariaDB and MySQL 8.4 |
| Browser tests | 18 scenarios with 269 steps, on Moodle 4.5 and 5.3, each in Chrome and Firefox, with accessibility checks (axe) of the main views and pages |
| Appearance | Pages looked at from 390 to 1920 pixels wide, light and dark mode, and mirrored for right-to-left languages |
| Realistic course | 300 learners in 3 groups, 12 sections, 12 rules, about 1,200 quiz attempts, 4,700 entries in the audit log |
| Server time with 300 learners | 0.1 to 0.2 seconds for the course page and the insights, Moodle 5.3 on PostgreSQL |
| Backup and restore with 300 learners | Complete, 87 seconds; without user data 2 seconds and nothing personal in the copy |
| Access | Teacher, tutor with and without a group, learner and outsider on all teacher pages: each sees only what the role allows |
| Failures | Requests without a network, to a server that answers with 503 or not at all, and with an ended session; a changed entry in the audit log |
| Help from AI | Tried with one local model (qwen2.5:7b through Ollama) on Moodle 4.5 and 5.3 |
| Moodle App | Cards, locked sections, completion and review questions in the web build of the app, with Moodle 4.5 and 5.3 |

Not tested: many people at the same time, iPhones and iPads, screen readers with real users, and AI providers other than the one
named. The figures do not replace a trial on your own site. How to repeat the tests is described in the [test plan](docs/TEST_PLAN.md).

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-format_atlas/releases) and upload it under
   *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to `course/format/atlas`
   (`public/course/format/atlas` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. In the course settings, set *Course format* to *Atlas format* and enable activity completion.
4. Turn editing on and select *Set up the course*.

An existing course can be switched to the format. Sections, activities, grades and completion stay as they are.

## Configuration

Site defaults are under *Site administration > Plugins > Course formats > Atlas format*. Teachers set the following for each
course.

| Setting | Default | Purpose |
| --- | --- | --- |
| Kind of institution | University | First view, names of new sections and the kind of credits |
| First view | Depends on the kind of institution | View on the first visit |
| Work per section in minutes | 120 | Sections above it are shown as heavy |
| Questions, study habits, signals | On | Can also be switched off for the whole site |
| Who is studying now, team progress, audit log | Off | Switched on by the teacher or manager |

The [guide](docs/GUIDE.md) describes every part for learners, teachers, managers and administrators.

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `format/atlas:participate` | Student | Ask questions, join pods, send signals; marks a person as learner |
| `format/atlas:viewanalytics` | Non-editing teacher, editing teacher, manager | Insights and totals of the signals |
| `format/atlas:resolveqa` | Non-editing teacher, editing teacher, manager | Official answers, pinned questions, live screen |
| `format/atlas:usepowertools` | Editing teacher, manager | Setup, sequences, rules, readiness check, next term |
| `format/atlas:manageblueprint` | Manager | Master courses and audit log |
| `format/atlas:viewmentorportal` | Manager, or a role given for a person | Progress of a person, without answers or grades |

## Security and privacy

- With separate groups, teachers and learners see only questions, figures and names of their own groups. Learners in no group
  see no others.
- Totals about learners appear only from five people on.
- Hidden grades and answers that a quiz does not show yet are left out everywhere, also in review questions.
- Questions, signals, review cards, study time, pods and issued records are part of privacy exports and are deleted on
  request. Entries of the audit log stay without the name.
- Nothing leaves the site by default. Data goes elsewhere only if an administrator adds an address for messages, or if an AI
  provider is set up in Moodle and somebody uses that help.

## Backup and restore

Course backups contain the settings, section details, rules, live sessions and, with user data, questions, signals, review cards
and the audit log. Rules and tests are linked to the restored sections and activities. Links between master courses, study pods
and issued records are not part of a backup.

## Accessibility

The format is developed against WCAG 2.2 AA. All parts can be used with the keyboard, states are written as text and not only
shown by colour, and animations stop when the system asks for it. Automated checks with axe cover the main views, the side panel
and most pages for learners, teachers and managers. They do not replace a review by people who use assistive technology.

## Known limitations

- Minutes and workload are estimates until a teacher corrects them.
- Mastery and review questions need quizzes. Sections without quizzes show completion only.
- The risk of falling behind counts absence, overdue work and low grades. Personal extensions are not considered.
- In linked courses, quizzes, assignments and other activities with work of learners are copied once and not updated later.
- The audit log shows that entries were changed. It cannot stop somebody who controls both the database and the secret of the
  site.
- The font Atkinson Hyperlegible is used for *Easy to read letters* if it is installed on the device; otherwise a common font
  with wider spacing.
- Scanned PDF files contain no text and cannot be read.

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Tests: [test plan](docs/TEST_PLAN.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](http://fliega.com). Licensed under the [GNU General Public License v3 or later](LICENSE).
Provided without warranty; use at your own risk.
