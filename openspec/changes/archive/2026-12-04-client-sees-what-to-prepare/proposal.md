# A client sees what to prepare for the next visit

## Why

Board zuidwaard/PtProject gives the client a short list before a visit:
"Vandaag 14.00 uur: wat je kunt voorbereiden" (the meter cupboard free, someone
at home, the app on the phone, the radiators open, questions written down).
The portal showed the visit and who comes, but not what the client can do
beforehand: the task had no place for it, and its `checklist` is the crew's
own steps.

## What changes

- The `task` schema gains `clientPreparation` (task 0.16.0, register 0.46.0):
  up to twenty short texts the client reads in their portal before the visit,
  written by the planner.
- The `clientVisits` collection projects it, and the project page gains a rows
  block "What you can prepare" before "Who is coming": the next visit still to
  come (status open or in progress, earliest first, one row) with its date and
  title, and the list under it (portaliq `listField`). It leaves the page when
  no visit is coming.
- 5 catalogue keys in all 37 locales: the block label, the field's title and
  description, and the missing title and description of `project.clientReference`
  (check:schema-l10n was red on development).
- The zuidwaard set gives Wilma Brands' commissioning its five points.

Needs portaliq's `listField` on a rows block (portaliq
cloud/demo-business-row-list). Not in this change: the project documents of
the same board.
