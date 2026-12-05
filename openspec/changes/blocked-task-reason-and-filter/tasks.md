# Tasks: Blocked Task Reason and Blocked Filter (issue #640)

## 1. data model

- [x] 1.1 Add a nullable string property `blockedReason` to the `task` schema in `lib/Settings/planninq_register.json`, without touching `slug`, `tablePrefix` or `folder`
- [x] 1.2 Bump the register `version` in `lib/Settings/planninq_register.json` so `SettingsService` re-imports
- [x] 1.3 Confirm the `status` enum in `lib/Settings/planninq_register.json` is unchanged and still contains `"blocked"`

## 2. pure helpers

- [x] 2.1 Add `isTaskBlocked(task)` to `src/utils/taskHelpers.js`, returning true only when `task.status === 'blocked'`
- [x] 2.2 Add a reason truncation helper to `src/utils/taskHelpers.js` that returns the reason unchanged when short and a shortened line plus the full text when long
- [x] 2.3 Add a pure blocked-filter helper next to the existing label filter helper, taking a task list and a blocked flag and returning the filtered list

## 3. store

- [x] 3.1 Add a task patch action to `src/store/projects.js` that writes `status` and `blockedReason` through the shared object store, with optimistic update and rollback on failure
- [x] 3.2 Clear `blockedReason` in the same action when the new status is not `blocked`

## 4. task detail surface

- [x] 4.1 Add a blocked toggle and a reason text field to `src/views/TaskDetail.vue` (as `src/components/TaskBlockedSection.vue`), pre-filled from the task's `status` and `blockedReason`
- [x] 4.2 Wire the save control to the store patch action from task 3.1
- [x] 4.3 Render the blocked toggle and reason field read-only and hide the save control when the member has no write access
- [x] 4.4 Show a message and keep the stored values when the save fails

## 5. board card

- [x] 5.1 Render the blocked reason line on `src/components/TaskCard.vue` when `isTaskBlocked(task)` is true and a reason is present
- [x] 5.2 Expose the full reason from the card (tooltip) when the reason line is truncated
- [x] 5.3 Keep the existing status chip, `data-cy="kanban-board"`, `.task-card` and `.task-card__due-date-badge` hooks unchanged

## 6. board filter

- [x] 6.1 Add a "Blocked" chip to the filter row in `src/views/ProjectBoard.vue`, following the `labelFilterChips` / `setLabelFilter` / `aria-pressed` idiom (built as a `blocked` dimension of `src/utils/boardFilter.js` with a pressed toggle in `src/components/BoardFilterBar.vue`, which replaced the board's own label chips, so it is kept in the page address and in saved filters)
- [x] 6.2 Fold the blocked filter into `visibleTasks` so it composes with the label filter
- [x] 6.3 Render the filter row even when the instance has no labels, so the blocked filter is not hidden by `v-if="labels.length"` (the toggle sits in the always-shown selects row)
- [x] 6.4 Show the board's empty state, not an error, when the blocked filter matches no task

## 7. list view

- [x] 7.1 Show the same blocked indication and reason on the list-view row

## 8. l10n

- [x] 8.1 Add the new strings to `l10n/en.json`
- [x] 8.2 Add the same strings to `l10n/nl.json` so the parity gate passes

## 9. tests

- [x] 9.1 Vitest unit test for `isTaskBlocked` covering `blocked`, `open` and a missing status
- [x] 9.2 Vitest unit test for the reason truncation helper covering a short reason, a long reason and no reason
- [x] 9.3 Vitest unit test for the blocked filter helper covering blocked-only, unblocked-only and composition with a label filter
- [x] 9.4 Playwright e2e test covering the blocked mark and the reason on the card (in `tests/e2e/blocked-task.spec.ts`, which also covers 9.5 and 9.6)
  - Live 5 Dec 2026 (sandbox Nextcloud 34.0.6 + PostgreSQL 16, OpenRegister main 8b975bc7, planninq development 9094352): `npx playwright test tests/e2e/blocked-task.spec.ts` 1 passed, twice (block with a reason, mark and reason after a reload, blocked filter on and off, list view, unblock)
- [x] 9.5 Playwright e2e test covering selecting the blocked filter, clearing it, and unblocking a task
- [x] 9.6 Playwright e2e test covering that the blocked state survives a board reload

## 10. spec and verification

- [x] 10.1 Check off the blocked-indicator acceptance criterion in `openspec/specs/kanban-board.md` once the mark, reason and filter are implemented
- [x] 10.2 Run `openspec validate blocked-task-reason-and-filter --strict`
  - Valid (openspec 2.3.0) after moving the preamble into design.md and shortening the MODIFIED requirement to under 500 characters (the reason line is its own ADDED requirement).
- [x] 10.3 Run the vitest and playwright suites and confirm the new tests pass
  - Vitest blockedTask, blockedState, weekGrouping: 40 passed. Playwright blocked-task.spec.ts 1 passed live (see 9.4).
  - Board comparison 5 Dec 2026 (zuiddrecht/PlBoard at 1440x900): the board draws a blocked card's status as a solid red chip with a no-entry icon; the card drew a light pill (Nextcloud 34 made `--color-error` a tint). Fixed in TaskCard (`task-card__blocked-chip`, `--color-element-error`); blocked-task, week-view, kanban-board and board-filters e2e 10 passed after the fix.
