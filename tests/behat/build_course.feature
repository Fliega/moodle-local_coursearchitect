@local @local_coursearchitect @javascript
Feature: Build a course with Course Architect
  In order to set up a course without filling in a form for every activity
  As a teacher
  I need to preview a course structure and add the parts I want

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher  | Tina      | Teacher  |
      | tutor    | Tom       | Tutor    |
      | student  | Stu       | Student  |
    And the following "courses" exist:
      | fullname | shortname | numsections | enablecompletion |
      | Biology  | BIO       | 1           | 1                |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | BIO    | editingteacher |
      | tutor   | BIO    | teacher        |
      | student | BIO    | student        |

  Scenario: The button is there only for editing teachers in edit mode
    Given I log in as "teacher"
    When I am on "Biology" course homepage
    Then "Course Architect" "button" should not exist
    And I turn editing mode on
    And I press "Course Architect"
    And "Scaffold Selected into Course" "button" should not be visible
    And I click on "Close drawer" "button" in the ".lca-header" "css_element"
    And ".lca-drawer" "css_element" should not be visible
    And I log out
    And I log in as "student"
    And I am on "Biology" course homepage
    And "Course Architect" "button" should not exist
    And ".lca-drawer" "css_element" should not exist

  @accessibility
  Scenario: Add a course pattern and undo it
    Given I log in as "teacher"
    And I am on "Biology" course homepage with editing mode on
    And I press "Course Architect"
    And I click on "Flipped classroom" "radio"
    And I set the field "Number of weeks or units" to "2"
    And I press "Preview pattern"
    Then I should see "Scaffold Preview & Selection"
    And I should see "sections: 2, activities: 8, rubrics: 2, questions: 0" in the ".lca-counts" "css_element"
    And the ".lca-drawer" "css_element" should meet accessibility standards
    And I press "Deselect all"
    And the "Scaffold Selected into Course" "button" should be disabled
    And I press "Select all"
    And I press "Scaffold Selected into Course"
    And I should see "Added to the course - sections: 1, activities: 8, rubrics: 2, questions: 0" in the ".lca-drawer" "css_element"
    And I should see "Hidden from students"
    And I click on "Undo" "button" in the ".lca-drawer" "css_element"
    And I click on "Undo" "button" in the "Undo" "dialogue"
    And I should see "Removed - sections: 1, activities: 8, questions: 0" in the ".lca-drawer" "css_element"
    And "Undo" "button" should not exist

  Scenario: Add only some items of an outline and show them to students
    Given I log in as "teacher"
    And I am on "Biology" course homepage with editing mode on
    And I press "Course Architect"
    And I click on "Text outline or JSON blueprint" "text" in the ".lca-drawer" "css_element"
    And I set the field "Outline" to multiline:
      """
      # Week 1: Cells
      - Page: Why n<30 is small
      - Assignment: Microscope report
      - Forum: Questions
      """
    When I press "Preview outline"
    And I click on "[data-item='0-2']" "css_element" in the ".lca-tree" "css_element"
    And I set the field "Hide new content from students until I show it" to "0"
    And I press "Scaffold Selected into Course"
    Then I should see "activities: 2, rubrics: 1" in the ".lca-drawer" "css_element"
    And I log out
    And I log in as "student"
    And I am on "Biology" course homepage
    And I should see "Microscope report"
    And I should see "is small"
    And I should not see "Questions"

  Scenario: Import a blueprint with questions that students cannot answer yet
    Given I log in as "teacher"
    And I am on "Biology" course homepage with editing mode on
    And I press "Course Architect"
    And I click on "Text outline or JSON blueprint" "text" in the ".lca-drawer" "css_element"
    And I set the field "Outline" to multiline:
      """
      {"format": "local_coursearchitect", "version": 1, "name": "Cells", "sections": [{"name": "Cells", "activities": [
      {"type": "quiz", "name": "Cell quiz", "questions": [{"type": "multichoice", "text": "Where is DNA?", "bloom": "Remember",
      "answers": [{"text": "Nucleus", "correct": true}, {"text": "Wall", "correct": false}]}]}]}]}
      """
    When I press "Preview outline"
    Then I should see "Where is DNA?" in the ".lca-tree" "css_element"
    And I should see "Add the questions to their quiz"
    And I press "Scaffold Selected into Course"
    And I should see "activities: 1, rubrics: 0, questions: 1" in the ".lca-drawer" "css_element"
    And I am on the "Cell quiz" "mod_quiz > Edit" page
    And I should see "Where is DNA?"

  Scenario: Save a blueprint, load it again and delete it
    Given I log in as "teacher"
    And I am on "Biology" course homepage with editing mode on
    And I press "Course Architect"
    And I click on "Compliance training" "radio"
    And I press "Preview pattern"
    And I click on "Save as a blueprint" "text" in the ".lca-drawer" "css_element"
    And I set the field "Name of the blueprint" to "Safety <b>2027</b>"
    When I press "Save blueprint"
    Then I should see "Blueprint saved"
    And I click on "Saved blueprints" "text" in the ".lca-drawer" "css_element"
    And I should see "Safety" in the ".lca-library" "css_element"
    And I click on "Preview" "button" in the ".lca-library" "css_element"
    And I should see "sections: 4" in the ".lca-counts" "css_element"
    And I click on "Delete" "button" in the ".lca-library" "css_element"
    And I click on "Delete" "button" in the "Delete blueprint" "dialogue"
    And I should see "There are no saved blueprints yet."

  Scenario: An existing course becomes a blueprint
    Given the following "activities" exist:
      | activity | course | section | name       |
      | page     | BIO    | 1       | Cell guide |
      | forum    | BIO    | 1       | Cell forum |
    And I log in as "teacher"
    And I am on "Biology" course homepage with editing mode on
    And I press "Course Architect"
    And I click on "Use this course as a blueprint" "text" in the ".lca-drawer" "css_element"
    When I press "Preview this course"
    Then "input[value='Cell guide']" "css_element" should exist in the ".lca-tree" "css_element"
    And "input[value='Cell forum']" "css_element" should exist in the ".lca-tree" "css_element"
    And I should see "sections: 1, activities: 2" in the ".lca-counts" "css_element"

  Scenario: Mistakes are explained
    Given I log in as "teacher"
    And I am on "Biology" course homepage with editing mode on
    And I press "Course Architect"
    When I press "Preview pattern"
    Then I should see "Choose a course pattern first."
    And I click on "Moodle AI Draft" "button" in the ".lca-tabs" "css_element"
    And I should see "No AI provider for text generation is set up on this site."
