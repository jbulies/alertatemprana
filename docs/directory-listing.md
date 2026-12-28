# Moodle plugins directory listing

Text to paste in the plugin page of the Moodle plugins directory. Not part of the plugin package.

## Name

Early warning

## Short description

Detects students at academic risk in each course from the data Moodle already records, explains why, supports the follow-up and checks with statistics whether the alert was right.

## Description

Early warning calculates a risk score from 0 to 100 for each student in each course, using only what Moodle already records: accesses, assessments in the gradebook, assignments and forum posts. It is for teachers and management only: students never see their score.

**Explains every alert.** Each case shows its reasons with the real figures ("11 of 12 graded assessments failed", "no access for 21 days"), the contribution of each indicator to the score and its weekly evolution.

**Works with any grading system.** Each assessment is compared with its own *Grade to pass* or with the course pass percentage, whatever the range (0–10, 0–20, 0–100…). Moodle scales count when they have a grade to pass, and the item analysis groups results by the course grade letters or by the options of the scale. Gradebook weights and categories are respected.

**Supports the follow-up.** Follow-up records with review dates, messages to the student, bulk actions, dismissed alerts with a reason, and a risk file with a measures plan exported to Word or PDF. Overdue reviews and measures are notified.

**Beyond a single course.** A student in all their courses, a global list of students at risk, optional class tutors and year coordinators appointed per group (category cohort) and per year, weekly summaries and a site overview for management, with Excel and PDF reports.

**Validates itself.** Compares the alert issued on a past date with the real outcome of an assessment: sensitivity, specificity, predictive values, ROC curve and AUC with confidence intervals.

**Item and question analysis.** Results of any assessment by group, and difficulty, discrimination, correlation and Cronbach's alpha for each question (automatic for quizzes, or entered in a grid for paper exams).

**Diagnostics.** 23 checks of what can distort the calculation in a course: logs, dates, grades, scales, assignments, cron.

Group names, "class tutor" and "year coordinator" can be renamed with the Moodle language customisation. An optional institutional profile adds the features specific to Cuban medical education.

Requires the Moodle cron and the standard log. Implements the privacy API. Spanish and Portuguese translations are contributed through AMOS.

## Tags

early warning, at-risk students, learning analytics, student retention, dropout, follow-up, item analysis

## Links

- Source code: https://github.com/jbulies/alertatemprana
- Bug tracker: https://github.com/jbulies/alertatemprana/issues
- Documentation: https://github.com/jbulies/alertatemprana#readme

## Screenshots

`docs/img/summary.png`, `docs/img/student.png`, `docs/img/follow-up.png`, `docs/img/site-overview.png`, `docs/img/my-year.png`, `docs/img/item-analysis.png`, `docs/img/validation.png`.
