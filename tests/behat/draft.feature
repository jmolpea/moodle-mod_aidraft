@mod @mod_aidraft @javascript @_file_upload
Feature: A participant turns their own analysis into a draft document
  In order to get a formal document out of my analysis without the AI deciding anything for me
  As a participant
  I need to upload my template, explain my decisions, review the draft and accept it

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Tutor    | teacher1@example.com |
      | student1 | Sam       | Student  | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | course | name          | decisionquestions | completion | completionaccepted | closingmessage                     | templatefile                                    | templatesections                                                                                                                                                         | outputsections                                              |
      | aidraft  | C1     | Policy letter | 1                 | 2          | 1                  | Now take your letter to the review. | mod/aidraft/tests/fixtures/template-blank.docx | Country context and main problem*;Reforms selected for the programme*;Reforms considered and left out;Sequence and priorities;Risks and commitment of the Government | Purpose>1;Programme>2;Scope>3;Sequence>4;Risks and request>5 |

  Scenario: Upload the template, explain a decision, ask for a change, accept the draft and see it in the report
    Given I am on the "Policy letter" "aidraft activity" page logged in as student1
    Then I should see "This is an AI assistant. You are responsible for every fact and decision in the document."
    And I should see "Your teacher can see this activity."
    And "template-blank.docx" "link" should exist
    And the "Accept a draft" completion condition of "Policy letter" is displayed as "todo"
    When I upload "mod/aidraft/tests/fixtures/template-filled.docx" file to "Your filled-in template" filemanager
    And I press "Upload and continue"
    # The participant checks what was read before anything is sent to the AI.
    Then I should see "Check what was read from your template"
    And I should see "Aurelia is a fictitious middle-income country"
    And I should see "Reform C: publish the execution of every investment project each quarter."
    And I should see "Empty"
    And I should not see "Describe the situation of the country"
    When I press "These are my sections: continue"
    Then I should see "Explain your decisions"
    And I should see "Why did you choose what you included in your template?"
    # An explanation is required, and it is not judged.
    When I press "Send and write the draft"
    Then I should see "Write an explanation for every question before sending."
    When I set the field "Why did you choose what you included in your template?" to "The framework law unlocks the other two."
    And I press "Send and write the draft"
    Then I should see "Your draft, version 1"
    And I should see "DRAFT"
    And I should see "Reform A: approve a medium-term fiscal framework law covering 4 years."
    And I should see "We consider that the weak execution is caused only by the lack of a medium-term framework."
    # The last section of the template was left empty.
    And I should see "Information still required" in the "[data-section='5']" "css_element"
    And "Download as Word" "link" should exist
    And "Download as PDF" "link" should exist
    # A change request changes what it asks for and nothing else.
    When I press "Apply the change"
    Then I should see "Write what you want to change."
    When I set the field "Ask for a change" to "Shorten section 4."
    And I press "Apply the change"
    Then I should see "Your draft, version 2"
    And I should see "Changed as requested: Shorten section 4." in the "[data-section='4']" "css_element"
    And I should see "Reform A: approve a medium-term fiscal framework law covering 4 years." in the "[data-section='2']" "css_element"
    And I should see "Change requests left: 9 of 10."
    When I click on "Compare version 1 with the current version" "button"
    Then I should see "Changes from Version 1 to Version 2"
    And I should see "(no changes)"
    When I press "Close the comparison"
    # Going back to an earlier version keeps every version.
    And I click on "Go back to version 1" "button"
    Then I should see "Your draft, version 3"
    And I should see "The fiscal framework law comes first" in the "[data-section='4']" "css_element"
    When I press "Accept this draft"
    And I click on "Accept" "button" in the "Accept this draft?" "dialogue"
    Then I should see "Your accepted draft"
    And I should see "Now take your letter to the review."
    And I should not see "Ask for a change"
    And "Download as Word" "link" should exist
    And the "Accept a draft" completion condition of "Policy letter" is displayed as "done"
    # The teacher reads everything in the report.
    When I am on the "Policy letter" "mod_aidraft > Report" page logged in as teacher1
    Then I should see "Sam Student"
    And I should see "Accepted" in the "Sam Student" "table_row"
    And I should see "3" in the "Sam Student" "table_row"
    When I click on "View" "link" in the "Sam Student" "table_row"
    Then I should see "Uploaded template"
    And I should see "template-filled.docx"
    And I should see "The framework law unlocks the other two."
    And I should see "Version 2"
    # Earlier versions are folded; the accepted one is open.
    When I click on "Version 2" "text"
    Then I should see "Shorten section 4."
    And I should see "Version 3"

  Scenario: The activity has no grade
    Given I am on the "Policy letter" "aidraft activity" page logged in as teacher1
    Then I should see "Participants upload their template here and receive a draft."
    And "Report" "link" should exist
    When I am on the "Course 1" "grades > Grader report > View" page
    Then I should not see "Policy letter" in the "region-main" "region"
