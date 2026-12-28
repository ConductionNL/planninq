# Iterations: tasks planned in time boxes

## Why
Planninq has releases (a dated delivery) and a board, but no sprint: a Jira sprint has nowhere to land, and the iafc fit report (28 Dec 2026) found no sprint or iteration object anywhere in planninq. The same time box already exists in pipelinq as `programmeCycle` (named, dated, open or closed, with a versioned progress snapshot on every close). Ruben decided on 28 Dec 2026 that Jira sprints land in a new planninq `iteration` and that `programmeCycle` is folded into it, "because the concept is the same" (story ConductionNL/planninq#1876).

## What changes
- A new schema `iteration` in planninq's register: `name`, `project`, `goal`, `startDate`, `endDate`, `status` (planned, active, closed), `snapshots` (one versioned entry per close: `version`, `closedAt`, `closedBy`, `done`, `total`) and an optional `programme` (a pipelinq delivery programme uuid, so pipelinq can list a programme's cycles). It is project-scoped like `projectRelease`: the members lists are stamped from the project and the same read and write rules apply.
- `task.iteration` references at most one iteration of the task's own project; the reference guard refuses another project's iteration.
- Closing is a server action, `POST /api/iterations/{id}/close`: it counts the iteration's tasks (done and cancelled count as done), appends the next snapshot at the server's time and marks it closed. A person's own save cannot close an iteration or edit its snapshots (IterationCloseGuardListener). Reopening is an ordinary edit; closing again appends the next version.
- The roadmap lists the project's iterations with dates, state and progress (a closed one shows its last snapshot) and offers new, edit, start, close and reopen. The task detail page has an Iteration field. The board filter has an iteration dimension.
- On a dossiq case, the `planninq-projects` leaf also lists the planninq tasks whose `zaakUuid` is the case, with their iteration and release.

## Not in this change
- pipelinq switching from `programmeCycle` to `iteration` (story in ConductionNL/pipelinq, built after this schema is merged).
- The integriq flows that write a planninq task per Jira or GitHub issue and set `task.iteration` from the sprint.
- Burndown charts. The snapshots are what a chart of a closed iteration reads.
