# openproject-portfoliq-link Specification

## ADDED Requirements

### Requirement: An admin links a planninq portfolio to an OpenProject portfolio

A Nextcloud admin MUST be able to link a planninq `projectPortfolio` to one portfolio or programme workspace in OpenProject that they can see, through integration_openproject with their own OAuth token, and to unlink it. The link MUST be stored only by the server action, MUST show the OpenProject name and a link to it, and MUST NOT change the portfolio's managers or readers. Tier: Enterprise (docs/FEATURES.md, "Project portfolios (grouping across projects)").

#### Scenario: An admin links "Ruimte"
@e2e exclude Needs a running OpenProject with the portfoliq plugin; asserted by PHPUnit OpenProjectLinkServiceTest with a fake OpenProjectAPIService.
- **GIVEN** an admin who connected their OpenProject account in integration_openproject
- **AND** the OpenProject portfolio "Digital services" (id 1) they can see
- **WHEN** they open the settings of the planninq portfolio "Ruimte", choose "Link to an OpenProject portfolio" and pick "Digital services"
- **THEN** `projectPortfolio.openproject` holds `projectId` 1, `name` "Digital services", `linkedBy` the admin's user id and `state` `linked`
- **AND** the portfolio overview heading shows "Digital services" as a link to OpenProject

#### Scenario: A client cannot write the link
@e2e exclude API-level guard with no screen, asserted by PHPUnit OpenProjectLinkGuardListenerTest.
- **GIVEN** a project manager who saves a `projectPortfolio` through the OpenRegister API with an `openproject` value
- **WHEN** the save runs
- **THEN** the stored `openproject` value is unchanged

### Requirement: Projects in a linked portfolio are summarised in OpenProject

Every project in a linked portfolio MUST be pushed to OpenProject as a summary (name, health from the newest status report, progress as the share of done tasks, budget and spent only when the linking person reads the finance lines, owner name, dates, named goals, its address and `changedAt`) after a change to the project, its status reports, its finance lines or its tasks' status, at most once per five minutes per project, and all of them once a day. A project that leaves the portfolio or is deleted MUST be removed from OpenProject. Tier: Enterprise.

#### Scenario: A status report turns a project amber
@e2e exclude Background job against OpenProject; asserted by PHPUnit OpenProjectPushJobTest with a fake OpenProjectAPIService.
- **GIVEN** the project "Omgevingsvisie" in the linked portfolio "Ruimte"
- **WHEN** its manager saves a status report with overall "amber" and the push job runs
- **THEN** OpenProject receives `PUT portfoliq/linked_items/planninq/<uuid>` with `status` `at_risk` and `portfolio` 1

#### Scenario: A project leaves the portfolio
@e2e exclude Background job; asserted by PHPUnit OpenProjectPushJobTest.
- **GIVEN** "Omgevingsvisie" was pushed to OpenProject
- **WHEN** its manager moves it to the portfolio "Dienstverlening", which has no link, and the push job runs
- **THEN** OpenProject receives `DELETE portfoliq/linked_items/planninq/<uuid>`

#### Scenario: No money without finance rights
@e2e exclude Background job; asserted by PHPUnit ProjectSummaryTest.
- **GIVEN** the person who linked "Ruimte" is not a finance reader of "Omgevingsvisie"
- **WHEN** its summary is built
- **THEN** it carries no `budget` and no `spent`

### Requirement: A project names the OpenProject goals it moves

A project owner or manager in a linked portfolio MUST be able to pick, on the project's Details tab, goals of the linked OpenProject portfolio that they can see there. The project overview MUST show each named goal with its subject, progress, status and a link to OpenProject, as last read from OpenProject, with the time of that read. Planninq MUST NOT store a goal's subject, progress or status from the request body; it stores what OpenProject answers. Tier: Enterprise.

#### Scenario: A manager names a goal
@e2e exclude Needs a running OpenProject; asserted by PHPUnit ProjectGoalsControllerTest and Vitest ProjectGoalsCard.spec.js.
- **GIVEN** the OpenProject goal #58 "Open workplace for every civil servant" at 62 % in "Digital services"
- **WHEN** the manager of "Omgevingsvisie" picks it under Goals and saves
- **THEN** the project overview shows #58 with a bar at 62 % and "Open in OpenProject"
- **AND** the next summary pushed to OpenProject carries `goals` [58]

### Requirement: A project manager updates a key result from planninq

A project owner or manager MUST be able to set the current value of a key result of a goal their project names, when OpenProject marks it writable, through integration_openproject with their own token, sending when the value was measured and which value it was based on. Planninq MUST store the key result only as OpenProject answers it, MUST keep nothing when OpenProject refuses, and MUST show the newer value with who set it when OpenProject answers that the value changed meanwhile. Tier: Enterprise.

#### Scenario: A manager updates a key result
@e2e exclude Needs a running OpenProject; asserted by PHPUnit ProjectKeyResultControllerTest with a fake OpenProjectAPIService and Vitest KeyResultUpdateDialog.spec.js.
- **GIVEN** "Omgevingsvisie" names goal #58 with the key result #59 at 1,240 of 2,000
- **WHEN** its manager presses Update on #59, enters 1,310 with the note "Counted from the roll-out list" and saves
- **THEN** OpenProject receives `PATCH portfoliq/key_results/59` with `current` 1310 and `basedOn` the measurement time of 1,240
- **AND** the Goals card shows 1,310 of 2,000

#### Scenario: Changed in OpenProject meanwhile
@e2e exclude Needs a running OpenProject; asserted by PHPUnit ProjectKeyResultControllerTest.
- **GIVEN** the manager saw #59 at 1,240 AND Kees set it to 1,300 in OpenProject since
- **WHEN** the manager saves 1,310
- **THEN** OpenProject answers 409 AND the dialog shows "Changed in OpenProject: 1,300 by Kees" AND the copy shows 1,300

#### Scenario: Not a manager
@e2e exclude API-level guard; asserted by PHPUnit ProjectKeyResultControllerTest.
- **GIVEN** a project member who is neither owner nor manager of "Omgevingsvisie"
- **WHEN** they call `PATCH /api/projects/{id}/key-results/59`
- **THEN** the answer is 403 and nothing is sent to OpenProject

### Requirement: A key result follows a planninq figure

A project owner or manager MUST be able to bind a writable key result of a goal their project names to one figure of the project (share of done tasks, done tasks, closed phases, or spent for a finance reader) and to stop following it; the push job MUST then send the figure to OpenProject with the binder's token when it changes, at most once per five minutes per project and once a day, and MUST stop sending a binding that OpenProject ended, refused or no longer knows. A manual update from planninq MUST first end the binding. Tier: Enterprise.

#### Scenario: A figure moves a key result
@e2e exclude Background job against OpenProject; asserted by PHPUnit OpenProjectPushJobTest with a fake OpenProjectAPIService.
- **GIVEN** the key result #60 bound by Anke to the share of done tasks of "Omgevingsvisie", at 40, and 9 of its 20 tasks are done
- **WHEN** a tenth task is set to done and the push job runs
- **THEN** OpenProject receives `PATCH portfoliq/key_results/60` with `figure` `tasksDonePercent` and `current` 50 with Anke's token

#### Scenario: Ended in OpenProject
@e2e exclude Background job; asserted by PHPUnit OpenProjectPushJobTest.
- **GIVEN** Kees changed #60 by hand in OpenProject
- **WHEN** the push job sends the next figure and OpenProject answers 409
- **THEN** the binding's state becomes `ended`, no further pushes for #60 are sent AND the Goals card shows "No longer follows the share of done tasks: changed in OpenProject"

#### Scenario: Money only for finance readers
@e2e exclude API-level guard; asserted by PHPUnit KeyResultBindingControllerTest.
- **GIVEN** a manager of "Omgevingsvisie" who is not a finance reader
- **WHEN** they bind #61 to the figure `spent`
- **THEN** the answer is 403 and nothing is sent to OpenProject

#### Scenario: Setting a bound key result by hand
@e2e exclude Needs a running OpenProject; asserted by Vitest KeyResultUpdateDialog.spec.js and PHPUnit ProjectKeyResultControllerTest.
- **GIVEN** #60 is bound
- **WHEN** the manager chooses "Unbind and set by hand" and saves 55
- **THEN** OpenProject receives the DELETE of the binding before the PATCH with 55

### Requirement: The link fails soft

Without integration_openproject, without a connected OpenProject account, or when OpenProject answers 404, planninq MUST hide every OpenProject part and work as before. When OpenProject refuses the linking person's token, the link MUST show "Reconnect needed" with that person's name and pushes for that portfolio MUST stop until it is relinked. When the linked OpenProject portfolio is gone, the link MUST show that and keep the planninq portfolio as it is. Tier: Enterprise.

#### Scenario: No integration_openproject
@e2e exclude Asserted by PHPUnit OpenProjectLinkServiceTest (the class cannot be resolved).
- **GIVEN** an instance without the app integration_openproject
- **WHEN** an admin opens the settings of "Ruimte"
- **THEN** no OpenProject section shows and `GET /api/openproject/status` answers `available` false

#### Scenario: The token is refused
@e2e exclude Background job; asserted by PHPUnit OpenProjectPushJobTest.
- **GIVEN** OpenProject answers 401 to a push made with the linking admin's token
- **WHEN** the push job runs
- **THEN** the link's `state` becomes `reconnect` and no further pushes for "Ruimte" are sent
- **AND** its settings show "Reconnect needed" with the admin's name
