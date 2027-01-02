# Example workflows

What a member of staff can ask an AI assistant once it is connected, and what happens in Moodle. Workflows marked
**Run** were carried out against real Moodle 4.5 and 5.3 sites during development, either by Claude Code acting on the
request in plain language or by a script calling the same tools in the same order. The others use tools that are tested
individually but were not run as this sequence.

Every step is subject to the user's Moodle permissions. If the user may not do something in Moodle, the tool refuses it.

## 1. Find out where things stand (Run, Claude Code)

> Who am I signed in as, and which courses do I teach?

Tools: `moodle_get_current_user`, `moodle_list_my_courses`. Read-only token is enough.

## 2. Add material and tidy up (Run, Claude Code)

> In Biology 101, add a note in section 4 that lab coats are required next week. Then delete the "Field trip" choice.

Tools: `moodle_search_courses` or `moodle_list_my_courses`, `moodle_get_course_contents`, `moodle_create_label`,
`moodle_delete_activity`. The label is created at once. The deletion first returns a preview ("Delete the choice
'Field trip'... it goes to the recycle bin"); it happens when the assistant confirms. The audit log shows the preview
and the deletion as separate lines.

## 3. Prepare a week (Run, script)

> Create a section called "Week 3: Cells", add a page with these notes, and an assignment "Cell essay" due next Friday.

Tools: `moodle_create_section`, `moodle_create_page`, `moodle_create_assignment`. Text can be given as Markdown; it is
converted to clean HTML.

## 4. Announce something (Run, script)

> Tell everyone in Biology 101 that Thursday's class moves to room 12.

Tool: `moodle_post_forum_discussion` with the course's Announcements forum. Always previewed, because it sends email
to the whole course and cannot be recalled.

## 5. See who has fallen behind (Run, script)

> Who in Biology 101 has not completed the safety quiz? Has Sam been active in the course this week?

Tools: `moodle_get_activity_completion` or `moodle_list_course_completion` for the first question. The second needs the
"Course logs" toolset: `moodle_list_course_log` filtered by user.

## 6. Grade assignments (Run, script; needs the "Grading and assessment" toolset)

> Show me the submissions for "Cell essay" that still need grading. Give Sam 88 with the feedback "Clear and well argued."

Tools: `moodle_list_assignment_submissions`, `moodle_get_assignment_submission`, `moodle_grade_assignment_submission`.
Grading is always previewed. Assignments with anonymous marking, marking workflows, scales or rubrics are refused and
have to be graded in Moodle.

## 7. Build a quiz (Run, script, then taken by a student in a browser; needs "More activity types")

> Make a quiz "Cells check" in week 3 with these four questions.

Tools: `moodle_create_quiz`, `moodle_add_quiz_question` (multiple choice, true/false, short answer, essay),
`moodle_list_quiz_questions`. Later: `moodle_list_quiz_attempts` for the results.

## 8. The same change in several places (Run, script)

> Add the note "Reading week: no classes" to sections 1 and 2 of Biology 101 and to the first section of Chemistry 101.

Tool: `moodle_run_bulk` with `moodle_create_label`, up to 20 items. The whole batch is previewed once. Each item is
checked separately; a course the user may not edit is reported as failed and the others are still done.

## 9. Reuse a course (Run, script, as a manager; needs "Course backup and copy")

> Copy Biology 101 into a new course "Biology 101 (next term)" starting 1 September, hidden from students.

Tool: `moodle_copy_course`. The copy is made by Moodle in the background, without students or their work.
`moodle_get_course` shows when it is finished.

## 10. Take attendance (Run, script; needs the Attendance plugin, the Attendance adapter and approval)

> Mark everyone present in today's Biology session except Ben, who is absent.

Tools: `mod_attendance_list_sessions`, `mod_attendance_get_register`, `mod_attendance_take_attendance`. Previewed,
because attendance can count towards grades.

## 11. Message a student

> Send Sam a message that his essay has been graded.

Tool: `moodle_send_message`. Previewed. Moodle decides whether the user may message that person.

## 12. A guided lesson (Run, script; a student then worked through it in a browser; needs "More activity types")

> Make a lesson "Cell division": an introduction page, then a question on the first phase of mitosis, then a true/false
> question on how many cells result.

Tools: `moodle_create_lesson`, then `moodle_add_lesson_page` once per page, in order. A correct answer moves the
student on; a wrong one keeps them on the page.

## 13. A course evaluation (Run, script; a student then submitted it in a browser)

> Create a survey "Course evaluation" asking about the pace (too slow, right, too fast), hours per week, and any other
> comments.

Tools: `moodle_create_feedback`, then `moodle_add_feedback_question` once per question.

## 14. A shared collection (Run, script)

> Set up a database "Species seen" with species, count, habitat (forest or pond), how it was seen, date and a link. Add
> the robin I saw today.

Tools: `moodle_create_database`, `moodle_add_database_field` once per field, `moodle_add_database_entry`. Students
can add entries too, subject to the database's approval setting.

## 15. A wiki (Run, script)

> Start a wiki "Field notes" with a start page that links to a page about birds, and write both.

Tools: `moodle_create_wiki`, `moodle_save_wiki_page` once per page. Saving a page that exists replaces its text; the
wiki keeps the earlier version.

## 16. Peer assessment (Run, script, up to the submission phase)

> Create a workshop "Essay peer review" where students are judged on clarity (counts double) and sources, and open it
> for submissions.

Tools: `moodle_create_workshop`, `moodle_add_workshop_criteria`, `moodle_switch_workshop_phase` (previewed, because
it changes what every student can do). Allocating submissions to reviewers and calculating grades are done in Moodle.

## 17. Interactive content and training packages (Run, script; opened by a student in a browser)

> Add this H5P package to week 5: https://example.org/cells-quiz.h5p

Tools: `moodle_create_h5p` or `moodle_create_scorm`, with the package inside the request if it is small or as an
https link if the administrator allows that. The assistant cannot write H5P or SCORM content; it places existing
packages. A package Moodle cannot play is refused and nothing is left in the course.

## 18. Finish a peer assessment (automated test only; needs "More activity types")

> The deadline has passed: give every essay three reviewers. ... Everyone has assessed: calculate the grades and close
> the workshop.

Tools: `moodle_allocate_workshop_reviews`, `moodle_switch_workshop_phase` (assessment, then evaluation),
`moodle_calculate_workshop_grades`, `moodle_switch_workshop_phase` (closed). Closing writes the grades to the gradebook.

## 19. Course housekeeping (Run, script; needs "Course administration")

> Put groups A and B into a grouping "Lab teams". Add the field trip on 1 March, 9 to 12, to the course calendar. Let
> students enrol themselves with the key I give you.

Tools: `moodle_create_grouping`, `moodle_create_calendar_event`, `moodle_add_self_enrolment` (previewed; the key is
never shown again).

## 20. Gradebook set-up (Run, script; needs "Grading and assessment")

> Add a gradebook category "Homework" and an "Oral exam" item out of 20 in it, and give Sam 17.

Tools: `moodle_create_grade_category`, `moodle_create_grade_item`, `moodle_update_grade`.

## 21. Bring a course back (Run, script, as a manager; needs "Course backup, copy and restore")

> Back up Biology 101. ... Restore that backup as "Biology 101 (archive copy)".

Tools: `moodle_backup_course`, `moodle_get_job_status`, `moodle_restore_course`. Both run in the background.

## 22. Accounts and roles (Run, script, as a manager; needs "User accounts and roles")

> Create an account for Nina New, nina@example.org, and enrol her in Biology 101 as a non-editing teacher.

Tools: `moodle_create_user` (Moodle emails her a password), `moodle_enrol_user`. Related: `moodle_update_user` to
suspend an account, `moodle_assign_role` and `moodle_unassign_role` for people already in a course.

## 23. Tidy up an activity (Run, script; needs "More activity types")

> Show me the chapters of the field guide. Rewrite the one on mammals, and delete the chapter on birds.

Tools: `moodle_list_activity_items`, `moodle_update_book_chapter`, `moodle_delete_activity_item` (previewed; it says
what else goes with the chapter). The same two tools list and remove lesson pages, survey questions, database fields
and glossary entries.

## 24. Enrol a whole class (automated test only; needs "Course administration")

> Enrol Year 9 in Biology 101.

Tools: `moodle_list_cohorts`, `moodle_add_cohort_enrolment` (previewed). People added to the cohort later are enrolled
by Moodle itself.

## What an assistant will be refused

- Anything in a course the user is not in: the answer is the same as for a course that does not exist.
- Changes with a read-only token.
- Other people's grades, submissions or logs without the teacher's permission in that course, and members of other
  groups in separate-groups courses.
- Sensitive operations without the confirmation step.
- Tools from plugins an administrator has not approved.
