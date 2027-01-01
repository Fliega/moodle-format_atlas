# Guide

For [learners](#learners), [teachers](#teachers), [managers](#managers) and [administrators](#administrators).

## Learners

**Views.** The bar above the course switches between *Cards*, *Syllabus*, *Timeline*, *Focus*, *Skill map* and *Topics*.
The course opens in the view you used last. The banner on top always names the next activity.

**Search.** *Search the course*, or Ctrl+K (Cmd+K on a Mac), finds sections, activities, topics, pages and settings.

**Reading aids.** Letters with wider spacing, one thing at a time, a reading ruler, no movement, and strong contrast. The
choice belongs to your account and applies in every Atlas course.

**Brain refresh.** Questions from quizzes you have finished come back shortly before you would forget them, at most eight in
one round. How well you remembered an answer decides when the question returns. A question appears only when the quiz
already shows you the right answer.

**After a weak result.** If you reach less than 70 % in a quiz, the course page lists earlier activities on the same topic.

**Questions and more.** The button of a section opens a side panel. There you ask questions, vote for those of others, join a
study pod of three to five people for a week, and see the skills and credits of the section.

**Signals.** *Clear*, *Too dense* and *Need an example* tell the teachers how a section or activity was. They see totals, and
only when at least five learners have answered.

**Your own pages.** *Course recap* looks back at your study time and is visible to you alone. *Learner record* lists finished
sections and can be issued as PDF or JSON with a code. Whoever has the code can check the record until you withdraw it.
*Calendar feed* gives you an address with all dates of the course.

## Teachers

**Set up a course.** Turn editing on and select *Set up the course*. Choose the kind of institution and the pictures, then
paste an outline:

```text
Week 1: Cells and tissue - 45 min
- Read chapter one
- Discuss cells
Week 2: Genes
- Essay on genes
```

A Word file or PDF can be used instead. The next step shows the sections and activities before anything is created. Existing
sections and activities stay. *From what is already in the course* only fills in minutes, credits and pictures.

**Workload.** The bar shows the minutes of each section against the budget in the course settings. The minutes are
estimates from text length, quiz questions and the type of activity. *Minutes of the activities* corrects them.

**Rules between sections.** Under *More tools*, choose *Add a rule* or select two sections on the map one after the other. The
second section opens when all activities of the first are done, when it is mastered to a percentage, when a test was passed,
or for people of a cohort. A locked section is closed for real, also in the Moodle App and in web services. Rules that would
form a loop are refused.

**Mastery.** For sections with quizzes, the format estimates how likely it is that a learner knows the material. Every answered
question changes the estimate (Bayesian knowledge tracing). From 85 % on, a finished section counts as mastered.

**Skip a section by test.** In *Cover and details*, choose a test and a grade. Learners who reach it may skip the activities of
the section that are not mandatory.

**Insights.** Where learners are, who has stopped and who has a high risk of falling behind. Select people and send a reminder;
nobody receives more than one in three days. The risk is a hint and no judgement: up to 40 points for absence, 35 for overdue
work and 25 for low grades.

**Live.** Times, a link to join and a recording for a section. The live screen shows a timer, questions, and what learners
have named as unclear, without their names.

**Readiness check.** Dates, empty sections, progress tracking, workload, outcomes, rules, descriptions of pictures and headings.

**Next term.** Moves all dates of the course and, if you wish, removes the work of learners. Before that, a list shows what
learners found hard and which questions came up most. Make a backup first.

**See as.** Shows the course as an invented learner sees it: one who struggles, one with top results, or one on a phone.

## Managers

**Master course.** Mark sections for the master course in *Cover and details*, then link courses on the page *Master course*. The
sections are copied to the linked courses and cannot be changed there. Texts, files and links are replaced when they change.
Quizzes, assignments and other activities with work of learners are copied once and then kept, so that no work is lost.

**Audit log.** Records completions, sign-offs, skipped sections, issued records and changes of master sections. Each entry is
sealed together with the one before, so later changes are noticed. Somebody with access to both the database and the secret of
the site could write a new log. Keep the last seal in another place if you need to rule that out.

**Learners in my care.** Give somebody a role with `format/atlas:viewmentorportal` in the context of a user, as with other parent
roles in Moodle. That person sees progress and dates, but no answers, messages or grades. The page is
closed for everybody who looks after nobody, except for managers.

## Administrators

Settings are under *Site administration > Plugins > Course formats > Atlas format*. Questions, habits, signals, help from AI and
the audit log can be switched off for the whole site.

**Help from AI** uses the AI providers that are set up in Moodle, for outlines, catch-up texts and explanations. Without a
provider the buttons do not appear, and everything else works as described.

**PDF files** need Ghostscript (*Site administration > Server > System paths*). Scanned pages contain no text and cannot be read.

**Messages to other systems.** One line for each address, for example `slack|https://hooks.example.com/...`. Only https is
accepted, and addresses blocked in Moodle are blocked here as well. Names are left out unless you allow them. Messages of the
type `generic` carry the header `X-Atlas-Signature` with an HMAC-SHA256 of the body. The certificate of the
receiver is checked. If it comes from an authority of your own institution, name the file with this authority in `curl.cainfo`
of `php.ini`, for the web server and for cron.

**Moodle App.** Cards, focus, skill map and brain refresh work in the app. Answers given without a network are sent later. The
other pages open in the browser.

**Background tasks.** Reminders, risk figures, master courses and the seals of the audit log need cron.
