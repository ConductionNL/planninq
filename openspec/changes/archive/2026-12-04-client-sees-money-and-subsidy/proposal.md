# Proposal: client-sees-money-and-subsidy

## Why

Board [zuidwaard/PtProject](https://identity.conduction.nl/screens/board?id=zuidwaard/PtProject) ends the client's project page with a card "Geld en subsidie": the accepted quote, the deposit, the final invoice, an extra, the ISDE subsidy, who applies for it, and a note on when the subsidy is paid. Mijn Zuidwaard's "Mijn project" had every other card of the board but this one (helper-portaliq-1, 3 Dec 23:48Z).

The quote and the invoices live in shillinq and the subsidy lives nowhere, and portaliq composes a page only from blocks of its own contribution. So the card is what the office writes for the client on the project, in the client's words, the way `clientNote` and `clientPreparation` already are. The bookkeeping stays in shillinq; planninq's own `financeLine` (budgets and costs) stays internal.

## What Changes

- New schema `clientMoneyLine` (register 0.48.0): a line about money the client reads on their project page. Project, name, what the client reads (`value`, such as "€ 185, open tot 12 december"), the amount as a number, a note and an order.
- The `client`/`customer` manifest gains the collection `clientMoney`, read through the client's own projects (the same one-hop join as the phases and appointments), not listable, fields without staff or ids other than the project.
- The project page gets a rows block "Money and subsidy" after the documents: the line's name, what the client reads beside it (`statusNoteField`), the note under it, in the office's order.
- The zuidwaard set gives Wilma Brands' project its six lines, as the board draws them; the mock register three lines.
- 4 catalogue keys in all 37 locales.

## Not in this change

- The board's link "Facturen" in the card head (portaliq's collection block has no heading link).
- The note as a separate callout under the list: it stands under the subsidy line it is about.
- Reading the amounts live from shillinq's invoices: that needs portaliq to compose one page from two contributions.
