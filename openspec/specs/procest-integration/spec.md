# Procest Integration Specification

**Status**: in-progress

**Standards**: VNG ZGW InterneTaak, Schema.org Action, OpenRegister object references
**Feature tier**: MVP (caseReference and zaakUuid fields); the V1 bridge API is not built

**OpenSpec changes:**
- [procest-integration](../../changes/procest-integration/) — MVP: case badge, case link, manual linking via edit forms

## Purpose

Planninq is a sister app to Procest (case management). When a Procest case requires task tracking on a kanban board, Planninq provides the board. Tasks created in the context of a case appear in a dedicated Planninq project. This spec defines the link between the two apps: the `caseReference` on Project and the `zaakUuid` on individual Tasks.

## Data Model

See [ARCHITECTURE.md](../../../docs/ARCHITECTURE.md) for cross-app relationship diagram.

**Bridge fields**:

| Entity | Field | Type | Description |
|--------|-------|------|-------------|
| Project | `caseReference` | string (Procest case UUID) | Links this project to a Procest case |
| Task | `zaakUuid` | string (Procest case UUID) | Links an individual task to a case (for tasks not in a case-project) |

**VNG InterneTaak mapping** (for tasks bridged from Procest):

| Planninq Task field | VNG InterneTaak field |
|-------------------|-----------------------|
| `title` | `gevraagdeHandeling` |
| `assignedTo` | `toegewezenAanGebruikersnaam` |
| `dueDate` | `gevraagdeDatum` |
| `status` (done) | triggers `afhandelingsdatum` |
| `completedAt` | `afhandelingsdatum` |

## Requirements

---

### Requirement: Case Reference on Project [MVP]
The system MUST support a `caseReference` field on Project to link it to a Procest case.

#### Scenario: Project with case reference

- @e2e exclude the badge and its link are read from the component logic; covered by tests/vitest/caseLink.spec.js 'CaseBadge' and 'caseUrl, caseLabel and caseValue' (vitest)

- GIVEN a project has `caseReference` set to a valid Procest case UUID
- WHEN a user views the project list
- THEN the project MUST display a "Case: {caseNumber}" badge
- AND the badge MUST link to the case in the case app

### Requirement: Task Case Link [MVP]
The system MUST support a `zaakUuid` field on Task to link an individual task to a Procest case.

#### Scenario: Individual task linked to a case

- @e2e exclude the linked case is shown by name and linked; covered by tests/vitest/caseLink.spec.js 'CaseLinkField' shows the linked case by name once read (vitest)

- GIVEN a task has `zaakUuid` set to a Procest case UUID
- WHEN the task is displayed
- THEN the task page MUST show the case as a link to the case in the case app

## User Stories

- As a team member, I want tasks linked to a case to show the case reference so that I know the business context
- As a Planninq user, I want to see a link to the Procest case from a task or project so that I can navigate to the case without searching
- As a user, I want to manually link a task or project to a Procest case so that I can bridge cases without the full API bridge enabled
- As a user, I want Planninq to remain fully functional even when Procest is unreachable so that my task updates are never blocked

## Acceptance Criteria

**MVP:**
- [ ] `caseReference` field exists on Project entity; can be set manually via project edit form
- [ ] `zaakUuid` field exists on Task entity; can be set manually via task edit form
- [ ] Projects with `caseReference` show a case badge in the project list and detail
- [ ] Task detail shows a read-only case link when `zaakUuid` is set
- [ ] Planninq makes no request to Procest; the two fields are stored and shown as links to the case app

## Notes

- In MVP, only the `caseReference` and `zaakUuid` fields are implemented (no API bridge). The fields allow manual linking via task/project edit forms.
- The V1 bridge API (create a project from a case over `/planninq/api/bridge/`, mirror a finished task to Procest, token authentication) was never built. The link between a case and a project runs through the case app's own handover instead (see the case-bridge spec). Its scenarios were removed from this spec so that it describes what ships.

### Requirement: A project owner sets the case link of a project on screen

The project settings sidebar MUST let a project owner or manager pick a case from the case app,
change it and clear it, and MUST store the choice as the project's `caseReference`. A project
with a case link MUST show a case badge on the project list and on its overview, and the badge
MUST link to the case. Other members MUST see the link but MUST NOT change it.

#### Scenario: An owner links a project to a case

- **GIVEN** a project owner on the Details tab of the project settings sidebar at /projects/:id
- **WHEN** the owner picks the case "Omgevingsvergunning Markt 12" in the "Case" field and saves
- **THEN** the project stores that case's id as `caseReference`
- **AND** the project list at /projects shows the badge "Case: Omgevingsvergunning Markt 12"
- **AND** choosing the badge opens the case in the case app

#### Scenario: An owner clears the link

- **GIVEN** a project linked to a case
- **WHEN** the owner clears the "Case" field and saves
- **THEN** the project has no `caseReference` and no case badge

#### Scenario: A member cannot change the link

- **GIVEN** a project member who is not an owner or manager
- **WHEN** the member opens the Details tab
- **THEN** the linked case is shown as a link without an edit control

### Requirement: A project member sets the case link of a task on the task page

The task page MUST show a "Case" field that lets a project member pick, change and clear a case
from the case app, stored as the task's `zaakUuid`. A task with a case link MUST show the case as
a link on its task page.

#### Scenario: A member links a task to a case

- **GIVEN** a project member on the task page of "Check the drawings"
- **WHEN** the member picks the case "Omgevingsvergunning Markt 12" in the "Case" field
- **THEN** the task stores that case's id as `zaakUuid`
- **AND** the task page shows the case name as a link to the case

#### Scenario: The case app is not installed

- @e2e exclude the CI stack has no case app, so the Case field's absence is a gate on the component; covered by tests/vitest/caseLink.spec.js 'caseAppInstalled' is true only when the case app has a web root (vitest)

- **GIVEN** an instance without the case app
- **WHEN** a project member opens a task page
- **THEN** no "Case" field is shown
