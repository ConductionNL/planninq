# The PortfolioFlow page as a declared dashboard

## Why

`PortfolioFlow` on `/portfolio/flow` is a routed `type: "custom"` page (planninq#2062, split from planninq#1983). Its component, `src/views/PortfolioFlow.vue` (218 lines), loads the flow of every readable project in a portfolio from `GET /api/portfolios/{id}/flow`, adds the projects up in the browser (`combineProjectFlows`) and draws the result with the hand-written `FlowCharts` component. It cannot be declared today because no shared page type offers a portfolio pick, a period pick and a per-project include filter over one aggregate.

The library binds a dashboard to one aggregate endpoint (nextcloud-vue#3767, delivered in #3807): widgets that declare the same `endpointSource` share one request, each reads its own part with `responsePath`, and a page filter writes its value into the request parameters. The sibling story planninq#2063 (the Portfolio page) uses exactly this.

## What the page offers today

Every function stays reachable, with the same rights check (the caller sees only projects they may read):

| Function | Today | In the declared page |
| --- | --- | --- |
| Pick a portfolio | `NcSelect` over the portfolios | A `select` page filter `portfolio` |
| Pick a period (30, 90, 180 days) | `NcSelect` over `flowPeriods` | A `segmented` page filter `period` |
| Leave a project out and take it back in | A checkbox per project, recalculated in the browser | A `projects` page filter; the endpoint adds up only the projects asked for |
| Cumulative flow chart | `FlowCharts` | A chart widget over `responsePath: "combined.days"` |
| Throughput and cycle time | `FlowCharts` | Chart and stats widgets over `combined.finished` and `combined.summary` |
| Projects without history | A note in `FlowCharts` | The stats widget's `withoutHistory` line |
| More than 50 projects | A note with the skipped count | The same note, from `skipped` |
| No portfolios | An empty state | The dashboard's empty state |

## What changes

- `GET /api/portfolios/{id}/flow` keeps answering as today. A new read-only endpoint `GET /api/portfolio-flow` (`PortfolioFlowController`) answers the summed flow for the `portfolio`, `period` and `projects` asked: `{ combined: { columns, days, finished, summary, withoutHistory }, projects: [...], skipped }`. The summing moves from `combineProjectFlows` in the browser to a `PortfolioFlowReport` service on the server, over the flow the caller may already read, so the rights check is the same.
- `PortfolioFlow` becomes a `type: "dashboard"` page in `src/manifest.json`, with the three page filters and chart widgets over that endpoint. It names no component.
- `src/views/PortfolioFlow.vue` is deleted, with its CSS and the helpers only it used. `FlowCharts` stays while the project Flow tab uses it.
- `@conduction/nextcloud-vue` moves from `2.313.0-dev.18` to a release that carries #3807 (2.313.0-dev.67 or later), as in planninq#2063.

## Impact

- `lib/Controller/PortfolioFlowController.php`, `lib/Service/PortfolioFlowReport.php`, `appinfo/routes.php`, with unit tests.
- `src/manifest.json`, `src/registry.js`, `src/views/PortfolioFlow.vue` (removed), `package.json`.
- Spec `flow-metrics`: the portfolio flow report is declared over the endpoint.

## Deliberate differences from the old page

- The include and exclude checkboxes become a page filter whose value is the chosen project ids, so the recalculation happens on the server and the page reloads the widgets instead of recomputing in place.
- The chart drawing follows the shared chart widgets; the fleet's chart look replaces the local one.
