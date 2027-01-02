## ADDED Requirements

### Requirement: The portfolio flow report is a declared page over one endpoint
The system MUST declare the `PortfolioFlow` page (route `/portfolio/flow`) in the manifest as a `type: "dashboard"` page with no component of its own. Its widgets MUST read one endpoint, `GET /api/portfolio-flow`, which answers the summed cumulative flow, throughput and cycle time of the chosen portfolio's projects, counting only the projects the caller may read. The page is narrowed by a portfolio filter, a period filter and a project filter.

#### Scenario: The page is declared, not hand-written
- **GIVEN** the app's manifest
- **WHEN** the `PortfolioFlow` entry is read
- **THEN** its type is `dashboard`, it names no component, and its widgets read `/api/portfolio-flow`

#### Scenario: The endpoint adds the projects' flow up
- **GIVEN** a portfolio with two readable projects that finished 3 and 2 items in the period
- **WHEN** the caller asks `/api/portfolio-flow` for that portfolio
- **THEN** `combined.finished` counts 5 items and `combined.days` adds the two projects' columns day by day

#### Scenario: The endpoint counts only what the caller may read
- **GIVEN** a project of the portfolio that the caller may not read
- **WHEN** the caller asks `/api/portfolio-flow`
- **THEN** that project is in neither `projects` nor `combined`

#### Scenario: A project filter recalculates without a reload
- **GIVEN** the flow page for a portfolio with three projects
- **WHEN** a user leaves one project out in the project filter
- **THEN** the charts and times are those of the other two projects, and the page does not reload

#### Scenario: The period narrows the window
- **GIVEN** the flow page for a portfolio
- **WHEN** a user picks 30 days
- **THEN** `combined.days` spans the last 30 days only
