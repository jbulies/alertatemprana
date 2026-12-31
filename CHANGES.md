# Changes

To upgrade, copy the plugin folder over the previous one and visit *Site administration → Notifications*.
In brackets, the internal version number that each upgrade step applies.

## 0.40.0 (2026123100)

- **The class tutor can write to the teacher.** Each note of the tutor or the year coordinator now says which course it is
  about, and the list shows which teacher will get it. The teacher receives a Moodle message, reads the note in the case
  history of the course and finds it at the top of *Follow-up* until something is recorded about the student (14 days at
  most). *Reply*, next to the notice of a teacher, opens the form with the course already chosen. A note does not count as a
  follow-up and, once sent, cannot be changed. *None: private note* keeps the previous behaviour: the course teachers do
  not see it and its author can correct it for 24 hours. The notes written before this version are private.
- **One section with everything done, course by course.** For the tutor, the year coordinator and management, the page of the
  student joins the follow-ups, measures, notices and notes of each course. The courses at risk or with an open case come
  first and unfolded; the ones that ended are at the end.
- **The follow-ups are kept when the course closes.** The history of the student stores their text, for the tutor, the year
  coordinator and management. What was deleted by a reset before this version cannot be recovered.
- **Risk file: continuation sheet.** It prints only the ticked measures, to add them to a file that is already signed.
- **Risk file: more room to write by hand.** The rows of the measures plan are taller (14 mm), there are always at least 3
  blank ones and the heading repeats if the plan goes on to another page. With 3 or more measures the file usually takes two
  pages.
- **Corrected:** when the message of a notice to the tutor could not be sent, the page also said that it had been sent.
- **Cuban profile:** there are new terms to import from the plugin settings.

## 0.39.0 (2026122900)

- **Fewer students at high risk because of a few days without logging in.** Inactivity and an academic signal (performance or
  failed assessments) now add up to high risk from the *Days without access for high risk* of the course (14 by default),
  not from the ones for medium risk (7). After upgrading, some students go down from high to medium risk. Whoever is at high
  risk because of their grades alone stays there, and courses with *Inactivity alone reaches at most medium risk* turned off
  (online courses) do not change.
- **Corrected: who reads the follow-up note.** The form and the help of the history said that only the course teachers could
  see it. The class tutor and the year coordinator of the student, management and administrators also read it, in the view of
  the student across all their courses. Who can see it has not changed: only the text was wrong. Teachers who have already
  written notes should know.
- **Student page on tablets and medium windows:** the score and the buttons no longer cover the details of the student; the
  buttons go to the next line when there is no room.
- **Cuban profile: the links to download and import the terms are always in the plugin settings.** They disappeared after the
  first import, although later versions brought new terms. A notice says how many are still to be imported, as after
  this upgrade; the ones the site customised with its own text do not count.

## 0.38.1 (2026122800)

- **Figure cards with the same height.** When the cards take several rows, all of them are as tall as the tallest one, on
  phones, tablets and computers.
- **Item analysis: each band with its own colour.** With grade letters or scales, *Grades by group* (also in the Excel file)
  showed almost all the passing bands in the same green. They now go from dark green to amber, and the failing ones are red.

## 0.38.0 (2026122604)

- **Site overview: the cards open their list.** High risk, medium risk, without follow-up, failed courses and failed
  assessments show those students in the list below; the groups without a class tutor open the appointments (for whoever can
  make them). There are three new filters: medium risk, without follow-up and failed assessments.
- **A card and its list always say the same number.** The cards, the table per year, the Excel file and the PDF count the
  same rows as the list: a follow-up or a dismissal recorded during the day counts at once, and a course without a snapshot
  that night is no longer left out. The evolution and the weekly summary still use what is stored each night.
- **Same cards on all the pages:** the ring on hover and of the chosen card has the colour of the card, an arrow shows which
  ones can be pressed (also on a phone) and the keyboard focus is clearly visible. *At high risk without follow-up* is red and
  comes third also in *My year* and *My group*.
- **Recording a follow-up on a phone:** the text of each option goes next to its circle, instead of starting on the line below.

## 0.37.0 (2026122603)

- **Fixed: a running course could lose its data.** If the start date had been moved 30 days or more and nobody had answered
  whether it was a new cycle or a correction, editing anything in the course after the previous end date deleted its
  follow-ups, risk files and dismissals. While the question has no answer, nothing is deleted.
- **Each student is measured with their own deadline.** User and group overrides of assignments and quizzes count, with the
  rules of Moodle, as individual extensions already did. An activity with dates only for some groups or students counts for
  each of them from theirs.
- The student page and its Excel file show the date of the student and say when it is an extension or a date of their own.
- *Item analysis* of an assignment: a submission within an extension or override is no longer late, and whoever still has
  time, was graded without a submission or cannot open the assignment no longer counts as not submitted.
- The risk is recalculated when an override changes and when a student changes group.
- **Site overview and weekly summary:** a category with cohorts whose courses are not monitored is no longer listed as a year
  without data.

## 0.36.0 (2026122602)

- **Ended courses:** the weekly evolution and the activity map show the last weeks of the course, not those since it ended.
- **A single name for each state:** in the list of assessments, an assignment without a grade says the same as in the list
  of assignments (*Not submitted*, *Submitted*…) instead of *Pending*.
- **Site overview:** all the years tied at the top are highlighted (none if they all have the same percentage), and a year
  where nobody was analysed shows a dash instead of 0 % at risk (also in the Excel file, the PDF and the weekly summary).
- *Recurring factors* leaves out the courses without assessments, whose risk is not calculated.
- After a bulk action, the list keeps its filters, order and page. Searching no longer loses the *dismissed* filter.
- The search of the course list ignores accents and the order of the words, on screen and in the downloads.
- **No notice is lost:** whoever reached high risk between two nights and was already in red in a snapshot taken by hand is
  notified that night.

## 0.35.0 (2026122601)

- **Activities meant for others do not count.** An activity the student cannot open because of its restrictions by group,
  grouping, profile or grade (a resit only for those who failed, for example) is neither *no result* nor *not submitted*:
  it shows as *Not for this student*. Restrictions by date or by completion of another activity do not exempt.
- **Assignments graded without an online submission** (handed in on paper) count as submitted. With a 0 they do not.
- **Red cases of the preliminary weeks:** on the first night after them, teachers are notified once about everyone at
  high risk. They are also notified when a dismissal expires and the student is still at high risk.
- **Moving the start date 30 days or more no longer deletes a running cycle.** The course asks whether it is a new cycle
  or a correction. If the previous cycle was already over, it starts from scratch as before.
- **Hidden courses** leave the management, year and group views, the student's page in all their courses and the weekly
  summaries, and they store no snapshots and send no notices. The teacher still sees their course.
- The student's page in all their courses counts dismissed alerts as low risk, like My year.
- The course diagnostics warn about every assessment whose minimum grade is not 0.

## 0.34.1 (2026122600)

- **A quiz still to be graded is no longer a 0.** An attempt with questions waiting for the teacher (essays) counts
  neither as failed nor as without result until it has a grade.
- **Ended courses whose logs Moodle already deleted:** the last access stored by Moodle is used and, if it is later than
  the end of the course, access shows *no data*. Before, everybody appeared as never having entered and at high risk.
- **The history respects the scales:** an assessment passed with a Moodle scale is stored as passed. Closings already
  stored do not change by themselves.
- **Notices respect separate groups:** each teacher is only notified about the students they see in the course, both in
  the high risk notices and in those of overdue reviews and measures.
- **The course settings are saved with a pass mark of 75 % or more** also without the Cuban profile: a hidden field
  prevented it without showing any error.
- Dismissing alerts in bulk no longer accepts a date in the past, as already happened with a single one.
- When a user is deleted, their plugin usage records are deleted too.
- The initials of users without a picture are round again, and the week numbers of the activity map sit under their column.

## 0.34.0 (2026122500)

- **Recesses: days without classes do not count.** When classes stop during the course, the management suspends them
  (*All courses → Recesses*), on the whole site or in some categories, with a first day that can be earlier than today
  and a return date that can be left open. Inactivity, active days, trend, preliminary weeks and *No follow-up* then
  count only days with classes, also after the return. Grades still count, and entering during a recess counts in the
  student's favour.
- **No notices during a recess.** High-risk and review notices wait until the first night with classes; the weekly
  summaries are not sent. The pages of the course, My year, My group and the management say since when classes are suspended.
- New permission *Suspend and resume classes* (`local/alertatemprana:managerecess`), for the manager by default.

## 0.33.2 (2026122200)

- **A dismissed alert is no longer risk for the management either:** the list of students of the management (and its
  Excel and PDF files) and *Courses with most risk* now count a course whose alert the teacher dismissed as low risk,
  as My year and the risk per year already did. That course is no longer listed among the courses at risk, nor does
  its score count in the highest and average score.

## 0.33.1 (2026122100)

- **The two course tables of the site overview line up again:** the description of *Courses with most risk* is
  short enough to fit on one line, like the one of *Subjects with most failures* next to it.

## 0.33.0 (2026122001)

- **Whether the teachers of each subject are acting.** The table *Subjects with the most risk* of the site overview has
  a *No follow-up* column: students at high risk for 7 days or more without any follow-up (the rule of the table by
  year). Red when some are left unattended, a grey 0 when all are attended and a dash without students at high risk.
- **Fix:** the options of "What happened?" in the follow-up form sat two per line on wide screens; now each takes its
  own line.

## 0.32.0 (2026122000)

- **A follow-up flow in the teacher's words.** "What happened?" offers four sentences, each with its status: *I talked
  to the student* (Contacted), *I could not talk to the student (no reply or not attending)* (No reply, new), *I am
  supporting them* (Monitoring) and *No longer needs follow-up* (Resolved). "Pending" is no longer offered: recording
  it said that nothing had been done, which the lists already show. Old "pending" records keep their name and do not
  count as a follow-up.
- **Review again on:** the form proposes a review date two weeks ahead (one week for "No reply"); the teacher can change
  or remove it. After saving "No reply", the teacher is offered to notify the student's tutor.
- **The teacher's Follow-up screen, as a to-do list:** *To attend* (students at risk whom nobody has attended since
  their risk began: a student whose case was closed and is at risk again comes back here), *To review*, *Open cases*
  (closed cases with the "Resolved" filter) and the history. An open case of a student no longer at risk suggests
  *Close the case*; it never closes by itself.
- **My year / My group:** an open case whose review date has passed with the student still at risk shows "Review
  overdue" in the *Case* column and counts in "With overdue reviews or measures".
- **"No follow-up (7+ days)"** takes the later of the last follow-up and the opening of the risk file (a risk file
  opened after an older follow-up did not count).
- **Fix:** the "Background" label of the site list and the "No follow-up (7+ days)" warning had no inner margin.

## 0.31.4 (2026121804)

- **Record of a student on phones:** the courses, the finished courses and the history are shown as one card per
  course; the assessments of each course close its card.
- **Compact cards on phones** (subjects with most risk) have an inner margin like the other cards: with themes that
  give tables a border, the text touched it.
- **Short dates on the charts** ("18 Dec"): long dates were wider than the margin of the chart on phones.
- **The box for notes** uses the whole width of the panel with any theme.

## 0.31.3 (2026121803)

- **Clearer cards on phones.** In My year / My group the name of the student uses the whole width, with the group next
  to the number of courses and the level with its warning on a line of its own. The year with the highest percentage
  at risk is marked with a red edge instead of a filled card (the fill left a corner uncovered).
- **Distribution by level of the course on phones:** only the figures inside the strip; the names are in the figure
  cards below (they did not fit in narrow segments).

## 0.31.2 (2026121802)

- **Fix:** the names that head the rows of the tables (years, courses, groups) and the focus outline of the question
  scores were shown in a fixed blue.
- **Neutral links to data.** The names of students, courses, years and groups and the figures that filter a list keep
  the colour of the text around them (from the theme) with a thin grey underline, and take the link colour of the theme
  on hover or focus: with so many links, the theme colour filled the page. Buttons, filters and links inside a sentence
  keep the theme colour; red figures stay red. The focus outline of the question scores takes the link colour of the
  theme.

## 0.31.1 (2026121801)

- **Course pages on phones.** The list of students, the follow-up lists, the risk records and the evaluations and
  assignments of a student are also shown as cards on narrow screens. In the list of students, the column headers
  become a "Sort by" bar with the box to select all, and each card has its own selection box. The table of absence
  hours of the risk record keeps its form and scrolls sideways inside its box.
- **Shorter cards.** The level of risk goes next to the name and the group below it; lists with a name, a figure and a
  bar (such as "Courses with the most risk") are shown as short rows; and the evaluations and assignments of a student
  show their figures on one line. "Cases that need attention" puts the labels under the name, so that the text uses the
  whole width.
- **Cards up to 768 px wide** (they started at 576 px), so that tablets held upright no longer cut the tables, and less
  padding in the panels on narrow screens.
- **Accessibility:** the tables shown as cards keep their table roles for screen readers.

## 0.31.0 (2026121800)

- **Reports on phones.** On narrow screens (up to 576 px) the tables of the site overview, My year and My group (years,
  courses, groups and the lists of students) are shown as one card per row: the name on top and each figure with the
  name of its column. On wider screens nothing changes.
- **Course names in My year link to the course.** In "By course", the name opens the early warning view of the course
  if the user can see it there; if not (a year coordinator who does not teach it), it filters the list of students by
  that course.
- **Notice for users without an appointment.** My year / My group explains what to do if the user should have an
  appointment, offers a button back to the dashboard and can no longer be closed (closing it left the page empty).

## 0.30.1 (2026121301)

- **Fix:** downloading the Cuban terms file from the plugin settings failed with "Call to undefined function
  send_file()" on some servers. The pages that send files (terms file, risk record export, global view and Excel
  exports) now load Moodle's file library themselves.
- **Fix:** the import link of the Cuban terms notice now refreshes Moodle's copy of the language pack before opening
  the import, like Moodle's own "Import custom strings" button. Before, after an upgrade, the new strings were reported
  as "not found" and not imported.

## 0.30.0 (2026121300)

First version published on GitHub.

- **Help manuals as language strings.** The three manuals (teacher, class tutor and year coordinator, administration)
  now come from `man_*` strings, with one template per manual. They can be translated into any language in AMOS and
  follow the language customisation like the rest of the plugin.
- **Two packages for each published version:** `alertatemprana_<version>.zip`, complete (English, Spanish and
  Portuguese), and `alertatemprana_<version>_moodle.zip`, English only, for the Moodle plugins directory (where the
  translations come through AMOS). Both leave out the documentation and the browser tests.
- **README in English** (the Spanish one is in `docs/es/README.md`), **deployment guide for Cuban higher education**
  (`docs/es/despliegue-cuba.md`) and the text of the plugins directory listing (`docs/directory-listing.md`).
- The code comments, the cron messages, the web service descriptions and the table comments (`install.xml`) are in
  English. This change log is in English.
- The per-question marks sheet no longer triggers Moodle's "too much data" debugging notice with large decision tables.
- The notice to choose the institutional profile is not repeated if a page does not get to show it.
- In the teacher manual, the "Adjust the settings" step closes its own markup (the HTML validator of the templates
  reported a stray tag).
- Tests: fixed names for the students of the tutor notification test (random names could coincide).

## 0.29.0 (2026121202)

- **Institutional profile** (*General* or *Cuban medical education*) in the plugin settings. A new installation starts
  in *General*. A site that upgrades stays in the Cuban profile, with what it already saw, and the administration sees
  a notice to confirm it or switch to *General*. Changing the profile deletes no data.
- **What is specific to Cuban medical education depends on the profile:** the item analysis with 5, 4, 3 and 2 and the
  quality, the per-question marks from 2 to 5 with decision tables, the fields of the official risk record (number in
  the class list, absences by type of teaching, frequent and partial assessments) and the checks of the 2-to-5 scale.
  In *General* the risk record keeps the general data, the absences, the assessments and the plan of measures; the
  Cuban fields already saved are kept and reappear when going back to the Cuban profile.
- **Item analysis for any way of grading.** In *General*, numeric items are grouped by the course grade letters, and
  items with a Moodle scale (for example, Poor, Fair, Good, Excellent) by the options of the scale. In the Cuban
  profile a four-option scale equals 2, 3, 4 and 5. The passes come from the item's *Grade to pass*. The Excel sheet
  follows the same columns.
- **Terms notice:** with the Cuban profile and without the terminology imported, the plugin settings show a link to
  download the file and another to the import page. The Cuban file now also carries the texts of the risk record, the
  item analysis and the settings that became neutral, so it has to be imported again.
- The "Faculty" setting becomes "Institution name" and is empty by default.
- **Assessments graded with a Moodle scale count in the risk** (for example, workshops graded Poor, Fair, Good or
  Excellent). Those with a *Grade to pass* count; in the Cuban profile, also a four-option scale without it, which
  passes from Fair. To be averaged with the numeric grades, each option is worth a percentage: in the Cuban profile,
  like the 2-to-5 grade (40, 60, 80 and 100 %); in *General*, the option that passes is worth the pass percentage, the
  highest 100 % and the others are spread in between. Scales that do not count (for example, forum ratings) stay out,
  and a new Diagnostics check lists them. The student record and the tutor views show the option ("Fair"), not a
  number. The model validation and the risk record count them like the risk does. The upgrade recalculates today's
  snapshot.
- Database: the institutional profile (upgrade step 2026121201) and recalculation of today's snapshot (upgrade step
  2026121202).

## 0.28.0 (2026121200)

- **Neutral terms by default**, so that the plugin fits any institution: *group* instead of *brigada*, *class tutor*
  instead of *profesor guía* and *year coordinator* instead of *jefe de año* (in Spanish, *grupo*, *profesor tutor*
  and *coordinador de año*; Portuguese already used *turma*, *professor tutor* and *coordenador de ano*).
- **The help follows the language customisation.** The manuals take those terms from their own strings (`term_*`,
  with their forms with article), so changing them with Moodle's *Language customisation* also changes them in the
  help.
- **Cuban higher education terminology ready to import:** `terminology/cuba/local_alertatemprana.php` brings *brigada*,
  *profesor guía* and *jefe de año* back to the interface, the messages, the reports and the help. It is imported in
  *Site administration → Language → Language customisation → Spanish (es) → Import custom strings*, and then the
  changes are saved to the language pack. **Sites that already use the plugin with those terms must import it right
  after upgrading.**

## 0.27.0 (2026121000)

- **Weekly site summary** for those who see the site-wide overview through their role (the manager, by default;
  administrators without that role do not receive it). It arrives on Mondays with the tutor and year coordinator
  summary: a status sentence (high risk compared with the previous week and how many are without follow-up), *Needs
  attention* (high-risk students without follow-up by year, years that clearly worsen and groups without a class
  tutor), the table by year sorted by risk and, with usage tracking on, how many tutors and year coordinators opened
  their tab in 7 days. Only figures and names of years and groups. It comes from the daily summary that the nightly
  task already calculates, so it recalculates nothing, and it is not sent if there is no data from the last 3 days
  (holidays). Setting *Weekly site summary* (on by default) and its own message type, which each person can turn off
  in their preferences.
- **Thresholds to avoid noise:** a year worsens or improves if it changes by at least 3 high-risk students and 2
  percentage points compared with 6–8 days earlier; the site, by at least 5 students and 1 point. Otherwise, "stays the
  same".
- **Tutor and year coordinator summary: "no news".** If the group or the year has nothing to report, a "no news" line
  arrives with the button to the tab (and how many left high risk, if any), instead of nothing. So the tutor knows the
  summary works. If there are no graded assessments yet or no courses running, it is not sent. Whoever has several
  assignments receives a single message: first those with news.
- The weekly task is now called *Weekly summaries (tutors, year coordinators and site)* and logs how many of each type
  it sent.
- Help (tutor and administration), README and PHPUnit tests of the site summary and of the "no news" summary.

## 0.26.0 (2026120600)

- **Clearer site overview.** The site figures (high risk, medium risk, without follow-up, with failed courses and
  assessments, and groups without a tutor) move from a sentence to cards, as in the year view. Courses without
  assessments in Moodle are a one-line notice. In *Risk by year*, the percentage at risk sits next to its bar (the
  separate column disappears), the year with most risk is marked with a soft background instead of a label, and the
  *See the year* button of each row is an arrow (the year name still opens its view). The two course lists have
  one-line rows (course · year) and are the same height; the minimum-students rule is a common note below.
- **Year view and My group:** *Failed by course* and the *Risk by course* chart are merged into a *By course* table
  with the risk bar in each row. In *Risk by group*, the chart (which repeated the percentages of the table) is
  replaced by the bar inside the table, with the tutor under the group name. Without the groups table (class tutor),
  the evolution takes the full width.
- **Figure cards** of the overview, the year view and My group: coloured only when the value is greater than 0 (with
  0, grey). In the tables, figures are right-aligned, zeros in grey and the total at risk next to each bar.
- **Shorter texts:** each block has one line of description; the detail moves to the help (?) of the overview, which
  is extended. Charts without data yet show a box of the same height.
- The stacked bar chart (`panorama::stacked_chart`) is removed: risk by course and by group is drawn with the HTML bar
  that the site overview already used. The evolution charts, the heat map and those of the course and the assessments
  do not change. The Excel and PDF reports do not change.

## 0.25.1 (2026120403)

- **Early warning usage:** teachers with the role assigned in the category (which Moodle inherits in all its courses)
  now count as teachers of the course. Before, only the roles assigned in the course itself were looked up, and a
  course whose teacher was appointed in the category appeared without a teacher, and the teacher did not appear in the
  list of people. Now whoever is enrolled in the course and has the permission to record follow-ups counts, wherever
  the role comes from; expired enrolments count (a course that has just ended keeps its teacher) and suspended
  accounts do not.
- Tests: PHPUnit of the teacher with the role in the category, without enrolment and with a suspended account.

## 0.25.0 (2026120402)

- **Early warning usage** (Site administration › Reports): a new page for the administrator or manager that shows who
  uses the plugin and with what effect. Per person (teachers, tutors, year coordinators and anyone who has opened it):
  days with access, visits, last visit, what they use most, follow-ups (and how many with a message), risk record and
  measures, notes and notices, justified risks and, for teachers, cases without follow-up today and cases handled in 7
  days. Per course: visits of its teachers, actions, high risk and without follow-up today, new cases, handled in 7
  days and how many left high risk. At the top, the figures of the period (7, 30 or 90 days) and the median days to
  the first action. Filter by role and "only those who did not open it", and export to Excel.
- **"Track plugin usage" setting** (off by default): without it no visit is stored. When on, one row per person, page,
  course and day is stored with the number of visits (not which student was looked at), kept for the same period as
  the snapshots. Turning it off deletes everything measured. The actions and the effect come from what the plugin
  already records, so they are complete from the first day. New capability `local/alertatemprana:viewusage`
  (manager). New table `local_alertatemprana_usage`, included in the privacy API.
- **More useful weekly summary.** The subject says what matters ("Group 1.1: 6 at high risk, 2 new, 4 without
  follow-up"). The message compares with the previous summary, says how many left high risk, names the new ones and
  those without follow-up (with the course), suggests where to start and carries a button to the tab and a footer with
  the link to the notification preferences. The year coordinator receives the breakdown by group (high risk and
  without follow-up, with its tutor) instead of names. It never carries grades, scores or follow-up texts.
- **"Student names in the weekly summary" setting** (on by default): when off, the summary gives only figures, for
  institutions that do not allow student names in email.
- **Security:** the messages to the student, of overdue reviews and of new reds escape the text before turning it into
  HTML (before, only the tag filter protected them when saving).
- Tutor notes and notices with quotes or "&" are no longer shown as `&quot;` or `&amp;`.
- Tests: PHPUnit of the usage log, its deletion, the report and the effect.

## 0.24.5 (2026120401)

- **"Risk by course" chart (and by group):** the axis no longer sometimes reaches 120. The percentages of each bar had
  one decimal and, depending on the numbers of students, their sum in the computer gave 100.00000000000001; as Moodle's
  Chart.js version does not respect the axis maximum of 100, the chart stretched it to 120. Now they are whole
  percentages that add up to exactly 100, and a part with any student has at least 1 %.
- The risk bars of the PDF reports use the same whole percentages, which add up to exactly 100 % of the width.
- **High % and medium % that add up.** In the group tables (My year), the site overview and the group, year and
  management Excel and PDF reports, the two percentages were rounded separately and could add up to 101 % (6 and 10 of
  16 students gave 38 % and 63 %). Now they are shared out as in the charts, and "% at risk" is always their sum.
- **Charts start at 0.** Moodle's Chart.js version does not respect the axis minimum either: the line charts (student
  risk evolution, evolution of the last 12 weeks, course risk by week) started at the lowest value of the data, and
  rises and falls looked bigger than they are. A new JS module (`local_alertatemprana/charts`) makes the numeric axes
  of the plugin charts start at 0; negative values are still shown.
- Tests: PHPUnit of the percentages with all combinations up to 80 students.

## 0.24.4 (2026120400)

- **Question analysis, "Passed according to the decision table":** students with a combination decided by the
  teaching team (those with * and those not in the table) are no longer left out of the count. They count with the
  gradebook grade, which is the team's decision; if the gradebook does not have it yet, they are pending and count
  neither as passed nor as failed. Before, they were subtracted from the passes without saying so, and the card
  suggested they had failed. The card says how many pass by the table and how many by the team, and the note below
  what the team decided according to the gradebook.
- In a combination with *, the team decides between the table grade and 2: a 2 in the gradebook no longer appears as a
  difference with the table (neither in the analysis nor in yellow on the per-question marks screen).
- Tests: PHPUnit of the possible grades of the table and of the count with team cases.

## 0.24.3 (2026120303)

- **Saving the course settings no longer turns Early warning off.** The "Early warning" box of *Edit course settings*
  showed the value of a new course (that of its category), not that of the course: if the site does not turn it on by
  default, it appeared unticked, and anyone saving those settings for another reason (dates, format, name) turned it
  off without knowing. Now it shows the real state of the course, and saving the settings only changes it if someone
  changes the box.
- A course with Early warning turned off says who last changed its Early warning settings and when.
- Tests: PHPUnit of the course settings form and a new browser test (ajustes_curso).

## 0.24.2 (2026120302)

- **Course filter of My year and My group:** with a course chosen, the list is that of that course. The risk, the
  courses at risk, "Without follow-up (7+ days)", what was failed and the situations of the filter (high risk, medium,
  without follow-up) refer only to it, and the order is that of its risk. Before, only "Failed" respected the course:
  the risk was the highest among all, and "High risk" with a course also showed those who were only high in another.
  If the student is worse in another course, it is shown below ("High risk in PC").
- Clicking a group in the overview shows only that group (before it kept the other filters set).
- **All courses:** a course without assessments in Moodle no longer appears with the risk of its last previous
  snapshot (up to three weeks), neither in the list nor in "Courses with most risk".
- The management list of courses without assessments is also refreshed by the nightly task, not only when opening the
  course.
- New browser test (filtros): each course with each situation, in My year and My group.

## 0.24.1 (2026120301)

- Complete code documentation (the CI check asked to describe the height of the charts). No changes in behaviour.

## 0.24.0 (2026120300)

Screens without gaps and readable charts:

- **Charts with a fixed height by type**, on every screen: before, each one came out a different height (squashed,
  like "Distribution of results" or "Difficulty and discrimination", or with gaps beside them). Horizontal bar charts
  grow with the number of courses or groups.
- **Overview of My year, My group and management in two columns at 50 %** (with three, two charts left a third
  empty). In management, a 2 × 2 grid: by course (most risk, most failures) and over time (evolution of the risk and of
  what was failed).
- **Course summary:** without the "Students by level" pie chart, which repeated the distribution bar and the key
  figures and left a gap next to "Need attention". To its right, "Most frequent risk factors" and "Group activity",
  whose map takes the full width of its card.
- **Student record:** without "What each indicator contributes", which repeated as a chart the bars of "Why this
  score"; to its right, "Weekly evolution", "Case history" and "Student activity".
- **Analysis of an assessment:** the figures in two rows of 4 (before 7 and 1).
- A course without assessments in Moodle no longer appears in the overview of My year and My group (it appeared with 0
  and in green) and is not stored in the snapshots.
- New browser test: warns if two cards of the same row leave a big gap.
- README screenshots up to date.

## 0.23.3 (2026120203)

- **Pass mark of the course total:** if the total has no *Grade to pass*, that of its assessments is used when all
  those of the same scale coincide (on a 2-to-5 scale, the 3). Before, the plugin percentage over the range of the
  scale was used, which on a 2-to-5 scale required 3.8 and marked as failed students with 3.0 or more. If it cannot be
  deduced and the scale does not start at 0, nobody is marked and the diagnostics (Course total) flags it as a problem,
  with the link to the gradebook.
- Hovering over the failed total shows the grade needed to pass ("below the pass mark (3.0)").
- The upgrade redoes today's snapshot, so that the management figures are corrected straight away.

## 0.23.2 (2026120202)

- **"Failed" column of the list, always on one line per course**, whatever the screen width: the total goes without
  the word "Total" ("3.0 of 5"; the header says "assessments · total"), with a red border if it is today's total and
  with a red background if it is the final grade set by the teacher. On hover, when printing and for screen readers,
  the full text ("Total 3.0 of 5", "Final grade 3 of 5").
- **Risk by year:** the "Failed" column is split into "With failed courses" and "With failed assessments", the same
  names as the list filter and the report; before it said "7 (11 %) with courses".

## 0.23.1 (2026120201)

- **"Without follow-up" instead of "Follow-up pending"**, which was confused with the "Pending" state and with pending
  measures: "Without follow-up" column (on hover, "At high risk 7 days or more without any follow-up"), "Without
  follow-up (7+ days): SSI" label under the level and "Without follow-up (7+ days)" filter.
- **"Case" column:** the state of the last follow-up says which course it belongs to ("In follow-up BIO-2026"),
  because another one may be missing; "Without follow-up" in grey for students at medium or high risk without any
  follow-up.
- **Management overview:** the snapshot date carries the time, and the "Without follow-up" figure warns that when
  opening it there may be fewer (if the follow-up was recorded afterwards).
- **The upgrade redoes today's snapshot** (one-off task in the next cron, without notices), so that the overview does
  not show until night the figures calculated with the previous version. The nightly task does not change.
- The note under the list no longer talks about a "red number" in "Failed".

## 0.23.0 (2026120200)

- **Course without assessments in Moodle: the risk is not calculated.** If a running course has nothing in the
  gradebook and no assignments with a due date, only the activity was left, and all its students appeared at high risk
  for not logging in (score 100), even if the course does not use Moodle. Now they appear as "No data" ("no assessments
  in Moodle"), a notice in the course and the diagnostics (new check "Assessments in Moodle") explain it, and they do
  not count in My year, My group, the management view, the weekly summary or the snapshots. Management sees the list
  of those courses in the site overview to complete them.
- **Activity alone does not take the score to high risk either** (with *Inactivity alone reaches at most medium risk*,
  on by default): if the student has no grades or overdue assignments in the course yet, the score is capped at medium
  risk ("activity only"), except for twice the high-risk days without logging in, as the inactivity rule already did.
- On upgrade, the high-risk and pending follow-up figures go down where there were such courses; earlier snapshots do
  not change, so the evolution shows the drop that day.
- Includes the changes of 0.22.1, which was not released separately.

## 0.22.1 (2026120101)

- **Management, "Risk by year":** the year name opens the year view, like "See the year" (before it filtered the list
  below). The percentage at risk filters the list by that year, and the pending follow-up figure opens the year view
  with those students.
- **"Follow-up pending"** replaces "Without follow-up" in the student list, the filter, the columns and the report: the
  label did not suggest that the others do have it. A single amber line with the courses ("Follow-up pending: CRDR,
  SSI"); the days at high risk of each one, in the title.
- **"Failed" column:** course, number of failed assessments and total in columns aligned from one row to another; the
  number goes in grey (not in a red circle, which was confused with the risk score) and red is kept for the failed
  total. "—" when nothing was failed. On screens under 1366 px, the number and the total move together to the line
  below so that the table does not overflow.

## 0.22.0 (2026120100)

- **English, Spanish and European Portuguese:** all screen texts, the messages and the three help manuals (teacher,
  class tutor and year coordinator, administration). The language is the one Moodle has for each user, without a
  selector of its own; if the plugin does not have that language, English, like the rest of Moodle. Regional variants
  use their base language (es_mx, Spanish).
- **The risk record comes out in the site language**, as it is an official document of the institution (before, always
  in Spanish). The record labels and the file name are translated.
- **Theme colours and dark mode:** the plugin colours are variables with the same values as always in light mode. If
  the Moodle theme turns on dark mode (Bootstrap 5.3, `data-bs-theme="dark"`), the plugin follows it; the charts are
  drawn on a light plate and printing uses the light colours.
- The help names the buttons as they appear on screen and no longer mentions versions.

## 0.21.0 (2026113030)

- **Repeats the course:** in the student list and in the course record, the "Repeating" mark for those who failed it
  in an earlier cycle (the same course reset, a course with the same ID number or, without it, with the same name in
  the same year). The teacher of the course sees it. The history stores the course ID number.
- **Inactivity alone reaches at most medium risk** (new setting, on by default): high risk also requires an academic
  signal (combined rule) or twice the days without logging in. Where Moodle accompanies face-to-face classes, not
  logging in is not dropping out if the grades are fine. In online courses it is turned off.
- **Default weights with more weight on assessments:** participation 30 % (inactivity 12, frequency 8, trend 5, forums
  5) and academic performance 70 % (performance 30, failed 15, no result 15, assignments 10). Courses that kept the
  usual weights move to the new ones; those the teacher changed by hand are respected.
- **Accessibility (WCAG 2.1 AA):** enough contrast in the low risk, no data, "Your group" and "Information" labels;
  links inside a text are underlined; the help of the collapsible panels goes outside their title. Checked with
  axe-core on 14 screens of all roles.
- **Browser tests in the repository** (`tests/e2e`, outside the plugin ZIP): 11 suites, the test data scripts and the
  configuration kept apart, without passwords.
- Database: one field in the history (upgrade step 2026113030).

## 0.20.1 (2026113021)

- **History in every new cycle:** moving the course start date a month or more, or pressing "New cycle", also stores
  the close of the cycle that ends (with its start date and its risk record) before deleting the plugin data. Before,
  it was only stored when resetting the course with Moodle's tool or when deleting it.

## 0.20.0 (2026113020)

Student history:

- **One row per student, course and cycle** with the close of the course: result (passed or failed according to the
  course total or the final grade), failed assessments (also those graded after the course end), highest risk and
  weeks at high risk, follow-up, class tutor and group, and the **full risk record**, which can be downloaded again as
  PDF or Word even if the course no longer exists.
- **When it is stored:** every night once the course has ended (it is updated for 60 days, in case the final grade
  arrives late) and, for good, right before resetting or deleting the course. The first night it is filled with the
  courses already ended that still keep their data.
- **Where it is seen:** in the view of the student in all their courses, grouped by academic year, for management, the
  year coordinator and the class tutor; the teacher of the course, only if the new setting *Teachers see the student
  history* is on (and only for their students).
- **With a history:** mark and filter in *My year*, *My group* and the global list for those who had failed courses or
  risk records in cycles already closed. Informative only: it does not change the risk.
- **Retention:** while the user exists, or the years of the new setting *Keep history*; deleting a user deletes their
  history. Declared in the privacy API (exportable and deletable).
- **Ended courses: real end of the activity.** If classes ended weeks before the end date (for example, only a
  face-to-face presentation and the grade are left), the course is calculated when the activity ended (the day on which
  half of the students had already logged in for the last time, if it is at least 7 days before the end): those weeks
  without classes no longer appear as "no access" nor fill the course or the history with reds. A course with classes
  until the end does not change. The course notice explains it.
- *Keep snapshots* becomes 400 days by default (sites that already have a value keep it).
- Database: new history table (upgrade step 2026113020).

## 0.19.1 (2026113011)

Review before production:

- **Management always sees what was failed** in the year view, its reports and the student view, even if the site
  shows the tutor only the level (before, the global page gave the figure and the year view hid it).
- **Gradebook with a calculation error:** if Moodle cannot regrade it (for example, a badly written formula), the
  nightly task logs it, the overview says "Gradebook error" instead of "Pending" and the course diagnostics explains
  it.
- **Hidden grades:** Moodle's "Hide totals if they contain hidden items" setting is respected (if the course shows the
  real total, it counts), and the overview says how many students are left "without total" instead of keeping quiet.
- **Diagnostics:** new "Course total" check (calculation error, pending regrade or hidden grades, with the affected
  items).
- The failure filters of the global list appear when there is data (from the first night).
- A whole final grade is shown without decimals ("3 of 5").
- README up to date with what was failed, the course total and the management overview.

## 0.19.0 (2026113010)

What was failed, in the management global page:

- **Risk by year:** new "Failed" column with the students of each year with failed courses (how many with 2 or more)
  and with failed assessments. Clicking the figure opens the year view already filtered. The year coordinator moves
  under the year name so that the table fits.
- **Courses with most failures** in the whole institution (at least 10 students), with failed assessments and with 3
  or more, and a link to the **students with 2 or more failed courses**.
- **Evolution of what was failed:** percentage of students with failed courses in each year, week by week (filled
  from this version; the past cannot be rebuilt).
- Global list: "With failed courses" and "With 2 or more failed" filters, and the failed courses of each student (also
  in the Excel).
- Overview PDF and Excel: columns by year, "Failed" sheet/page and list of students with 2 or more.
- Calculation: the nightly snapshot stores what each student failed with the My year rules, and the daily summary
  counts it by year; opening the page only reads numbers already stored.
- Database: two fields in the snapshots and three in the daily summary (upgrade step 2026113010).

## 0.18.1 (2026113001)

- **Reliable course total:** if the gradebook needs regrading (after changing weights, maximums or assessments), the
  total does not count and the overview says "Pending"; the nightly task regrades it in running courses, as Moodle
  does when opening the gradebook. The total of a student with hidden grades in the course does not count either (the
  student does not see it that way), except the final grade set by the teacher.
- **Accessibility:** the number of failed assessments and the total are read in full by screen readers; the figure
  that filters the list stays marked and the focus moves to the list.
- **Print list** no longer opens a new window: it works even if the browser blocks pop-ups.
- Removed the note about regrades under the list of My year and My group.
- Automated test of who can open the view of a year.

## 0.18.0 (2026113000)

What was failed, in My year, My group and the year view for management:

- **The figures at the top filter the list:** clicking "High risk", "With failed courses", "Without follow-up"… the
  list shows exactly those students. Two new figures: **with failed courses** and **with failed assessments**.
- **Course failed according to the course total:** the gradebook total below the pass mark. It is read as the
  gradebook shows it, over what has been graded so far for each student (with "Natural" aggregation, reading it over
  the course maximum would mark almost the whole year as failed), with the *Grade to pass* of the total or, if it has
  none, the plugin pass percentage. It counts from 2 graded assessments, only if the student already sees the total,
  and says "Final grade" if the teacher set it by hand. Only running courses.
- **Overview: "Failed by course":** students with failed assessments, with 3 or more and with the total failed, and
  the assessment that fails most students ("Practical class 2: 11 of 32"). Each figure filters the list.
- **List:** course filter (the "Failed" column then counts only that one) and new situations (failed courses, failed
  assessments, 3 or more, overdue measures), also for the class tutor. Each student shows what was failed by course and
  "See the assessments" says which. The "Failed" header sorts from most to least. **Print list** prints the list as
  filtered, on a compact sheet.
- **Management:** in "Risk by year", "See the year" opens the year view, the same one its year coordinator sees, with
  its report.
- **Year and group report:** the two new figures in the summary, the failed courses column and a "Failed" sheet (and
  PDF page), with the table by course and the list of students for a meeting.

Question analysis:

- **Question analysis, revised texts:** "Could be improved" explains that the question separates those who know more
  from those who know less only a little. If most got the same grade, it says so ("40 of 60 with 4") and suggests what
  to do. The discrimination label between 0.20 and 0.29 changes from "Review" to "Fair". The help and the guide give the
  full ranges of each measure.
- **Difficulty between 0.32 and 0.52: "Somewhat difficult"** (Backhoff calls it "moderately difficult"), without amber
  colour: it is not a defect. The help and the label make clear that p is not the % of passes: on the 2-to-5 scale, p
  0.47 is an average of about 3.4 even if almost everyone passes.
- **The size of the exam counts:** with fewer than 5 questions, discrimination and correlation are shown without
  colour or rating, because they are only indicative (as α already was). From 5 to 9 questions, a short note under the
  cards says what α would be with 10 questions like those (if it does not reach 0.70) and that D may come out somewhat
  high. Also in the Excel. In a short exam, "Keep" or "Could be improved" with a low correlation ask to confirm it with
  r.
- **Fix: questions without discrimination:** with fewer than 10 students they are no longer marked "Keep: works well"
  or "Replace: does not discriminate", because without D it cannot be known: they are marked "Not enough data" (except
  "Review now" or "Very difficult", which do not depend on D).
- **Fix: analysis Excel:** for a question to keep it said "Also, removing it would raise reliability"; now it carries
  the same text as the screen.

## 0.17.6 (2026112929)

- **Short level labels:** the label says only the level ("Medium risk"), with the same width in each row. In the
  tables, below and in grey, the score ("score 42") or, if a rule set the level, the reason ("due to failures"). In the
  lists of cases it is not repeated: the reason is already in the bullets.
- **Question analysis, clearer notes:** in a short exam, the explanation under the cards moves to a box with four
  points in plain language (why α is low, how much it would rise with more questions, how to read D and r, why not to
  remove questions). The data for research reports goes in a collapsible section, with a sentence that explains each
  value (Feldt interval, mean correlation, standard error of measurement with its 95 % margin) and the full line to
  copy. More space between the cards and the notes.

## 0.17.5 (2026112928)

- **Fix: assessments without a result:** the indicator counted only the assessments without a grade and the quizzes,
  not the other assessments with a grade. With 24 grades and a single assessment without a grade it showed "1 of 1"
  (100 % risk in that indicator). Now it counts all those applied: "1 of 25". In courses with grades entered by hand,
  the score goes down.

## 0.17.4 (2026112927)

- **Signals add up:** whoever both has days without logging in (inactivity rule) and a low academic result
  (performance or failures rule) goes up to high risk. Performance and failures together do not add up: both come from
  the grades.
- **The reason instead of the number:** when a rule sets the level, the label says "Medium risk · due to failures" (or
  due to days without logging in, low average, several signals) instead of a score that is only the threshold of the
  rule.

## 0.17.3 (2026112926)

- **Reliability in short exams:** with fewer than 5 questions α is no longer rated "Unacceptable" in red (the usual
  scale is for long exams). It explains what it means, what it would be with 10 questions like those (Spearman-Brown)
  and how many would be needed to reach 0.70; and why discrimination comes out higher and correlation lower with so few
  questions. In a short exam, removing questions to raise α is not suggested.
- **Data for research:** under the cards, and in the Excel, n, k, α with its 95 % confidence interval (Feldt), mean
  inter-item correlation, mean total score with its standard deviation and standard error of measurement.
- "1 student" in singular in the notices of the question analysis.

## 0.17.2 (2026112925)

- **"Review now" without contrary signals:** a slightly negative correlation no longer marks "Review now" if the
  discrimination is positive (it happened in very easy questions, where a single student moves the correlation). With
  positive discrimination, only a correlation of −0.30 or less.
- The upgrade purges the caches: the new texts of the bank analysis and the difficulty and discrimination labels are
  shown with their width (with the previous stylesheet the text overflowed the label).

## 0.17.1 (2026112924)

- **Quizzes with random questions:** the question analysis is done for each bank question that came up, only with the
  students who answered it (*Answered* column), and not by position (a random position mixed different questions and
  its measures described none). First those worth reviewing. Without reliability (α), without "α without it", without
  chart and without the table by group, because each student answered different questions; the screen explains it.
  With fewer than 5 answers, *Few answers* (not rated); with fewer than 10 discrimination is not calculated and only a
  correlation of -0.60 or less marks "Review now". In the Excel, the same (without the sheet of marks per student).
- *Easiest and hardest questions*: by bank question, not by position, with at least 5 answers.
- Quiz questions (easiest and hardest, and question analysis table) are no longer links. They show the number, the
  name of the question in the bank and the start of the question text (without the answer options), to find it in the
  bank and review it.
- Recommended decision: "Review now" only with negative discrimination or with a correlation of -0.10 or less (a
  correlation of -0.01 is zero in practice and it used to mark it).
- Per-question marks sheet: when reducing the number of questions with marks already entered, the confirmation uses
  Moodle's dialog. JavaScript code without warnings from Moodle's checker (0.17.0 did not pass continuous integration
  because of three style warnings; behaviour does not change).

## 0.17.0 (2026112923)

**Question analysis.** In *Item analysis*, below what was already there, how each question of the exam worked.

- **Measures of each question** (classical test theory, valid for scored questions and not only right or wrong):
  difficulty (p) with Backhoff's classification, discrimination (D, top 27 % against bottom 27 %) with Ebel's,
  correlation with the rest of the exam (corrected), variance, reliability of the exam without the question and a
  **recommended decision** (keep, could be improved, rephrase, replace, review). On the 2-to-5 scale, how many got 5,
  4, 3 and 2 and the percentage of passes in each question.
- **The exam as a whole:** Cronbach's alpha with its classification, mean difficulty and discrimination and, on the
  2-to-5 scale, the passes according to the decision table; with points, the standard error of measurement.
- **Mean of each question by group**, difficulty and discrimination chart, students **one step from passing** and, on
  the 2-to-5 scale, those who have a grade in the gradebook different from the one the table gives (almost always a
  typing error). Filter by group. With fewer than 20 students it warns that it is indicative; with fewer than 10
  discrimination is not calculated.
- In **quizzes** it is calculated only with the answers stored in Moodle (one attempt per student, according to the
  grading method); positions with random questions are flagged.
- In the other items, **per-question marks sheet** (opened by those who can edit the gradebook): 2-to-5 scale
  (MINSAP Instruction No. 3) or points, from 2 to 20 questions with an optional name, filter by group, order by last
  name or first name with the numbering of the list, filling each student's row (with 2 to 5, one digit per mark: the
  cursor moves to the next question by itself and, at the end of the row, to the next student) and pasting from a
  spreadsheet. **Each mark is saved by itself**; before that it is copied in the browser, so that what was typed is
  not lost when reloading, closing by mistake or losing the connection: it is sent when it comes back.
- **Decision tables** of Instruction No. 3 (3, 5 and 7 questions) and one of 10 questions used in faculties, editable
  in the plugin settings. The combinations that the table leaves to the teaching team, or that are not in it, are
  marked as such.
- Item Excel with two new sheets: *Question analysis* and *Per-question marks*.
- New tables `local_alertatemprana_qexam`, `qquest` and `qscore`. They are deleted with the course, with the grade item
  or with the user; when a new cycle starts the marks are deleted and the exam configuration is kept. Included in the
  privacy API (export and delete). Per-question marks do not travel in course backups.

**Other improvements**

- *Site overview*: each course of *Courses with most risk* shows its year under the name (the year category that
  contains it, even if it is in a semester subcategory). Also in the Excel and the PDF, as a *Year* column.
- The *Risk by year* table has the *% at risk* column (high plus medium) and highlights the year with the highest
  percentage. Also in the Excel and the PDF.
- *Item analysis* of a quiz: the easiest and hardest questions are links to the preview of the question (or, for those
  who cannot use questions, to its page of the quiz statistics report).

## 0.16.0 (2026112921)

- New capability **Write support notes on any student** (`local/alertatemprana:writenotes`, manager by default).
  Seeing all courses is no longer enough to write notes: management reads them, but they are written by the student's
  class tutor and year coordinator, or by whoever has this capability. If a management role must be able to write
  them, it has to be given this capability.
- The section is now called *Notices and support notes* (written by the tutor and the year coordinator, and the
  notices come from the teachers) and its text says who sees it, including management. The help explains the
  difference with the note of *Record follow-up*, which is the record of the case in the course.

## 0.15.2 (2026112920)

- The student tables fit on a laptop (checked at 1366 and 1280 pixels wide on every screen of the plugin). In the
  course *Students*, the buttons of each row go one below the other and the *Why* column has a readable minimum width;
  before it was squeezed to ten lines per student. In *My year* and *My group*, "Without follow-up in …" goes on one
  line per course and can wrap; before, with several courses, it widened the table until the *Case* column was cut.
  Student names do not exceed two lines and the table headers can wrap when space is short.

## 0.15.1 (2026112919)

- The student search boxes say "Search by name". Before they said "by name or number", which confused sites that do
  not use the *ID number* of the Moodle profile; if a site uses it, the search still finds it.

## 0.15.0 (2026112918)

- *All courses* (administration and manager): **site overview** above the list, collapsible. It shows the risk by
  year as a percentage, with its year coordinator, the high-risk students without follow-up and the groups without a
  class tutor; clicking a year filters the list. Below, the 10 courses with the highest percentage of students at risk
  (of at least 10 students) and the evolution of the whole site over the last 12 weeks.
- The overview is calculated **every night**, in the snapshot task, and stored summarised in a new table (one row per
  year and day): opening the page only reads those rows, without going through the snapshots, even if many people
  look at it. The first night it also fills the previous 12 weeks with the snapshots already stored.
- New **overview PDF** (two pages, for a meeting) and *By year*, *Courses with most risk* and *Evolution* sheets, with
  charts, in the Excel of the list.
- When opening a student from *All courses*, *Back to the list* returns exactly to where it was (same tab, filters,
  search and page), also after saving a note; before it always went to the *Site administration* report. From *My
  year* and *My group* it returns to the same tab, and the browser remembers the filters while it stays open.

## 0.14.0 (2026112917)

- *My year* and *My group*: search by name or number above the student list, ignoring capitals and accents and with
  several words in any order. In *My year*, also filters by group and by situation (high risk, medium risk, without
  follow-up, with a risk record), combinable, with the number of students shown. Clicking a group in the overview table
  filters it in the list. Filtering happens in the browser, without reloading the page or recalculating anything on
  the server; the figures, the overview and the reports are still those of the whole year.
- *All courses* (administration and manager): filter by year or by group (the cohorts of each category, grouped by
  year), which the Excel export also respects. Search by name no longer distinguishes accents and accepts several
  words in any order.

## 0.13.0 (2026112916)

- *Overview* in *My year* and *My group* (collapsible, above the list): risk by course (bars as percentages: if a
  course concentrates the risk, the problem may be in the course), risk by group for the year coordinator (as a
  percentage, with its tutor, without follow-up and risk records) and evolution over the last 12 weeks according to the
  daily snapshots. Courses with very few students of the group or year are not drawn.
- The reports carry the same overview adapted to the document: in the Excel, *By course* sheets (also in the group
  one) and *Evolution*, with their charts; in the PDF, a first summary page with coloured bars in the tables and the
  detail on the following ones.
- "Not attended" becomes **"Without follow-up"** and its rule changes: it counts only **high** risk kept for at least
  **7 days**, without any follow-up or risk record since that high risk started (an earlier follow-up no longer
  silences it). Medium risk ("worth watching") does not count. If the course does not store snapshots, high risk
  without any follow-up counts. It applies the same in *My year*, *My group*, the weekly summary and the reports, and
  the list shows the days: "Without follow-up in MET-2026 (12 days at high risk)".
- The *Your group* mark of a course student list no longer appears for the year coordinator (it appeared on all their
  students); only for the class tutor, on those of their group.
- Performance measured with 400 students: *My year* runs 56 queries (0.05 s with cache); the overview adds one grouped
  query for the evolution and another for "without follow-up".

## 0.12.2 (2026112915)

- *Year coordinators and class tutors* and the help outside a course have a "← Back to …" link that leads to the page
  one came from: the course (from its checks), *My year*, *My group* or *Early warning*. It is kept when going from the
  list to a category or when appointing someone.
- Help inside a course: the *Class tutor and year coordinator* and *Administration* buttons show that help in the same
  tab, without leaving the course.
- Theme-independent design: the plugin sets the height of its search boxes, selectors, buttons and chips, which used
  to depend on the theme and its custom CSS and could end up uneven. *Help for:* is shown as chips, like the level
  filters.
- Appointing again someone who is already the current tutor or year coordinator of that cohort or category no longer
  creates a duplicate appointment (nor a repeated tab in *My group*): the end date is updated. Existing duplicates count
  once.

## 0.12.1 (2026112914)

- Course checks: if no class tutor or year coordinator has been appointed in the category yet, *Class tutors* no
  longer appears as "Correct", but as "Information", with what tutors bring and a link to the appointments. Those who do
  not use them can tick "Do not check again".

## 0.12.0 (2026112913)

Performance, measured with a test degree of 6 years, 400 students, 77 courses (42 running), 22,000 grades and 100,000
activity log entries:

- The year coordinator's *My year*: from 514 to 46 database queries; *My group*: from 282 to 45; year report: from 595
  to 57; weekly summary of all tutors and coordinators: from 8,300 to 3,100. The failed assessments of all the students
  of a course are read in two queries instead of one per student.
- Student in all their courses: from 298 to 23 queries. It uses the result of each course shared in cache (the same as
  *My group*), and only looks up follow-ups, risk records, measures and dismissals of the courses where it has any.
- The results of courses already ended are kept for a week in their own cache (invalidated at once if their data
  changes), instead of being recalculated every half hour.
- With 20 simultaneous users, the plugin pages respond like Moodle's Dashboard.

## 0.11.0 (2026112912)

- **Assessments without a result by group:** a gradebook assessment counts as applied for a student when the set
  percentage of **their group** (or of the course, if they have no group) has a grade. Grading one group first no
  longer leaves the others "without a result". The score changes in those cases; stored results are recalculated on
  upgrade.
- **Excluded grades:** a grade marked as excluded in the gradebook no longer counts as "without a result".
- **Dismissed alerts in the tutor views:** a course with the alert dismissed by the teacher does not count as risk or
  as "not attended" in *My group*, *My year*, the reports or the weekly summary; "Alert dismissed in …" is shown.
- **Tutor of the course group:** the record, the risk record and the Excel files show the class tutor of the student's
  group in that course (before, that of any of their cohorts, including those of another year).
- **Optional daily notice to the class tutor** with the students of their group who move to high risk (site setting,
  off by default; not duplicated if the tutor already receives it as a teacher of the course).
- Tutor management: appointments without an end date older than 10 months are marked *Review*; "container" cohorts
  (all their members are in a smaller one) are not listed as groups nor in the reports.
- Correct message when the student has no group in the course. Help, automated tests, README and CHANGES.

## 0.10.0 (2026112911)

- **Notify the class tutor:** button in the course student record. The notice arrives as a Moodle message to the
  group's tutor (or, if there is none, to the year coordinator) and stays in the student's history. The record shows
  the last notice sent; *My group* marks the students with notices in the last two weeks.
- **Tutor notes** in the view of the student in all their courses, together with the notices received. They are seen
  by the tutor (also the next one), the year coordinator and the administration; not by the other teachers or the
  student. Their author can correct or delete them for 24 hours; notices cannot be changed.
- **Weekly summary** (Monday morning) for tutors and year coordinators: high risk and who is new, not attended,
  overdue measures and notices. Only if there is something to report. *Weekly summary* setting and notification
  preferences.
- **Help by role:** the teacher's (from each course), the class tutor's and year coordinator's, and the
  administration's (new page, also from *My group*, *My year* and *All courses*). Each user sees only those of their
  roles. Quick help on the tutor, notes and reports screens.
- Class tutor in the Excel files of the student list, the record, the risk records (the one they had when opened) and
  the global list, and in the view of the student in all their courses. Notices column in the group and year reports.
- *Class tutors* diagnostics: course groups without a tutor and year without a coordinator (only if tutors are already
  appointed in the category).
- Fixes: deleting a user deletes their appointments and notices or notes (before their appointment remained active); a
  teacher who is the student's tutor can no longer notify themselves.
- New table with upgrade step, two message types, scheduled task, events, privacy (including the summary preference),
  automated tests, README and CHANGES.

## 0.9.0 (2026112909)

- **Group report** (class tutor) in Excel and PDF from *My group*: figures, one row per student with level, courses at
  risk, failed assessments, follow-up, risk records and measures; sheets of failed assessments and pending measures.
- **Year report** (year coordinator) in Excel and PDF from *My year*: comparison by group (tutor, % at high and medium
  risk, risk records, overdue measures, not attended; groups without a tutor highlighted, with a chart), by course
  (students of the year at risk in each one and most affected groups) and students at high risk, plus the detail. The
  administrator and the year coordinator also get it, together with that of each group, from *Year coordinators and
  class tutors*. Each download is logged.
- **Class tutor in the risk record:** when it is opened, the student's tutor is stored and the document (screen, Word
  and PDF) adds the *Class tutor* line, only if there is one. New field in the risk records table.

## 0.8.0 (2026112908)

- **Class tutor and year coordinator:** the class tutor of a group (cohort) and the year coordinator (category) see
  their students in all their courses with Early warning, without being enrolled in them. A single entry in the top bar
  according to the highest role (*Early warning*, *My year* or *My group*), with one tab per role; *All courses* for
  the manager. Group figures and one row per student: courses at risk, failed assessments, follow-up, risk records and
  pending or overdue measures.
- **Failed assessments** of each course in the view of all their courses (name, gradebook category, grade, grade to
  pass and date), only those the student can already see. *Grades the class tutor sees* setting.
- **Appointments with dates and history** and a user search over the whole site (by name, email or number): the
  administrator appoints year coordinators; the year coordinator, the tutors of their cohorts (*Site administration →
  Reports → Year coordinators and class tutors*). When it ends, the tutor keeps access for a few days (setting). New
  capability local/alertatemprana:manageguides.
- In the courses: *Your group* mark for the tutored students and class tutor in the student record.
- Log of appointments and group views; privacy API of the assignments; automated tests (31).

## 0.7.0 (2026112906)

- **Groups from the category cohorts:** if the course category (or a parent one) has cohorts, each student's group is
  their cohort of that category, without creating groups in the course. It is used in the list, the filter, the average
  score by group, the item analysis, the follow-up, the risk records and the exports. Without cohorts, the course
  groups are still used. New setting *Source of the groups* (automatic, cohorts only or groups only).
- Names are read at the moment: renaming the cohorts at the start of an academic year needs nothing else. The risk
  record keeps the group the student had when it was opened.
- Groups diagnostics: students without a group or in more than one, with a link to the category cohorts.
- Automated tests of the groups (26 in total).

## 0.6.0 (2026112905)

- **Case history:** follow-ups, opening of the risk record, plan measures with their result and assessment, and alerts
  dismissed or reactivated in a single timeline (record, Follow-up, global view and Excel). It is built from the
  existing tables, without duplicating data.
- A student with an open risk record counts as attended even without follow-ups of their own: they no longer appear in
  "At risk without any follow-up" and are listed in "Students in follow-up".
- Consistent closing: a warning when marking as resolved a case with pending risk record measures (also in bulk
  actions) and a suggestion to close the case when the plan of measures ends with progress.
- The weekly evolution of the record marks the interventions (follow-ups, risk record and measures done); the record
  Excel includes the "Interventions" column.
- Fixed: the "Students in follow-up" list showed "Measures · Pending" without the amounts.

## 0.5.0 (2026112904)

- Code checked with Moodle's official checker (`moodle` and `moodle-extra` standards): 0 errors and 0 warnings. Only
  changes of form (lines, spacing, variable names, comments); behaviour does not change.
- Automated tests (PHPUnit): risk calculation and its rules, calculation of a single student, immediate cache
  invalidation when a grade changes, disabled courses, historical evolution, enabling by site, categories and course,
  numbering of risk records and privacy API.
- Continuous integration (`moodle-plugin-ci`): every change checks the code and runs the tests.

## 0.4.9 (2026112903)

- Global student view: the "Why" column no longer repeats reasons. The rules met carry the label in the colour of
  their level and, separately, up to two more indicators that add points carry a grey label with their name. Legend
  under the table.
- "Average score" instead of "Medium risk" when the figure is the average of the score (summary, global view, chart by
  group, help and Excel).
- Singular texts when the amount is 1 ("1 active day", "1 of 1 overdue assignment"…).
- Student record Excel: "Other factors" without repeating the rules met.
- Help updated: immediate update of the calculation, average score, labels of the global view and enabling by
  categories.

## 0.4.6 (2026112900)

- **Enabling by categories:** with *Monitor courses by default* off, categories are chosen whose courses (and those of
  all their subcategories) are monitored. The manual decision in each course takes priority.
- Saving the settings of a course no longer pins its enabling. The upgrade removes that mark where it matched the site
  value, without any course changing state.

## 0.4.5 (2026112800)

- **Performance with data always up to date:** each course cache is invalidated at once when grades, submissions,
  attempts, forums, enrolments, activities or settings change. The evolution of the record and the activity of closed
  days are calculated only once. The global view of a student calculates only that student.
- The nightly task only reads enabled courses and leaves its calculation in cache for the first visit of the day.
- Index by date in the snapshots for their nightly deletion.

## 0.4.4

- Global list: *Export to Excel* button and, in "Courses at risk", each course with its score and its level.
- Disabled courses do not appear in the global list.

## 0.4.2 – 0.4.3 (2026112700, 2026112701)

- Unique and consecutive code per risk record, with the course id (for example `2-001`), not reused while the course
  lasts. Existing risk records are numbered by creation date.
- The "Number" field of the risk record becomes "Number in the list (C1)".

## 0.4.1 (2026112601)

- Each quiz is compared with its own *Grade to pass* from the gradebook (before, the course minimum). The results
  cache is purged.
- Fixes in the Excel and CSV exports.

## 0.4.0 (2026112600)

- **Dismiss an alert** (false alarm, medical leave, rotation, repeating student, leave or other), with optional validity
  and the option of excluding the justified risks from the validation. New table `local_alertatemprana_dis`.
- **Next review** in the follow-ups and notice of overdue reviews and measures (no retroactive notices on upgrade).
- **Bulk actions** in the student list.
- **A student in all their courses** and global list, with the new capability `local/alertatemprana:viewglobal`.
- **Log of views** in the Moodle log (record, risk record, download, global view).
- **Course diagnostics** with 19 checks.

## 0.3.5

- **Help** view: teacher manual with search, index, frequently asked questions and glossary.

## 0.3.4

- The three rules (inactivity, performance and failed assessments) are always evaluated separately and all those met
  appear as a reason.

## Earlier versions

- 2026112400: settings for the gradebook weights and the failed assessments rule (with their default values in the
  courses already configured).
- 2026112300: fixes the faculty name (only if it had not been changed).
- 2026112020: risk record and measures tables.
- 2026112010: keeps the configured weights (those of quizzes become "assessment performance" and "assessments without a
  result") and denies access to the student role.
