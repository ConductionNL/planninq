# task-editing Specification

## Purpose
How a project member creates, quick-adds, edits and deletes a task, and how a task description is written in Markdown. Built by tasks-create-edit-delete (archived 2026-09-29). Extends the flat main spec `openspec/specs/tasks/spec.md` (Task CRUD).

## Requirements

### Requirement: A project member can create a task

The system MUST let a member of a project create a task in that project with a title, and MAY
take a Markdown description, a status and a priority. A new task MUST default to status `open`
and priority `normal`, and MUST record the creator as `reporter`. Tier: MVP (docs/FEATURES.md).

#### Scenario: Create a task from the board header

- **GIVEN** a project member has the board of project "Vergunningen" open at /projects/:id
- **WHEN** they choose "New task", enter the title "Draft the permit letter" and save
- **THEN** the task is stored with status `open`, priority `normal` and the member as reporter
- **AND** its card appears at the bottom of the board's first lane without a page reload

@e2e task-editing::create-a-task-from-the-board-header tests/e2e/task-editing.spec.ts "create from the header, quick add two tasks, rename one"; unit: tests/vitest/taskEditing.spec.js "withTaskDefaults (task 1.1)" (vitest)

#### Scenario: A non-member cannot create a task

- **GIVEN** a user who is not a member of project "Vergunningen"
- **WHEN** they POST a task for that project to the OpenRegister objects API
- **THEN** the request is refused with 403 and no task is stored

@e2e exclude needs a second, non-member account the CI e2e run does not have; covered by tests/unit/Listener/ProjectMemberAccessListenerTest.php::testCreateByNonMemberIsRefused on the real listener

### Requirement: A project member can quick-add a task in a board lane

The system MUST offer a one-line add field at the foot of every board lane. Pressing Enter MUST
create a task with that title in that lane and MUST keep focus in the field. Tier: MVP.

#### Scenario: Quick add two tasks in a row

- **GIVEN** a project member is on the board with the In progress lane visible
- **WHEN** they type "Call the applicant" in that lane's add field, press Enter, type "Check the drawings" and press Enter
- **THEN** both cards appear in the In progress lane in that order
- **AND** the add field is empty and still focused

@e2e task-editing::quick-add-two-tasks-in-a-row tests/e2e/task-editing.spec.ts "create from the header, quick add two tasks, rename one"; unit: tests/vitest/taskEditing.spec.js "quickAddInput" (vitest)

### Requirement: A project member can edit a task's title, description and status

The system MUST let a project member change a task's title, description and status from the
task page, and MUST send only the changed fields. Tier: MVP.

#### Scenario: Rename a task

- **GIVEN** a project member is on the task page of "Draft the permit letter"
- **WHEN** they choose "Edit", change the title to "Draft and send the permit letter" and save
- **THEN** the task page shows the new title
- **AND** the stored task keeps its project, priority and other fields unchanged

@e2e task-editing::rename-a-task tests/e2e/task-editing.spec.ts "create from the header, quick add two tasks, rename one"; unit: tests/vitest/taskEditing.spec.js "editPatch (task 2.1)" (vitest)

### Requirement: The task description supports Markdown

The system MUST render a task description as Markdown on the task page, with headings, lists
and links, and MUST NOT execute HTML or script from it. The board card MUST show a short
plain-text excerpt. Tier: V1.

#### Scenario: A checklist-style description renders as a list

- **GIVEN** a task whose description is "## Steps" followed by two lines starting with "- "
- **WHEN** a project member opens the task page
- **THEN** they see a heading "Steps" and a two-item bulleted list

@e2e task-editing::a-checklist-style-description-renders-as-a-list tests/e2e/task-editing.spec.ts "a Markdown description renders as a list, and script stays text"; unit: tests/vitest/taskEditing.spec.js "TaskDetail renders the description as Markdown (task 4.2)" (vitest)

#### Scenario: Script in a description stays text

- **GIVEN** a task whose description contains `<script>alert(1)</script>`
- **WHEN** a project member opens the task page
- **THEN** the text is shown literally and no script runs

@e2e task-editing::script-in-a-description-stays-text tests/e2e/task-editing.spec.ts "a Markdown description renders as a list, and script stays text"; unit: tests/vitest/taskEditing.spec.js "TaskDetail renders the description as Markdown (task 4.2)" (vitest)

### Requirement: The reporter, the project owner or an admin can delete a task

The system MUST let the task's reporter, the project's owner or an admin delete a single task
after a confirmation, and MUST refuse other members. A task with logged time MUST NOT be
deleted; the confirmation MUST offer to cancel it instead. Tier: MVP.

#### Scenario: Delete a task without logged time
@e2e exclude partly covered by tests/unit/Listener/TaskReporterGuardListenerTest.php::testTheReporterTheOwnerAndAnAdminMayDelete (phpunit: the reporter, the owner and an admin pass the delete guard) and tests/vitest/taskEditing.spec.js 'shows Delete task to the reporter, the project owner and an admin' (vitest). That the confirmation removes the dependency links and returns to the board is not asserted here.

- **GIVEN** the reporter of a task with no logged time is on its task page
- **WHEN** they choose "Delete task" and confirm
- **THEN** the task is deleted, its dependency links are removed, and they return to the board without the card

@e2e task-editing::delete-a-task-without-logged-time tests/e2e/task-editing.spec.ts "delete a task without time; a task with time is cancelled instead"; e2e: tests/e2e/tasks-delete.spec.ts "a deleted task leaves the board, the backlog and the store; a task with hours is cancelled instead"

#### Scenario: A task with logged time is cancelled instead
@e2e exclude partly covered by tests/unit/Listener/TaskReporterGuardListenerTest.php::testATaskWithLoggedTimeIsNotDeleted (phpunit: the delete is refused with planninq-task-has-logged-time, 409) and tests/vitest/taskEditing.spec.js 'maps the server codes to what the dialog says' (vitest: that code becomes the has-time dialog). That choosing Cancel task sets the status to cancelled and keeps the time entries is not asserted here.

- **GIVEN** the project owner is on the task page of a task with two hours logged
- **WHEN** they choose "Delete task"
- **THEN** the dialog says the task has logged time and offers "Cancel task"
- **AND** choosing it sets the status to `cancelled` and keeps the time entries

@e2e task-editing::a-task-with-logged-time-is-cancelled-instead tests/e2e/task-editing.spec.ts "delete a task without time; a task with time is cancelled instead"; unit: tests/vitest/taskDeleteDialogHasTime.spec.js (vitest)

#### Scenario: A plain member cannot delete someone else's task
@e2e exclude covered by tests/unit/Listener/TaskReporterGuardListenerTest.php::testAPlainMemberCannotDeleteSomeoneElsesTask (phpunit: the delete of another member's task is stopped with planninq-task-delete-not-allowed and status 403) and tests/vitest/taskEditing.spec.js 'shows Delete task to the reporter, the project owner and an admin' (vitest: canDeleteTask is false for a plain member, so no action is shown).


- **GIVEN** a project member who is neither the reporter nor the owner
- **WHEN** they open the task page
- **THEN** no "Delete task" action is shown
- **AND** a DELETE on the OpenRegister objects API for that task answers 403

@e2e exclude needs a second, non-member account the CI e2e run does not have; covered by tests/unit/Listener/TaskReporterGuardListenerTest.php::testAPlainMemberCannotDeleteSomeoneElsesTask (the 403) and tests/vitest/taskEditing.spec.js "canDeleteTask (task 4.1)" (no Delete action is shown)

### Requirement: An image pasted into a task description is stored with the task

A project member MUST be able to paste or drop an image into the task description. The image
MUST be stored as a file of the task and MUST show in the description.

#### Scenario: Paste a screenshot

- **GIVEN** a project member editing the description of "Bewonersavond voorbereiden"
- **WHEN** they paste a screenshot and save
- **THEN** the description shows the image
- **AND** the image is listed on the Files tab of the task
