# task-notifications Specification

**Status**: in-progress
**Standards**: OpenRegister notification engine, `x-openregister-notifications` dialect (ADR-031), Nextcloud notifications (nc-notification + push)

## Purpose

Defines the dispatch of task notifications that fire on object events rather than direct user action. The MVP capability is the `task_due_soon` reminder: a schema-rule declared on the Planninq `task` schema in the canonical `x-openregister-notifications` dialect and evaluated by the OpenRegister scheduled notification engine. Closes the gap where the `notify_due_reminder` user toggle (admin-user-settings spec) existed without any sender. Planninq MUST NOT dispatch this notification imperatively from app code (gate-18 `notification-dialect`). The companion `task_assigned` notification is tracked under the `tasks` capability.

## Requirements
### Requirement: Declarative taskDueSoon rule on the task schema [MVP]
The `task` schema in `lib/Settings/planninq_register.json` MUST declare a `taskDueSoon` notification rule under the top-level `x-openregister-notifications` key, using the canonical dialect:

- `trigger`: type `scheduled` with `intervalSec: 3600` and a filter matching tasks whose `dueDate` falls within the configured lead window AND whose `status` is not `done`
- `enabled`: `true` (schema default; users opt out via the engine's override-only preference)
- `channels`: `["nc-notification"]`
- `recipients`: `[{"kind": "field", "field": "assignedTo"}]` (the task schema's assignee property is named `assignedTo`)
- `subject`: English and Dutch templates interpolating the task `{{title}}` (English source strings as i18n keys)

Planninq MUST NOT contain a BackgroundJob, event listener, or `INotificationManager` dispatch path for `task_due_soon` (gate-18 `notification-dialect`).

#### Scenario: Rule present in the register definition
@e2e exclude static register-definition assertion, covered by PHPUnit against planninq_register.json
- GIVEN the Planninq register definition `lib/Settings/planninq_register.json`
- WHEN the `task` schema is inspected
- THEN it MUST contain `x-openregister-notifications.taskDueSoon` with a `scheduled` trigger, `nc-notification` channel, `assignedTo` field recipient, and en + nl subjects

#### Scenario: Rule installed on register import
@e2e exclude backend install path, covered by Newman against the OR schema API
- GIVEN a fresh planninq install with OpenRegister available
- WHEN the register import runs (repair step / admin "Initialize register")
- THEN the live `task` schema in OpenRegister MUST carry the `taskDueSoon` rule
- AND re-running the import MUST NOT duplicate or reset the rule (idempotent)

#### Scenario: No imperative dispatch in planninq code
@e2e exclude static code-shape gate, enforced by hydra gate-18 notification-dialect
- GIVEN the planninq `lib/` source tree
- WHEN scanned for object-notification dispatch
- THEN no planninq class may send `task_due_soon` via `INotificationManager` or a planninq background job

### Requirement: Due-soon detection window [MVP]
A task MUST be detected as due-soon when ALL of the following hold at evaluation time:

- the task has a `dueDate` set
- the `dueDate` is within the configured lead window from now (default 24 hours), using date-only comparison consistent with the `dueDate` field type (iCalendar `DUE`, type `date`)
- the task `status` is not `done`
- the task has an `assignee` (no recipient → no notification, not an error)

Tasks outside the window, without a due date, completed, or unassigned MUST NOT trigger the reminder.

#### Scenario: Task due within the lead window is detected
@e2e exclude covered in part by tests/unit/Settings/PlanninqRegisterSchemaTest.php::testTaskSchemaHasDueSoonNotificationRule (phpunit: the task schema declares an hourly scheduled taskDueSoon rule that filters dueDate withinNext and sends a nc-notification to assignedTo with the title in the subject); that the engine then sends it is OpenRegister's and is not tested here
- GIVEN a task assigned to user `alice` with `dueDate` 12 hours from now and status `in-progress`
- AND the lead time is the default 24 hours
- WHEN the engine's scheduled evaluation runs
- THEN `alice` MUST receive one `task_due_soon` Nextcloud notification naming the task title

#### Scenario: Task due far in the future is not detected
@e2e exclude covered in part by tests/unit/Settings/PlanninqRegisterSchemaTest.php::testTaskSchemaHasDueSoonNotificationRule (phpunit: the rule's trigger filters dueDate withinNext, so a later due date is outside it); the engine's evaluation is OpenRegister's and is not tested here
- GIVEN a task with `dueDate` 3 days from now
- AND the lead time is the default 24 hours
- WHEN the engine's scheduled evaluation runs
- THEN no `task_due_soon` notification MUST be sent for that task

#### Scenario: Completed task is not detected
@e2e exclude covered in part by tests/unit/Settings/PlanninqRegisterSchemaTest.php::testTaskSchemaHasDueSoonNotificationRule (phpunit: the rule's trigger filters status notEquals done); the engine's evaluation is OpenRegister's and is not tested here
- GIVEN a task with `dueDate` 12 hours from now and status `done`
- WHEN the engine's scheduled evaluation runs
- THEN no `task_due_soon` notification MUST be sent for that task

#### Scenario: Task without due date or assignee is skipped
@e2e exclude covered in part by tests/unit/Settings/PlanninqRegisterSchemaTest.php::testTaskSchemaHasDueSoonNotificationRule (phpunit: the rule filters on dueDate and names assignedTo as its recipient field); how the engine treats a task with no assignee is OpenRegister's and is not tested here
- GIVEN one task with no `dueDate` and one task with `dueDate` 12 hours from now but no `assignee`
- WHEN the engine's scheduled evaluation runs
- THEN no `task_due_soon` notification MUST be sent for either task
- AND evaluation MUST continue normally for other tasks

### Requirement: Configurable lead time [MVP]
The reminder lead time MUST be configurable by a Nextcloud admin via the `IAppConfig` key `due_reminder_lead_hours` (integer string, default `24`, accepted range 1–336). Changing the setting MUST update the `taskDueSoon` rule's window on the live schema, and a subsequent register re-import MUST NOT reset a customised lead time back to the default.

#### Scenario: Default lead time is 24 hours
@e2e exclude covered by tests/unit/Service/SettingsServiceTest.php::testGetDueReminderLeadHoursDefault (phpunit: with nothing stored the effective lead time is 24 hours)
- GIVEN a fresh planninq install where the admin has never changed the setting
- WHEN the effective lead time is resolved
- THEN it MUST be 24 hours

#### Scenario: Admin changes the lead time
@e2e exclude covered by tests/unit/Service/LeadTimeChangeScenarioTest.php::testAdminChangesTheLeadTime (phpunit)
- GIVEN a Nextcloud admin opens Administration → Planninq
- WHEN the admin sets the due-date reminder lead time to 48 hours and saves
- THEN `due_reminder_lead_hours = 48` MUST be stored via IAppConfig
- AND the live `taskDueSoon` rule's window MUST be updated to 48 hours
- AND a task due in 30 hours MUST now be detected as due-soon on the next evaluation

#### Scenario: Out-of-range lead time is rejected
@e2e exclude covered by tests/unit/Service/SettingsServiceTest.php::testValidateLeadHoursBounds (phpunit: 0, 337, 1000, text, an empty value, a fraction and a negative number are refused, 1, 24 and 336 pass) and ::testSetAdminSettingsStoresValidValuesAndLogsRefusals (a refused value is logged and never stored)
- GIVEN an admin submits a lead time of `0` or `1000` hours
- WHEN the setting is saved
- THEN the system MUST reject the value with a validation error
- AND the stored setting MUST remain unchanged

### Requirement: No duplicate reminders per task [MVP]
At most one `task_due_soon` notification MUST be delivered per (task, due date, recipient). Repeated scheduled evaluations while a task remains inside the lead window MUST NOT re-notify. Changing a task's `dueDate` to a new value re-arms the reminder: when the new due date later enters the window, one new notification MUST be sent.

#### Scenario: Hourly re-evaluation does not re-notify
@e2e exclude background scheduled-job behavior, covered by Newman integration test
- GIVEN `alice` already received a `task_due_soon` notification for a task due in 12 hours
- WHEN the scheduled evaluation runs again one hour later and the task is unchanged
- THEN no additional `task_due_soon` notification MUST be sent to `alice` for that task

#### Scenario: Moved due date re-arms the reminder
@e2e exclude background scheduled-job behavior, covered by Newman integration test
- GIVEN `alice` received a `task_due_soon` notification for a task, after which the task's `dueDate` was moved 5 days later
- WHEN the new due date enters the lead window and the scheduled evaluation runs
- THEN `alice` MUST receive exactly one new `task_due_soon` notification for the task

### Requirement: Per-user opt-out respected [MVP]
The dispatch MUST respect the user's `notify_due_reminder` preference through the OpenRegister engine's override-only per-(schema, rule) user preference for (`task`, `taskDueSoon`). A user whose effective preference is disabled MUST NOT receive `task_due_soon` notifications; users without an override inherit the schema default (`enabled: true`).

#### Scenario: Opted-out assignee receives no reminder
@e2e exclude background scheduled-job behavior, covered by Newman integration test
- GIVEN `bob` has `notify_due_reminder` toggled off (OR override `{"enabled": false}` stored for `task`/`taskDueSoon`)
- AND a task assigned to `bob` is due in 12 hours
- WHEN the scheduled evaluation runs
- THEN `bob` MUST NOT receive a `task_due_soon` notification
- AND other matching recipients without an override MUST still be notified

#### Scenario: Default-on without an override
@e2e exclude background scheduled-job behavior, covered by Newman integration test
- GIVEN `carol` has never touched her notification settings
- AND a task assigned to `carol` is due in 12 hours
- WHEN the scheduled evaluation runs
- THEN `carol` MUST receive the `task_due_soon` notification (schema default applies)

