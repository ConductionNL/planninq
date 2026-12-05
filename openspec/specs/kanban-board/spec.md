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
- GIVEN the backlog panel is open alongside the board
- WHEN a user drags a task from the backlog into a board column
- THEN the system MUST assign the task to that column
- AND the task MUST disappear from the backlog panel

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

### Requirement: View Toggle — Kanban and List [MVP]
The system MUST allow users to switch between kanban (card) view and list (table) view for a project's tasks.

#### Scenario: Switch to list view
- GIVEN a user is on the kanban board view
- WHEN the user clicks the list view toggle button
- THEN the system MUST render tasks as a sortable flat list (title, assignee, due date, status, priority, labels)
- AND the selected view MUST persist in the URL hash so the page reloads in the same view

#### Scenario: Switch back to kanban view
- GIVEN a user is in the list view
- WHEN the user clicks the kanban view toggle button
- THEN the system MUST render the kanban board with columns and cards
- AND any active filter MUST remain applied in the new view

#### Scenario: Update task from list view
- GIVEN a user is in list view
- WHEN the user clicks a task row
- THEN the system MUST navigate to the task detail view (CnDetailPage)
- AND the browser back button MUST return to list view (not kanban view)

### Requirement: Blocked task indicator on cards [V1]
Task cards on the kanban board MUST show a compact "Blocked" indicator when the task's derived blocked state (per the `task-dependencies` capability: at least one blocker not `done`/`cancelled`) is true. The indicator MUST be visually consistent with the card's other status chips (priority, due-date badge), MUST not require opening the task to be understood, and MUST never prevent dragging the card (soft signal, same philosophy as the WIP limit). Board filters and the list-view toggle MUST render the indicator identically.

#### Scenario: Blocked badge shown on the card
- GIVEN a task on the board is blocked by an open task
- WHEN the board renders
- THEN the task's card MUST show a "Blocked" badge alongside its existing chips

#### Scenario: Badge visible in list view too
- GIVEN the same blocked task
- WHEN the user toggles the board to list view
- THEN the row MUST show the same blocked indication

#### Scenario: Dragging a blocked card is not prevented
- GIVEN a card shows the Blocked badge
- WHEN the user drags it to another column
- THEN the drop MUST succeed and the badge MUST remain while blockers stay open

### Requirement: Due Date Status Helper [MVP]
The system MUST provide a `dueDateStatus` helper function that computes the due date urgency of a task.

The function MUST accept a task object and return:
- `null` when the task has no `dueDate`, or the due date is more than 2 days in the future
- `"approaching"` when the due date is within 2 days (including exactly 2 days from now)
- `"overdue"` when the due date is in the past (before today)

Date comparison MUST use date-only values (ignore time component) to align with the `dueDate` field type (iCalendar `DUE`, type: `date`).

<!-- @e2e exclude Pure helper covered by the dueDateStatus vitest unit suite (tests/vitest/dueDateStatus.spec.js); no UI surface to drive in Playwright. -->

#### Scenario: Task with no due date
- GIVEN a task has no `dueDate` set (null or undefined)
- WHEN `dueDateStatus` is called with the task
- THEN it MUST return `null`

#### Scenario: Task due date far in the future
- GIVEN a task has `dueDate` set to 5 days from today
- WHEN `dueDateStatus` is called with the task
- THEN it MUST return `null`

#### Scenario: Task due date approaching
- GIVEN a task has `dueDate` set to tomorrow
- WHEN `dueDateStatus` is called with the task
- THEN it MUST return `"approaching"`

#### Scenario: Task due date is today
- GIVEN a task has `dueDate` set to today
- WHEN `dueDateStatus` is called with the task
- THEN it MUST return `"approaching"`

#### Scenario: Task due date exactly 2 days away
- GIVEN a task has `dueDate` set to exactly 2 days from today
- WHEN `dueDateStatus` is called with the task
- THEN it MUST return `"approaching"`

#### Scenario: Task is overdue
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
- GIVEN a task has `dueDate` set to tomorrow
- WHEN the task card is rendered on the kanban board
- THEN the card MUST display a yellow badge with text "Due soon"

#### Scenario: Overdue task shows red badge
- GIVEN a task has `dueDate` set to 3 days ago
- WHEN the task card is rendered on the kanban board
- THEN the card MUST display a red badge with text "Overdue"

#### Scenario: Normal task shows no badge
- GIVEN a task has `dueDate` set to 10 days from now
- WHEN the task card is rendered on the kanban board
- THEN the card MUST NOT display a due date warning badge

#### Scenario: Task without due date shows no badge
- GIVEN a task has no `dueDate`
- WHEN the task card is rendered on the kanban board
- THEN the card MUST NOT display a due date warning badge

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
- [ ] List view shows tasks as a sortable table: title, assignee, due date, status, priority, labels
- [ ] Switching views preserves active filters
- [ ] Clicking a task in list view navigates to task detail; back button returns to list view
- [x] A blocked task shows a Blocked mark and its blocked reason on the card and on the list-view row, and the board can be filtered to blocked or unblocked tasks (openspec/changes/blocked-task-reason-and-filter)

## Notes

- The kanban board is a custom Planninq Vue component (drag-and-drop via SortableJS/vue-draggable), not from the `@conduction/nextcloud-vue` library. It uses `useObjectStore` for data operations and `CnStatusBadge` for card status indicators.
- Swimlanes (V1): group cards horizontally by assignee or priority within each column
- Card quick-edit (V1): inline editing of title, due date, assignee on hover without opening detail
- Collapsed columns (V1): columns can be collapsed to save horizontal space
- Blocked task indicators (V1): tasks with unresolved `blocks` dependencies show a lock icon
