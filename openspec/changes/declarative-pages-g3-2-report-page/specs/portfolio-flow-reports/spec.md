## ADDED Requirements

### Requirement: A saved report is run on the server with the viewer's rights
The system MUST answer a saved report in one response: its buckets, added up over the projects the viewer may read, and how many of the report's projects are left out. The page that shows it MUST be declared in the manifest and name no component.

#### Scenario: The report is declared, not hand-written
- **GIVEN** the app's manifest
- **WHEN** the `ReportPage` entry is read
- **THEN** it is not a `type: "custom"` page and names no component
- @e2e exclude a manifest assertion: `tests/vitest/reportPageManifest.spec.js` reads the entry; the page renderer belongs to the library

#### Scenario: Buckets are added up across projects
- **GIVEN** a report grouped by status over two readable projects, each with open tasks
- **WHEN** the report is run
- **THEN** the buckets hold one row per status with the tasks of both projects added, largest first
- @e2e exclude API logic: `tests/Unit/Service/ReportTallyTest.php` and `ReportBucketsTest.php`

#### Scenario: Hidden projects are counted
- **GIVEN** a report over three projects of which the viewer may read two
- **WHEN** the report is run
- **THEN** only the two readable projects are counted and the answer says one of three is hidden
- @e2e exclude API logic: `tests/Unit/Service/ReportRunServiceTest.php::testOnlyReadableProjectsAreCountedAndTheRestIsReported`

#### Scenario: Only equality filters are applied
- **GIVEN** a report whose filters hold a known field with a scalar value and an unknown field
- **WHEN** its query is built
- **THEN** the known field is filtered by equality and the unknown one is ignored
- @e2e exclude API logic: `tests/Unit/Service/ReportQueryTest.php`

#### Scenario: A missing report shows the not-found state
- **GIVEN** a record id that does not exist or that the viewer may not see
- **WHEN** the page loads
- **THEN** the shared not-found state renders

- @e2e exclude the endpoint answers 404 for an unreadable report (`tests/Unit/Controller/ReportRunControllerTest.php::testAnUnreadableReportIs404`, `ReportRunServiceTest::testAnUnreadableReportIsNull`); the not-found state is the library's detail page over the record, and no stack was available for a Playwright case
