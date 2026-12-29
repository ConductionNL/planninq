# Project Display Specification

**Status**: done

**OpenSpec changes:**
- [retrofit-2026-05-26-planix-display-capabilities](../../changes/archive/2026-05-31-retrofit-2026-05-26-planix-display-capabilities/) _(archived 2026-05-31)_ — retroactively captures project-list display behaviors

## Purpose

Defines how Planninq presents a project's status and membership in the project
list. These behaviors encode product meaning — the set of known statuses, their
human-readable labels, their chip semantics, the available status filters, and
the per-project member count — and are therefore specified rather than treated
as framework plumbing.

## Requirements

### Requirement: Project status label mapping (REQ-PXD-001)
The project list item MUST map each project `status` value to a translated,
human-readable label.

- `active` MUST render as the translated label "Active".
- `archived` MUST render as the translated label "Archived".
- `completed` MUST render as the translated label "Completed".
- Any unknown or empty `status` MUST fall back to the raw status string, or to
  the translated label "Active" when the status is empty.

Labels MUST be translatable (ADR-007), supporting at minimum Dutch and English.

#### Scenario: Active status

@e2e project-display::active-status tests/e2e/project-display.spec.ts "an active project reads Active on a success chip"; unit: tests/vitest/projectDisplay.spec.js "labels an active project Active" (vitest)


- GIVEN a project with `status` = `active`
- WHEN the project list item computes its status label
- THEN it MUST return the translated "Active" label

#### Scenario: Archived status

@e2e project-display::archived-status tests/e2e/project-display.spec.ts "an archived project reads Archived on a warning chip"; unit: tests/vitest/projectDisplay.spec.js "labels an archived project Archived" (vitest)


- GIVEN a project with `status` = `archived`
- WHEN the project list item computes its status label
- THEN it MUST return the translated "Archived" label

#### Scenario: Completed status

@e2e project-display::completed-status tests/e2e/project-display.spec.ts "a completed project reads Completed on the default chip"; unit: tests/vitest/projectDisplay.spec.js "labels a completed project Completed" (vitest)


- GIVEN a project with `status` = `completed`
- WHEN the project list item computes its status label
- THEN it MUST return the translated "Completed" label

#### Scenario: Unknown status falls back to raw value

@e2e project-display::unknown-status-falls-back-to-raw-value tests/e2e/project-display.spec.ts "an unknown status shows its raw value on the default chip"; unit: tests/vitest/projectDisplay.spec.js "shows the raw status when it is not a known one" (vitest)


- GIVEN a project with `status` = `on-hold` (not a known value)
- WHEN the project list item computes its status label
- THEN it MUST return the raw string `on-hold`

#### Scenario: Empty status falls back to Active

@e2e project-display::empty-status-falls-back-to-active tests/e2e/project-display.spec.ts "an empty status reads Active"; unit: tests/vitest/projectDisplay.spec.js "labels a project without a status Active" (vitest)


- GIVEN a project with no `status` set (null or empty)
- WHEN the project list item computes its status label
- THEN it MUST return the translated "Active" label

### Requirement: Project status chip type mapping (REQ-PXD-002)
The project list item MUST map each project `status` to an `NcChip` type that
conveys the status semantics.

- `active` MUST map to chip type `success`.
- `archived` MUST map to chip type `warning`.
- `completed` MUST map to chip type `default`.
- Any unknown or empty `status` MUST map to chip type `default`.

#### Scenario: Active status is a success chip

@e2e project-display::active-status-is-a-success-chip tests/e2e/project-display.spec.ts "an active project reads Active on a success chip"; unit: tests/vitest/projectDisplay.spec.js "shows an active project as a success chip" (vitest)


- GIVEN a project with `status` = `active`
- WHEN the project list item computes its chip type
- THEN it MUST return `success`

#### Scenario: Archived status is a warning chip

@e2e project-display::archived-status-is-a-warning-chip tests/e2e/project-display.spec.ts "an archived project reads Archived on a warning chip"; unit: tests/vitest/projectDisplay.spec.js "shows an archived project as a warning chip" (vitest)


- GIVEN a project with `status` = `archived`
- WHEN the project list item computes its chip type
- THEN it MUST return `warning`

#### Scenario: Completed status is a default chip

@e2e project-display::completed-status-is-a-default-chip tests/e2e/project-display.spec.ts "a completed project reads Completed on the default chip"; unit: tests/vitest/projectDisplay.spec.js "shows a completed project as the chip default" (vitest)


- GIVEN a project with `status` = `completed`
- WHEN the project list item computes its chip type
- THEN it MUST return `default`

#### Scenario: Unknown status is a default chip

@e2e project-display::unknown-status-is-a-default-chip tests/e2e/project-display.spec.ts "an unknown status shows its raw value on the default chip"; unit: tests/vitest/projectDisplay.spec.js "shows an unknown or empty status as the chip default" (vitest)


- GIVEN a project with an unrecognized `status`
- WHEN the project list item computes its chip type
- THEN it MUST return `default`

### Requirement: Project status filter chips (REQ-PXD-003)
The project list view MUST present a fixed set of status-filter chips above the
list, defining which statuses a user can filter by.

The chip set MUST contain, in order:
- "All" with filter value `null` (no filtering)
- "Active" with filter value `active`
- "Archived" with filter value `archived`
- "Completed" with filter value `completed`
- "Requested" with filter value `requested`
- "Templates" with the template filter value

All chip labels MUST be translatable (ADR-007).

#### Scenario: Filter chip definitions
- GIVEN the project list view is rendered
- WHEN the status-filter chips are computed
- THEN there MUST be exactly six chips
- AND their values MUST be `null`, `active`, `archived`, `completed`, `requested` and the template value, in that order
- AND their labels MUST be the translated "All", "Active", "Archived", "Completed", "Requested", "Templates"
- AND pressing Active, Archived or Completed MUST list only projects with that status

### Requirement: Project member count display (REQ-PXD-004)
The project list item MUST surface the number of members on the project as a
non-negative integer.

- When `members` is an array, the count MUST equal the array length.
- When `members` is missing or not an array, the count MUST be `0`.

#### Scenario: Project with members

@e2e project-display::project-with-members tests/e2e/project-display.spec.ts "a project with three members shows 3 members"; unit: tests/vitest/projectDisplay.spec.js "counts the entries of the members array" (vitest)


- GIVEN a project whose `members` array contains 3 entries
- WHEN the project list item computes its member count
- THEN it MUST return `3`

#### Scenario: Project with no members array

@e2e project-display::project-with-no-members-array tests/e2e/project-display.spec.ts "a project without a members array shows 0 members"; unit: tests/vitest/projectDisplay.spec.js "is 0 without a members array" (vitest)


- GIVEN a project with no `members` property (null or undefined)
- WHEN the project list item computes its member count
- THEN it MUST return `0`

## Non-Functional Requirements

- **Internationalization:** All user-facing labels MUST support Dutch and
  English (ADR-007).
- **Accessibility:** Status MUST NOT be conveyed by chip color alone — the
  translated status label always accompanies the chip (WCAG 1.4.1).

## Notes

- The status enum (`active`, `archived`, `completed`) matches the Project schema
  in `register-schemas`. Any future status addition MUST update REQ-PXD-001,
  REQ-PXD-002, and REQ-PXD-003 together.
