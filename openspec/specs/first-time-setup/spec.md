# first-time-setup Specification

## Purpose
The setup wizard is the first thing an administrator sees after installing Planninq. This spec covers how it offers example data and how the server tells the wizard which steps are done. Each example data card loads its own dataset with one press, the server refuses a dataset no card offers and stores the pick only after the load succeeds, and the setup status endpoint reports every step the manifest declares, so a finished wizard does not open again.

## Requirements

### Requirement: Each example data card loads itself

The `demo-data` setup step MUST be a cards choice step with `loadAction: load-demo-data`. The setup wizard MUST NOT carry a separate run-action step that loads the picked dataset.

#### Scenario: The operator loads a dataset from its card

- GIVEN the setup wizard shows the example data cards
- WHEN the operator presses Load on a card
- THEN the wizard posts `{ "dataset": <card value> }` to `/api/setup/action/load-demo-data`
- AND the server loads that dataset
- AND the server records the dataset as the pick only after the load succeeds
- @e2e exclude the card and its spinner are CnSetupWizard UI, tested in nextcloud-vue; the posted body is covered by tests/Unit/Controller/SetupControllerTest.php

#### Scenario: An unknown dataset is refused

- GIVEN a dataset id that no card offers
- WHEN it is posted to `/api/setup/action/load-demo-data`
- THEN the server answers 400 with `success: false`
- AND nothing is loaded or stored
- @e2e tests/e2e/spec-coverage/demo-data-setup-step.spec.ts

#### Scenario: A call without a body keeps working

- GIVEN a dataset was stored through `/api/setup/config`
- WHEN `/api/setup/action/load-demo-data` is called without a body
- THEN the stored dataset is loaded
- @e2e exclude A server path with no screen of its own (the current wizard card always posts its dataset; only an older wizard calls without a body); covered by tests/Unit/Controller/SetupControllerTest.php::testLoadReportsHowMuchLanded, which loads the stored pick with no body (phpunit)

#### Scenario: A failed load leaves the step open

- GIVEN the load of the posted dataset fails
- WHEN the server answers
- THEN the answer carries `success: false`
- AND no pick or decision is stored
- @e2e exclude A failing import cannot be provoked on the live e2e stack; covered by tests/Unit/Controller/SetupControllerTest.php::testAFailedLoadIsReportedAndLeavesTheStepUNDECIDED and ::testAFailedCardLoadStoresNothing (phpunit)

### Requirement: Setup status reports every manifest step

`GET /api/setup/status` MUST report a `done` state for every step id in `manifest.setup.steps`.

#### Scenario: The status ids match the manifest

- GIVEN the Planninq manifest
- WHEN an administrator reads `/api/setup/status`
- THEN `steps` holds an entry for every manifest step id
- AND the retired load step is not reported
- @e2e tests/e2e/spec-coverage/demo-data-setup-step.spec.ts
