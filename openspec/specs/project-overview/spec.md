# project-overview Specification

## Purpose
A project member opens one screen that shows where a project stands, and moves between the project's pages through one shared row of tabs.

## Requirements

### Requirement: A project member opens one overview of the project

Every project MUST have an overview page that shows its description, planned dates, the people on it, its progress, its highest open risks and its latest log entries. Progress MUST count done tasks against all tasks that are not cancelled. Tier: MVP (docs/FEATURES.md, "Project progress (tasks done / total)").

#### Scenario: The overview shows where the project stands

@e2e project-overview::the-overview-shows-where-the-project-stands tests/e2e/project-overview.spec.ts "the overview shows where the project stands"; unit: tests/vitest/projectOverview.spec.js "projectProgress counts done tasks against every task that is not cancelled" (vitest)

- **GIVEN** a project member on a project with 10 tasks, of which 4 are done and 1 is cancelled
- **WHEN** the member opens the Overview tab at /projects/:id/overview
- **THEN** the page shows the project's description and its start and end dates
- **AND** it lists the people on the project by display name
- **AND** it shows progress as "4 of 9 tasks done"

#### Scenario: An empty project says so

@e2e project-overview::an-empty-project-says-so tests/e2e/project-overview.spec.ts "an empty project says so"; unit: tests/vitest/projectOverview.spec.js "projectProgress reports no tasks for an empty project" (vitest)

- **GIVEN** a project member on a project with no tasks, no risks and no log entries
- **WHEN** the member opens /projects/:id/overview
- **THEN** the progress block says "No tasks yet"
- **AND** the risks and log blocks each offer a link to add the first one

### Requirement: The project pages share one row of tabs

The board, backlog, timeline, overview, risks and log pages of a project MUST show the same row of tabs, with the current page marked for assistive technology. The tabs MUST be reachable and operable by keyboard. Tier: MVP (docs/FEATURES.md, "Kanban board view per project").

#### Scenario: Moving between project pages by keyboard

@e2e project-overview::moving-between-project-pages-by-keyboard tests/e2e/project-overview.spec.ts "moving between project pages by keyboard"; unit: tests/vitest/projectTabs.spec.js "the project tabs" (vitest)

- **GIVEN** a project member on the board at /projects/:id
- **WHEN** the member moves focus with Tab to the row of project tabs and activates "Risks" with Enter
- **THEN** the page at /projects/:id/risks opens
- **AND** the "Risks" tab carries `aria-current="page"`
