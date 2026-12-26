# Saved task reports run on OpenRegister's report engine

## Why
Planninq's report builder computes its figures itself: `src/utils/reportBuilder.js` builds one `dataSource.aggregate` per project and the page adds the buckets up, and exports and schedules do not exist for these reports. OpenRegister ships a report engine (`report-templates` schema, `POST /api/reports/generate`) that renders a template with the caller's rights and writes json, csv, xlsx, ods, html and pdf. Moving the saved reports onto it leaves Planninq with no report code of its own (epic ConductionNL/.github#1208, story ConductionNL/planninq#1763).

## What changes
- A saved report maps onto one `report-templates` object: `app` planninq, a `dataSource` over planninq's task schema with the report's projects and equality filters, and one `grouped` section with the report's grouping and count or sum (this change, story #1775).
- Saving in the builder writes that template, and a one-off repair step moves the existing `taskReport` objects (story #1776).
- The report page renders through the engine, exports use the engine's writers, and the old code goes (story #1777).

## Not in this change
- New report types. A saved report stays one grouping with one count or sum.
- Scheduling from the report page; the engine's scheduled reports can be pointed at a template afterwards.
