# Listing for the Moodle Marketplace

## Name

Atlas Course Format: cards, timeline and learning paths

## Short summary

Course format with six views of one course: cards, syllabus, timeline, focus, skill map, topics. With learning paths, mastery estimates from quizzes, review questions and a workload bar for teachers. For Moodle 4.5 to 5.3.

## Description

It is Sunday evening, and a student has twenty minutes left for your course. They open it, scroll past nine weeks of sections and try to remember where they stopped. By the time they have found the place, they have fifteen.

Atlas is a course format, so it changes the course page itself. A line at the top names the next activity, and everybody can choose how to look at the course: as cards, syllabus, timeline, skill map, plain topics, or one activity at a time. Moodle remembers the choice. For teachers it is one of the most feature-rich formats, with a setup from an outline, rules between sections and a page that shows where people are stuck.

**From an outline to a course**

Suppose your plan is in a text file. One line says "Week 1: Cells and tissue - 45 min", and below it are two lines with a dash, for reading and discussion. Turn editing on, select Set up the course and paste the plan. You see the sections and activities before anything is created. What is in the course already stays.

Then look at the workload bar. It adds up the minutes of each section. The limit is 120 minutes unless you change it, so a week with 210 stands out before your students complain about it. The minutes are estimates. Correct them where you know better.

**What happens after a weak quiz**

Say a student gets 55 percent in the genetics quiz. Below 70 percent, the course page lists earlier activities on the same topic. Questions the student has already answered come back shortly before they would be forgotten, at most eight in a round, and only when the quiz itself already shows the right answer.

You can also keep the next section closed until the one before is done or is mastered to a percentage you set. The lock is real, in the Moodle app too. Mastery is estimated from quiz answers. Sections without a quiz only know "done" and "not done".

**Can I switch an existing course?**

Yes. Atlas uses normal sections and activities, so grades and completion stay, and you can go back. Views, rules and other settings of the format do not move to another format.

If you mainly want to draw a map with prerequisites, look at Skill Tree (format_skilltree). For one path with points and streaks there is Pathway Map (format_pathway). Neither is needed for Atlas, and a course uses one format at a time.

**About the risk figure**

The Insights page shows who has stopped and who may fall behind. It counts absence, overdue work and low grades. It knows nothing about an extension you have granted or an illness, so treat it as a reason to ask.

I have tried Atlas with a course of 300 test learners, but not with many people at the same moment, and not on iPhones.

**Before the first course**

No other plugin is required. After the installation, choose Atlas format in the course settings and switch on activity completion. Reminders and the risk figures need cron. Outlines can also come from a Word file or a PDF; for PDF the server needs Ghostscript, and scanned pages cannot be read. Defaults are under Site administration > Plugins > Course formats > Atlas format.

**What is stored, and what can leave the site**

Atlas stores study time, questions to teachers, review cards, issued learner records and the reading aids somebody has chosen. The Privacy API exports and deletes them. The audit log, if you use it, keeps its entries without the name.

Nothing is sent out by default. An administrator can add an address for messages, for example in Slack or Teams, and Atlas can use an AI provider if one is set up in Moodle. Without a provider those buttons do not appear.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Atlas. One course in the middle, six views around it: cards, syllabus, timeline, focus, skill map and topics. The same section is marked in every view.
2. A Moodle course as cards: a box to go on where the learner stopped, a hint to repeat two pages after a weak quiz, and sections with pictures and progress.
3. The skill map of the same course: sections as connected boxes, mastered ones in green, open ones in blue, locked ones with a dashed line.
4. The syllabus view: a table with learning outcomes, workload, share of the grade and due dates for each section.
5. The focus view with a single page to read, a study timer of 25 minutes and the steps before and after it.
6. Insights for teachers: 300 learners, 37 of them with a high risk, and a bar for each section that shows how many learners are there now.

## Tags

course format, learning path, mastery learning, spaced repetition, course layout, progress tracking, timeline, competency

## Links

- Source code: https://fliega.github.io/#plugin=moodle-format_atlas
- Documentation: https://github.com/Fliega/moodle-format_atlas#readme
- Issue tracker: https://github.com/Fliega/moodle-format_atlas/issues
