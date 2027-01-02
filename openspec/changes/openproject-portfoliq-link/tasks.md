# Tasks: OpenProject portfolios and goals for planninq projects

## 1. Schema
- [ ] 1.1 `projectPortfolio.openproject` and `project.goals` in `lib/Settings/planninq_register.json`, mock register rows, register version bump (Enterprise)
- [x] 1.2 `OpenProjectLinkGuardListener` keeps both to the server actions

## 2. Server
- [x] 2.1 `OpenProjectLinkService` over integration_openproject (resolved by class name), `GET /api/openproject/status`, `GET /api/openproject/portfolios`, link and unlink endpoints (Enterprise)
- [ ] 2.2 `GET /api/openproject/goals`, `PUT /api/projects/{id}/goals` (Enterprise)
- [ ] 2.3 `ProjectSummaryListener`, `OpenProjectPushQueue`, `OpenProjectPushJob`, `OpenProjectRefreshJob`, DELETE on move or delete, reconnect and gone states (Enterprise)

- [ ] 2.4 `PATCH /api/projects/{id}/key-results/{keyResultId}` over integration_openproject with `measuredAt` and `basedOn`; copy replaced from the answer on 200; 409 kept apart (Enterprise)
- [ ] 2.5 `KeyResultFigureService`, `project.keyResultBindings` guarded to the server action, bind and unbind endpoints over integration_openproject, bound pushes in `OpenProjectPushJob` and the daily refresh, answer handling (409 ended, 403 needsOwner, 404, 401) (Enterprise)

## 3. Frontend
- [ ] 3.1 Portfolio settings OpenProject section, portfolio overview heading link (the heading link is done: a linked portfolio's heading in the project lists links to its OpenProject portfolio)
- [ ] 3.2 Project Details "Goals" picker, project overview "Goals" card with key results
- [ ] 3.3 Update dialog for a key result with the 409 message
- [ ] 3.4 Follow a figure dialog, Stop following, Unbind and set by hand, binding states on the Goals card

## 4. Verify
- [ ] 4.1 PHPUnit for every scenario with a fake `OpenProjectAPIService`; Vitest for the picker and card; l10n for every required locale
