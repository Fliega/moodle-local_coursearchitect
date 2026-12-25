# Listing for the Moodle plugins directory

## Name

Course Architect: course templates, rubrics and audit

## Short summary

Course templates and course checks for Moodle 4.5 to 5.3: teachers preview a whole course structure, add sections, assignments with rubrics and quizzes in one step, and find gaps in accessibility, grading and workload.

## Description

A new semester course often starts with an empty page and dozens of forms: one for every page, assignment, forum and quiz. Whether the result is accessible and the workload is fair is usually noticed when students complain. Course Architect helps at both points, on the course page itself.

### Plan first, then add

In editing mode, a button opens a panel beside the course. The teacher starts from one of four patterns (flipped classroom, science and engineering lab, case study seminar, compliance training), from a simple text outline, or from a saved plan. An existing course can also be exported as a plan, without student data.

The preview lists every section, activity, rubric and question. The teacher

- ticks what should be created and changes titles
- decides whether content goes into a new or an existing section
- keeps new content hidden from students, which is the default

The selected items are created together. If one fails, none is added. The last addition can be undone for 24 hours, unless students have already worked with it.

Everything created is standard Moodle content and stays if the plugin is uninstalled. Questions arrive as drafts, so a teacher has to approve them before students can answer them.

### Check a course

The Health Audit reads the course and changes nothing. It reports:

- missing alternative texts, skipped heading levels, unclear link texts and tables without headers
- assignments without a rubric or marking guide, and activities without completion conditions
- an estimate of reading and working time for each section, with a mark where it is high

Each finding links to the form where it can be corrected. The audit also works well for courses that were built without this plugin.

### Share plans in a faculty

Plans can be saved for yourself, shared in a course category or offered to the whole site, for example as a common structure for all laboratory courses. They can also be moved between Moodle sites as JSON files.

### Roles

Editing teachers and managers can add content and use AI drafts. Non-editing teachers can only view the audit. Course creators and managers can share plans. The usual Moodle rights still apply: a person who may not add quizzes gets the other items and a note. Students see no part of the plugin.

### Setting it up

1. Install the plugin. It needs no other plugin.
2. Review the settings under Site administration > Plugins > Local plugins > Course Architect, for example the reading speed and the minutes for each activity type.
3. Open a course, switch editing mode on and choose Course Architect.

### Privacy

The plugin stores saved plans with their author and a log of what teachers added, with time and item numbers. It stores nothing about students. Log entries are deleted after one year by default. The Privacy API covers both: they can be exported, and private plans and log entries can be deleted. Shared plans stay for the institution, but lose the name of the author.

### AI drafts, if you want them

Patterns, outlines and the audit work without AI. If an administrator has set up a provider under Site administration > AI, teachers can paste a syllabus and receive a draft, which goes through the same preview. The pasted text and the section titles are sent to that provider, after the teacher has accepted the AI policy. The plugin adds no names. Drafts can contain errors, and their quality depends on the model. The function can be switched off.

### Limits to know about

- Plans contain pages, assignments, quizzes, forums and questions. Files, images and other activity types are not included.
- The audit cannot check uploaded files, videos or the theme, and it does not replace a test with assistive technology.
- Working time is an estimate from word counts and fixed values.
- Add very large plans in parts, because several hundred activities can take minutes.
- Course formats with a single activity and the Moodle App are not supported.

## Tags

course template, course design, rubric, accessibility check, course audit, student workload, syllabus, instructional design

## Links

- Source code: https://github.com/Fliega/moodle-local_coursearchitect
- Documentation: https://github.com/Fliega/moodle-local_coursearchitect#readme
- Issue tracker: https://github.com/Fliega/moodle-local_coursearchitect/issues
