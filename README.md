<h1 align="center">Early warning (Alerta temprana)</h1>

<p align="center">
  <strong>Timely detection of academic risk in Moodle</strong><br>
  Calculates, explains and follows up the risk of each student, and checks with statistics whether the alert is right.
</p>

<p align="center">
  <img alt="Moodle 5.0+" src="https://img.shields.io/badge/Moodle-5.0%2B-f98012?logo=moodle&logoColor=white">
  <img alt="PHP 8.3" src="https://img.shields.io/badge/PHP-8.3-777bb4?logo=php&logoColor=white">
  <img alt="Version 0.40.0" src="https://img.shields.io/badge/version-0.40.0%20beta-0e7c7b">
  <a href="https://github.com/jbulies/alertatemprana/actions/workflows/ci.yml"><img alt="Tests" src="https://github.com/jbulies/alertatemprana/actions/workflows/ci.yml/badge.svg"></a>
  <img alt="License GPL v3" src="https://img.shields.io/badge/license-GPL%20v3-6b7c8a">
  <a href="https://doi.org/10.5281/zenodo.25128498"><img alt="DOI" src="https://zenodo.org/badge/DOI/10.5281/zenodo.25128498.svg"></a>
</p>

<p align="center"><b>English</b> · <a href="docs/es/README.md">Español</a></p>

<p align="center">
  <img src="docs/img/summary.png" alt="Course summary: students who need attention, most frequent risk factors and group activity" width="820">
</p>

---

## What it does

| | |
|---|---|
| **Detects** | A risk score from 0 to 100 per student and per course, from the data Moodle already records: accesses, assessments, assignments and forums. |
| **Explains** | Each alert shows its reasons, indicator by indicator and rule by rule, with the real figure ("11 of 12 assessments failed"). |
| **Supports** | Follow-up with review dates, messages to the student, bulk actions and a risk file (case record with a measures plan) in Word or PDF. |
| **Validates** | Compares the alert with the real outcome: sensitivity, specificity, predictive values, ROC curve and AUC with confidence intervals. |

It is only for teachers and management: students do not see their score.

## Screenshots

<table>
  <tr>
    <td width="50%"><img src="docs/img/student.png" alt="Student record with the score breakdown"><br><sub><b>Student record.</b> Why they have that score and their weekly evolution.</sub></td>
    <td width="50%"><img src="docs/img/follow-up.png" alt="Follow-up with the students to attend and the status of each case"><br><sub><b>Follow-up.</b> The to-do list: who to attend, with their reasons, and the status of each case.</sub></td>
  </tr>
  <tr>
    <td width="50%"><img src="docs/img/site-overview.png" alt="Site overview: risk per year, follow-up and what was failed"><br><sub><b>Management view.</b> Risk per year, students without follow-up and what was failed, with each year coordinator.</sub></td>
    <td width="50%"><img src="docs/img/my-year.png" alt="Year coordinator view: figures, risk by course and risk by group"><br><sub><b>My year.</b> The year coordinator and the class tutors see their students in all their courses.</sub></td>
  </tr>
  <tr>
    <td width="50%"><img src="docs/img/item-analysis.png" alt="Item analysis: results by group, pass rates and charts"><br><sub><b>Item analysis.</b> Results of any assessment by group, with its charts and highlights.</sub></td>
    <td width="50%"><img src="docs/img/validation.png" alt="Validation with ROC curve and confusion matrix"><br><sub><b>Validation.</b> Did the alert anticipate who failed? (simulated data)</sub></td>
  </tr>
</table>

> The screenshots come from a test site with fictitious students and data.

## Installation

**Requirements:** Moodle 5.0 or later. Tested on Moodle 5.3.1 with PHP 8.3, on MariaDB 11.4 and PostgreSQL 17.

**Languages:** English, Spanish and European Portuguese, in screens, messages and help manuals. Each user sees the plugin in their Moodle language; in any other language, in English. The risk file, being a formal document, uses the site language. If the theme enables dark mode, the plugin follows it.

1. Copy the `alertatemprana` folder into `local/` of your Moodle (in Moodle 5.x: `<root>/public/local/alertatemprana`).
2. Log in as administrator, go to *Site administration → Notifications* and confirm the installation.
3. Review the settings in *Site administration → Plugins → Local plugins → Early warning*. The first one is the **institutional profile** (see below).

> [!IMPORTANT]
> It needs the **Moodle cron** (the daily task stores the snapshots and sends the notifications) and the Moodle **standard log** enabled (accesses and activity come from it).

To upgrade, copy the folder over the previous one and visit *Notifications*. The changes of each version are in [CHANGES.md](CHANGES.md).

## Adapting it to your institution

The plugin works with what Moodle already has. Nothing in it is tied to a particular grading system or organisation:

- **Grades.** Each assessment is compared with its own *Grade to pass* or, if it has none, with the pass percentage of the course (60 % by default). Any range works: 0–10, 0–20, 0–100, 2–5. **Moodle scales** (for example *Fail, Pass, Merit, Distinction*) count in the risk when the item has a *Grade to pass*; each option gets an equivalent percentage. **Grade letters** (A, B, C… with their cut-offs) are read from the course: the item analysis groups the students by them.
- **Groups.** By default each student's group comes from the **cohorts of the course category** (for example, cohorts "Group 1.1" and "Group 1.2" defined in the category *First year*), shared by all the courses of that category and its subcategories. If the category has no cohorts, the **course groups** are used; the *Source of groups* setting can force them. Site cohorts are not used, because sites often use them for enrolment rather than for class groups.
- **Class tutors and year coordinators** are optional. Where they exist, each group (category cohort) can have a class tutor and each year category a coordinator; where they do not, the plugin works course by course.
- **Terminology.** "Group", "class tutor" and "year coordinator" can be renamed with Moodle's *Language customisation* (component `local_alertatemprana`): the change only affects this plugin, and the help manuals use the new names too.
- **Online courses.** By default, inactivity alone raises the risk at most to medium, because on campus not logging in is not dropping out if grades are good. Fully online institutions can turn that off (*Inactivity alone reaches at most medium risk*).
- **Institutional profile.** *General* (the default) suits any institution. *Cuban medical education* adds what is specific to medical faculties in Cuba: the official risk file model, 2 to 5 grades per question with the decision tables of Instruction No. 3 and the diagnostics of that scale. Its deployment guide, with the Cuban terms ready to import, is in [docs/es/despliegue-cuba.md](docs/es/despliegue-cuba.md) (Spanish).

## How the risk is measured

The score is the weighted average of eight indicators, grouped into two dimensions. The weights can be changed in each course.

| Participation · 30 % | | Academic performance · 70 % | |
|---|---|---|---|
| Inactivity | 12 | Performance in assessments | 30 |
| Access frequency | 8 | Failed assessments | 15 |
| Activity trend | 5 | Assessments without a result | 15 |
| Forum participation | 5 | Assignments not submitted | 10 |

Once there are assessments, grades predict risk much better than accesses; at the start of the course, without grades, the score comes only from participation (indicators without data are left out).

**Levels:** 🟢 low (0–34) · 🟡 medium (35–59) · 🔴 high (60–100). Three **rules** raise the level even if the score is low when there is a serious signal: many days without logging in, average below the pass mark or many failed assessments. If a student of the course already failed it in a previous cycle, they are marked **Repeating**.

<details>
<summary><b>Calculation details</b></summary>

<br>

| Indicator | What it measures |
|---|---|
| Inactivity | Days since the last access (0 with ≤ 1 day; 1 on reaching the high risk days). |
| Access frequency | Distinct days with activity in the recent window compared with those expected. |
| Activity trend | Drop in active days compared with the previous period of the same length. |
| Forum participation | Posts in the recent window (ignored if nobody participates). |
| Performance in assessments | **Weighted** average (in %) of all the gradebook assessments compared with the pass mark. |
| Failed assessments | Share (by weight) of the already graded assessments below the pass mark. |
| Assessments without a result | Share (by weight) of the already applied assessments where the student has no grade. A gradebook assessment counts as applied when the set percentage of the student's group (or of the course, if they have no group) has a grade; a quiz, when its closing date has passed. Exempt grades do not count. |
| Assignments not submitted | Overdue assignments not submitted (late ones count half). |

Each indicator goes from 0 (no risk) to 1 (maximum risk). Those without enough data are left out and the other weights are redistributed.

**All the gradebook assessments.** Quizzes (best attempt), manual items (exams, seminars, tests…) and any graded activity are read. Each one is compared with its own *Grade to pass* or, if it has none, with the course percentage. Assessments with a Moodle scale count if they have a *Grade to pass*. An assessment counts as "applied" when at least 50 % of the class has a grade, so as not to penalise what the teacher has not recorded yet.

**Gradebook weights.** The weights and categories of the gradebook are respected (weighted mean, simple mean, natural…), so a final exam weighs more than a seminar. Assessments with weight 0 and extra credit do not count.

**Rules.** They are evaluated separately and all those met appear as reasons:
- *Inactivity*: days without access for medium and high risk. Alone it reaches at most medium risk: on reaching the high-risk days, high also requires an academic signal (combined rule), or double those days without logging in. It can be turned off for online courses.
- *Performance*: average below the pass mark (medium) or below a lower threshold (high).
- *Failed assessments*: 25 % of the weight failed (medium) or 50 % with at least two (high).

**Course dates.** Nothing before the course start is read. The first weeks are preliminary (the inactivity rule does not act and no notifications are sent), and they shorten by themselves in short rotations. With 4 weeks or fewer left, red cases are marked as urgent. When the course ends, the calculation freezes at the end date.

**Always up to date.** Grades, submissions, attempts, forum posts and enrolments are reflected at once. Only the last access can take up to 30 minutes; the *Refresh* button recalculates immediately.

**As if it were another date.** The whole calculation can be done with the data that existed on a past date; that is why validation works right away with the history of the courses.

</details>

## Features

<details>
<summary><b>Course views</b></summary>

<br>

The **Early warning** tab appears in each course for teachers and managers.

| View | What it is for |
|---|---|
| **Summary** | Course calendar, distribution by level, key figures, who needs attention, activity, frequent factors, evolution and mean score per group. |
| **Students** | Filterable and sortable list, with bulk actions. Each student opens their **record**: reasons, score breakdown, evolution with the interventions marked, activity, assessments, assignments and case history. |
| **Follow-up** | Unattended cases, statuses, pending reviews and measures, support messages. |
| **Item analysis** | Any gradebook assessment by group, split by the course grade letters or the options of its scale, charts and hardest questions. **Question analysis**: difficulty, discrimination, correlation, reliability (Cronbach's α) and recommended decision for each question; computed automatically for quizzes, while for other items the teacher enters the grade of each question in a sheet that saves itself. |
| **Risk files** | Risk file with general data, academic situation (assessments preloaded from Moodle) and measures plan, exported to Word or PDF. |
| **Validation** | Confusion matrix, sensitivity, specificity, PPV, NPV, ROC curve, AUC, Youden threshold and text ready for the report. |
| **Diagnostics** | 23 checks of what can distort the calculation (logs, dates, grades, scales, assignments, cron…). |
| **Settings** | Weights, thresholds, rules, exclusions, notifications and risk file data, per course. |
| **Help** | Teacher manual with search, frequently asked questions and glossary, with the real values of the course. |

</details>

<details>
<summary><b>A student in all their courses</b></summary>

<br>

From the record (*View in all their courses*) or the user profile: level, score, reasons, grades, assignments and follow-up in each running course, recurring factors, evolution and latest follow-ups. In the *Why* column, a coloured label is a rule met and a grey one, another indicator that adds points. Ended courses appear separately as history.

**History:** the student's already closed courses, from all years, even if the course was reset or deleted: outcome (passed or failed according to the course total or the final grade), failed assessments, highest risk, weeks at high risk, follow-up and the full risk file, which can be downloaded again in PDF or Word. It is stored when each course ends and right before resetting or deleting it, and kept while the user exists (or for the years set in *Keep history (years)*). It is seen by the management, the year coordinator and the class tutor; the course teacher only if *Teachers see the student history* is enabled. The **With a history** mark and filter flag who had failed courses or risk files; they are only informative.

With the `local/alertatemprana:viewglobal` capability (manager by default) all courses are visible, as well as the **global list** in *Site administration → Reports → Early warning: students across all courses*: each student with the courses where they are at risk, their score and level, exportable to Excel. For a coordinator without the manager role, create a system role with that capability.

</details>

<details>
<summary><b>Class tutor and year coordinator</b></summary>

<br>

Each group (cohort of the year category) can have a **class tutor**, and each year a **year coordinator**. Access comes from the appointment, with dates, without enrolling them in the courses or creating roles.

- **Who appoints:** the administrator appoints year coordinators; the year coordinator, the tutors of the cohorts of their category. The search box finds any active user by name, email or ID number. Each change is kept in the history.
- **Where:** a single entry in the Moodle top bar named after the highest role: *Early warning* (administrator or manager: *All courses* tab), *My year* (year coordinator) or *My group* (class tutor). Whoever has several roles sees one tab for each.
- **What they see:** their students in all the courses with the plugin enabled: risk, courses at risk, failed assessments, follow-ups, risk files and overdue measures, and what was failed per course, based on the **course total** as the student sees it.
- **What they do not see:** grades the student cannot see yet, course contents, the full gradebook, or editing of follow-ups and risk files. The *Grades the class tutor sees* setting can show only the level or all graded assessments.
- **Reports (Excel and PDF):** the *Group report* for the tutor and the *Year report* for the coordinator, designed to compare groups and courses.
- **Notify the class tutor:** from the student record, the teacher sends a notice to the tutor of the group (or, if there is none, to the year coordinator). It arrives as a Moodle message and stays in the student's history.
- **Notes from the tutor:** the tutor or the year coordinator writes about one course; its teacher gets a message, reads the note in the case history and finds it at the top of *Follow-up* until something is recorded. A private note is not shown to the course teachers. The page of the student joins follow-ups, measures, notices and notes, course by course.
- **Tutor notes, optional daily notification and weekly summary** (names and figures only, never grades or follow-up texts).
- **Recesses:** when classes stop during the course, the manager suspends them on the whole site or in some categories (*All courses → Recesses*). Days without classes do not count as inactivity nor as days without follow-up, and no notices or weekly summaries are sent; grades still count.
- **Plugin usage:** with usage tracking enabled (off by default), the *Early warning usage* page shows who uses the plugin, per person and per course, and its effect on high risk cases.
- **Management (*All courses*):** the site overview compares the years (risk, no follow-up, groups without tutor and what was failed), the courses with most risk and most failing, students with 2 or more failed courses and the weekly evolution. It is calculated every night, downloadable in PDF or Excel, and summarised in a weekly site message.

</details>

<details>
<summary><b>Follow-up, dismissals and risk file</b></summary>

<br>

- **Follow-up:** "What happened?" in the teacher's words (contacted, no reply, monitoring, resolved), note of what was discussed, a proposed review date and message to the student. The Follow-up screen is a to-do list: students to attend (including relapses), cases to review and open cases. Overdue reviews and measures are flagged, notified and shown to the tutor.
- **Case history:** follow-ups, risk file, measures and dismissed alerts in a single timeline.
- **Continuation sheet:** prints only the chosen measures, to add them to a risk file that is already signed.
- **Evolution and interventions:** the evolution chart marks the weeks when someone acted, to see how the risk changed after each intervention.
- **Dismiss an alert:** false alarm, sick leave, rotation, repeating student, leave or another reason, with an optional end date. The score is still calculated, but the student leaves the attention lists and the notifications.
- **Bulk actions:** record follow-up, send a message, create risk files or dismiss alerts for several students at once.
- **Risk file:** general data, academic situation and measures plan with the assessment of progress. A unique code per course that is never reused (for example, `2-001`). Exported to Word (editable) or PDF.

</details>

<details>
<summary><b>Exports</b></summary>

<br>

Almost every view has **Export to Excel**: workbooks with editable native charts, filters, frozen headers, colours by level and links that open the record or risk file in Moodle. There is also **CSV** (students and validation, for R or SPSS) and the risk file in **Word** and **PDF**.

</details>

<details>
<summary><b>Statistical validation</b></summary>

<br>

1. Choose a graded assessment (quiz, assignment or manual item).
2. Choose a cut-off date before the assessment (one week before is suggested).
3. Choose the alert threshold (by default, the medium risk one).

The plugin calculates the risk with the data of that date and compares it with who failed. Proportion intervals are Wilson (95 %) and the AUC interval, Hanley and McNeil. With few students the intervals are wide. Validating on the same courses used to tune weights and thresholds is optimistic: for a solid conclusion, tune with one course or semester and validate with another.

</details>

<details>
<summary><b>Enabling by site, category or course</b></summary>

<br>

- **Whole site:** *Monitor courses by default* (on at installation).
- **By categories:** if you turn that off, you can choose categories. Their courses and those of all their subcategories are enabled, never those of parent categories.
- **By course:** the teacher enables or disables it in *Course settings* or in the plugin *Settings*, and that prevails over the general rule.

In a disabled course nothing is calculated or stored and the nightly task skips it. What was already stored is not deleted.

**New cycle:** when the course is reset with the Moodle tool (removing enrolments or grades), or if the start date moves by 30 days or more once the previous cycle is over, the plugin deletes its own data of that cycle and starts from scratch (after storing its closing in the history). If the cycle was still running, nothing is deleted: the course asks whether it is a new cycle or a correction.

</details>

<details>
<summary><b>Capabilities, privacy and performance</b></summary>

<br>

- **Capabilities:** `view`, `followup`, `configure` and `receivealerts` for teacher, non-editing teacher and manager; the student role has them **prohibited**. `viewglobal` (site) for the institutional view, `manageguides` (site) to appoint year coordinators and class tutors and `managerecess` (site) to suspend and resume classes. With separate groups, each teacher sees only their students.
- **Traceability:** views of records, risk files, global views and groups, risk file downloads and each tutor appointment are recorded in the Moodle log.
- **Privacy:** implements the Moodle privacy API (export and delete data). If a course or a user is deleted, their data are deleted. Uninstalling removes everything the plugin stored (including follow-up notes: export first what you want to keep).
- **Quality:** the code follows the Moodle coding standards and has automated tests (PHPUnit) run by GitHub on every change.
- **Performance:** results are cached (half an hour for running courses, a week for ended ones) and invalidated at once when their data change. Two scheduled tasks: the daily one (02:30, only in enabled courses) and the Monday summary. Tested with 400 students and 77 courses: calculating a course of 67 students takes less than 0.1 s, the full daily task about 8 s and, with 20 simultaneous users, the plugin pages respond like the Moodle Dashboard.

</details>

<details>
<summary><b>Known limits</b></summary>

<br>

- Last access and activity come from the Moodle standard log; if old logs are cleaned, there is no frequency or trend for those dates.
- Group assignments and assignments without a due date do not count. Each student is measured with their own deadline: individual extensions and user or group overrides, in assignments and quizzes.
- Activities restricted by group, grouping, profile or grade do not count for the students who cannot open them; restrictions by date or by completion of another activity do not exempt.
- Hidden courses do not appear in the management, year and group views. When a course is shown again, the days it was hidden count as inactivity.
- Calculated items (categories, course total) are not used as assessments; for quizzes the best attempt is taken.
- Moodle shows at most 5 tabs in the course bar; this one takes the fifth and the last standard one moves to "More" (configurable in the site settings).

</details>

---

## How to cite

If you use Early warning (Alerta temprana) in academic work, please cite it using the metadata in [CITATION.cff](CITATION.cff). GitHub shows them under *Cite this repository*.

[![DOI](https://zenodo.org/badge/DOI/10.5281/zenodo.25128498.svg)](https://doi.org/10.5281/zenodo.25128498)

<p align="center"><sub>License GNU GPL v3 or later · Developed by jbulies</sub></p>
