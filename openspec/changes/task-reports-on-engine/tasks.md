# Tasks: task-reports-on-engine

## 1. Mapping (story ConductionNL/planninq#1775)
- [x] 1.1 Write this OpenSpec change (proposal, design, spec delta, tasks, plan.json)
- [x] 1.2 Add `taskReportToTemplate` in `src/utils/reportTemplate.js` with a Vitest test for both metrics, the project filter and every grouping

## 2. Storage (story ConductionNL/planninq#1776)
- [ ] 2.1 Saving in the builder writes a template
- [ ] 2.2 One-off repair step from `taskReport` to template, idempotent, with tests

## 3. Render and removal (story ConductionNL/planninq#1777)
- [ ] 3.1 The report page and exports read the engine
- [ ] 3.2 Parity test: the old per-project aggregation against the engine render on a fixture
- [ ] 3.3 Remove the old aggregation code, `TaskReportReaderService`, its listeners and their tests; remove `taskReport` a release later
- [ ] 3.4 Archive this change
