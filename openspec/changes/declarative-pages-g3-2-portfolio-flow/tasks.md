# Tasks

- [ ] 1. Check that `@conduction/nextcloud-vue` in `package.json` is a release carrying nextcloud-vue#3767 (delivered in #3807, first in 2.313.0-dev.67); bump it if not
- [ ] 2. `GET /api/portfolio-flow`: `FlowController::combined` and `PortfolioFlowCombiner`, read-only, over the flow of the caller's readable projects, with unit tests
  - [x] 2.1 `PortfolioFlowCombiner`: add the chosen projects' flows up into `combined`, ported from `combineProjectFlows` in `src/utils/flowChart.js`, with unit tests
  - [x] 2.2 `FlowController::combined` and the route
- [ ] 3. `PortfolioFlow`: declare as a dashboard with the `portfolio`, `period` and `projects` page filters and chart widgets over `/api/portfolio-flow`
- [ ] 4. Delete `src/views/PortfolioFlow.vue` and any CSS and helpers only it used, and update or remove its specs
- [ ] 5. Manifest assertion, endpoint tests and a Playwright check of the portfolio filter
