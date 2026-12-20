# Spec: Register Schemas

**Capability:** register-schemas
**Status:** draft
**Change:** register-schemas
**Feature tier:** MVP

---

## Purpose

<!-- @e2e exclude pure-backend spec: all scenarios concern PHP file content inspection, OpenRegister API validation (HTTP responses), install-time repair steps, and version-skip logic — no browser UI surface exists for any scenario -->

This spec defines the requirements for the Planninq OpenRegister schema definitions. The register file declares the data model that all Planninq features are built upon. Correct schema definitions, seed data, and import behaviour are prerequisites for every other Planninq capability.

---

## Requirements

### Requirement: The core schemas are defined [MVP]

The register file MUST declare at least the core schemas `task`, `project`, `column`, `plannedTimeEntry`, `label`, and `dependency` in `components/schemas`. The placeholder `example` schema MUST NOT be present, and neither may the retired `timeEntry` schema: logged hours live on humaniq's `TimeEntry` and planninq keeps a `plannedTimeEntry` (see the time-hours-owner spec). Later changes add further schemas; the full list is in the project-delivery spec.

#### Scenario: Register file contains required schemas
- @e2e exclude schema declaration in a JSON file with no screen, covered by PHPUnit (tests/unit/Settings/RegisterRequiredFieldsTest.php::testNoExampleSchemaAndCoreSchemasPresent)

- GIVEN the file `lib/Settings/planninq_register.json` is loaded
- WHEN its `components.schemas` keys are enumerated
- THEN the keys MUST include `task`, `project`, `column`, `plannedTimeEntry`, `label`, and `dependency`
- AND the keys `example` and `timeEntry` MUST NOT be present

#### Scenario: Task schema has required fields declared
- @e2e exclude schema declaration in a JSON file with no screen, covered by PHPUnit (tests/unit/Settings/RegisterRequiredFieldsTest.php::testTaskRequiresTitleAndStatusWithOpenDefault)

- GIVEN the `task` schema definition
- WHEN its `required` array is inspected
- THEN it MUST contain `title` and `status`
- AND the `status` property MUST declare the enum `["open","in_progress","blocked","done","cancelled"]` with default `"open"`

#### Scenario: Project schema has required fields declared
- @e2e exclude schema declaration in a JSON file with no screen, covered by PHPUnit (tests/unit/Settings/RegisterRequiredFieldsTest.php::testProjectRequiresTitleAndStatusWithActiveDefault)

- GIVEN the `project` schema definition
- WHEN its `required` array is inspected
- THEN it MUST contain `title` and `status`
- AND the `status` property MUST declare the enum `["active","archived","completed","cancelled","requested","rejected"]` with default `"active"` (`requested` and `rejected` belong to the project request flow)

#### Scenario: Column schema has required fields declared
- @e2e exclude schema declaration in a JSON file with no screen, covered by PHPUnit (tests/unit/Settings/RegisterRequiredFieldsTest.php::testColumnRequiresTitleProjectOrderWithActiveType)

- GIVEN the `column` schema definition
- WHEN its `required` array is inspected
- THEN it MUST contain `title`, `project`, and `order`
- AND the `type` property MUST declare the enum `["active","done"]` with default `"active"`

#### Scenario: PlannedTimeEntry schema has required fields declared
- @e2e exclude schema declaration in a JSON file with no screen, covered by PHPUnit (tests/unit/Settings/RegisterRequiredFieldsTest.php::testPlannedTimeEntryRequiresTaskAndUser)

- GIVEN the `plannedTimeEntry` schema definition
- WHEN its `required` array is inspected
- THEN it MUST contain `task` and `user`
- AND `task` MUST be declared as `type: string` with `format: uuid`

#### Scenario: Label schema has required fields declared
- @e2e exclude schema declaration in a JSON file with no screen, covered by PHPUnit (tests/unit/Settings/RegisterRequiredFieldsTest.php::testLabelRequiresTitleAndColorWithBrandDefault)

- GIVEN the `label` schema definition
- WHEN its `required` array is inspected
- THEN it MUST contain `title` and `color`
- AND the `color` property MUST declare the default `"#4376FC"`

#### Scenario: Dependency schema has required fields declared
- @e2e exclude schema declaration in a JSON file with no screen, covered by PHPUnit (tests/unit/Settings/RegisterRequiredFieldsTest.php::testDependencyRequiresBlockerAndBlockedAsUuids)

- GIVEN the `dependency` schema definition
- WHEN its `required` array is inspected
- THEN it MUST contain `blocker` and `blocked`
- AND both properties MUST be declared as `type: string` with `format: uuid`

### Requirement: Schema validation enforced by OpenRegister [MVP]

OpenRegister MUST enforce `required` constraints declared in each schema when objects are created or updated via the API.

#### Scenario: Task creation without title is rejected

- @e2e exclude an API contract with no screen; covered by tests/integration/planninq-api-schema-validation.postman_collection.json 'Task creation without a title is rejected' (newman)

- GIVEN the `task` schema is registered in OpenRegister
- WHEN the API receives a POST request to create a task without a `title` field
- THEN OpenRegister MUST return HTTP 400
- AND the response MUST contain a validation error referencing `title`

#### Scenario: Task creation with invalid status enum is rejected

- @e2e exclude an API contract with no screen; covered by tests/integration/planninq-api-schema-validation.postman_collection.json 'Task creation with an unknown status is rejected' (newman)

- GIVEN the `task` schema is registered in OpenRegister
- WHEN the API receives a POST request with `status: "unknown"`
- THEN OpenRegister MUST return HTTP 400
- AND the response MUST contain a validation error referencing `status`

#### Scenario: Label creation without color defaults to #4376FC

- @e2e exclude an API contract with no screen; covered by tests/integration/planninq-api-schema-validation.postman_collection.json 'A label without a colour gets the default colour' (newman)

- GIVEN the `label` schema is registered in OpenRegister
- WHEN the API receives a POST request with only a `title` field (no `color`)
- THEN OpenRegister MUST store the label with `color: "#4376FC"`
- AND the response MUST include the default value

---

### Requirement: Idempotent import [MVP]

Re-importing the register file MUST NOT create duplicate schema definitions or duplicate seed objects.

#### Scenario: Re-import does not duplicate schemas

- @e2e exclude an API contract with no screen; covered by tests/integration/planninq-api-schema-validation.postman_collection.json folder 'Re-import is idempotent': the schema count and register version are the same after a forced re-import (newman)

- GIVEN Planninq has been installed and the register has been imported once
- WHEN the app is reloaded and `RegisterImportService` runs the import again (same version)
- THEN the number of schemas in the `planninq` register MUST remain the number the register file declares
- AND no additional schema versions MUST be created

#### Scenario: Re-import does not duplicate seed objects

- @e2e exclude an API contract with no screen; covered by tests/integration/planninq-api-schema-validation.postman_collection.json folder 'Re-import is idempotent': the Label count is the same after a forced re-import (newman)

- GIVEN the seed data has been loaded on first install
- WHEN a re-import is triggered (e.g. by a version bump in a subsequent release)
- THEN the number of Label objects MUST NOT increase beyond the original seed count
- AND OpenRegister MUST use the slug as the idempotency key when upserting seed objects

---

### Requirement: Version-based skip logic [MVP]

The import MUST be skipped when the stored register version matches the file version, to avoid unnecessary processing on every app request. The comparison is OpenRegister's: `ConfigurationService::importFromApp()` skips an unforced import whose version equals the stored one. Planninq's part (`RegisterImportService`) is to hand it the register file's own `info.version`, unforced on a normal load and forced only on an explicit reload, and to report the version that was applied.

#### Scenario: Import skipped when version unchanged
- @e2e exclude install-time import with no screen, covered by PHPUnit (tests/unit/Service/RegisterImportVersionTest.php::testALoadPassesTheFileVersionUnforced)

- GIVEN the `planninq` register is already stored in OpenRegister with the version the file declares
- AND the file `lib/Settings/planninq_register.json` declares that version in `info.version`
- WHEN `RegisterImportService::load()` runs
- THEN it MUST hand OpenRegister's importer that exact version with `force: false`
- AND the importer then skips the import because the version is unchanged

#### Scenario: Import triggered when version bumped
- @e2e exclude install-time import with no screen, covered by PHPUnit (tests/unit/Service/RegisterImportVersionTest.php::testABumpedFileVersionIsHandedOnAndReported)

- GIVEN the `planninq` register is stored with an older version
- AND the file `lib/Settings/planninq_register.json` declares a newer version in `info.version`
- WHEN `RegisterImportService::load()` runs
- THEN it MUST hand OpenRegister's importer the newer version, so the importer upserts every schema
- AND the result MUST report the newer version as applied
- AND an explicit reload MUST force the import whatever the stored version

---

### Requirement: Only the default labels are created on install

On a fresh install the register import MUST create the five default labels, Bug, Feature, Docs, Design and Infrastructure, with their colours, and SHALL create no project, column, task, phase, dependency or time entry. Tier: MVP.

#### Scenario: A fresh install has labels and no projects

- **GIVEN** planninq installed for the first time, with the setup wizard closed without loading example data
- **WHEN** an admin opens the Projects page and the label settings
- **THEN** there are no projects
- **AND** the labels Bug, Feature, Docs, Design and Infrastructure exist

## Acceptance Criteria

- [ ] `lib/Settings/planninq_register.json` contains schemas `task`, `project`, `column`, `plannedTimeEntry`, `label`, `dependency` and no `example` or `timeEntry` schema
- [ ] Each schema has the correct `required` array and property definitions as specified in design.md
- [ ] `RegisterImportService` hands the register file's `info.version` to OpenRegister's importer, so a bumped version triggers an import
- [ ] After a fresh install, all seed objects are present and queryable via the OpenRegister API
- [ ] Re-importing does not create duplicate objects (verified by checking object count before and after a manual re-import)
- [ ] Task creation via the API without `title` returns HTTP 400
- [ ] Task creation with `status: "unknown"` returns HTTP 400
- [ ] `DeepLinkRegistrationListener` no longer references the `example` schema slug
