# time-timer Specification

## Purpose
The task timer: a person starts and stops a timer on a task, and stopping it prepares a time entry they confirm.

## Requirements

### Requirement: A person can start a timer on a task

A signed-in person MUST be able to start a timer on a task they can see, from the task page or from their Timesheet, and SHALL have at most one running timer. The running timer MUST show the task and the elapsed time on their My tasks page, their Timesheet and the task's page, and SHALL still be running after a page reload or on another device. Starting a timer SHALL NOT write any time entry. Tier: V1 (docs/FEATURES.md, time tracking: timer).

#### Scenario: A person starts a timer on a task and sees it on My tasks

- **GIVEN** Anna on the task page of "Export to CSV"
- **WHEN** she presses "Start timer" and then opens My tasks
- **THEN** My tasks shows "Export to CSV" with a running time and Stop and Discard buttons
- **AND** no time entry exists yet for Anna on that task

#### Scenario: The timer survives a reload
@e2e time-timer::the-timer-survives-a-reload tests/e2e/timer.spec.ts "the timer survives a reload and keeps counting"; unit: tests/vitest/timerStore.spec.js::"survives a reload: a new page reads the same timer" (vitest: the timer is stored in the person's settings and a new page reads it back)

- **GIVEN** Anna with a timer running for 20 minutes
- **WHEN** she reloads the page
- **THEN** the timer still shows about 20 minutes and keeps counting

#### Scenario: Starting a second timer asks first

- **GIVEN** Anna with a timer running on "Export to CSV"
- **WHEN** she presses "Start timer" on "Printer 2nd floor"
- **THEN** she is asked "A timer is running on Export to CSV. Stop it and start one on Printer 2nd floor?"

#### Scenario: Start and stop a timer on a phone

- **GIVEN** a user on a task page in a phone browser 360 pixels wide
- **WHEN** they tap "Start timer", later tap "Stop" and save the prefilled form
- **THEN** the time is booked on the task
- **AND** the timer's buttons are at least 44 by 44 CSS pixels and the page does not scroll sideways

### Requirement: Stopping a timer prepares a time entry the person confirms

Stopping a timer MUST open the time entry form for that task with the elapsed time rounded up to whole minutes, at least one, and today's date, and SHALL book nothing until the person saves. Cancelling the form SHALL book nothing. When the timer ran longer than 12 hours, the form MUST warn before saving. Discarding a timer SHALL clear it without booking. The saved entry SHALL go through the same write path as a manually logged entry. Tier: V1.

#### Scenario: Stopping opens the form with the measured time

- **GIVEN** Anna with a timer on "Export to CSV" that has run 42 minutes and 10 seconds
- **WHEN** she presses Stop
- **THEN** the "Log time" form opens for "Export to CSV" with duration "43m" and today's date
- **AND** after she saves, her Timesheet lists 43 minutes on "Export to CSV"

#### Scenario: Cancelling the form books nothing

- **GIVEN** the form opened by Stop
- **WHEN** Anna cancels it
- **THEN** no time entry is created and no timer is running

#### Scenario: Discard books nothing
@e2e time-timer::discard-books-nothing tests/e2e/timer.spec.ts "discard books nothing"; unit: tests/vitest/timerStore.spec.js::"discard clears the timer without a form" (vitest: no running timer remains and no entry is created)

- **GIVEN** Anna with a running timer
- **WHEN** she presses Discard
- **THEN** the timer is gone and no time entry is created

#### Scenario: A long timer is flagged
@e2e time-timer::a-long-timer-is-flagged tests/e2e/timer.spec.ts "a long timer is flagged"; unit: tests/vitest/timer.spec.js::"warns after twelve hours" (vitest: 17:00 to 07:00 is 14 hours and long) and "hands the form the measured minutes, the start and stop, and the warning"

- **GIVEN** a timer started yesterday at 17:00 and stopped today at 07:00
- **WHEN** Anna presses Stop
- **THEN** the form says "This timer ran for 14 hours. Check the duration before you save."
