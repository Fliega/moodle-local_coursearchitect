# Course Architect for Moodle

A local plugin that helps teachers build and check a course in editing mode. A course pattern, a text outline, a saved
blueprint or a syllabus becomes a preview, and the selected parts are added as normal Moodle sections and activities.

[![CI](https://github.com/Fliega/moodle-local_coursearchitect/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-local_coursearchitect/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-local_coursearchitect?include_prereleases&label=release)](https://github.com/Fliega/moodle-local_coursearchitect/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) ·
[Blueprint format](#blueprint-format) · [Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Course page in editing mode with the Course Architect drawer and the preview of a course pattern](docs/screenshots/blueprint-builder.png)

## Overview

Setting up a course means filling in one form per activity. Course Architect shows the whole structure first. Nothing is
written to the course until the teacher has selected the parts and pressed the button, and the last addition can be
undone.

Everything it creates is standard Moodle content: sections, pages, assignments with rubrics, quizzes, forums and
question bank entries. The content stays when the plugin is uninstalled. Students do not see the plugin, and no scripts
are loaded for them.

The blueprint builder and the health audit work without AI. AI drafts are an addition for sites that have set up a
provider in the AI subsystem of Moodle.

## Features

### Blueprint builder

- Four patterns: flipped classroom, science and engineering lab, case study seminar, compliance training
- Text or Markdown outlines, for example `Week 1: Cells` followed by `- Page: Parts of a cell`
- Import and export of blueprints as JSON files, and export of an existing course without student data
- Saved blueprints for the teacher, or shared in a course category or on the whole site

### Preview

- Checkbox for each section, activity, rubric and question, and editable titles
- For each section, a choice between a new section and an existing one. Texts that teachers have written there are kept
- New content is hidden from students by default
- All items are created in one transaction: if one of them fails, the course stays as it was
- Undo of the last own addition for 24 hours. Items that were changed since, or got own questions, exceptions or access
  restrictions, are kept, and nothing is removed if students have already worked with one of the unchanged items

### AI drafts

- Drafts sections, lesson pages, assignments with a rubric, quizzes, forums and questions from a syllabus
- First the outline, then one request for each section. A section that failed can be requested again
- Uses only the provider that is set up in Moodle, and only after the teacher has accepted the AI policy of the site

### Questions

Questions from drafts and blueprints are saved as drafts in the category "Course Architect Drafts - Review Required",
with the level of Bloom's taxonomy as a tag. Moodle does not start a quiz that contains drafts, so students cannot
answer a question before a teacher has set it to "Ready".

### Health audit

- **Accessibility:** missing alternative texts, skipped heading levels, empty headings and links, link texts such as
  "click here", tables without header cells
- **Grading and completion:** assignments without a rubric or marking guide, grades outside of grade categories,
  activities without completion conditions
- **Workload:** reading time and time for activities per section, with a mark for sections above a limit
- Links from each finding to the form where it can be corrected

The audit is available in the drawer and as a page in the course navigation. It reads the course and changes nothing.

## Screenshots

| | |
| --- | --- |
| ![Preview of an AI draft with a rubric and questions](docs/screenshots/ai-draft.png) | ![Report of the health audit](docs/screenshots/health-audit.png) |

## Compatibility

| | |
| --- | --- |
| Component | `local_coursearchitect` |
| Install path | `local/coursearchitect` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested), MySQL |
| Course formats | All formats with sections, see [Course formats](#course-formats) |
| Release | 1.0.2 (stable) |
| Dependencies | None. Optional: a provider for the AI action "Generate text" |

### Course formats

Course Architect works with the sections and activities of Moodle and not with the page of a format, so it can be used in
every format that has sections and uses the course editor of Moodle in editing mode. It has been tested with custom
sections, weekly sections, the social format (from Moodle 5.0) and
[Pathway Map](https://github.com/Fliega/moodle-format_pathway). A course with a single activity has no sections to fill,
so the button is not shown there.

Pathway Map shows students only activities with completion tracking. In these courses every new activity gets a
completion condition, also if the blueprint has none, the drawer warns if completion tracking is switched off for the
course, and the health audit lists the items that students do not see on their path. Descriptions of sections are not
part of the path.

## Quality

Figures of version 1.0.2 on Moodle 5.3:

| What | How much |
| --- | --- |
| Unit tests | 97 tests with 421 checks, on PostgreSQL and MariaDB, and on Moodle 4.5 |
| Browser tests | 10 scenarios with 148 steps in Chrome |
| Trial with realistic data | A course with 300 students; blueprint of a semester with 70 activities added in 4.7 seconds and undone in 9.3 seconds |
| Largest blueprint | 400 activities with 600 questions, added in 5.5 minutes and undone in 75 seconds |
| Simultaneous use | Three blueprints added to one course at the same moment, all complete |
| AI drafts | Outline and one section with a local model (Qwen 2.5, 7B), 17 and 25 seconds |

The time for a blueprint grows faster than the number of activities, because Moodle does more work for each new activity
in a full course. Commercial AI providers were not tried. The figures do not replace a trial on your own site. The
[test plan](docs/TEST_PLAN.md) describes how to repeat the tests.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-local_coursearchitect/releases) and
   upload it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to
   `local/coursearchitect` (`public/local/coursearchitect` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. Check the settings under *Site administration > Plugins > Local plugins > Course Architect*.
4. Open a course, switch editing mode on and press *Course Architect*.

For AI drafts, set up a provider under *Site administration > General > AI* and enable the action "Generate text".

## Configuration

| Setting | Default | Purpose |
| --- | --- | --- |
| Enable Course Architect | On | Button on course pages and health audit |
| Undo is possible for (hours) | 24 | 0 switches undo off |
| Keep operations for (days) | 365 | Older log entries are deleted, 0 keeps them |
| AI drafts | On | Offers AI drafts when a provider is available |
| Length of a syllabus (characters) | 20000 | Longest text for a draft |
| AI requests per hour | 60 | Limit for each teacher, 0 for no limit |
| Reading speed (words per minute) | 200 | Workload estimate |
| High workload from (minutes) | 480 | Sections above this value are marked |
| Minutes per activity | One line per type | Workload estimate |

## Capabilities

| Capability | Context | Default roles | Purpose |
| --- | --- | --- | --- |
| `local/coursearchitect:use` | Course | Editing teacher, manager | Open the drawer and add content |
| `local/coursearchitect:useai` | Course | Editing teacher, manager | Use AI drafts |
| `local/coursearchitect:audit` | Course | Teacher, editing teacher, manager | View the health audit |
| `local/coursearchitect:shareblueprint` | Course category | Course creator, manager | Share blueprints |

The capabilities of Moodle apply as well. A teacher who may not add forums or questions gets the other items and a note.

## Blueprint format

```json
{
  "format": "local_coursearchitect",
  "version": 1,
  "name": "Cell biology",
  "sections": [
    {
      "name": "Week 1: Cells",
      "summary": "<p>Learning outcomes</p>",
      "activities": [
        {"type": "page", "name": "Parts of a cell", "content": "<h2>The nucleus</h2>", "completion": "auto"},
        {"type": "assign", "name": "Microscope report", "grade": 100, "rubric": {
          "name": "Report",
          "criteria": [{"description": "Accuracy", "levels": [
            {"score": 0, "definition": "Many errors"},
            {"score": 3, "definition": "No errors"}
          ]}]
        }},
        {"type": "quiz", "name": "Cell quiz", "questions": [
          {"type": "multichoice", "text": "Where is DNA stored?", "bloom": "Remember", "answers": [
            {"text": "Nucleus", "correct": true},
            {"text": "Cell wall", "correct": false}
          ]}
        ]}
      ]
    }
  ]
}
```

Activity types are `page`, `assign`, `quiz`, `forum` and `questions` (question bank only). Question types are
`multichoice` and `shortanswer`. `completion` is `auto`, `manual` or `none`. A blueprint can have up to 104 sections, 400
activities and 600 questions, and 2 MB. Every blueprint is checked and its HTML is cleaned on the server.

## Web services

The functions serve the drawer through AJAX and need a logged-in session. No external service or token is created. All
names start with `local_coursearchitect_`.

| Function | Purpose |
| --- | --- |
| `prepare_blueprint` | Turns a pattern, an outline, a JSON file or a saved blueprint into a preview |
| `generate_draft` | Drafts the outline or one section with AI |
| `scaffold_items` | Creates the selected items |
| `undo_scaffold` | Removes the last addition of the user |
| `run_audit` | Returns the health audit |
| `export_course` | Returns a course as a blueprint |
| `list_blueprints`, `save_blueprint`, `delete_blueprint` | Manage saved blueprints |

## Security and privacy

- The plugin stores saved blueprints with their author, and a log of additions and AI drafts with the teacher, the time
  and the numbers and ids of the created items. It stores no data of students. The Privacy API exports and deletes both.
- For a draft, the text entered by the teacher and the titles of the sections are sent to the AI provider configured in
  Moodle. The plugin adds no names and no course data. The syllabus is not stored in the log.
- Answers of the AI provider are treated like any other input: checked against the blueprint format, limited in size and
  cleaned.
- Additions, undo, saved and deleted blueprints and AI drafts are logged as events. Report builder has the source
  "Course Architect operations".

## Known limitations

- Files and images are not part of a blueprint. An exported page keeps its text only.
- An export contains the activity types listed above. Other types are named in a note.
- Existing questions of a course are not exported.
- The audit checks texts in the course, not uploaded files, videos or the appearance of the theme. It does not replace a
  test with assistive technology.
- The workload is an estimate from word counts and fixed values per activity type.
- AI drafts can contain errors. Their quality and duration depend on the model. Small local models sometimes leave out
  items or write an answer that cannot be read. The plugin then asks once more, which counts as a second request.
- Moodle creates activities one by one. A semester with 60 to 80 activities took 3 to 6 seconds on a test server, several
  hundred can take minutes and exceed the time limit of the web server. Add large blueprints in parts.
- The drawer is not available in the Moodle App.
- The history for undoing a change is not part of course backups.

## Roadmap

- More activity types in blueprints
- Files in blueprints
- Category reports for the health audit

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Tests: [test plan](docs/TEST_PLAN.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or later](LICENSE).
Provided without warranty; use at your own risk.
