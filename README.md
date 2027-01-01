<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Atlas. One course in the middle, six views around it: cards, syllabus, timeline, focus, skill map and topics. The same section is marked in every view."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-format_atlas/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/GUIDE.md"><img src="docs/images/button-guide.svg" width="150" alt="Guide by role"></a>
</p>

A lecturer wants to see the workload of week 4, a learner wants the next thing to do, and a third person thinks in dates.
Atlas is a course format for Moodle 5.0 to 5.3 that shows them the same course in six ways. Underneath are ordinary
sections and activities, so gradebook, reports and backups work as before.

<table>
<tr>
<td width="33%" valign="top"><b>If you are learning</b><br>The next activity is on top. Quiz questions come back shortly before you would forget them, and after a weak result you get links to the earlier material.</td>
<td width="33%" valign="top"><b>If you are teaching</b><br>Paste an outline, look at the preview, create the course. Later, <i>Insights</i> shows in which section people have stopped.</td>
<td width="33%" valign="top"><b>If you run the programme</b><br>Required sections come from a master course and are locked in the linked ones. An audit log notices later changes to its entries.</td>
</tr>
</table>

<p align="center"><img src="docs/screenshots/insights.png" width="490" alt="The insights page of a test course: how many learners are at each section, and who has a high risk"></p>

*Insights* in a test course with 300 invented learners. The risk is a hint made of absence, overdue work and low grades. It does not
know about personal extensions.

<details>
<summary><b>Can a section stay closed until the last one is understood?</b> Yes, and also in the Moodle App</summary>

<br>

A rule between two sections opens the second one when everything in the first is done, when it is mastered to a percentage,
after a passed test, or for a cohort. Mastery is estimated from quiz answers, so sections without a quiz only show completion.
Rules that would form a loop are refused.

</details>

<details>
<summary><b>What leaves the site?</b> Nothing, unless an administrator sets it up</summary>

<br>

There are two ways out: messages to Slack, Microsoft Teams or another address, and help from AI through a provider set up
in Moodle. Totals about learners appear only from five people on, and separate groups are respected.
[All rules on personal data](docs/reference.md#security-and-privacy)

</details>

<details>
<summary><b>Where it stops</b>: estimated minutes, copied quizzes, scanned PDF files</summary>

<br>

Workload is an estimate until a teacher corrects it. In linked courses, quizzes and assignments are copied once and not
updated later, so that no work of learners is lost. Scanned PDF outlines cannot be read; others need Ghostscript.
[The full list](docs/reference.md#known-limitations)

</details>

<details>
<summary><b>Atlas, Skill Tree or Pathway Map?</b></summary>

<br>

| You want | Take |
|---|---|
| several views of one course, and figures for teachers | Atlas |
| a map with prerequisites that you draw yourself | [Skill Tree](https://github.com/Fliega/moodle-format_skilltree) |
| one path with points, streaks and reviews | [Pathway Map](https://github.com/Fliega/moodle-format_pathway) |

Each course uses one format. When you change it, sections, activities, grades and completion stay; points, maps and
settings of the format do not move along. If only the section list should look different, Tiles, Grid or Onetopic are enough.

</details>

## Install

Upload the [ZIP](https://github.com/Fliega/moodle-format_atlas/releases) under *Site administration > Plugins > Install
plugins*. In the course settings choose *Atlas format* and switch on activity completion. Then turn editing on and select
*Set up the course*. By hand, the folder is `course/format/atlas`, below `public/` from Moodle 5.1 on.

## Quality

<details>
<summary>95 unit tests on three databases, and a course with 300 learners. Not tried with many people at the same time, or on iPhones.</summary>

<br>

| What | How much (version 1.1.0; the rows marked * are from 1.0.0 and 1.0.1) |
|---|---|
| Unit tests | 114 tests with 688 checks, Moodle 5.3 on PostgreSQL and MariaDB; on MySQL 8.4 with version 1.0.1 |
| Browser tests | 22 scenarios with 328 steps in Chrome, Moodle 5.3, with accessibility checks (axe); in Firefox with version 1.0.1 |
| JavaScript tests | 32 tests in Node.js 22, among them a silent server and an ended login |
| Appearance * | 390 to 1920 pixels wide, light and dark, and mirrored for right-to-left languages |
| Realistic course * | 300 learners in 3 groups, 12 sections, 12 rules, about 1,200 quiz attempts, 4,700 audit log entries |
| Server time * | 0.1 to 0.2 seconds for the course page and the insights with 300 learners, Moodle 5.3 on PostgreSQL |
| Backup and restore * | complete with 300 learners in 87 seconds; without user data 2 seconds and nothing personal in the copy |
| Access * | teacher, tutor with and without a group, learner and outsider on all teacher pages |
| Failures * | no network, a server that answers 503 or not at all, an ended session, a changed entry in the audit log |
| Help from AI * | one local model (qwen2.5:7b through Ollama), Moodle 4.5 and 5.3 |
| Moodle App * | cards, locked sections, completion and review questions in the web build of the app |

Not tested: many people at the same time, iPhones and iPads, screen readers with real users, and other AI providers. The
figures do not replace a trial on your own site; the [test plan](docs/TEST_PLAN.md) shows how to repeat them.

</details>

---

[Reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | GPL v3 or later, by [Fliega](http://fliega.com), no warranty
