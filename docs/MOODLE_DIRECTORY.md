# Listing for the Moodle Marketplace

## Name

Course Architect: course templates, rubrics and audit

## Short summary

Build a Moodle course from a text outline, template or syllabus: preview sections, pages, assignments with rubrics, quizzes and forums, then add them in one step. Also checks courses for accessibility and workload. Moodle 4.5 to 5.3.

## Description

Week 1: Cells

- Page: Parts of a cell
- Assignment: Microscope report
- Quiz: Cell quiz
- Forum: Questions about cells

You probably have a plan like this for your next course, in a document or on paper. Moodle wants a form for every line of it.

Course Architect reads the plan instead. It is a tool for teachers and course designers, on the course page itself. Paste the outline, and you see the sections and activities it would make. Change a title, untick the forum, choose whether the week becomes a new section or goes into one you have. Then add everything with one button.

**What you have after the button**

For these five lines: a section, a page with headings to fill in, an assignment, a quiz still without questions and the forum, if you kept it. If you wish, the assignment starts with a simple rubric. Students see nothing yet, because new content is hidden until you show it.

These are ordinary Moodle activities. They stay if you remove the plugin one day. If one of them cannot be created, none is, so you never have half a course.

**Too early?**

You can undo your last addition for 24 hours. What somebody has changed in the meantime is kept. If students have already worked with one of the other items, nothing is removed.

**Other ways to start**

There are four patterns: flipped classroom, science lab, case study seminar and compliance training. You can also save a plan and share it with your department, or export the structure of a course and use it in another one, even on another Moodle site. Student data is never part of it.

If your site has an AI provider, it can draft a plan from your syllabus. You do not need this for anything else. The draft goes through the same preview. Its questions arrive as drafts, and Moodle does not start a quiz with them until you have read them and set them to ready.

**For a course you already have**

The health audit looks for pictures without a description, headings in the wrong order, links that only say "click here", assignments without a rubric and activities without a completion condition. It also estimates how many hours each week takes. That is a rough figure from word counts and fixed minutes, such as 30 for a quiz. The audit changes nothing; each finding has a link to the form where you can.

**How big may the plan be?**

On my test server, a semester with 70 activities took about 5 seconds. The largest plan, 400 activities with 600 questions, took more than five minutes, and a web server may stop before that. Add such plans in parts.

**What does not fit into a plan**

Files and pictures, and activities other than pages, assignments, quizzes and forums. When you export a course, its existing questions stay behind. The tool is not available in the Moodle app or in courses with a single activity. I tried the AI drafts only with a local model, not with a commercial provider.

**Where is the button?**

Install the plugin, open a course, turn editing on and choose Course Architect. Editing teachers and managers have it at once, other teachers can only read the audit. There is nothing else to install. It works with all course formats that have sections. If you use the format Pathway Map (format_pathway), new activities always get a completion condition, because that format shows only such activities.

**What it keeps, and what it sends**

It stores your saved plans and a log of who added what and when; the log is deleted after a year. The Privacy API covers both. About students it stores nothing. Text leaves your site only for an AI draft: what you typed and the titles of the sections go to the provider your site has chosen, after you accepted its policy.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Course Architect. A typed outline with two weeks becomes a preview with sections, pages, a quiz, an assignment and a forum. One is not ticked. Until the button is pressed, nothing is written.
2. Course Architect beside a course: a preview of weeks, pages, assignments and quizzes. Each one can be renamed, moved to a section or left out before it is added.
3. A drafted week about DNA replication with a page, an assignment with rubric and three questions, waiting for the teacher to accept or reject each part.
4. The course health audit: 5 errors and 89 warnings, such as images without alternative text, each with a link to fix it.

## Tags

course template, course design, rubric, accessibility check, course audit, student workload, syllabus, instructional design

## Links

- Source code: https://github.com/Fliega/moodle-local_coursearchitect
- Documentation: https://github.com/Fliega/moodle-local_coursearchitect#readme
- Issue tracker: https://github.com/Fliega/moodle-local_coursearchitect/issues
