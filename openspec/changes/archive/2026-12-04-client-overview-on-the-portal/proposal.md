# A client's portal opens on their own overview

## Why

A household signed in to the installer's customer portal lands on `/mijn` and
sees no overview from Planninq: its project and visits sit on two menu pages.
The business setup's board (zuidwaard/PtOverview) opens on a greeting, the
next visits and the project, so the client sees at once when the technician
comes and how far the job is.

## What changes

- The `client`/`customer` manifest gains a page `clientOverview` with
  `home: true` and `menu: false` (the menu's Overzicht already opens `/mijn`):
  a bare greeting (the portal places its own buttons beside it), the latest
  three visits as dated rows, the project as a card, and a link to the full
  project page.
- `clientProjects` and `clientAppointments` say their statuses in words
  through `fieldConfigs.status.valueLabels`.

Configuration of the contribution only; no new data, no new fields read.
