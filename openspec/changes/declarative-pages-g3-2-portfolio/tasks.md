# Tasks

- [x] 1. Move `@conduction/nextcloud-vue` to a release carrying nextcloud-vue#3767 (delivered in #3807, first in 2.313.0-dev.67)
- [x] 2. `GET /api/capacity`: `CapacityController` and `CapacityReport`, read-only, over the caller's readable projects and tasks, with unit tests
  - [x] 2.1 `CapacityTally`: the per-person counts, ported from `src/utils/portfolioHelpers.js`, with unit tests
  - [x] 2.2 `CapacityReport`: read the caller's active projects (optionally one portfolio or chosen projects) and their tasks, and add the per-project rows
  - [x] 2.3 `CapacityController` and the route
- [x] 3. Declare `Portfolio` as a dashboard page with the `portfolio` page filter and two object tables (the person and project tables, both shown, replace the view toggle and the project multi-select) over `/api/capacity`
- [x] 4. Delete `src/views/Portfolio.vue` and the CSS and helpers only it used; update or remove its tests
- [x] 5. Manifest assertion, endpoint tests and a Playwright check of the portfolio filter (`tests/e2e/portfolio-capacity.spec.ts`)
