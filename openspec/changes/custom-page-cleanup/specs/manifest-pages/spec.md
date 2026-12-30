## MODIFIED Requirements

### Requirement: The project wiki is one manifest page
The manifest SHALL declare the project wiki once, on `/projects/:id/wiki/:pageId?`, and SHALL NOT declare a second page for a single wiki page.

#### Scenario: A wiki page opens the wiki page
@e2e exclude covered by tests/e2e/project-wiki.spec.ts (it opens a wiki page by its URL and follows a tree link to a child page) and tests/vitest/wikiRoute.spec.js (the one route with an optional page id)
- **GIVEN** a project wiki page with id `p1`
- **WHEN** a user opens `/projects/<id>/wiki/p1`
- **THEN** the wiki page named `ProjectWiki` renders with `p1` open

#### Scenario: The wiki opens without a page
@e2e exclude covered by tests/e2e/project-wiki.spec.ts (it opens the wiki root of a project) and tests/vitest/wikiRoute.spec.js (the one route with an optional page id)
- **GIVEN** a project
- **WHEN** a user opens `/projects/<id>/wiki`
- **THEN** the same `ProjectWiki` page renders with no wiki page open
