<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Course Architect. A typed outline with two weeks becomes a preview with sections, pages, a quiz, an assignment and a forum. One is not ticked. Until the button is pressed, nothing is written."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-local_coursearchitect/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/reference.md#blueprint-format"><img src="docs/images/button-format.svg" width="156" alt="Blueprint format"></a>
</p>

The plan of a semester fits on one page. The forms to enter it in Moodle do not: one for each page, quiz and forum. Course Architect takes
the plan as it is and shows the course it would make. You untick, rename, and add the rest with one button.

![The preview beside a course: each section and activity has a tick box, a title that can be changed, and a place to go](docs/screenshots/blueprint-builder.png)

<table>
<tr>
<td width="50%" valign="top"><b>Starting points</b><br>A text or Markdown outline, one of four course patterns, a saved blueprint, the export of another course, or a syllabus drafted by AI.</td>
<td width="50%" valign="top"><b>What you get</b><br>Normal sections, pages, assignments with rubrics, quizzes and forums. They stay when the plugin is removed. New content is hidden from students at first.</td>
</tr>
</table>

If one item cannot be created, none is, and the course stays as it was.

<details>
<summary><b>I pressed the button too early.</b> The last addition can be undone for 24 hours</summary>

<br>

Whatever you or others changed since then is kept, for example a quiz with own questions. If students have already worked with one
of the unchanged items, nothing is removed.

</details>

<details>
<summary><b>How long does it take?</b> 70 activities take about 5 seconds, 400 take minutes</summary>

<br>

| Blueprint (test server) | Add | Undo |
|---|---|---|
| a semester with 70 activities | 4.7 seconds | 9.3 seconds |
| 400 activities with 600 questions, the maximum | 5.5 minutes | 75 seconds |

The time grows faster than the number of activities, and a web server may stop before several hundred are done. Add large
blueprints in parts.

</details>

<details>
<summary><b>Do I need AI?</b> No. Drafts from a syllabus are extra</summary>

<br>

They use the provider set up in Moodle, and only after you have accepted its policy. The text you enter and the titles of the
sections are sent, no names and no data from the course. Drafts contain errors. Questions arrive as drafts in the question bank,
and Moodle does not start a quiz with drafts in it, so nobody answers one that you have not read.

</details>

<details>
<summary><b>And a course that exists already?</b> The health audit reads it and changes nothing</summary>

<br>

It lists missing alternative texts, skipped headings, links called "click here", assignments without a rubric, activities without a
completion condition, and weeks with too much work. The workload is an estimate from word counts and fixed values.

</details>

<details>
<summary><b>What does not come along</b>: files, images, and existing questions of an exported course</summary>

<br>

Blueprints hold text only, and pages, assignments, quizzes, forums and questions as types.
[All limits](docs/reference.md#known-limitations)

</details>

**Install** (Moodle 4.5 to 5.3): upload the [ZIP](https://github.com/Fliega/moodle-local_coursearchitect/releases) under *Site
administration > Plugins > Install plugins*, or copy it to `local/coursearchitect` (`public/local/coursearchitect` from 5.1 on). Then
open a course, turn editing on and press *Course Architect*.

## Quality

<details>
<summary>106 unit tests, and a blueprint with 400 activities added and undone. Commercial AI providers were not tried.</summary>

<br>

| What | How much (version 1.0.3; the rows marked * were measured with 1.0.2) |
|---|---|
| Unit tests | 106 tests with 436 checks, Moodle 4.5 and 5.3, each on PostgreSQL and MariaDB |
| Browser tests | 14 scenarios with 224 steps in Chrome on Moodle 4.5 and 5.3, with accessibility checks |
| JavaScript | 22 tests of the scripts of the page with Node, among them slow, silent and refusing servers |
| Realistic trial * | a course with 300 students and a semester of 70 activities |
| Largest blueprint * | 400 activities with 600 questions |
| At the same time * | three blueprints added to one course at the same moment, all complete |
| AI drafts * | outline and one section with a local model (Qwen 2.5, 7B), 17 and 25 seconds |

The figures do not replace a trial on your own site. The [test plan](docs/TEST_PLAN.md) describes how to repeat the tests.

</details>

---

[Reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | GPL v3 or later, by [Fliega](http://fliega.com), no warranty
