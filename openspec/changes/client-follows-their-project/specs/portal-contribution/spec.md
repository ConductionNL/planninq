## ADDED Requirements

### Requirement: A client reads their own projects and follows them through the project (REQ-PC-010)

The provider MUST serve the `client` (an organisation) and `customer` (a household) audiences with one read-only manifest. The
client's projects MUST be the `project` rows whose `client` equals the
account's claim `planninq.clientRef`. The `projectPhase` and `task` rows MUST be
read through a one-hop reverse join on those projects (`via` on
`project.client`, `match: scopeField`), never by a field copied onto them. An
account without the claim MUST read nothing. Every collection MUST be
field-projected and MUST NOT carry Nextcloud user ids, budget, billing,
health, board or case fields.

#### Scenario: Wilma follows her heat pump

- GIVEN a project whose `client` is the pipelinq client of Wilma Brands, with six phases and five tasks
- AND Wilma's portal account (audience `customer`) holding `claims.planninq.clientRef` with that client's uuid
- WHEN she opens "Mijn project"
- THEN she sees that project, its steps in order and the visits with their dates
- AND nothing of another client's projects

#### Scenario: no claim, no rows

- GIVEN a `client` or `customer` account without `claims.planninq.clientRef`
- WHEN it reads any of the three collections
- THEN it gets no rows
