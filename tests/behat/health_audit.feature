@local @local_coursearchitect @javascript
Feature: Check the health of a course
  In order to find barriers and gaps before students do
  As a teacher
  I need a report on accessibility, grading and workload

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
    And the following "activities" exist:
      | activity | course | section | name       | content                                      |
      | page     | BIO    | 1       | Cell guide | <img src="a.png"> <a href="b">Click here</a> |
    And the following "activities" exist:
      | activity | course | section | name          | grade |
      | assign   | BIO    | 1       | Microscope    | 100   |

  @accessibility
  Scenario: A teacher runs the audit in the drawer and follows a link to the problem
    Given I log in as "teacher"
    And I am on "Biology" course homepage with editing mode on
    And I press "Course Architect"
    And I click on "Health Audit" "button" in the ".lca-tabs" "css_element"
    When I press "Run health audit"
    Then I should see "Images without alternative text: 1" in the ".lca-report" "css_element"
    And I should see "Link texts that do not describe the target: Click here" in the ".lca-report" "css_element"
    And I should see "Graded without a rubric or marking guide." in the ".lca-report" "css_element"
    And the ".lca-drawer" "css_element" should meet accessibility standards
    And I click on "Fix it" "link" in the ".lca-finding" "css_element"
    And the field "Name" matches value "Cell guide"

  @accessibility
  Scenario: A teacher without editing rights opens the report page
    Given I log in as "tutor"
    And I am on "Biology" course homepage
    When I navigate to "Course health audit" in current page administration
    Then I should see "Images without alternative text: 1"
    And I should not see "Fix it"
    And the ".lca-report" "css_element" should meet accessibility standards

  Scenario: A student does not find the report
    Given I log in as "student"
    When I am on "Biology" course homepage
    Then I should not see "Course health audit"
