## ADDED Requirements

### Requirement: A client sees what to prepare for the next visit (REQ-PC-015)

A task MAY carry `clientPreparation`, up to twenty short texts the client reads
before the visit. The `client`/`customer` manifest's visits collection MUST
project it, and the project page MUST show the next visit still to come (status
open or in progress, earliest start first) with its date and title and those
texts as a list under it; without a coming visit the block MUST leave the page.

#### Scenario: Wilma on the day of the commissioning

- GIVEN Wilma Brands' commissioning today open, with five points such as "De meterkast is bereikbaar en er is een vrije groep (dat hebben we op dag 2 al gedaan)."
- WHEN she opens her project page in Dutch
- THEN "Wat je kunt voorbereiden" shows the commissioning, dated today, with the five points under it

#### Scenario: in English

- WHEN the page is in English
- THEN the block is headed "What you can prepare"; the points stay as the planner wrote them
