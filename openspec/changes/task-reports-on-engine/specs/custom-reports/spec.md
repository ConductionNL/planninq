# custom-reports delta

## ADDED Requirements

### Requirement: A saved report is a report template on OpenRegister's engine

A report a user saves in the builder MUST be stored as one OpenRegister `report-templates` object with `app` planninq, a data source over Planninq's tasks narrowed to the report's projects and equality filters, and one grouped section with the report's grouping and its count or sum. Fields outside the builder's filter fields, non-scalar filter values, an unknown grouping and an unknown sum field MUST be mapped the way the builder treats them today.

#### Scenario: One saved report maps to one template

- **GIVEN** a saved report over two projects, with the filter status "open", grouped by status, summing story points
- **WHEN** it is mapped onto a report template
- **THEN** the template has `app` planninq, a data source over register planninq and schema task filtered on both projects and on status "open"
- **AND** it has one grouped section by status with the metric sum over `storyPoints`

#### Scenario: Unknown values fall back as in the builder

- **GIVEN** a saved report grouped by a field the builder does not offer, with a filter on an unknown field and a list as a filter value
- **WHEN** it is mapped onto a report template
- **THEN** the section groups by status and counts tasks
- **AND** neither filter is in the template

#### Scenario: Existing reports move once

- **GIVEN** saved `taskReport` objects on an existing instance
- **WHEN** the repair step runs twice
- **THEN** every saved report has become exactly one template with the same filters, grouping, metric, owner and sharing
- **AND** no secret, token or password is copied

#### Scenario: The report page reads the engine

- **GIVEN** a saved report template of Planninq
- **WHEN** a user opens it or exports it
- **THEN** the figures come from OpenRegister's report render with the user's own rights, and an export from the engine's csv, xlsx, ods, html or pdf writer
- **AND** the figures equal what the old per-project aggregation gave on the same tasks
