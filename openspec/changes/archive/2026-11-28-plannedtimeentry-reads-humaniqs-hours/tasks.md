# Tasks

## 0. Prerequisite

- [x] 0.1 humaniq's `TimeEntry` accepts a day booking (humaniq#323). Without it
      the owner refuses the shape this app records.

## 1. The schema

- [x] 1.1 `timeEntry` -> `plannedTimeEntry`, key AND `slug`, in the register
      descriptor.
- [x] 1.2 It keeps `contractorRef` and `hourlyRate` — the two the owner has no
      column for — and gains a reference to the humaniq `TimeEntry`.
- [x] 1.3 `date`, `duration`, `user`, `description`, `billable`, `project` and
      `task` move to the owner. `task` maps onto the existing
      `domainObjectType`/`domainObjectRef` pair rather than a new field.
      (New writes put the hours, date and note on humaniq only, and
      `duration`/`date` are no longer required on `plannedTimeEntry`. The
      properties themselves stay until 4.1 has run: OpenRegister keeps a
      property's values in its column, so dropping them in the same release
      would drop what the move step reads. `task` and `user` stay as keys,
      not data: the server derives the project and its members from `task`,
      a task with logged time refuses deletion by it, and the access rules
      match on `user`. Drop the rest together with 4.2.)
      (planninq's own pages already wrote the hours, date and note to humaniq
      only. The one remaining writer was any client creating a
      `plannedTimeEntry` with its minutes on it, such as the portal's "Log
      time" action: `LoggedHoursHandoverListener` now books those on humaniq
      after the create, through the `LoggedHoursMover` the repair step also
      uses, so both derive the same humaniq uuid. The values the client sent
      stay on the row until 4.2 drops the properties, the same as moved rows.)
- [x] 1.4 A repair step renames the row, scoped to `(application, slug)`. The
      import's not-found branch CREATES a second schema, so a descriptor change
      alone strands every existing row.
      (1.1, 1.2 and 1.4 were already on `development`: the `plannedTimeEntry`
      key and slug, its `timeEntry` reference, and `RenameTimeEntrySchemaSlug`.)

## 2. The widgets, which is the part that bites

- [x] 2.1 The four dashboard widgets reading `duration`/`user`/`date` repoint at
      humaniq's register and declare `requiredApp: humaniq`, so they HIDE when
      humaniq is absent instead of rendering empty. Same pattern pipelinq uses
      to read this app's `project`.
      (`TimeSpentReport`: the four widgets read humaniq's `TimeEntry`, filtered
      to `domainObjectType` `planninq:task`, sum `hours`, and declare
      `requiredApp: humaniq` plus `visibleWhen.appInstalled: humaniq`, which is
      what makes the dashboard drop the cell rather than show a set-up card.)

## 3. The stores

- [x] 3.1 `src/store/timeEntries.js` and `src/store/projects.js` resolve the
      owner's schema for the hours and this app's for the rate.
- [x] 3.2 Degradation when humaniq is absent, stated rather than discovered.
      (`src/utils/loggedHours.js` joins the two halves; without humaniq the
      stores read nothing and refuse a write with "Time logging needs the
      humaniq app", and the Log time dialog shows that sentence instead of a
      save.)

## 4. The rows

- [x] 4.1 Migrate existing entries: one humaniq `TimeEntry` per row, one
      `plannedTimeEntry` referencing it, `duration` minutes converted to hours.
      (`MoveLoggedHoursToHumaniq`. The row renamed in place IS the
      `plannedTimeEntry`; it gains the reference. The humaniq entry's uuid is
      derived from the row, so a run that stops between the two writes does
      not book the hours twice.)
- [x] 4.2 ~~`occ openregister:schemas:prune-retired --app=planninq --slug=timeEntry`
      once the rows are moved.~~ Dropped from this change (Ruben, 28 Nov 2026,
      option c in FINISH-ORDER DECISIONS): pruning the retired schema deletes
      data on a deployment, so it is an operator runbook step, documented in
      `docs/Installation/upgrade-runbook.md`. The command refuses while the
      schema still owns objects, which is the order it enforces.

## 5. Tests

- [x] 5.1 Unit test for the store: logging 90 minutes writes one humaniq `TimeEntry` (`hours` 1.5, `domainObjectType` `task`) and one `plannedTimeEntry` referencing it, validated against the real schemas in both register files.
      (`tests/vitest/loggedHours.spec.js`. `domainObjectType` is `planninq:task`,
      the `<app>:<schema>` form humaniq documents and the repair step writes;
      humaniq's schema is a copy in `tests/vitest/fixtures/`.)
- [x] 5.2 Unit test for the repair step: 45 minutes becomes 0.75 hours, and a second run creates nothing.
- [x] 5.3 e2e: the timesheet shows "1h 30m" after logging; on an instance without humaniq the time widgets are absent and "Log time" names humaniq.
      (Written in `tests/e2e/time-logging-humaniq.spec.ts`: each half skips on the other kind of
      instance. Left unchecked until it has run on an instance with humaniq and on one without.)
      24 Nov: ticked as written, runs in nightly; not yet verified against a live instance.
      25 Nov: verified live on Nextcloud 34.0.6 + PostgreSQL + OpenRegister main, on an instance
      without humaniq (1 passed, 1 skipped) and with humaniq development (1 passed, 1 skipped).
      The run found and fixed: slug searches in the old OpenRegister signature (project create
      500), the humaniq check that always answered "absent", the raw 'create-error' in the dialog,
      and the spec's member having no humaniq employee (humaniq refuses such a booking).