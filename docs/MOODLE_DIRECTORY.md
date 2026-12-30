# Listing for the Moodle Marketplace

## Name

Atlas Course Format: cards, timeline and learning paths

## Short summary

Course format with six views, learning paths, mastery tracking, spaced review and teacher insights. Cards, syllabus, timeline, focus mode and skill map for universities, schools and company training. For Moodle 4.5 to 5.3.

## Description

Atlas is one of the most feature-rich course formats for Moodle. It shows the same course as cards, syllabus, timeline, focus view, skill map or topics, and it uses completion, grades and quiz answers to tell learners what comes next.

Most course formats change how sections look. Atlas also helps with three questions that a list of sections leaves open: What should I do now? What am I about to forget? Where does my class get stuck?

### For students

The banner on the course page names the next activity. Students choose the view that suits them, and the course opens in it again next time. Someone planning the term uses the timeline, someone with half an hour opens the focus view, which shows one activity at a time with a study timer.

After a quiz, the format estimates how well each section has been mastered. Questions from the student's own quiz answers return shortly before they would be forgotten, eight at most, which takes about two minutes. If a result was weak, the course page links to earlier activities on the same topic.

Each section has a side panel for questions to the teachers, votes and small study groups. Reading aids offer wider letters, a reading ruler and strong contrast. The Moodle App shows cards, focus view and skill map.

### For teachers

- Paste an outline or choose a Word file or PDF, check the preview, and create sections and activities from it.
- Add ready sequences for a flipped classroom, lecture, seminar, laboratory session or work instruction.
- See the workload of every section and move activities before a week gets too full.
- Build learning paths: a section opens after completion, at a level of mastery, after a test or for a cohort.
- Open Insights to see where students have stopped, and send them a reminder.
- Run a live session with a timer and a list of what students find unclear.
- Check dates, workload and missing descriptions of pictures before the course opens, and move all dates for the next term.

### For institutions and company training

Required sections can be kept in a master course. Linked courses receive changes to texts and files, and teachers there cannot edit these sections. An audit log seals every completion and sign-off, so later changes are noticed. Learners can issue a record of finished sections with credits (ECTS, CPD, CEU and others) and skills. A code on the record lets others check it.

Parents, advisers or line managers can be given read-only access to the progress of a person. Events can be sent to Slack, Microsoft Teams or another system.

### Switching an existing course

The format uses ordinary sections and activities. When you switch a course to it, activities, grades and completion stay as they are, and switching back is possible. Enable completion tracking to see progress. Mastery and review questions need quizzes.

### Privacy

The format stores the chosen view, reading aids, study time, questions, signals, review cards and issued records in the database of your Moodle site. The Privacy API covers export and deletion. Totals about learners appear only from five people on, separate groups are respected, and hidden grades stay hidden. Nothing leaves your site unless an administrator sets up an address for messages or an AI provider in Moodle.

### Optional help from AI

If your site has an AI provider set up in Moodle, it can turn a syllabus into an outline, write a summary after an absence and explain a review question. Without one, these buttons do not appear and all other features work.

### Setting up a course

1. Install the plugin. It has no dependencies.
2. In the course settings, set the course format to Atlas format and enable completion tracking.
3. Turn editing on and select Set up the course.

### Limits

- Minutes and workload are estimates until a teacher corrects them.
- In linked courses, quizzes and assignments are copied once and not updated later, so that no work of learners is lost.
- Reading a PDF outline needs Ghostscript on the server, and scanned pages cannot be read.
- Reminders, risk figures and master courses depend on cron.

### Tests

Version 1.0.1 was checked with 95 unit tests on Moodle 4.5 and 5.3 (PostgreSQL, MariaDB and MySQL), 18 browser scenarios with accessibility checks, and before the first release with a course of 300 learners. These figures do not replace a trial on your own site.

### Related course formats

- Skill tree (format_skilltree): a map of sections that teachers draw themselves, with prerequisites, experience points, tiers and badges. Moodle 4.5 to 5.3. Optional.
- Pathway Map (format_pathway): one path of activities with points, streaks, a review queue, a leaderboard and team challenges. Moodle 5.0 to 5.3. Optional.

Each is a separate plugin and works without the others.

## Tags

course format, learning path, mastery learning, spaced repetition, course layout, progress tracking, timeline, competency

## Links

- Source code: https://fliega.github.io/#plugin=moodle-format_atlas
- Documentation: https://github.com/Fliega/moodle-format_atlas#readme
- Issue tracker: https://github.com/Fliega/moodle-format_atlas/issues
