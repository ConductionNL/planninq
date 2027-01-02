# The ReportPage as a declared report page

## Why

`ReportPage` on `/reports/custom/:id` is a routed `type: "custom"` page (planninq#2061, split from planninq#1983). Its component, `src/views/ReportPage.vue` (276 lines), reads a saved report, calls OpenRegister's grouped aggregation once per project from the browser, adds the answers up and draws a table, bars or a donut by hand.

The library can now bind a report page to one aggregate endpoint (nextcloud-vue#3767, delivered in #3807). The page becomes config once the server answers a saved report in one response.

## What the page offers today

Every one of these stays reachable, with the same rights check (only projects the viewer may read are counted):

| Function | Today | In the declared page |
| --- | --- | --- |
| Run a saved report | Browser calls per project | One `GET /api/reports/{id}/run` |
| Table, bars or donut | Hand-drawn | A table or chart widget over `responsePath: "buckets"` |
| How many projects are hidden | A note | A count widget over `responsePath: "visibility"` |
| Edit the report (owner) | A button opening the builder | The page's edit action |
| Unknown or unreadable report | An error note | The shared not-found state |

## What changes

- New read-model classes that turn a saved report into its grouped query and add the per-project answers into buckets: `ReportQuery`, `ReportBuckets`, `ReportVisibility`.
- Next steps: a read-only `ReportRunController` and route, the manifest entry, deleting `ReportPage.vue`.
- `@conduction/nextcloud-vue` moves to a release that carries #3807 (2.313.0-dev.67 or later).

## Impact

- `lib/Service/ReportQuery.php`, `ReportBuckets.php`, `ReportVisibility.php` with unit tests.
- Later steps: `lib/Controller`, `appinfo/routes.php`, `src/manifest.json`, `src/registry.js`, `src/views/ReportPage.vue` (removed), `package.json`.

## Deliberate differences from the old page

- The report's display setting (table, bars or donut) no longer picks one drawing: the page shows the results table and a bar chart together, both from the one response.
- The title and description are the record's, shown by the shared detail header; the hidden-projects note is a count widget, "Projects you cannot see", instead of a sentence.
