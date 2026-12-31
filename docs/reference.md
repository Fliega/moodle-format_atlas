# Atlas: reference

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

The [guide](GUIDE.md) describes every part for learners, teachers, managers and administrators.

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
