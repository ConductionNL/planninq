## ADDED Requirements

### Requirement: The capacity report is a declared page over one endpoint
The system MUST declare the `Portfolio` page (route `/portfolio`) in the manifest as a `type: "dashboard"` page with no component of its own. Its widgets MUST read one endpoint, `GET /api/capacity`, which answers open work per person and per project for the chosen view, portfolio and projects, counting only the projects and tasks the caller may read. Every function the hand-written page offered MUST stay reachable.

#### Scenario: The page is declared, not hand-written
- **GIVEN** the app's manifest
- **WHEN** the `Portfolio` entry is read
- **THEN** its type is `dashboard`, it names no component, and its widgets read `/api/capacity`

#### Scenario: The endpoint adds up open work per person
- **GIVEN** two active projects, with three open tasks for Anna across them, one of them overdue
- **WHEN** a team lead who may read both projects asks `/api/capacity`
- **THEN** Anna's row counts 3 open and 1 overdue, with one breakdown line per project

#### Scenario: The endpoint counts only what the caller may read
- **GIVEN** a project the caller may not read
- **WHEN** the caller asks `/api/capacity`
- **THEN** that project and its tasks are in no count

#### Scenario: The view and the filters narrow the report
- **GIVEN** the report page
- **WHEN** a user switches to per project and picks a portfolio
- **THEN** the table lists the projects of that portfolio with their members, open, overdue and open work
