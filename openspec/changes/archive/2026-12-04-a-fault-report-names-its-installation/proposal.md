# Proposal: a-fault-report-names-its-installation

## Why

Board zuidwaard/PtFault: Wilma Brands reports a fault in Mijn Zuidwaard. She
picks one of her installations and may add a photo of the display. The report
becomes a storing for the storingsdienst: a task in the project Storingen en
service. A task cannot say which installation it is about, cannot keep a
photo as a file, and the portal cannot create one.

## What changes

- task 0.17.0: `installation` (reference to an installation) and `photos`
  (up to five files); `create` also grants `app:portaliq`. The project member
  listener already lets a create without a user through and stamps the
  project's members on it. Register 0.50.0.
- `Photos` in the 37 catalogues.

## Impact

- `lib/Settings/planninq_register.json`, `l10n/*`, the register import golden.
- The fault form itself is configuration in portaliq's part of the zuidwaard
  example set; it sends the answers planninq has no property for into the
  task's description (portaliq `summaryAt`).
