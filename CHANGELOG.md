# Changelog

## 1.0.4 (2027-01-01)

- Every template and stylesheet names its copyright holder and licence, as Moodle asks for. Nothing changes in use.

## 1.0.3 (2027-01-01)

- Another blueprint opened while an AI draft is being written is no longer changed by that draft. The draft ends instead.
- *Try again* for a failed section no longer stops the draft of the other sections. It is drafted after them.
- The health check of a very large course may take as long as the server needs. The page gave up after two minutes.
- When the server cannot be reached or does not answer, the drawer says so and the button works again.
- Messages with the name of an activity such as "Mean & median" are readable. Before, they had "&amp;" in them.
- Texts behind a sign as in "a<b" or "p<0.05" are no longer cut off in names, long titles of an outline, and pages drafted by
  the AI service.
- Two quick clicks on *Undo*, *Delete* or the button for the AI policy no longer open two questions or show an error.

## 1.0.2 (2026-12-26)

- Teachers on a slow connection no longer add everything twice. The button *Scaffold Selected into Course* could be
  pressed again while the page was loading after the first time, and also by changing the selection meanwhile. When the
  answer of the server gets lost, pressing the button again reports what was added instead of adding it once more.
- When the page does not load again after adding, a message says that it has to be reloaded.
- The browser asks before a typed syllabus or outline, or a changed preview, is lost, for example when the session has ended
  and Moodle opens the login page. Whoever stays is told why the button is locked, and to copy the text and reload the page.
- Undo keeps activities to which a teacher has added own questions, exceptions for single students, extensions or access
  restrictions. Before, a quiz with own questions was deleted without a note.
- The notes about too many activities or questions name the whole blueprint, not a section or an activity.
- In narrow browser windows with a visible scroll bar the left edge of the drawer is no longer cut off.
- The select boxes of the drawer have a border and the same size as the other fields on Moodle 4.5.

## 1.0.1 (2026-12-25)

- The health audit page comes back after a login that has expired, without a debugging message.
- The button that closes the drawer has the intended size.

## 1.0.0 (2026-12-25)

First release for Moodle 4.5 to 5.3.

### Added

- Drawer on course pages in editing mode with the tabs Blueprint Builder, Moodle AI Draft and Health Audit
- Four course patterns, a parser for text and Markdown outlines, and import and export of courses as JSON blueprints
- Saved blueprints for the teacher, a course category or the whole site
- Preview with a checkbox for each section, activity, rubric and question, editable titles and a choice of the target
  section
- Creation of sections, pages, assignments with rubrics, quizzes, forums and question bank drafts in one step, and undo
  of the last addition
- Drafts from a syllabus with the AI subsystem of Moodle, with a limit of requests per hour
- Health audit for accessibility, grading, completion and student workload, also as a page for teachers without editing
  rights
- Report builder source, events, privacy provider and a scheduled task that deletes old operations
