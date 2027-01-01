# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Browser: ______  Site: ______

Copy this file, fill in the line above and tick the boxes in the copy. The numbers of the cases never change.

## Setup

- Moodle 5.0 to 5.3 with developer debugging, PHP 8.2 or later, PostgreSQL, MariaDB or MySQL
- The plugin in `course/format/atlas` (`public/course/format/atlas` from Moodle 5.1 on)
- Completion tracking and messaging switched on for the site
- Cron, or the tasks by hand: `php admin/cli/cron.php`
- For TP-24: Ghostscript under *Site administration > Server > System paths*
- For TP-70 and TP-71: the Moodle App and the Moodle app web service
- For TP-80: an AI provider of Moodle that can generate text
- For TP-61: an https address that shows what it receives

Never use a site with real people. The script below creates accounts and grades.

## Test data

```bash
php public/course/format/atlas/tests/real/seed.php --password='<a password for the test accounts>' --learners=300
```

It refuses to run without developer debugging. Without `--learners` it creates 60 learners, enough for the short round.

| What | Names and sizes |
| --- | --- |
| Course | `ATLASTEST`, "Introduction to Data Science A & B", 12 sections with two pages and a quiz of six questions each, four assignments, separate groups |
| Rules | 12 between the sections. "Bayes networks" needs "Probability"; "Classification" needs two sections |
| Learners | `at_s1` to `at_s300` in three groups. Everybody has got to another section and answers another share of questions right. `at_s2` is called `<b>Ann</b> A & B` |
| Teachers | `at_teacher` (editing), `at_tutor` (non-editing, group "Lab group B & C"), `at_nogroup` (non-editing, no group) |
| Others | `at_outsider`, not enrolled |

To start again, delete the course and the users whose names start with `at_`.

## Automatic tests

| What | Command, from the Moodle root | Passed when |
| --- | --- | --- |
| Unit tests | `vendor/bin/phpunit --testsuite format_atlas_testsuite` | no failure |
| One test | `vendor/bin/phpunit --filter test_same_topic` | no failure |
| Browser | `php admin/tool/behat/cli/run.php --tags=@format_atlas` after `init.php --axe` | all scenarios pass |
| Scripts in the browser | `node --test 'tests/js/*.test.mjs'` in the folder of the plugin, Node 22.15 or newer | no failure |
| Code style | `moodle-plugin-ci phpcs --max-warnings 0` | no output |
| JavaScript, styles | `moodle-plugin-ci grunt --max-lint-warnings 0` | `amd/build` unchanged |

## Short round

About 15 minutes.

- [ ] TP-01 `at_s3` opens the course: the banner names the next activity, and the cards show progress and locked sections.
- [ ] TP-02 Switch through all six views. After a reload the last one is still open.
- [ ] TP-03 A locked section names what is missing. Its activities cannot be opened by their address either.
- [ ] TP-04 In *Focus*, mark an activity as done. The next one is offered and does not open before the countdown ends.
- [ ] TP-05 Ctrl+K, type "bayes", Enter: the first result opens.
- [ ] TP-06 *Questions and more*, ask "Why is p<0.05 & not 0.01?". The text appears exactly like this.
- [ ] TP-07 `at_teacher` answers the question. `at_s3` sees the answer and has a notification.
- [ ] TP-08 `at_teacher` opens *Insights*, selects two people and sends a reminder. A second reminder is refused for three days.
- [ ] TP-09 Turn editing on, drag an activity to another section: the workload changes without a reload.
- [ ] TP-10 *Learner record* of `at_s3`: issue a PDF, open the address in it without login, withdraw the record, reload the address.

## Learners

- [ ] TP-11 *Reading aids*: each option changes the page at once and is still on in another Atlas course.
- [ ] TP-12 Brain refresh with the keyboard only: show the answer, rate it, finish the round. The questions are gone afterwards.
- [ ] TP-13 `at_s5` (40 % right answers) sees *Worth another look* with activities on the topic of the weak quiz.
- [ ] TP-14 *Syllabus*: move the sliders of the grade forecast. The result changes and is not saved.
- [ ] TP-15 *Timeline*: today, due dates and the progress of the group are in the right order.
- [ ] TP-16 Two learners of the same group join a pod; both see both names. A learner of another group does not.
- [ ] TP-17 Send a signal, take it back, and send another one.
- [ ] TP-18 *Calendar feed*: add the address to a calendar program. A new address stops the old one.
- [ ] TP-19 *Course recap*: figures fit to the study of that person. The picture can be saved.

- [ ] TP-34 Ctrl+K, type "zzzz", then Enter and the arrow keys: nothing opens, and the browser console stays empty. Then type "bayes"
  and press Enter: the result opens. Case of version 1.0.1. *Automatic: learner.feature*
- [ ] TP-35 A course without completion tracking has no banner above the cards, and *Focus* opens the first activity. In a
  course without activities, *Focus* says "There is no activity to open here yet". Case of version 1.0.1. *Automatic: learner.feature*

- [ ] TP-36 Mark an activity as done in *Focus* and open *Questions and more* within three seconds. Write a question slowly: the
  countdown has stopped, and the panel and the text stay. The same after changing to *Timeline*. *Automatic: learner.test.mjs*
- [ ] TP-37 Vote for a question in two tabs, one after the other: there is one vote, not none. *Automatic: external_test.php*
- [ ] TP-38 A group with *Participation* switched off: its name appears neither among the teams nor in *Insights*.
  *Automatic: course_life_test.php*

## Teachers

- [ ] TP-20 New course, *Set up the course*, paste an outline of 14 weeks. The preview and the result are the same.
- [ ] TP-21 Paste a text without any structure, and an empty one. Both give a clear message, and nothing is created.
- [ ] TP-22 *From what is already in the course*: minutes and pictures are filled in, own values stay.
- [ ] TP-23 A Word file with headings and lists becomes sections and activities.
- [ ] TP-24 The same as PDF. A scanned PDF gives a message.
- [ ] TP-25 Add each of the five sequences to a section.
- [ ] TP-26 Add a rule that closes a loop. It is refused.
- [ ] TP-27 Delete a section in the middle of a chain of rules. Nobody is locked out for ever.
- [ ] TP-28 *Skip a section by test*: a learner above the grade may go on, one below may not.
- [ ] TP-29 Ten signals, at least 15 % *Too dense*: the hint appears, and *Split into two sections* moves the second half.
- [ ] TP-30 *Readiness check* on an empty course and on the test course.
- [ ] TP-31 Live session in ten minutes: learners see the link, name something unclear, and the live screen shows it without names. After the end the recording is linked.
- [ ] TP-32 *Next term*: dates move by the same number of days. Without the second tick no work of learners is removed.
- [ ] TP-33 *See as* for all three invented learners. Nothing is saved.

- [ ] TP-39 "Classification" opens at 80 % mastery of "Probability". Hide "Probability": "Classification" is open for everybody.
  Show it again: closed for those below 80 %. *Automatic: course_life_test.php*
- [ ] TP-47 Put three pages into a subsection and split the section around it: the subsection moves or stays as a whole.
  *Automatic: course_life_test.php*
- [ ] TP-48 Two pages called "Notes", only the first with a picture without description: the *Readiness check* names "Notes".
  *Automatic: governance_test.php*
- [ ] TP-49 Double click on *Set up the course*, on *Fill in the details* and on *Minutes*: one window each. *Automatic: teacher.test.mjs*

## Managers and others

- [ ] TP-40 Link a course to a master course, change a text there and run cron: the text has changed in the linked course and cannot be edited there.
- [ ] TP-41 Unlink it. The sections stay and can be edited again.
- [ ] TP-42 *Audit log*: change one entry in the database. The page names the place where the chain is broken.
- [ ] TP-43 Download the audit log as CSV and open it in a spreadsheet. No cell starts a formula.
- [ ] TP-46 Mark an activity as done for a learner in the completion report, then look at the entry in the *Audit log*: the details say
  "set by another person". Case of version 1.0.1. *Automatic: governance_test.php*
- [ ] TP-44 A parent with a role for one learner sees that person only, without grades and answers.
- [ ] TP-45 Sign-off: a learner confirms a section; the entry is in the audit log.

- [ ] TP-55 A section with sign-off is confirmed by `at_s3`. Move the course to the next term with removal of all work: `at_s3`
  has to confirm again, and the old entry is still in the audit log. *Automatic: governance_test.php*
- [ ] TP-56 Set 47 minutes for a page of the master course and run cron: the page in the linked course has 47 minutes too, a page
  with an estimate keeps its own. *Automatic: governance_test.php*

## Refused access

- [ ] TP-50 `at_tutor` sees only "Lab group B & C" in insights, questions and names. `at_nogroup` sees nobody.
- [ ] TP-51 `at_s3` opens the addresses of *Insights*, *Master course*, *Audit log* and *Next term*: refused.
- [ ] TP-74 `at_s3`, `at_tutor`, `at_outsider` and a guest open `/course/format/atlas/mentor.php` without a number: no permission.
  The parent of TP-44 gets the list. A manager to whom nobody is assigned gets the list with "You look after nobody on this
  site". *Automatic: governance_test.php, governance.feature*
- [ ] TP-52 `at_outsider` opens any page of the course: refused.
- [ ] TP-53 The address of another course or section in a request gives an error and no data.
- [ ] TP-54 A quiz that does not show right answers gives no review questions. A hidden grade does not appear anywhere.

- [ ] TP-57 A teacher role without *View all grades* opens *Insights*: progress is shown, the average grade is empty.
  *Automatic: governance_test.php*
- [ ] TP-58 A section "Secret" only for the group "Lab group A", hidden from others: `at_s3` outside of the group finds the name in
  none of the six views, the search, the calendar, the record and the app. *Automatic: external_test.php*

## Failures

- [ ] TP-60 Switch the network off while asking a question. A message above the panel says that the server cannot be reached, also on a phone, and the text is still in the field. With the network back, *Send* works. The same message appears when the server answers with status 503, and after 30 seconds when it does not answer at all.
- [ ] TP-61 Messages to an address that answers with an error are sent again, at most five times.
- [ ] TP-62 Log out in another tab, then use a button in the first: a message, no endless waiting.
- [ ] TP-66 Delete an own question on a phone: the window that asks lies above the panel.
- [ ] TP-67 Open a page with several completion conditions for the first time: the audit log has *Completed* once and no *Completion removed*.
- [ ] TP-68 Records of people with Arabic, Chinese and Cyrillic names: the PDF shows every letter.
- [ ] TP-59 Write a question, log out in another tab, press *Send*: the message says that the login has ended, and the text stays.
  Log in again in the other tab as the same person, press *Send* again: it is stored once. Log in as somebody else instead:
  nothing is sent. *Automatic: social.feature, repository.test.mjs*
- [ ] TP-69 Open *Next term*, *Master course* and the live page, log out in another tab and submit the form: after the login the
  same page opens again, and nothing was changed. *Automatic: governance.feature*
- [ ] TP-72 Open the live page for the room, switch the network off for a minute and on again: "No connection" appears, and the
  figures go on by themselves. *Automatic: teacher.test.mjs*
- [ ] TP-73 Messages to an https address with a certificate signed by itself: nothing is sent, the task fails. After the
  certificate is added to `curl.cainfo`, the message arrives. *Automatic: send_webhook_test.php*
- [ ] TP-63 Switch the course to *Custom sections* and back. Rules, details and questions are still there.
- [ ] TP-64 Back up the course with users, restore it, compare rules, details, questions and progress. The same without users: no personal data.
- [ ] TP-65 Privacy export and deletion for `at_s3`.

## Moodle App

- [ ] TP-70 Open the course: cards, focus, skill map and the next activity.
- [ ] TP-71 Answer review questions without a network and connect again. The answers are on the server.

## Help from AI

- [ ] TP-80 With a provider: outline from a syllabus, catch-up text, explanation. Without one, no button for it.

## Real test

The same course with 300 learners, two teachers and a manager, on PostgreSQL. Every page is opened as each role at 390, 768,
1366 and 1920 pixels, in light and dark mode, and read for cut off, overlapping or missing text. Then the cases above are
worked through in the order of the numbers.

| What is measured | Limit |
| --- | --- |
| Course page of a learner, server time with filled caches | 1 second |
| Insights with 300 learners | 2 seconds |
| Database queries of the course page with 12 and with 50 sections | no growth with the number of learners |
| Errors in the browser console and PHP notices | none |

Figures measured with version 1.0.0 in December 2026, Moodle 5.3 on PostgreSQL 17, all services on one laptop with other work
running:

| What | Figure |
| --- | --- |
| Course page, learner | 0.12 seconds (median of 5) |
| Course page, teacher | 0.15 seconds |
| Insights | 0.11 seconds |
| Database reads of the course page, 12 and 50 sections | 37 to 41 for every view, the same for both sizes |
| First view after a change of the course, 12 and 50 sections | 97 and 211 reads |
| Daily task for all courses | 0.6 seconds |
| Sealing 4,701 entries, checking them | 0.4 and 0.1 seconds |
| Backup and restore with, without users | 87 and 2 seconds |
| Moving the course to the next term with removal of all work | 19 seconds (Moodle 4.5) |

## Tracing a problem

- **A section does not open:** look at the rule under *More tools* and at the completion of the learner. Changes of a rule apply
  at once; mastery needs answered quiz questions.
- **No review questions:** the quiz has to be finished and must show the right answers after closing or at once.
- **Figures look old:** the progress of the group is kept for ten minutes. Purge the caches to rule that out.
- **Nothing happens after a click:** browser console first, then the answer of `lib/ajax/service.php` in the network tab.
- **Linked courses, reminders, messages:** *Site administration > Server > Tasks > Ad hoc tasks* and the task logs.
- **Tables:** all start with `format_atlas_`. Rules are in `format_atlas_branch_edges`, the state of a learner in
  `format_atlas_user_state`.

A bug report needs the versions of plugin, Moodle, PHP and database, the role, the steps, and the text of the error with
developer debugging on.
