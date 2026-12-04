# A client sees who comes on the next visit

## Why

Board zuidwaard/PtProject puts the person who comes on the client's project
page: "Kees Rozendaal komt, met Niek en Youssef", with his initials and a line
on how he announces himself. The portal showed the visits but not who makes
them: a task's `assignedTo` and `sharedWith` are Nextcloud user ids, which a
client must never read.

## What changes

- The `task` schema gains `clientNote` (task 0.15.0, register 0.45.0): what the
  client reads about the visit in their portal, written by the planner.
- The `client`/`customer` manifest gains the collection `clientVisits` over the
  same tasks as `clientAppointments`, projecting `assignedTo` and `sharedWith`
  only as portaliq `render: user` columns, so the client reads names and never
  an id; not listable, it is part of the project page.
- The project page gains a rows block "Who is coming" after the steps: the next
  visit still to come (`rowsWhen` status open or in progress, sorted by start
  date, one row), the technician's initials (`avatarField`), the title
  "{assignedTo} is coming, with {sharedWith}" and the client note as sub line;
  it leaves the page when no visit is coming.
- `PortalManifestWords` also translates `titleTemplate`.
- 4 catalogue keys in all 37 locales.
- The zuidwaard set gives Wilma Brands' commissioning visit its client note.

Needs portaliq's `rowsWhen`, `avatarField` and list-in-words (portaliq
cloud/demo-business-visitor-row). Not in this change: the checklist 'wat je
kunt voorbereiden' and the project documents of the same board.
