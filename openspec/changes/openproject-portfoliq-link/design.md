# Design: OpenProject portfolios and goals for planninq projects

The API contract (paths, bodies, answers, errors) is defined once, in ConductionNL/openproject-portfoliq `openspec/changes/portfolio-planninq-link/design.md`. This design covers the planninq side.

## Decisions

### D1. Ownership
| Object | Owner | Planninq keeps |
| --- | --- | --- |
| Portfolio, programme (OpenProject workspaces) | OpenProject | `projectPortfolio.openproject`: `projectId`, `name`, `href`, `linkedBy`, `syncedAt`, `state` (`linked`, `gone`, `reconnect`) |
| Goal, key result, check-in | OpenProject | `project.goals`: list of `{id, subject, progress, status, href, syncedAt}` |
| Project, task, phase, finance line, risk, status report | planninq | nothing changes |
| Portfolio managers and readers | planninq | nothing changes |

Goals stay in OpenProject because planninq has no goal object and a goal's progress comes from key results that OpenProject work moves. Planninq only names goals.

### D2. Transport: integration_openproject, as the shared bar
`OpenProjectLinkService` resolves `OCA\OpenProject\Service\OpenProjectAPIService` by class name through the container (the app may be absent) and calls `request($userId, 'portfoliq/goals', $params, 'GET')` and `request($userId, 'portfoliq/linked_items/planninq/<uuid>', $body, 'PUT')`. Calls made while a person works use that person's id; background calls use `projectPortfolio.openproject.linkedBy`. A 401 or a missing token sets `state: reconnect` and stops pushes for that portfolio until its admin reconnects. A 404 on the portfolio sets `state: gone`.

### D3. When planninq pushes
- `ProjectSummaryListener` on OpenRegister object events for `project`, `projectStatusReport`, `financeLine` and `task` (status changes only) queues the project in `OpenProjectPushQueue` (app config, one entry per project uuid).
- `OpenProjectPushJob` (timed job, every 5 minutes) sends one PUT per queued project. `OpenProjectRefreshJob` (daily) sends every linked project and refreshes `project.goals` and the portfolio name from `GET portfoliq/goals` and core's `GET projects/{id}`.
- A project moved out of a linked portfolio, or deleted, sends DELETE. A project whose `portfolio` has no link sends nothing.
- `changedAt` is the newest `updated` of the objects the summary reads, so OpenProject can ignore a late retry.

### D4. Money only for finance readers
Budget and spent are sent only when the linking person is in `financeReaders` of the project's finance lines (`FinanceLineService`); else both are omitted. OpenProject shows money only to its own `view_budgets` holders on top of that.

### D5. Endpoints in planninq
- `GET /api/openproject/status`: whether the link can work for the current user (`available`, `connected`, `reason`). Read by the frontend to hide the parts.
- `GET /api/openproject/portfolios`: portfolios and programmes the current user sees in OpenProject (proxy over core API v3, filtered on the workspace types), for the link picker. Admin only.
- `POST /api/portfolios/{id}/openproject-link` and `DELETE` the same: admin only (`AuthorizedAdminSetting`), writes `projectPortfolio.openproject` as the system; a person's own save cannot write it (`OpenProjectLinkGuardListener`).
- `GET /api/openproject/goals?portfolio=<id>`: goals for the picker, any project member; `PUT /api/projects/{id}/goals`: project owner or manager, writes `project.goals` from the answer of OpenProject (never from the request body's subjects or progress).
All other reads go through OpenRegister as today.

### D6. Screens
- Portfolio settings (admin): "OpenProject" section with "Link to an OpenProject portfolio", the picker, the linked name with "Open in OpenProject", "Unlink", and the state line ("Reconnect needed: <name> must connect their OpenProject account again.").
- Project Details tab: "Goals" picker, only when the project's portfolio is linked.
- Project overview: a "Goals" card with each goal's subject, progress bar, status and "Open in OpenProject"; refreshed time below.
- Portfolio overview: the linked OpenProject name as a link in the heading.
Copy in English and Dutch through l10n, no em-dashes, no Title Case.
