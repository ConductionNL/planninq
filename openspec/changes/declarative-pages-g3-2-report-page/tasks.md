# Tasks

- [x] 1. Move `@conduction/nextcloud-vue` to a release carrying nextcloud-vue#3767 (delivered in #3807, first in 2.313.0-dev.67)
- [x] 2. `GET /api/reports/{id}/run`: read-only, over the caller's readable projects, with unit tests
  - [x] 2.1 `ReportQuery`: a saved report as its grouped query, ported from `src/utils/reportBuilder.js`
  - [x] 2.2 `ReportBuckets`: per-project answers added up by key, largest first
  - [x] 2.3 `ReportVisibility`: how many of the report's projects the viewer cannot read
  - [x] 2.4 `ReportTally`, `ReportRunService` and `ReportRunController` with the route
- [x] 3. Declare `ReportPage` as a manifest page over the endpoint, with the owner's Edit button in a registered slot (`ReportOwnerActions`)
- [x] 4. Delete `src/views/ReportPage.vue` and the CSS and helpers only it used; update or remove its tests
- [x] 5.1 Manifest assertion (`tests/vitest/reportPageManifest.spec.js`) and endpoint tests
- [x] 5.2 No Playwright case: every scenario carries a reasoned `@e2e exclude` naming what covers it
