# The Portfolio page as a declared report page

## Why

`Portfolio` on `/portfolio` is a routed `type: "custom"` page (planninq#2063, split from planninq#1983). Its component, `src/views/Portfolio.vue` (607 lines), loads every active project and then every project's tasks in the browser, and adds them up itself. That is slow for a large portfolio, and it is the reason the page could not be declared: there was no record and no endpoint to bind a shared page to.

The library can now bind a report page to one aggregate endpoint (nextcloud-vue#3767, delivered in #3807): widgets that declare the same `endpointSource` share one request and each reads its own part with `responsePath`, and a page filter writes its value into the request parameters.

## What the page offers today

Every one of these stays reachable, with the same rights check (the caller sees only projects and tasks they may read):

| Function | Today | In the declared page |
| --- | --- | --- |
| Per person or per project | Two toggle buttons | A `segmented` page filter `view` |
| Narrow to a portfolio | `NcSelect` over the portfolios | A `select` page filter `portfolio` |
| Narrow to projects | A multi-select over the active projects | A page filter `projects` |
| Per person: open, overdue, hours left, tasks without an estimate, due in 14 days, shared | A hand-drawn table | An object table over `responsePath: "people"` |
| A person's breakdown per project | A row that expands | A `breakdown` column of the people rows, one line per project |
| Per project: members, open, overdue, open work | A hand-drawn table | An object table over `responsePath: "projects"` |
| No open work | A note | The object table's empty state |

## What changes

- A new read-only endpoint `GET /api/capacity` (`CapacityController`) answers the whole report in one response: `{ people: [...], projects: [...] }`, for the `view`, `portfolio` and `projects` asked. A new `CapacityReport` service computes it on the server from the projects and tasks the caller may read, through OpenRegister's object service, so the rights check is the same as today's reads.
- `Portfolio` becomes a `type: "dashboard"` page in `src/manifest.json` with the three page filters and two object-table widgets over that endpoint. It names no component.
- `src/views/Portfolio.vue` is deleted, with the CSS and the helpers only it used.
- `@conduction/nextcloud-vue` moves from `2.313.0-dev.18` to a release that carries #3807 (2.313.0-dev.67 or later).

## Impact

- `lib/Controller/CapacityController.php`, `lib/Service/CapacityReport.php`, `appinfo/routes.php`, with unit tests.
- `src/manifest.json`, `src/registry.js`, `src/views/Portfolio.vue` (removed), `package.json`.
- Spec `people-capacity`: the report is declared over the capacity endpoint.

## Still open in this change (work in progress on the branch)

The first declaration (both tables on one page, narrowed by a portfolio filter) differs from the old page in four ways that are not settled yet:

- The person / project toggle is replaced by showing both tables; a `segmented` page filter with `responsePath: "@workspace.view"` is the way back to one table.
- The multi-select of projects has no page-filter equivalent yet (page filters are single-value).
- People show as user ids and the time left as minutes; the endpoint should answer display names and hours.
- A person's breakdown per project is in the response but not drawn.
