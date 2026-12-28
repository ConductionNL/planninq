## ADDED Requirements

### Requirement: A historic import keeps the planning states it sends

A write inside OpenRegister's historic-import scope SHALL keep the closed state of an iteration, the released state and `releasedAt` of a release, and the key of a new task. A person's ordinary write SHALL stay guarded.

#### Scenario: An imported iteration is stored closed
- **GIVEN** a write inside the historic-import scope with `status: closed`
- **WHEN** an iteration is saved
- **THEN** it is stored closed and no snapshot is invented

#### Scenario: An imported release is stored released
- **GIVEN** a write inside the historic-import scope with `status: released`
- **WHEN** a release is saved
- **THEN** it is stored released, with `releasedAt` as sent or the server time

#### Scenario: An imported task keeps its key
- **GIVEN** a write inside the historic-import scope creating a task with `key: CON-42`
- **WHEN** it is saved
- **THEN** the key is kept and the project's counter does not move

#### Scenario: A person's write is guarded as before
- **GIVEN** a person's ordinary write outside the import scope
- **WHEN** an iteration, a release or a task is saved
- **THEN** the guards put the stored values back
