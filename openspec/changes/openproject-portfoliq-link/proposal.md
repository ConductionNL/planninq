# OpenProject portfolios and goals for planninq projects

## Why
Organisations that run planninq next to OpenProject with the plugin openproject-portfoliq steer their portfolios and strategic goals in OpenProject. A planninq project that serves one of those goals is invisible there, and in planninq nobody can see which goal a project moves. Ruben decided on 30 Dec 2026 to plan the link between the two (ConductionNL/openproject-portfoliq, change `portfolio-planninq-link`, which holds the API contract and the OpenProject side).

## What changes
- **One owner per object, with one shared value.** OpenProject owns the portfolio structure and the goals with their key results (subject, start, target, unit) and check-ins. Planninq keeps owning its projects, tasks, phases, finance lines, risks and status reports. Each side keeps a read-only copy of what it shows from the other, with the time it was refreshed.
- **A key result can follow a planninq figure** (Ruben, 31 Dec 2026): a project owner or manager binds a key result of a named goal to one figure of the project (share of done tasks, done tasks, closed phases, spent); the push job keeps it up to date. A manual edit, in either system, ends the binding.
- **Planninq also updates key results** (Ruben, 31 Dec 2026). A project owner or manager can set the current value of a key result of a goal the project names, from the project's Goals card. The newest measurement wins; when the value changed in OpenProject since planninq read it, OpenProject refuses and planninq shows the newer value so the person decides again. Both sides record who changed it and from where.
- **Link a planninq portfolio to an OpenProject portfolio or programme.** A planninq admin picks it in the portfolio's settings. The planninq portfolio then shows the OpenProject name and a link to it; managers and readers stay planninq's own.
- **Projects in a linked portfolio are pushed to OpenProject** as a summary: name, health (from the newest status report, `ProjectHealthService`), progress (share of done tasks), budget and spent (finance lines), owner, dates, the goals it names and its address. On every relevant change (debounced) and once a day; removed when the project leaves the portfolio or is deleted.
- **A project names the OpenProject goals it moves.** The project's Details tab gets "Goals" with a picker of the goals of the linked portfolio, and the project overview shows each goal with its progress and status.
- **Planninq calls OpenProject, never the other way round**, through integration_openproject with the OAuth token of the person who made the link, the way Thematiq for Nextcloud calls the shared bar. No admin token, no technical user.
- **Fails soft.** Without integration_openproject, without a connected account, or when OpenProject answers 404 (no plugin, area off, no Enterprise token), the OpenProject parts are hidden and nothing else changes. A refused token marks the link "Reconnect needed".

## Not in this change
- Writing goals, key result structure (start, target, unit) or check-ins from planninq.
- Showing OpenProject work packages in planninq.
- Mapping people between the systems; the owner is sent as a display name.

## Tier
Enterprise (docs/FEATURES.md, "Project portfolios (grouping across projects)").
