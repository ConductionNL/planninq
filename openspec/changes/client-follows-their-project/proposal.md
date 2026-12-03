# A client follows their project in the portal

## Why

A household that orders a heat pump wants to see, in the company's customer
portal, how far the installation is and when the technician comes. Planninq
holds that: the project names its client (`project.client`, the pipelinq
client), the phases are the steps, the tasks are the visits. Its portal
contribution served only external contractors, so a signed-in client saw
nothing from Planninq.

## What changes

- The provider also serves the `client` (organisation) and `customer`
  (household) audiences, read-only, with one manifest.
- The client's projects: `project.client` equals the account's claim
  `planninq.clientRef`. Phases and tasks follow through their project (one-hop
  reverse join), so no client field is copied onto them.
- Every collection is field-projected; staff, budget, billing, health, board
  and case fields stay with the office.
- Two pages in the group "Mijn project": the project with its steps, and the
  appointments.

## Out of scope

Writing back (signing off a delivery) and a client field on tasks.
