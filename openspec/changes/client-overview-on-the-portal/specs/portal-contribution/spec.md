## ADDED Requirements

### Requirement: A client's portal opens on their own overview (REQ-PC-011)

The `client`/`customer` manifest MUST carry exactly one page with `home: true`,
kept out of the menu, that opens with a greeting block without an action of
its own, followed by the client's latest three visits (newest first, as dated
rows with their status in words) and their project as a card, with a link to
the project page. Every field a block names MUST be one its collection
projects.

#### Scenario: Wilma on the day of the commissioning

- GIVEN Wilma Brands signed in on the installer's portal, her heat pump project active, a visit yesterday, one today and one tomorrow
- WHEN she opens `/mijn`
- THEN it greets her by her first name
- AND lists tomorrow's, today's and yesterday's visit with their dates and status ("Gepland", "Gedaan")
- AND shows "Warmtepomp Dijkweg 14" as "Loopt", with a link to "Mijn project"
