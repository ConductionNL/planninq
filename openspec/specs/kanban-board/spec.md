# Kanban Board Specification

**Status**: in-progress

**Standards**: Schema.org ItemList (board), DefinedTerm (column), Kanban Guide (kanban.university)
**Feature tier**: MVP

**OpenSpec changes:**
- [kanban-board](../../changes/kanban-board/) — implements the full kanban board view with drag-drop, WIP limits, filters, and view toggle
- [task-due-date-warning](../../changes/task-due-date-warning/) — adds due date warning badges (yellow "Due soon", red "Overdue") to task cards

## Purpose

The kanban board is the primary visual interface for a project in Planninq. It shows tasks as cards organized into configurable columns (stages). Users drag and drop cards between columns to update task status. WIP limits on columns enforce flow discipline. Boards are filtered by assignee, label, or priority to focus attention. Each project has exactly one kanban board; columns are managed as part of the project.

Cards also carry a due-date warning badge, computed by the `dueDateStatus` helper; those requirements were archived from the `task-due-date-warning` change.

## Data Model

See [ARCHITECTURE.md](../../../docs/ARCHITECTURE.md) for full Column entity definition.

**Column summary**:

| Property | Type | Required | Default |
|----------|------|----------|---------|
| `title` | string | Yes | — |
| `project` | reference (Project) | Yes | — |
| `order` | integer | Yes | 0 |
| `wipLimit` | integer \| null | No | null |
| `color` | string (hex) | No | — |
| `type` | enum: active, done | No | `active` |

## Requirements

### Requirement: Kanban Board View [MVP]

The system MUST render a kanban board with columns and task cards for each
project, and every card MUST be reachable and operable without a pointing
device. Each card MUST be a focusable control (`tabindex="0"`, `role="button"`,
an accessible name equal to the task title) that opens the task's detail view
on both `click` and keyboard activation (`Enter`/`Space`). Moving a task
between columns MUST be possible both via pointer drag-and-drop (existing
behavior, unchanged) and via a keyboard-operable "Move to…" control on the
card that invokes the same status-update path
(`updateTaskStatus`) drag-and-drop already uses, so the two paths produce
identical persisted state, optimistic-update, and rollback-on-failure
behavior.

**Feature tier**: MVP

#### Scenario: Display board

- GIVEN a project has columns and tasks
- WHEN a project member opens the board view
- THEN the system MUST display columns in their configured order
- AND each task card MUST show: title, assignee avatar, due date, priority
  indicator, label chips
- AND the system MUST show the task count and WIP limit indicator per column

#### Scenario: Keyboard user opens a task's detail view

- GIVEN a project member is navigating the board with the keyboard only
- WHEN the member tabs to a task card and presses Enter (or Space)
- THEN the system MUST navigate to that task's `TaskDetail` view
  (`/projects/:id/tasks/:taskId`)
- AND this MUST be the same destination a mouse click on the card reaches

#### Scenario: Mouse user opens a task's detail view

- GIVEN a project member is using a mouse
- WHEN the member clicks a task card (not initiating a drag)
- THEN the system MUST navigate to that task's `TaskDetail` view

#### Scenario: Keyboard user moves a task between columns

- GIVEN a project member is navigating the board with the keyboard only
- WHEN the member activates a card's "Move to…" control and selects a
  different column
- THEN the system MUST update the task's status via the same
  `updateTaskStatus` action the drag-and-drop path uses
- AND the change MUST be optimistic with rollback on failure, identical to
  a drag-and-drop move

#### Scenario: Drag-and-drop still works unchanged

- GIVEN a project member using a mouse
- WHEN the member drags a task card from one column and drops it on another
- THEN the task's status MUST update exactly as before this change
- AND the new click/keyboard affordances MUST NOT interfere with the drag
  gesture

#### Scenario: Drag-and-drop task to column
- GIVEN a task card is visible on the board
- WHEN a user drags a task from one column to another
- THEN the system MUST update the task's `column` reference and `columnOrder` in OpenRegister
- AND the card MUST appear in the new column position immediately (optimistic UI)
- AND if the backend update fails the system MUST revert the card to its original position

#### Scenario: WIP limit visual warning
- GIVEN column "In Progress" has wipLimit = 3 and contains 3 tasks
- WHEN a fourth task is dragged into the column
- THEN the column header MUST turn orange/red indicating a limit violation
- AND a tooltip MUST explain "WIP limit (3) exceeded"
- AND the task MUST be placed in the column despite the violation (soft limit)

#### Scenario: Column management
- GIVEN a project member is in the project settings
- WHEN the user adds a new column with title and optional WIP limit
- THEN the system MUST create the column and append it to the board
- AND the user MUST be able to reorder columns via drag-and-drop

#### Scenario: Board filter
- GIVEN the board shows multiple tasks from multiple assignees
- WHEN the user selects a filter (e.g., "Assignee: me")
- THEN the system MUST visually dim or hide tasks that do not match the filter
- AND the URL MUST reflect the active filter (for shareable filtered views)

#### Scenario: Drag task from backlog to board
- GIVEN the backlog tab lists a task
- WHEN a user chooses a column in the task's "Task actions" menu (backlog rows are not draggable)
- THEN the system MUST assign the task to that column
- AND the task MUST disappear from the backlog list

#### Scenario: Delete column with tasks
- GIVEN a column contains one or more tasks
- WHEN a user deletes the column from project settings
- THEN the system MUST show a dialog: "This column contains {N} tasks. Move them to the backlog, or move to another column?"
- AND the system MUST NOT delete the column until the user confirms a destination for the tasks
- AND if "Move to backlog" is chosen, all tasks MUST have their `column` cleared
- AND if "Move to column" is chosen, all tasks MUST be reassigned to the selected column

#### Scenario: Empty board — no columns yet
- GIVEN a project has no columns (e.g., default columns were cleared by admin before project was created)
- WHEN a member opens the board view
- THEN the system MUST show a CnEmptyState with message "No columns yet"
- AND a project creator or admin MUST see an "Add column" button to create the first column

#### Scenario: Empty board — no tasks yet
- GIVEN a project has columns but no tasks
- WHEN a member opens the board view
- THEN each empty column MUST show a CnEmptyState with a "+ Add task" button
- AND clicking "+ Add task" in a column MUST open the task creation form with that column pre-selected

### Requirement: View Toggle — Kanban, List and Week [MVP]

The system MUST allow users to switch between kanban (card) view, list (table) view and
week (Monday to Sunday) view for a project's tasks, and MUST persist the selected view
in the URL so that a reload returns to the same view.

#### Scenario: Switch to list view

- **Given** a user is on the kanban board view
- **When** the user clicks the list view toggle button
- **Then** the system MUST render tasks as a sortable flat list (title, assignee, due date, status, priority, labels)
- **And** the selected view MUST persist in the URL so the page reloads in the same view

#### Scenario: Update task from list view

- **Given** a user is in list view
- **When** the user clicks a task row
- **Then** the system MUST navigate to the task detail view (CnDetailPage)
- **And** the browser back button MUST return to list view (not kanban view)

#### Scenario: Switch to week view

- **Given** a user is on the kanban board view of a project
- **When** the user selects the week view in the view toggle
- **Then** the board renders seven day columns, Monday through Sunday, in place of the status columns
- **And** the URL contains the week view mode

#### Scenario: Reload returns to the week view

- **Given** a user is in the week view of a project
- **When** the user reloads the page
- **Then** the board renders the week view again, not the kanban view

#### Scenario: Switching views keeps the active filter

- **Given** a user has an assignee filter applied on the kanban board
- **When** the user switches to the week view
- **Then** the same filter is still applied to the tasks shown in the week columns

#### Scenario: Switch back to kanban view

- **Given** a user is in the week view
- **When** the user selects the kanban view in the view toggle
- **Then** the board renders the status columns and cards as before this change

### Requirement: Blocked task indicator on cards [V1]

Task cards on the kanban board MUST show a compact "Blocked" indicator when the task's `status` is `blocked`, consistent with the card's other status chips, understandable without opening the task, and never preventing a drag. When the task carries a `blockedReason`, the card MUST also show that reason (see "The blocked reason is readable on the task card"). The list view MUST show the same indicator. The dependency-derived blocked state is a separate signal.

#### Scenario: Blocked badge shown on the card

- **Given** a task on the board has `status: "blocked"`
- **When** the board renders
- **Then** the task's card MUST show a "Blocked" badge alongside its existing chips

#### Scenario: Badge visible in list view too

- **Given** the same blocked task
- **When** the user toggles the board to list view
- **Then** the row MUST show the same blocked indication and the same reason

#### Scenario: Dragging a blocked card is not prevented

- **Given** a card shows the Blocked badge
- **When** the user drags it to another column
- **Then** the drop MUST succeed and the badge MUST remain while the task's status stays `blocked`

#### Scenario: Unblocking removes the badge and the reason

- **Given** a card shows the Blocked badge and the reason "waiting on design"
- **When** the task's status is changed away from `blocked`
- **Then** the card MUST show no Blocked badge and no reason line

### Requirement: Due Date Status Helper [MVP]
The system MUST provide a `dueDateStatus` helper function that computes the due date urgency of a task.

The function MUST accept a task object and return:
- `null` when the task has no `dueDate`, or the due date is more than 2 days in the future
- `"approaching"` when the due date is within 2 days (including exactly 2 days from now)
- `"overdue"` when the due date is in the past (before today)

Date comparison MUST use date-only values (ignore time component) to align with the `dueDate` field type (iCalendar `DUE`, type: `date`).

#### Scenario: Task with no due date

@e2e exclude covered by tests/vitest/dueDateStatus.spec.js::returns null when dueDate is undefined (vitest: no due date answers null)

- GIVEN a task has no `dueDate` set (null or undefined)
- WHEN `dueDateStatus` is called with the task
- THEN it MUST return `null`

#### Scenario: Task due date far in the future

@e2e exclude covered by tests/vitest/dueDateStatus.spec.js::returns null when due date is 5 days away (vitest: five days out answers null)

- GIVEN a task has `dueDate` set to 5 days from today
- WHEN `dueDateStatus` is called with the task
- THEN it MUST return `null`

#### Scenario: Task due date approaching

@e2e exclude covered by tests/vitest/dueDateStatus.spec.js::returns "approaching" when due date is tomorrow (vitest: tomorrow answers approaching)

- GIVEN a task has `dueDate` set to tomorrow
- WHEN `dueDateStatus` is called with the task
- THEN it MUST return `"approaching"`

#### Scenario: Task due date is today

@e2e exclude covered by tests/vitest/dueDateStatus.spec.js::returns "approaching" when due date is today (vitest: today answers approaching)

- GIVEN a task has `dueDate` set to today
- WHEN `dueDateStatus` is called with the task
- THEN it MUST return `"approaching"`

#### Scenario: Task due date exactly 2 days away

@e2e exclude covered by tests/vitest/dueDateStatus.spec.js::returns "approaching" when due date is exactly 2 days away (vitest: two days out answers approaching)

- GIVEN a task has `dueDate` set to exactly 2 days from today
- WHEN `dueDateStatus` is called with the task
- THEN it MUST return `"approaching"`

#### Scenario: Task is overdue

@e2e exclude covered by tests/vitest/dueDateStatus.spec.js::returns "overdue" when due date is yesterday (vitest: yesterday answers overdue)

- GIVEN a task has `dueDate` set to yesterday
- WHEN `dueDateStatus` is called with the task
- THEN it MUST return `"overdue"`

### Requirement: Due Date Badge on Task Card [MVP]
The kanban board task card MUST display a colored badge indicating due date urgency.

- When `dueDateStatus` returns `"approaching"`: the card MUST show a yellow/warning `NcChip` with text "Due soon"
- When `dueDateStatus` returns `"overdue"`: the card MUST show a red/error `NcChip` with text "Overdue"
- When `dueDateStatus` returns `null`: the card MUST NOT show a due date badge

The badge MUST use Nextcloud theming CSS variables for colors to ensure consistency with the active theme.

#### Scenario: Approaching task shows yellow badge

@e2e exclude covered by tests/vitest/taskCardDueBadge.spec.js::Approaching task shows yellow badge (vitest: the card's badge computed reads Due soon in the warning variant; the rendered chip is not tested)

- GIVEN a task has `dueDate` set to tomorrow
- WHEN the task card is rendered on the kanban board
- THEN the card MUST display a yellow badge with text "Due soon"

#### Scenario: Overdue task shows red badge

@e2e exclude covered by tests/vitest/taskCardDueBadge.spec.js::Overdue task shows red badge (vitest: the card's badge computed reads Overdue in the error variant; the rendered chip is not tested)

- GIVEN a task has `dueDate` set to 3 days ago
- WHEN the task card is rendered on the kanban board
- THEN the card MUST display a red badge with text "Overdue"

#### Scenario: Normal task shows no badge

@e2e exclude covered by tests/vitest/taskCardDueBadge.spec.js::Normal task shows no badge (vitest: the card's badge status is null and its text empty; the rendered card is not tested)

- GIVEN a task has `dueDate` set to 10 days from now
- WHEN the task card is rendered on the kanban board
- THEN the card MUST NOT display a due date warning badge

#### Scenario: Task without due date shows no badge

@e2e exclude covered by tests/vitest/taskCardDueBadge.spec.js::Task without due date shows no badge (vitest: the card's badge status is null and its text empty; the rendered card is not tested)

- GIVEN a task has no `dueDate`
- WHEN the task card is rendered on the kanban board
- THEN the card MUST NOT display a due date warning badge

### Requirement: Week view shows one week, Monday to Sunday

The week view SHALL render seven day columns, Monday through Sunday, for the week that
contains the current date, and SHALL place each task of the project in the column of the
day it is scheduled for.

#### Scenario: Seven day columns are shown

@e2e exclude covered by tests/vitest/weekGrouping.spec.js 'returns the seven Monday to Sunday keys of the week' (vitest); the one-screen layout is not tested

- **Given** a project with tasks
- **When** a user opens the week view
- **Then** the board shows seven columns labelled Monday, Tuesday, Wednesday, Thursday, Friday, Saturday and Sunday
- **And** all seven columns are visible in one screen without opening a day

#### Scenario: A task appears in the column of its day

- **Given** a task of the project has a due date on Wednesday of the current week
- **When** a user opens the week view
- **Then** the task's card is shown in the Wednesday column
- **And** the card is not shown in any other day column

#### Scenario: A task outside the current week is not shown in a day column

- **Given** a task of the project has a due date in the following week
- **When** a user opens the week view
- **Then** the task's card is not shown in any of the seven day columns

#### Scenario: A task without a day is shown as unscheduled

@e2e exclude covered by tests/vitest/weekGrouping.spec.js 'buckets a task without a due date as unscheduled' (vitest); the rendered Unscheduled area is not tested

- **Given** a task of the project has no due date
- **When** a user opens the week view
- **Then** the task's card is shown in an "Unscheduled" area next to the seven day columns
- **And** the task is not silently omitted from the week view

#### Scenario: An empty day column is shown as empty

- **Given** no task of the project has a due date on Saturday of the current week
- **When** a user opens the week view
- **Then** the Saturday column is rendered with an empty state
- **And** the other six columns are unaffected

### Requirement: The current user's tasks are highlighted in the week view

The week view SHALL visually mark every task whose `assignedTo` equals the current
Nextcloud user id, and the mark SHALL be distinguishable without relying on colour alone.

#### Scenario: A task assigned to the current user is marked

@e2e exclude covered by tests/vitest/weekView.spec.js, describe 'isAssignedToUser' (vitest); the rendered mark is not tested

- **Given** a task of the project is assigned to the current user and falls on Tuesday of the current week
- **When** the current user opens the week view
- **Then** that task's card carries a visible mark identifying it as the current user's task

#### Scenario: A task assigned to someone else is not marked

- **Given** a task of the project is assigned to another user and falls on Tuesday of the current week
- **When** the current user opens the week view
- **Then** that task's card does not carry the current-user mark

#### Scenario: An unassigned task is not marked

- **Given** a task of the project has no assignee
- **When** a user opens the week view
- **Then** that task's card does not carry the current-user mark

#### Scenario: The mark is not colour alone

- **Given** a task assigned to the current user is shown in the week view
- **When** the card is inspected without colour
- **Then** the current-user mark is still perceivable, for example through a text label or an icon

### Requirement: A task can be dragged from one day to another

The week view SHALL let a user drag a task card from one day column and drop it on
another day column, and SHALL persist the target day as the task's due date through the
existing task update path, showing the move immediately and reverting it if the write
fails.

#### Scenario: Dragging a task to another day moves it

@e2e exclude covered by tests/vitest/weekView.spec.js 'writes the target day as the due date' (vitest); the drag gesture is not tested

- **Given** a task of the project is shown in the Monday column of the week view
- **When** a user drags the card and drops it on the Wednesday column
- **Then** the card is shown in the Wednesday column and no longer in the Monday column

#### Scenario: The new day survives a reload

- **Given** a user has dragged a task from Monday to Wednesday in the week view
- **When** the user reloads the page
- **Then** the task is shown in the Wednesday column again

#### Scenario: The day view shows the moved task on its new day

- **Given** a user has dragged a task from Monday to Wednesday in the week view
- **When** the user opens the day view for Wednesday
- **Then** the task is listed on Wednesday

#### Scenario: A failed write reverts the card

- **Given** a task is shown in the Monday column of the week view
- **When** a user drops the card on Wednesday and the task update is rejected
- **Then** the card returns to the Monday column
- **And** the user is told that the move did not succeed

#### Scenario: Dropping a task on its own day changes nothing

- **Given** a task is shown in the Monday column of the week view
- **When** a user drops the card back on the Monday column
- **Then** the task stays on Monday and no update is sent

#### Scenario: A task without a day can be scheduled by dragging

@e2e exclude covered by tests/vitest/weekView.spec.js 'schedules an unscheduled task on the day it is dropped on' (vitest); the drag gesture is not tested

- **Given** a task of the project is shown in the "Unscheduled" area of the week view
- **When** a user drags the card and drops it on the Thursday column
- **Then** the task is shown in the Thursday column
- **And** the task is no longer shown in the "Unscheduled" area

### Requirement: A blocked task carries a short reason

The system SHALL store an optional free-text reason on a task, readable back through the OpenRegister API as `blockedReason` on the `task` object, and SHALL treat the reason as meaningful only while the task's `status` is `blocked`.

#### Scenario: Reason is stored and read back

- **Given** a task exists on a board
- **When** a project member sets the task's status to `blocked` and enters the reason "waiting on design"
- **Then** reading the task through the OpenRegister API returns `status: "blocked"` and `blockedReason: "waiting on design"`

#### Scenario: Reason is optional

@e2e exclude covered in part by tests/vitest/blockedState.spec.js::blocks without a reason when none or only spaces were entered (vitest: the write carries no reason); the stored object is not read back

- **Given** a task exists on a board
- **When** a project member sets the task's status to `blocked` and enters no reason
- **Then** the task is stored with `status: "blocked"` and no `blockedReason` value
- **And** the board shows the task as blocked without a reason line

#### Scenario: A task that is not blocked has no reason shown

@e2e exclude covered by tests/vitest/blockedState.spec.js::is null for a task that is not blocked, even with a leftover reason (vitest: no mark and no reason line); the rendered card has no test

- **Given** a task has `status: "open"` and a leftover `blockedReason` value
- **When** a project member opens the board
- **Then** the task's card shows no blocked mark and no reason

### Requirement: The blocked reason is readable on the task card

The board SHALL show the blocked reason on the task's card without the task being opened, and SHALL show the full reason when the card's reason line is truncated.

#### Scenario: Reason is shown on the card

- **Given** a task on the board has `status: "blocked"` and `blockedReason: "waiting on design"`
- **When** a project member opens the board
- **Then** the task's card shows a blocked mark and the text "waiting on design"
- **And** the reason is readable without opening the task

#### Scenario: A long reason is truncated but fully readable

@e2e exclude covered in part by tests/vitest/blockedState.spec.js::shortens a long reason and keeps the full text (vitest: the mark carries a shortened line and the full text); the rendered tooltip has no test

- **Given** a task on the board has a blocked reason longer than the card's reason line
- **When** a project member opens the board
- **Then** the card shows a shortened reason line
- **And** the full reason is available from the card, for example as a tooltip

#### Scenario: A task that is not blocked shows no reason

- **Given** a board holds one blocked task and one task that is not blocked
- **When** a project member opens the board
- **Then** only the blocked task's card shows a blocked mark and a reason

### Requirement: The board filters down to blocked tasks

The board SHALL offer a blocked filter that, when selected, shows only tasks whose `status` is `blocked` and hides every other task, and SHALL offer a way to clear it.

#### Scenario: Selecting the blocked filter hides unblocked tasks

@e2e exclude covered by tests/vitest/blockedState.spec.js, describe 'the blocked filter dimension' (vitest)

- **Given** a board holds one blocked task and one task that is not blocked
- **When** a project member selects the blocked filter
- **Then** only the blocked task remains visible on the board

#### Scenario: Clearing the blocked filter restores the board

@e2e exclude covered by tests/vitest/blockedState.spec.js, describe 'the blocked filter dimension' (vitest)

- **Given** the blocked filter is selected and only the blocked task is visible
- **When** a project member clears the blocked filter
- **Then** both tasks are visible again

#### Scenario: The blocked filter composes with the label filter

@e2e exclude covered by tests/vitest/blockedState.spec.js::composes with the label filter (vitest: the blocked filter and a label filter narrow the same task list)

- **Given** a board holds a blocked task with label "Bug" and a blocked task with label "Feature"
- **When** a project member selects the blocked filter and the "Bug" label filter
- **Then** only the blocked task with label "Bug" remains visible

#### Scenario: The blocked filter is available on a board with no labels

- **Given** a board holds a blocked task and the instance has no labels defined
- **When** a project member opens the board
- **Then** the blocked filter is offered and selecting it shows the blocked task

#### Scenario: The blocked filter shows an empty board when nothing is blocked

@e2e exclude covered in part by tests/vitest/blockedState.spec.js::matches nothing on a board without blocked tasks (vitest: the filter returns no tasks); the rendered empty state has no test

- **Given** no task on the board has `status: "blocked"`
- **When** a project member selects the blocked filter
- **Then** the board shows no task cards
- **And** the board shows an empty state rather than an error

### Requirement: Blocking and unblocking a task is done on the task detail surface

The task detail surface SHALL let a project member set a task's status to `blocked` with a reason and clear the blocked state again, and SHALL persist the change through the shared object store.

#### Scenario: A member blocks a task from the detail surface

@e2e exclude covered in part by tests/vitest/taskBlockedSection.spec.js::saves the switch and the reason through the store and hands the saved task to the parent (vitest); the board after a reload has no test

- **Given** a project member has a task's detail surface open
- **When** the member marks the task blocked and enters the reason "waiting on design" and saves
- **Then** the task is stored with `status: "blocked"` and `blockedReason: "waiting on design"`
- **And** the board shows the mark and the reason on that task's card after a reload

#### Scenario: A member unblocks a task

- **Given** a task is blocked with the reason "waiting on design"
- **When** a project member clears the blocked state on the task's detail surface and saves
- **Then** the task is stored with a status other than `blocked`
- **And** the board shows no blocked mark and no reason on that task's card
- **And** the blocked filter no longer includes the task

#### Scenario: A member without write access cannot change the blocked state

- **Given** a project member has read-only access to a task
- **When** the member opens the task's detail surface
- **Then** the blocked state and the reason are shown as read-only
- **And** no save control for the blocked state is offered

#### Scenario: A failed save leaves the stored state unchanged

@e2e exclude covered by tests/vitest/blockedState.spec.js::puts the previous status and reason back when the write is refused and tests/vitest/taskBlockedSection.spec.js::tells the person and emits nothing when the save is refused (vitest)

- **Given** a project member marks a task blocked and saves
- **When** the write to the object store fails
- **Then** the task's stored status and reason are unchanged
- **And** the member is told the change was not saved

## User Stories

- As a developer, I want to see all project tasks as cards on a board so that I understand the current state of work at a glance
- As a team member, I want to drag a task card to "Done" so that I can mark it as complete without opening the detail view
- As a project lead, I want to set WIP limits on columns so that the team doesn't overload any single stage
- As a user, I want to filter the board by my name so that I can see only my tasks
- As an admin, I want to add and reorder columns so that the board matches our team's workflow
- As a user, I want to switch between kanban and list view so that I can choose the layout that suits my current focus
- As a project creator, I want guidance when my board has no columns yet so that I know how to get started
- As a user, I want a safe prompt when deleting a column that contains tasks so that I don't accidentally lose work

## Acceptance Criteria

- [ ] Board columns render in configured order; columns are horizontally scrollable if there are many
- [ ] Task cards show title, assignee avatar (NC user avatar), due date (red if overdue), priority dot, label chips
- [ ] Drag-and-drop updates task column and order; optimistic UI with rollback on failure
- [ ] WIP limit exceeded shows a red column header and tooltip
- [ ] Filter by assignee, label, and priority works without full page reload
- [ ] Filter state is reflected in the URL hash (shareable)
- [ ] Columns can be created, renamed, reordered, and deleted via project settings
- [ ] Deleting a column with tasks prompts the user to move tasks to backlog or another column before deleting
- [x] Board is keyboard-navigable (WCAG AA)
- [ ] Empty columns show a CnEmptyState with a "+ Add task" button; clicking pre-selects that column in the task form
- [ ] A board with no columns shows a CnEmptyState with an "Add column" button (visible to creator/admin)
- [ ] View toggle (kanban ↔ list) is available in the project toolbar; selected view persists in the URL hash
- [x] List view shows tasks as a sortable table: title, assignee, due date, status, priority, labels
- [ ] Switching views preserves active filters
- [ ] Clicking a task in list view navigates to task detail; back button returns to list view
- [x] A blocked task shows a Blocked mark and its blocked reason on the card and on the list-view row, and the board can be filtered to blocked or unblocked tasks (openspec/changes/blocked-task-reason-and-filter)

## Notes

- The kanban board is a custom Planninq Vue component (drag-and-drop via SortableJS/vue-draggable), not from the `@conduction/nextcloud-vue` library. It uses `useObjectStore` for data operations and `CnStatusBadge` for card status indicators.
- Swimlanes (V1): group cards horizontally by assignee or priority within each column
- Card quick-edit (V1): inline editing of title, due date, assignee on hover without opening detail
- Collapsed columns (V1): columns can be collapsed to save horizontal space
- Blocked task indicators (V1): tasks with unresolved `blocks` dependencies show a lock icon
