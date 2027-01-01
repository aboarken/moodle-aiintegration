# Changes

## 0.8.0 (beta)

- New tools, in the "More activity types" toolset: create Lesson, Feedback, Database, Wiki, Workshop, H5P and SCORM
  activities; add lesson pages, feedback questions, database fields and entries, wiki pages and workshop assessment
  criteria; switch a workshop's phase. 80 built-in tools in total.
- H5P and SCORM packages can be fetched from an https link when the administrator allows it (off by default).
- Security fix: files stored on behalf of a user (file and folder resources, and now packages) did not record their
  owner. Moodle treats ownerless files as the site's own; for H5P that would have let a teacher install new H5P
  content types, which Moodle reserves for managers. The owner is now recorded.
- The JSON Schema validator now checks values of object properties that are not named in the schema.

## 0.7.0 (beta)

First release that covers all seven phases of the project plan.

- Personal access tokens and OAuth 2.1 sign-in for AI assistants.
- MCP endpoint over Streamable HTTP (protocol revisions 2026-07-28, 2025-11-25, 2025-06-18, 2025-03-26).
- 66 built-in tools in thirteen toolsets, eight of them enabled by default.
- Preview and confirmation of sensitive changes, optionally approved in Moodle.
- Third-party plugins through their web service functions or through adapters, approved tool by tool.
- Adapter SDK, an example adapter, and a reference adapter for the Attendance activity.
- Dashboard, audit log with CSV export, and administration of all users' tokens.
- Supported on Moodle 4.5 LTS to 5.3.

Upgrading from a development version: toolsets that are new to your site stay switched off until you tick them in the
plugin settings.
