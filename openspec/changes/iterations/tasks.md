# Tasks: iterations

## 1. Schema (story ConductionNL/planninq#1876)
- [x] 1.1 `iteration` schema and `task.iteration` in `lib/Settings/planninq_register.json`, demo rows in the mock register, register version 0.53.0

## 2. Server
- [x] 2.1 `iteration` in every project-scoped list: membership stamping, project delete, export, copy, the reference guard
- [x] 2.2 `IterationService::close()` and `POST /api/iterations/{iterationId}/close` (IterationController)
- [x] 2.3 `IterationCloseGuardListener` keeps `status: closed` and `snapshots` to the close action

## 3. Frontend
- [x] 3.1 `src/utils/iterationHelpers.js`: progress, last snapshot, choices, payload, form check
- [x] 3.2 Store: `fetchIterations`, `saveIteration`, `closeIteration`, `setTaskIteration`
- [x] 3.3 Roadmap: `ProjectIterations` section and `IterationEditDialog`
- [x] 3.4 Task detail: Iteration field
- [x] 3.5 Board filter: iteration dimension

## 4. Case page
- [x] 4.1 The `planninq-projects` leaf on a case lists the case's planninq tasks with iteration and release

## 5. Verify
- [x] 5.1 PHPUnit and Vitest for every scenario; l10n for every required locale
