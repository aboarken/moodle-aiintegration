# Support matrix

Last updated for release 0.10.0. "Tested" means the automated tests pass on that Moodle version.

## Moodle versions

| Moodle | PHPUnit, local | PHPUnit and Behat, CI | Behat, local | Real site with MCP clients |
|---|---|---|---|---|
| 4.5 LTS | Passes (PHP 8.3, PostgreSQL 16) | PHP 8.1 + PostgreSQL 13; PHP 8.3 + MariaDB 10.6 | Passes | Tested |
| 5.0 | Not run | PHP 8.2 + PostgreSQL 14 | Not run | Not run |
| 5.1 | Not run | PHP 8.2 + MariaDB 10.11 | Not run | Not run |
| 5.2 | Not run | PHP 8.3 + PostgreSQL 16 | Not run | Not run |
| 5.3 | Passes (PHP 8.3, PostgreSQL 17) | PHP 8.3 + PostgreSQL 17; PHP 8.4 + MariaDB 11.4 | Passes | Tested |

CI is the GitHub Actions workflow in `.github/workflows/ci.yml`. On every row it runs PHP lint, the Moodle code
checker, the PHPDoc checker, plugin validation, the savepoint check, the Mustache lint, PHPUnit, Behat, a check that
every tool loads outside PHPUnit, and the example adapter's tests; on the 4.5 and 5.3 rows it also tests the Attendance
adapter against the real Attendance plugin. See the [Phase 7 report](phase-reports/phase-7.md) for the result of the
last run. MySQL, SQL Server and Aurora are not tested. Apache and nginx are not tested: the real sites ran on PHP's
built-in web server.

## MCP protocol

| Revision | Form | Status |
|---|---|---|
| 2026-07-28 | Per-request metadata, no handshake | Implemented. Tested with the plugin's own tests, hand-built HTTP requests, and Claude Code 2.1.358, which uses this form (`server/discover`, then `tools/list` and `tools/call`). |
| 2025-11-25 | `initialize` handshake | Implemented. Tested with the official TypeScript SDK client. |
| 2025-06-18, 2025-03-26 | `initialize` handshake | Implemented. Tested with the plugin's own tests only. |
| 2024-11-05 (HTTP+SSE transport) | | Not supported. |

Implemented methods: `initialize`, `server/discover`, `ping`, `tools/list`, `tools/call`. Responses are single JSON
objects; the server opens no SSE streams. Not implemented: resources, prompts, subscriptions, elicitation, tasks.

## Authorization

| Method | Status |
|---|---|
| Personal access token in the `Authorization` header | Implemented and tested. |
| OAuth 2.1 authorization code with PKCE, public clients | Implemented. Tested by automated tests and end to end with the official SDK and a real browser on 4.5 and 5.3. |
| Client ID metadata documents | Implemented. Tested with simulated HTTP responses only, not against a real hosted document. |
| Dynamic client registration | Implemented and tested end to end. |
| Refresh tokens with rotation, token revocation endpoint | Implemented and tested; renewal also tested end to end. |
| Discovery through the `401` response and below the issuer URL | Implemented and tested end to end. |
| Discovery documents at the site root (`/.well-known/...`) | Needs a web server rule, documented but not tested on Apache or nginx. |
| Confidential clients (client secrets), step-up authorization, OpenID Connect ID tokens | Not supported. |

## Sign-in methods

Tokens do not depend on a Moodle password. A user can generate and use one whatever way they sign in to Moodle.

| Account type | Status |
|---|---|
| Manual accounts | Tested, automated and on real sites. |
| OAuth 2 / OpenID Connect (`auth_oauth2`) | Tested by the automated suite with accounts of this type. Not tested with a real identity provider. |
| Shibboleth, which is SAML-based (`auth_shibboleth`) | Tested by the automated suite with accounts of this type. Not tested with a real identity provider. |
| SAML2 plugin (`auth_saml2`, third-party) and other SSO plugins | Expected to work the same way, because only the account's sign-in method being enabled is checked. Not tested: the plugin is not part of Moodle. |

When an administrator disables a sign-in method, tokens of its users stop working on the next request.

## Tools

"Tested" means automated tests pass on Moodle 4.5 and 5.3 locally, and the tool was called through the official MCP
SDK client on real 4.5 and 5.3 sites. Operation class: R read, W write (runs at once unless the administrator requires
confirmation for every change), S sensitive (always previewed and confirmed).

### Read tools

| Tool | Toolset | Moodle API used | Status |
|---|---|---|---|
| `moodle_get_current_user` | core | Session user | Tested |
| `moodle_list_my_courses` | courses | `enrol_get_my_courses()` | Tested |
| `moodle_search_courses` | courses | `core_course_category::search_courses()` | Tested |
| `moodle_get_course` | courses | Course record after Moodle's course access check | Tested |
| `moodle_get_course_contents` | courses | `get_fast_modinfo()` | Tested |
| `moodle_list_categories` | courses | `core_course_category::make_categories_list()` | Tested |
| `moodle_get_activity` | courses | `get_fast_modinfo()`, `core\activity_dates`, `core_availability\info_module` | Tested with assign, quiz and page. Generic for other types; not individually tested. |
| `moodle_list_course_participants` | users | `get_enrolled_users()`, Moodle's user details function | Tested |
| `moodle_list_course_groups` | users | `groups_get_all_groups()`, `groups_get_all_groupings()` | Tested |
| `moodle_search_users` | users | `users_search_sql()`, `core_user\fields` | Tested |
| `moodle_list_grade_items` | grades | `grade_item::fetch_all()` | Tested |
| `moodle_get_user_grades` | grades | External function `gradereport_user_get_grade_items` | Tested |
| `moodle_list_item_grades` | grades | `grade_grade::fetch_users_grades()` | Tested |
| `moodle_list_calendar_events` | calendar | `core_calendar\local\api::get_events()` | Tested |
| `moodle_get_activity_completion` | completion | `completion_info` | Tested |
| `moodle_list_course_completion` | completion | `completion_info::get_progress_all()` | Tested |
| `moodle_get_courses_report` | courses | `get_fast_modinfo()`, `count_enrolled_users()`, `assign::count_submissions_need_grading()` | Tested |
| `moodle_list_forum_discussions` | communication | `forum_get_discussions()` | Tested |
| `moodle_get_forum_discussion` | communication | `forum_get_all_discussion_posts()`, `forum_user_can_see_post()` | Tested, including a question-and-answer forum |
| `moodle_list_course_files` | content | File API `get_area_files()` on File and Folder resources | Tested |
| `moodle_get_file_text` | content | File API; text formats up to 100 KB only | Tested |
| `moodle_get_job_status` | backup | The plugin's own job table | Tested |
| `moodle_list_assignment_submissions` | assessment (off by default) | `assign::list_participants()`, `get_user_submission()`, `get_user_grade()` | Tested |
| `moodle_get_assignment_submission` | assessment (off by default) | Same, plus the online text and file submission plugins' data | Tested with online text; file names automated only |
| `moodle_list_quiz_attempts` | assessment (off by default) | `get_enrolled_users()` with `mod/quiz:attempt`, quiz attempt and grade records | Tested |
| `moodle_list_quiz_questions` | moreactivities (off by default) | `mod_quiz\quiz_settings::get_structure()` | Tested |
| `moodle_list_course_competencies` | competencies (off by default) | `core_competency\api::list_course_competencies()`, `list_user_competencies_in_course()` | Tested (automated); on real sites only with no competencies set up |
| `moodle_list_learning_plans` | competencies (off by default) | `core_competency\api::list_user_plans()`, `list_plan_competencies()` | Tested (automated); on real sites only with no plans set up |
| `moodle_list_course_log` | reports (off by default) | Log manager `sql_reader::get_events_select()` | Tested |
| `moodle_list_enrolment_methods` | courseadmin (off by default) | `enrol_get_instances()` | Tested |
| `moodle_list_activity_items` | moreactivities (off by default) | Book chapters, lesson pages (`lesson::load_all_pages()`), feedback items, database fields, glossary entries | Tested: all five kinds |
| `moodle_list_cohorts` | courseadmin (off by default) | `cohort_get_available_cohorts()` | Tested (automated; on real sites with no cohorts set up) |
| `moodle_list_backup_files` | backup (off by default) | File API: the user's private backup area and a course's backup area | Tested |
| `moodle_get_site_summary` | reports (off by default) | Counts from the user, course, category and enrolment tables | Tested |
| `moodle_get_file_text`, office documents | content | The plugin's own reader for `.docx`, `.pptx`, `.odt`, `.odp` (text only) | Tested (automated only), including an unreadable file and an archive that expands to 25 MB |
| `moodle_list_badges` | courseadmin (off by default) | `badges_get_badges()` | Tested (automated; on real sites with no badges set up) |

### Tools that change Moodle

| Tool | Class | Toolset | Moodle API used | Status |
|---|---|---|---|---|
| `moodle_create_course` | W | courses | `create_course()` | Tested (automated only; the test-site teacher cannot create courses) |
| `moodle_update_course` | W | courses | `update_course()` | Tested (automated only) |
| `moodle_delete_course` | S | courses | `can_delete_course()`, `delete_course()` | Tested (automated only) |
| `moodle_create_section` | W | courses | `core_courseformat\formatactions::section()` | Tested |
| `moodle_update_section` | W | courses | Same; moving uses `move_at()` on 5.x and `move_section_to()` on 4.5 | Tested (automated only) |
| `moodle_delete_section` | S | courses | `course_can_delete_section()`, section actions `delete()` | Tested (automated only) |
| `moodle_create_page`, `_url`, `_label`, `_file`, `_folder`, `_assignment`, `_forum` | W | content | `add_moduleinfo()` | Tested; page, assignment and file also on real sites |
| `moodle_update_activity` | W | content | `update_moduleinfo()` for settings and descriptions; cm actions `rename()` and `set_visibility()` otherwise | Tested for the seven types above. Other types: name and visibility only. |
| `moodle_move_activity` | W | content | cm actions `move_before()`/`move_end_section()` on 5.x, `moveto_module()` on 4.5 | Tested (automated only) |
| `moodle_delete_activity` | S | content | cm actions `delete()` on 5.x, `course_delete_module()` on 4.5 | Tested |
| `moodle_enrol_user` | S | users | Manual enrolment plugin `enrol_user()`, `get_assignable_roles()` | Tested (automated only) |
| `moodle_unenrol_user` | S | users | Manual enrolment plugin `unenrol_user()` | Tested (automated only) |
| `moodle_create_group`, `moodle_update_group` | W | users | `groups_create_group()`, `groups_update_group()` | Tested |
| `moodle_delete_group` | S | users | `groups_delete_group()` | Tested (automated only) |
| `moodle_set_group_members` | W | users | `groups_add_member()`, `groups_remove_member()` | Tested |
| `moodle_post_forum_discussion` | S | communication | `forum_user_can_post_discussion()`, `forum_add_discussion()` | Tested, including a course announcement |
| `moodle_reply_forum_post` | S | communication | `forum_user_can_post()`, `forum_add_new_post()` | Tested (automated only) |
| `moodle_send_message` | S | communication | `core_message\api::can_send_message()`, `message_post_message()` | Tested |
| `moodle_run_bulk` | S | bulk | Runs one of the tools above for up to 20 items, each with its own permission check | Tested |
| `moodle_backup_course` | W | backup (off by default) | `backup_controller` in a background task | Tested; the backup file was produced on real sites. Not restored to check its content. |
| `moodle_copy_course` | W | backup (off by default) | `copy_helper::create_copy()`, Moodle's own course copy | Tested: a manager copied a course on real 4.5 and 5.3 sites; 15 activities arrived, no participants |
| `moodle_update_grade` | S | assessment (off by default) | `grade_item::update_final_grade()` | Tested |
| `moodle_grade_assignment_submission` | S | assessment (off by default) | `assign::save_grade()` | Tested, point grades with feedback comments |
| `moodle_create_quiz`, `_book`, `_choice`, `_glossary` | W | moreactivities (off by default) | `add_moduleinfo()` | Tested |
| `moodle_add_quiz_question` | W | moreactivities (off by default) | The question type's `save_question()`, `quiz_add_quiz_question()`, quiz grade calculator | Tested: multichoice, truefalse, shortanswer, essay. A student took the resulting quiz in a browser on 4.5 and 5.3 and Moodle marked it. |
| `moodle_add_book_chapter` | W | moreactivities (off by default) | Direct insert mirroring the Book module's own editing page, then `book_preload_chapters()` and the chapter-created event | Tested |
| `moodle_add_glossary_entry` | W | moreactivities (off by default) | External function `mod_glossary_add_entry` | Tested |
| `moodle_create_lesson`, `_feedback`, `_database`, `_wiki`, `_workshop` | W | moreactivities (off by default) | `add_moduleinfo()` | Tested; created on real sites and opened by a student in a browser |
| `moodle_add_lesson_page` | W | moreactivities (off by default) | `lesson_page::create()`, as the lesson's page form | Tested: content, multichoice, truefalse, shortanswer, essay. On real 4.5 and 5.3 sites a student worked through a lesson in a browser and Moodle graded it 100. Shortanswer and essay pages: automated only. |
| `moodle_add_feedback_question` | W | moreactivities (off by default) | The item type's `set_data()` and `save_item()`, as the item form | Tested: multichoice, text, longtext, number, label. A student filled in and submitted the survey in a browser on both versions. |
| `moodle_add_database_field` | W | moreactivities (off by default) | `data_get_field()`, `insert_field()` | Tested: text, textarea, number, date, url, menu, radiobutton, checkbox, multimenu (radiobutton and multimenu by the same code path as menu and checkbox; not separately asserted) |
| `moodle_add_database_entry` | W | moreactivities (off by default) | External function `mod_data_add_entry` | Tested, including approval, required fields and invalid values; the entry and the entry form were viewed by a student in a browser |
| `moodle_save_wiki_page` | W | moreactivities (off by default) | External functions `mod_wiki_new_page`, `mod_wiki_edit_page` | Tested: new page, replacing a page (history kept), linked pages, individual wikis. Wikis with groups or non-HTML formats are refused. |
| `moodle_add_workshop_criteria` | W | moreactivities (off by default) | The accumulative strategy's `save_edit_strategy_form()` | Tested. Once per workshop, in the setup phase, accumulative grading only. |
| `moodle_switch_workshop_phase` | S | moreactivities (off by default) | `workshop::switch_phase()` | Tested from setup to submission and assessment. A student saw the submission phase in a browser. A complete workshop run (submissions, allocation, assessment, grading, closing) was not carried out. |
| `moodle_create_scorm` | W | moreactivities (off by default) | `scorm_validate_package()`, then `add_moduleinfo()` | Tested with Moodle's sample packages, uploaded and fetched from a link; a student launched the player in a browser. AICC packages not tested. |
| `moodle_create_h5p` | W | moreactivities (off by default) | `add_moduleinfo()`, then `core_h5p\api::create_content_from_pluginfile_url()` to deploy and validate | Tested with Moodle's sample packages, uploaded and fetched from a link; the content rendered for a student in a browser. A package with an invalid or unavailable content type leaves no activity behind. |
| `moodle_create_imscp` | W | moreactivities (off by default) | `add_moduleinfo()`; the parsed table of contents is checked afterwards | Tested (automated only) with Moodle's sample package |
| `moodle_remove_quiz_question` | S | moreactivities (off by default) | `mod_quiz\structure::remove_slot()`, quiz grade calculator | Tested |
| `moodle_add_quiz_question`, type `numerical` | W | moreactivities (off by default) | The numerical question type's `save_question()` | Tested; Moodle's question engine marked answers inside and outside the tolerance |
| `moodle_allocate_workshop_reviews` | W | moreactivities (off by default) | `workshop::add_allocation()`; the random, even spread is the plugin's own | Tested (automated only): 5 submissions, 3 reviewers each, nobody their own, everyone equally many |
| `moodle_calculate_workshop_grades` | S | moreactivities (off by default) | `aggregate_submission_grades()`, the evaluator's `update_grading_grades()`, `aggregate_grading_grades()` | Tested (automated only), in a complete workshop run that ended with the grades in the gradebook |
| `moodle_create_grouping`, `moodle_set_grouping_groups` | W | courseadmin (off by default) | `groups_create_grouping()`, `groups_assign_grouping()`, `groups_unassign_grouping()` | Tested |
| `moodle_delete_grouping` | S | courseadmin (off by default) | `groups_delete_grouping()` | Tested |
| `moodle_create_calendar_event`, `moodle_update_calendar_event` | W | courseadmin (off by default) | `calendar_add_event_allowed()`, `calendar_edit_event_allowed()`, `calendar_event::create()` and `update()` | Tested: course, group and personal events |
| `moodle_delete_calendar_event` | S | courseadmin (off by default) | `calendar_delete_event_allowed()`, `calendar_event::delete()` | Tested |
| `moodle_add_self_enrolment` | S | courseadmin (off by default) | The self-enrolment plugin's `can_add_instance()` and `add_instance()` | Tested; a new user then enrolled with the key through Moodle's own code |
| `moodle_set_enrolment_method_status` | S | courseadmin (off by default) | The enrolment plugin's `can_hide_show_instance()` and `update_status()` | Tested |
| `moodle_award_badge` | S | courseadmin (off by default) | Moodle's manual award function, then `badges_award_handle_manual_criteria_review()` | Tested (automated only; the real sites had no badges) |
| `moodle_create_grade_category`, `moodle_create_grade_item` | W | assessment (off by default) | `grade_category::insert()`, `grade_item::insert()` | Tested |
| `moodle_update_course`, argument `format` | W | courses | `update_course()` | Tested: topics and weeks |
| `moodle_create_file`, argument `file_url` | W | content | As for packages: Moodle's HTTP client, then the File API | Tested (automated only), when the administrator allows fetching from links |
| `moodle_restore_course` | S | backup (off by default) | `restore_controller` in a background task, into a new hidden course | Tested: a manager restored a backup on real 4.5 and 5.3 sites and all 27 activities arrived |
| `moodle_add_course_competency` | W | competencies (off by default) | `core_competency\api::add_competency_to_course()` | Tested (automated only) |
| `moodle_remove_course_competency`, `moodle_rate_course_competency` | S | competencies (off by default) | `api::remove_competency_from_course()`, `api::grade_competency_in_course()` | Tested (automated only) |
| `moodle_delete_activity_item` | S | moreactivities (off by default) | Book: the steps of the module's own delete page; lesson: `lesson_page::delete()`; feedback: `feedback_delete_item()`; database: the field's `delete_field()`; glossary: external function `mod_glossary_delete_entry` | Tested: all five kinds; book chapter on real sites |
| `moodle_update_book_chapter` | W | moreactivities (off by default) | The steps of the Book module's own chapter editing page, with its event | Tested |
| `moodle_add_quiz_question`, type `match` | W | moreactivities (off by default) | The matching question type's `save_question()` | Tested; Moodle's question engine marked a response |
| `moodle_add_cohort_enrolment` | S | courseadmin (off by default) | The cohort sync plugin's `can_add_instance()` and `add_instance()`; `cohort_can_view_cohort()` | Tested (automated only): members enrolled, a later member enrolled by Moodle's own sync |
| `moodle_create_learning_plan` | W | competencies (off by default) | `core_competency\api::create_plan()`, `add_competency_to_plan()` | Tested |
| `moodle_restore_course` with `backup_file_id` | S | backup (off by default) | As before, from a backup file already in Moodle | Tested: restored on real 4.5 and 5.3 sites with all 27 activities |
| `moodle_create_course` and `moodle_update_course`, format `social` | W | courses | `create_course()`, `update_course()` | Tested where the site has the format enabled; refused where it is disabled |
| `moodle_create_user` | S | useradmin (off by default) | External function `core_user_create_users` with a generated, emailed password | Tested |
| `moodle_update_user` | S | useradmin (off by default) | Moodle's user update function; sessions ended on suspension | Tested |
| `moodle_assign_role`, `moodle_unassign_role` | S | useradmin (off by default) | `get_assignable_roles()`, `role_assign()`, `role_unassign()` | Tested |

Notes on the write tools:

- `update_moduleinfo()` expects Moodle's complete settings form. For each supported type the plugin fills in what the
  form would have sent unchanged; this is the "only route the Moodle UI itself uses" case from the brief, and each type
  has a test proving untouched settings survive.
- Rich text from an assistant (Markdown, HTML or plain) is converted to HTML and purified before it is stored.
- Files arrive base64 encoded. Limits: size, allowed extensions, content sniffing, antivirus scan, unique plain names.
- Two places have no Moodle function to call, so the plugin does what Moodle's own page does, with a test on each
  supported version: saving a question (through the question type class, as the question form does) and adding a book
  chapter (the Book module inserts the record itself).
- Quiz, book, choice, glossary, lesson, feedback, database, wiki, workshop, H5P and SCORM activities can be created,
  filled as listed above, renamed, hidden, moved and deleted. Their settings cannot be edited afterwards through the
  tools, because the plugin does not reproduce their full settings forms, and the content added to them (pages,
  questions, fields, criteria, packages) cannot be changed or removed through the tools.
- H5P and SCORM packages are usually too large to send inside a request (the upload limit is 512 KB by default). An
  administrator can allow packages to be fetched from an https link instead (off by default, 20 MB limit). The
  download goes through Moodle's HTTP client, which refuses the hosts and ports blocked in the site's HTTP security
  settings; redirects are not followed.
- H5P content types are installed only when the caller holds Moodle's permission for that (managers by default), as
  in Moodle itself. A teacher can add a package whose content types are already on the site.
- Assignment grading is refused for anonymous marking, marking workflows, scales and advanced grading (rubrics,
  marking guides), rather than doing something approximately right.
- Bulk changes are limited to the tools for creating and updating sections and activities, 20 items at a time
  (setting), previewed as a whole, with each item checked and reported separately. Items already done are not rolled
  back when a later item fails.
- User accounts: a new account gets a password that Moodle generates and emails to the user; it never passes through
  the assistant. Passwords, usernames and sign-in methods cannot be changed. Site administrators, the guest account
  and the caller's own account cannot be changed.
- Roles: only roles Moodle lets the caller assign in that course, only for people already in the course, and only role
  assignments made by hand can be taken away.
- Restore: only a backup the same user made with `moodle_backup_course`, into a new hidden course, without people.
- Not available, and why:
  - **Writing H5P or SCORM content.** These are made with authoring tools; the plugin places existing packages.
  - **Reading PDF, spreadsheets and older Office formats.** Word, PowerPoint and OpenDocument text is read; Moodle
    has no text extraction for the rest.
  - **Editing content after it was added**, beyond what is listed: book chapters can be changed and wiki pages
    rewritten; book chapters, lesson pages, feedback questions, database fields, glossary entries and quiz questions
    can be removed. Lesson pages, feedback questions, database fields, workshop criteria and question text cannot be
    changed in place, and the settings of the "more activity types" cannot be edited. Each needs the module's own full
    form reproduced; not done.
  - **Question bank management** outside a quiz; random questions; question types beyond the five listed.
  - **Branching and clusters in lessons; file, picture and location fields and custom templates in databases.**
  - **Workshops that use groups, other grading strategies than accumulative, or other evaluation methods.**
  - **Capability overrides and role definitions.** Deliberately left out: they change what everyone can do.
  - **Deleting user accounts, changing passwords, bulk user upload.** Deliberately left out.
  - **Enrolment methods other than manual, self and cohort sync** (guest access, payment and others): listing and
    switching on and off only.
  - **Creating badges and their criteria** (awarding existing ones is available); **certificates** (not part of
    Moodle itself); **creating competencies and frameworks** (linking, rating and learning plans are available).
  - **Detailed site-wide reports and analytics** (a summary of site figures is available); **restoring backup files
    that are not yet in Moodle** (there is no way to upload one); **course formats other than topics, weeks and
    social.**

## Third-party plugins

Any installed plugin can offer tools once an administrator approves it in the AI Plugin and Tool Manager, through one
of two routes. Only combinations that were actually tested are listed as tested.

| Route | Status |
|---|---|
| Web service functions (`db/services.php`) of any plugin | Implemented. Parameters and return values are converted to tool schemas; the function is called as the current user, the way Moodle's web service servers call it. |
| Adapters (a class in the plugin's `aiintegration` namespace, in the plugin itself or a separate one) | Implemented, with a public, versioned API and a [developer guide](adapter-guide.md). |
| Plugins with neither | Listed as "Requires an adapter". |

| Plugin | Route | Moodle | What was tested |
|---|---|---|---|
| Attendance (`mod_attendance`, third-party) | Web service functions | 4.5 and 5.3, real sites | Review and approval in the admin screens; `add_attendance`, `add_session` (with confirmation required by the administrator), `get_sessions`, an error case. Other functions not exercised. |
| Forum (`mod_forum`, ships with Moodle) | Web service functions | 4.5 and 5.3, automated | `get_forums_by_courses`, `add_discussion`, permission refusal, argument validation. |
| Attendance (`mod_attendance`, third-party) | Adapter `local_aiattendance`, in this repository under `examples/` | 4.5 and 5.3, automated against the real plugin and on real sites | Listing sessions, reading a register, taking and changing attendance with confirmation; recorded as taken by the caller; gradebook updated; refusals for other groups' sessions, people not on the register, unknown statuses and missing permission. |
| Course notes example (`local_aiexample`, in this repository) | Adapter | 4.5 and 5.3, automated and real sites | All three tools, as teacher, student and outsider. |

No other third-party plugin has been tested. The plugins named in the project brief (Custom Certificate, BigBlueButton,
Zoom, Scheduler, Questionnaire and so on) are expected to work through the web service route to the extent that they
declare external functions, but that is untested.

Limits of the web service route: the preview of a change can only restate the call, because an external function
cannot be asked what it would do; functions that do not require login or are deprecated are never offered; file
uploads through external functions are not supported.

Known gaps in these tools:

- `moodle_list_course_participants` has no name search and lists active enrolments only.
- `moodle_list_calendar_events` is capped by a limit instead of being paginated.
- Course completion criteria details are not returned, only whether the course is complete.
- Group visibility settings introduced in Moodle 4.2 are applied by Moodle's group API but have no dedicated test here.

What the project brief asked for and is **not implemented**: see the list under "Notes on the write tools" above.
