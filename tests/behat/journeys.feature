@local @local_coursearchitect @javascript
Feature: Work with Course Architect through a whole term
  In order to rely on what was added to a course
  As a teacher
  I need names, existing content and the work of students to stay as they are

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | mara     | Mara      | O'Brien  |
      | noah     | Noah      | Weiß     |
      | lina     | Lina      | Öztürk   |
    And the following "courses" exist:
      | fullname         | shortname | numsections | enablecompletion |
      | Statistics A & B | STAT      | 0           | 1                |
    And the following "course enrolments" exist:
      | user | course | role           |
      | mara | STAT   | editingteacher |
      | noah | STAT   | editingteacher |
      | lina | STAT   | student        |

  Scenario: Names with comparison signs and ampersands arrive complete in the course
    Given I log in as "mara"
    And I am on "Statistics A & B" course homepage with editing mode on
    And I press "Course Architect"
    And I click on "Text outline or JSON blueprint" "text" in the ".lca-drawer" "css_element"
    And I set the field "Outline" to multiline:
      """
      # Week 1: Mean & median
      - Page: Why a<b matters for sorting
      - Quiz: Reject if p<0.05
      """
    When I press "Preview outline"
    And I press "Scaffold Selected into Course"
    And I should see "sections: 1, activities: 2" in the ".lca-drawer" "css_element"
    And I reload the page
    Then I should see "Week 1: Mean & median" in the "region-main" "region"
    And I should see "Why a< b matters for sorting" in the "region-main" "region"
    And I should see "Reject if p< 0.05" in the "region-main" "region"

  Scenario: Work of a student protects the content, and the message names the activity
    Given I log in as "mara"
    And I am on "Statistics A & B" course homepage with editing mode on
    And I press "Course Architect"
    And I click on "Text outline or JSON blueprint" "text" in the ".lca-drawer" "css_element"
    And I set the field "Outline" to multiline:
      """
      # Week 1
      - Assignment: Mean & median
      """
    And I press "Preview outline"
    And I set the field "Hide new content from students until I show it" to "0"
    And I press "Scaffold Selected into Course"
    And I should see "activities: 1" in the ".lca-drawer" "css_element"
    And the following "mod_assign > submissions" exist:
      | assign        | user | onlinetext   |
      | Mean & median | lina | My own words |
    When I click on "Undo" "button" in the ".lca-drawer" "css_element"
    And I click on "Undo" "button" in the "Undo" "dialogue"
    Then I should see "Students have already worked with" in the ".lca-drawer" "css_element"
    And I should see "Mean & median" in the "[data-region='lca-alert']" "css_element"
    And I should see "Nothing was removed." in the ".lca-drawer" "css_element"
    And I reload the page
    And I should see "Mean & median" in the "region-main" "region"

  Scenario: A colleague cannot undo what somebody else has added
    Given I log in as "mara"
    And I am on "Statistics A & B" course homepage with editing mode on
    And I press "Course Architect"
    And I click on "Case study seminar" "radio"
    And I set the field "Number of weeks or units" to "1"
    And I press "Preview pattern"
    And I press "Scaffold Selected into Course"
    And I should see "Added to the course" in the ".lca-drawer" "css_element"
    And I log out
    When I log in as "noah"
    And I am on "Statistics A & B" course homepage with editing mode on
    And I press "Course Architect"
    Then I should see "Blueprint Builder" in the ".lca-tabs" "css_element"
    And "Undo" "button" should not exist in the ".lca-drawer" "css_element"

  Scenario: New content stays hidden until the teacher shows its section
    Given I log in as "mara"
    And I am on "Statistics A & B" course homepage with editing mode on
    And I press "Course Architect"
    And I click on "Text outline or JSON blueprint" "text" in the ".lca-drawer" "css_element"
    And I set the field "Outline" to multiline:
      """
      # Week 7: Regression
      - Page: Least squares
      """
    And I press "Preview outline"
    And I press "Scaffold Selected into Course"
    And I should see "activities: 1" in the ".lca-drawer" "css_element"
    And I log out
    And I log in as "lina"
    And I am on "Statistics A & B" course homepage
    And I should not see "Least squares"
    And I log out
    And I log in as "mara"
    And I am on "Statistics A & B" course homepage with editing mode on
    When I show section "1"
    And I log out
    And I log in as "lina"
    And I am on "Statistics A & B" course homepage
    Then I should see "Week 7: Regression"
    And I should see "Least squares"
