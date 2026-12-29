## MODIFIED Requirements

### Requirement: The project wiki is one manifest page
The manifest SHALL declare the project wiki once, on `/projects/:id/wiki/:pageId?`, and SHALL NOT declare a second page for a single wiki page.

#### Scenario: A wiki page opens the wiki page
- **GIVEN** a project wiki page with id `p1`
- **WHEN** a user opens `/projects/<id>/wiki/p1`
- **THEN** the wiki page named `ProjectWiki` renders with `p1` open

#### Scenario: The wiki opens without a page
- **GIVEN** a project
- **WHEN** a user opens `/projects/<id>/wiki`
- **THEN** the same `ProjectWiki` page renders with no wiki page open
