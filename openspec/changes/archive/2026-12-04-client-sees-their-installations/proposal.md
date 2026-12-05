# A client sees what was installed at their address

## Why

The business setup's board zuidwaard/PtOverview ends the customer's overview
with "Je installaties": the heat pump that is being installed and the solar
panels that have been in use since 2024, each with its address, when it went
into use and its warranty. No app keeps a record of what a company installed
at a client's address, so the portal could not show the card.

## What changes

- New schema `installation` in the planninq register (0.44.0): something
  installed at a client's address that the team looks after. Name, client
  (pipelinq), optional project, address, status (planned, being installed,
  in use, out of use), installed on, in use from, warranty in years and a
  short note the client reads. Staff read and edit it; only an admin deletes.
- The `client`/`customer` manifest gains the collection `clientInstallations`
  (scoped on the client claim, no join) and a rows block "Your installations"
  on the overview, after the messages: status in words, the sub line from
  portaliq's `subtitleTemplate` (planned or being installed: address, in use
  from, warranty; in use: address, placed, note).
- `PortalManifestWords` also translates `subtitleTemplate(s)`, as shillinq's does.
- 13 catalogue keys in all 37 locales.
- The zuidwaard example set gets three installations: Wilma Brands' heat pump
  (being installed, in use from today) and solar panels (in use since June
  2024), and Garage Van Rijn's roof panels (planned).

Not in this change: the card's "Documenten" link and the maintenance contract
text under it (no source page or block yet).
