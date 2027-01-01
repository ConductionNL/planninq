# record-retention Specification

## Purpose
Retention on planninq records: projects, tasks and time entries carry a selection-list category, and a closed project and its records get an archive action date so OpenRegister can put them on a destruction list.

## Requirements

### Requirement: Planninq records carry a retention category

The `project`, `task` and `plannedTimeEntry` schemas MUST declare a selectielijst category, and
the planninq admin settings MUST let an admin pick the category per schema from OpenRegister's
selection list. When a project is completed or archived, the project and its tasks and time
entries MUST get an archive action date from that category, so OpenRegister can put them on a
destruction list.

#### Scenario: Planninq records carry a retention category
- **GIVEN** an instance with a selection list
- **WHEN** an administrator picks a selection-list category for projects in the Retention section of the admin settings and saves
- **THEN** the pick comes back from the server
- **AND** a non-admin is refused by the endpoint
- **AND** without a selection list the section says so and offers nothing to pick

#### Scenario: An archived project reaches a destruction list
@e2e exclude the destruction list is built by OpenRegister's daily check, which the CI e2e run does not trigger; planninq's part, stamping the closure that the archive date is counted from, is covered by tests/unit/Listener/ProjectClosureListenerTest.php::testClosingAProjectStampsClosedAt and ::testArchivingACompletedProjectKeepsItsClosure (phpunit)

- **GIVEN** an admin set the category with a retention of one year for projects, tasks and time entries
- **AND** a project with 12 tasks that was archived more than a year ago
- **WHEN** OpenRegister's daily destruction check runs
- **THEN** a destruction list holds the project and its 12 tasks

#### Scenario: An active project is not listed
@e2e exclude the destruction check is OpenRegister's daily job, which the CI e2e run does not trigger; planninq's part, that an active project gets no closure stamp, is covered by tests/unit/Listener/ProjectClosureListenerTest.php::testAnActiveProjectGetsNoClosure (phpunit)

- **GIVEN** the same category and an active project created two years ago
- **WHEN** the daily destruction check runs
- **THEN** no destruction list holds that project or its tasks
