# Design: OpenProject portfolios and goals for planninq projects

The API contract (paths, bodies, answers, errors) is defined once, in ConductionNL/openproject-portfoliq `openspec/changes/portfolio-planninq-link/design.md`. This design covers the planninq side.

## Decisions

### D1. Ownership
| Object | Owner | Planninq keeps |
| --- | --- | --- |
| Portfolio, programme (OpenProject workspaces) | OpenProject | `projectPortfolio.openproject`: `projectId`, `name`, `href`, `linkedBy`, `syncedAt`, `state` (`linked`, `gone`, `reconnect`) |
| Goal, key result, check-in | OpenProject | `project.goals`: list of `{id, subject, progress, status, href, syncedAt, keyResults: [{id, subject, current, target, unit, progress, currentMeasuredAt, writable}]}` |
| A key result's current value | shared: written in OpenProject and from planninq, newest measurement wins (D7) | the copy in `project.goals`, refreshed from OpenProject's answer |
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

### D7. Planninq updates a key result's current value
- On the project overview's Goals card each key result shows its current value of target with a bar; for a project owner or manager, and when OpenProject says `writable`, an "Update" button (nl: "Bijwerken") opens a dialog with the new value and an optional note (at most 500 characters).
- `PATCH /api/projects/{id}/key-results/{keyResultId}` (project owner or manager, checked before the call; the key result must be in the project's `goals` copy, else 404) calls `request($userId, 'portfoliq/key_results/<id>', $body, 'PATCH')` with the person's own token and the body of the contract: `current`, `measuredAt` (the moment the person saved, server time), `basedOn` (the `currentMeasuredAt` of the copy the person saw), `source` `planninq`, `externalId` the project uuid, `note`.
- 200: the copy in `project.goals` is replaced with OpenProject's answer through the server action, so OpenRegister's audit trail records who changed the project's copy and when; the note goes into that audit entry. The card shows "Updated just now".
- 409: nothing is stored; the dialog shows "Changed in OpenProject: <value> by <name> on <date>" (nl: "Gewijzigd in OpenProject: <waarde> door <naam> op <datum>") with the newer value in the copy, and the person can save again on that base.
- 403 or 422: the dialog shows OpenProject's message; 401 sets the link to `reconnect` as in D2.
- Unbound key results are written only by a person, with their own token; bound ones by the push job (D8).
- The conflict rule itself (newest `measuredAt` wins, a stale `basedOn` answers 409, a journal note on the key result in OpenProject) is defined once in ConductionNL/openproject-portfoliq `portfolio-planninq-link` design.md.

### D8. A key result follows a planninq figure
- **Figures**: `tasksDonePercent` (done tasks of all tasks, whole percent), `tasksDoneCount`, `phasesDoneCount` (closed phases), `spent` (sum of spent on the project's finance lines). Computed by `KeyResultFigureService` from OpenRegister, the same way the summary computes progress and money.
- **Who binds**: a project owner or manager, on a key result OpenProject marks `writable`, from the Goals card: "Follow a figure" (nl: "Volg een cijfer") opens a dialog with the four figures, the key result's unit beside them and the figure's value now. `spent` is offered only to a finance reader of the project (D4), with the note "Everyone who sees this key result in OpenProject will see this amount." Saving calls `PUT portfoliq/key_results/<id>/binding` with the person's token, then writes the current figure once with the PATCH. The binding is stored on the project as `project.keyResultBindings`: `{keyResultId, figure, boundBy, boundAt, state}` (`state`: `active`, `ended`, `needsOwner`), written only by the server action.
- **Unbinding**: "Stop following" calls DELETE. A bound key result hides Update and shows "Unbind and set by hand", which unbinds and opens Update, so a manual value from planninq is always a deliberate end of the binding.
- **How often**: `ProjectSummaryListener` also queues a project with active bindings when a task's status, a phase's state or a finance line changes; `OpenProjectPushJob` (every 5 minutes) sends, per active binding, the PATCH with `figure`, `current` and `measuredAt` (the moment the figure was computed), after the summary, and only when the figure differs from the copy's `current`. `OpenProjectRefreshJob` (daily) sends every active binding. The token is the binder's (`boundBy`), not the portfolio's linking admin.
- **Answers**: 200 updates the copy. 409 "not bound" (someone edited by hand or unbound in OpenProject) sets `state: ended`, and the card shows "No longer follows <figure>: changed in OpenProject". 403 sets `needsOwner` ("<name> may no longer change this key result; another manager can follow the figure again") and stops that binding. 404 removes the binding. 401 sets the link to `reconnect` as in D2; bindings resume after reconnecting.
- **Audit**: every bound push that changed a value is an audit entry on the project ("Key result #60 set to 45 from the share of done tasks") through the server action; binding and unbinding are audit entries with the person.
- **Leaving**: when the project leaves the linked portfolio or is deleted, the DELETE of its summary also ends its bindings in OpenProject; planninq marks them `ended`. Removing a goal from the project's Goals ends the bindings of its key results at the next push.
