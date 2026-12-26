# Design: saved task reports on the report engine

## Decisions

### D1. One saved report is one template with one grouped section
A `taskReport` stores projects, equality filters, a grouping, a count or a sum and a display. That is exactly one engine section of type `grouped`:

| taskReport | report-templates |
| --- | --- |
| `title`, `description` | `name`, `description` |
| (generated) | `slug`: `task-report-` plus the report's uuid, so a re-run of the move finds the template it made |
| | `app`: `planninq` |
| `projects` | `dataSource.filters.project`: the list of project ids |
| `filters` (equality only, `REPORT_FILTER_FIELDS`) | the same keys in `dataSource.filters` |
| `groupBy` | `sections[0].groupBy` |
| `metric` count or sum, `sumField` | `sections[0].metric`, and `sections[0].field` for a sum |
| `display` | kept as `x-planninq-display` on the section: the engine renders data, the page draws it |
| | `dateField`: `_created` (the engine's default), the field a period narrows; the builder has no period, so a render without one covers all time |
| | `formats`: csv, xlsx, ods, html, pdf |

The mapping is one pure function, `taskReportToTemplate` in `src/utils/reportTemplate.js`, so the save path (#1776), the one-off move (#1776, which runs the same rules in PHP) and the tests share one definition. It applies the same guards as `reportDataSource`: an unknown grouping falls back to `status`, an unknown sum field to `storyPoints`, and a filter on a field outside `REPORT_FILTER_FIELDS` or with a non-scalar value is dropped.

### D2. The figures are counted once, over all projects, with the viewer's rights
Today the page asks one aggregation per readable project and adds the buckets up (`mergeBuckets`). The engine counts the whole `dataSource` in one aggregation with the caller's rights, so tasks in a project the viewer cannot read are not counted, which is the same result. The only visible difference: buckets come back in the engine's order, so the page sorts them largest first itself, as `mergeBuckets` does now. Story #1777 proves equality on a fixture. If the engine's aggregation does not accept a list as "one of these values" for `project`, #1777 falls back to one section per project and adds them up on the page; that is the only branch left open here.

### D3. Sharing: the template's own rights, not the engine's `audience`
The engine's `audience` limits who may render a template by Nextcloud group and organisation. A shared planninq report is read by every person who can read one of its projects, which is per user and changes with project membership; no group expresses it. So the template keeps planninq's current rule on the template object itself: `owner`, `shared`, `readers` and `readerGroups` are copied onto it, and `TaskReportReadersListener` keeps `readers` and `readerGroups` up to date as it does for `taskReport` now, until #1777 replaces it with a listener on the template. No `audience` is set. Because every render runs with the viewer's rights (D2), a reader never sees a task they could not open anyway; the read rule only decides whether the report is listed and openable.

The `report-templates` schema in OpenRegister lists templates by its own access rules. Whether it already allows owner-or-reader rules like `taskReport`'s, or needs them added, is checked in #1776; if it needs an OpenRegister change, that is a story in openregister before #1776 can merge.

### D4. The old schema goes after one release
`taskReport` stays in the register for one release after the move, read-only, so a rollback still finds the data. #1777 removes it in the following release.
