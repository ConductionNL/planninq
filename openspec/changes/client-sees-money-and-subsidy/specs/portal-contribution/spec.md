## ADDED Requirements

### Requirement: A client reads the money of their project (REQ-PC-017)

A `clientMoneyLine` names a project, a name and what the client reads, and
optionally an amount, a note, a callout and an order. The `client`/`customer` manifest MUST
declare a collection `clientMoney` over it, scoped to the client's own projects
through the project's `client` (one-hop join), not listable, projecting only the
name, what the client reads, the note, the callout, the order and the project. The project
page MUST show it as rows headed "Money and subsidy" after the documents, sorted
by order: the name as the title, what the client reads beside it and the note
under it, and nothing when the project has no lines. A line's callout MUST stand
once as an info callout under all the lines (portaliq `calloutField`), not under
that line. planninq's internal
`financeLine` MUST NOT be read by the portal.

#### Scenario: Wilma's money

- GIVEN Wilma Brands' project with six money lines
- WHEN she opens her project page in Dutch
- THEN "Geld en subsidie" lists "Offerte, geaccepteerd 4 november" with "€ 16.400 incl. btw", the deposit, the final invoice, the extra thermostat with "€ 185, open tot 12 december", "Subsidie ISDE 2026" with "€ 2.850 verwacht", and "Wie vraagt aan" with "Zuidwaard, met je machtiging van 4 november"
- AND under the lines stands the callout "De subsidie wordt op jouw rekening gestort, meestal binnen acht weken na de aanvraag. ..." (board zuidwaard/PtProject)

#### Scenario: another client's project

- GIVEN a money line on a project of another client
- THEN Wilma does not see it

#### Scenario: in English

- WHEN the page is in English
- THEN the card is headed "Money and subsidy"; the lines read as the office wrote them
