# iterations Specification

## ADDED Requirements

### Requirement: A project member can plan iterations for a project

A project member MUST be able to create an iteration in their project with a name, an optional goal, start date and end date, and the iteration SHALL start `planned` and be readable and writable only by members of that project and by admins. It carries every field of pipelinq's `programmeCycle` so that it can replace it.

#### Scenario: A member creates an iteration
@e2e exclude No Playwright run in this change; the payload is asserted by Vitest iterations.spec.js (store and helpers) and the schema by PHPUnit PlanninqRegisterSchemaTest::testIterationSchemaIsProjectScoped.

- **GIVEN** a project member on the roadmap at /projects/:id/timeline?view=roadmap
- **WHEN** they choose "New iteration", enter "Sprint 12" from 2027-01-04 to 2027-01-15 with a goal and save
- **THEN** an `iteration` object with that `name`, `startDate`, `endDate`, `goal`, `status` `planned` and this `project` exists
- **AND** the iteration list shows "Sprint 12" with "0 of 0 tasks done"

#### Scenario: A non-member cannot see the project's iterations
@e2e exclude The e2e suite signs in as the admin only; the read rule is the projectRelease members rule, asserted by PHPUnit PlanninqRegisterSchemaTest::testProjectScopedSchemasMatchTheMembersList.

- **GIVEN** a user who is not a member of the project that owns "Sprint 12"
- **WHEN** they request it through GET /apps/openregister/api/objects/planninq/iteration/{id}
- **THEN** OpenRegister refuses the read

### Requirement: A task is planned in at most one iteration of its own project

A task MUST be able to reference at most one iteration of its own project through `task.iteration`, set or cleared from the task detail page, and the server SHALL refuse a reference to another project's iteration.

#### Scenario: Only the project's own open iterations are offered
@e2e exclude Asserted by Vitest iterations.spec.js (iterationChoices) and PHPUnit TaskReferenceGuardListenerTest::testReferencesStayInTheTasksProject.

- **GIVEN** a task of project A, an active iteration "Sprint 2" and a closed "Sprint 1" in project A, and "Sprint 9" in project B
- **WHEN** a member opens the Iteration field
- **THEN** "Sprint 2" is offered and "Sprint 1" and "Sprint 9" are not
- **AND** a save that points the task at "Sprint 9" is refused

### Requirement: Closing an iteration snapshots its progress

Closing MUST be a server action that appends a versioned snapshot `{version, closedAt, closedBy, done, total}` of the iteration's tasks at the server's time and sets `status` to `closed`; done and cancelled tasks count as done. A person's own save SHALL NOT close an iteration or change its snapshots. Reopening is an ordinary edit, and closing again appends the next version.

#### Scenario: Closing writes snapshot 1
@e2e exclude Asserted by PHPUnit IterationServiceTest::testClosingSnapshotsItsTasksAtTheServersTime and IterationControllerTest.

- **GIVEN** the active iteration "Sprint 12" with five tasks: two done, one cancelled, two open
- **WHEN** a project member chooses "Close"
- **THEN** "Sprint 12" has status `closed` and one snapshot with `version` 1, `done` 3 and `total` 5
- **AND** the list shows "3 of 5 tasks done" from that snapshot, also after one of its tasks changes

#### Scenario: Reopening and closing again appends version 2
@e2e exclude Asserted by PHPUnit IterationServiceTest::testClosingAgainAppendsTheNextVersion.

- **GIVEN** the closed iteration "Sprint 12" with snapshot version 1
- **WHEN** a member reopens it and closes it again
- **THEN** it holds snapshots version 1 and version 2

#### Scenario: A person cannot close by writing the iteration
@e2e exclude Asserted by PHPUnit IterationCloseGuardListenerTest.

- **GIVEN** an active iteration
- **WHEN** a person saves it through the objects API with `status: closed` or edited `snapshots`
- **THEN** those values are put back to what is stored

### Requirement: The board filters on iteration

The board filter MUST offer an iteration dimension with the project's iterations and "No iteration", with "is" and "is not", kept in the page address like the other dimensions.

#### Scenario: Filter by iteration
@e2e exclude Asserted by Vitest iterations.spec.js (board filter: iteration).

- **GIVEN** the board of a project with tasks in "Sprint 12", in "Sprint 13" and in none
- **WHEN** a member filters on Iteration is "Sprint 12"
- **THEN** only the tasks of "Sprint 12" show, and the address carries `iteration=<id>`

### Requirement: A case shows its planninq tasks

On a dossiq case, the `planninq-projects` leaf MUST list the planninq tasks whose `zaakUuid` is the case, each with its key, title, iteration and release, beside the projects linked to the case.

#### Scenario: The case page shows the task with its iteration and release
@e2e exclude The leaf mounts on dossiq's case page, which the planninq e2e suite does not run; the read and the guard are asserted by Vitest iterations.spec.js (projects leaf on a case).

- **GIVEN** a dossiq case and a planninq task "PQ-12 Export" with `zaakUuid` that case, in iteration "Sprint 12" and release "2.0"
- **WHEN** a handler opens the case
- **THEN** the planninq leaf lists "PQ-12 Export" with "Iteration: Sprint 12 · Release: 2.0"
