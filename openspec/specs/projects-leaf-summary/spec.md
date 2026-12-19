# projects-leaf-summary Specification

## Purpose
How the projects leaf reports a summary to a linked card on a host page, and how its empty state names the host object (a case or a client). Created by the archived change projects-leaf-summary.

## Requirements

### Requirement: The projects leaf reports a summary to a linked card

When the host passes `onSummary`, the projects leaf SHALL draw nothing and SHALL report, once the list has settled,
`{ count, noun, rows, actions }`: a row per listed project linking to it, "New project" when an object is in scope, and
"Open in Planninq". It SHALL report nothing while loading or after a failed read.

#### Scenario: a case without projects in the Gekoppeld card

- **GIVEN** a dossiq case without projects
- **THEN** the leaf reports count 0, the noun "projecten" and the actions "Nieuw project" and "Openen in Planninq"
- @e2e exclude The Gekoppeld card is drawn by dossiq, which the planninq CI stack does not install; planninq's part, what the leaf reports, is covered by tests/vitest/leafSummary.spec.js 'reports a zero count, the noun and the actions when there are no projects' and 'names the two header actions in Dutch as the Gekoppeld card shows them' (vitest)

### Requirement: The empty state names a case on a case

On a case the projects leaf's empty state SHALL read "No projects for this case yet" (nl "Nog geen projecten voor deze
zaak"); on other host objects it keeps "No projects for this client yet".

#### Scenario: the empty state on a case and on a client

- **GIVEN** the projects leaf on a dossiq case without projects, with the user's language set to Dutch
- **THEN** the empty state reads "Nog geen projecten voor deze zaak"
- **AND** on a client without projects it reads "Nog geen projecten voor deze klant"
- @e2e exclude The leaf renders inside dossiq's case page and a client page, which the planninq CI stack does not install; covered by tests/vitest/leafSummary.spec.js 'says "zaak", not "klant", on a case, in Dutch' and 'says "klant" on a client host, in Dutch' (vitest)
