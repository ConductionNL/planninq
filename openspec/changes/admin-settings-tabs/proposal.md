# The admin page in tabs

## Why

The fleet change admin-settings-tabs (hydra#797, ADR-004 Settings amended, 29 Nov 2026) makes every admin page one
`CnAdminSettingsShell` with tabs once it has more than one section. Planninq's admin page draws fourteen sections
on one long page.

## What changes

The drawn board PlBeheer already draws the strip: Algemeen, Labels, Herinneringen, Werkdagen, Codeforges. The board
decides, so the hydra proposal (General, Notifications, Categories and labels) is not used.

- `AdminRoot.vue` passes the five tabs to the shell with `look="board"`, `tabsVariant="underline"` and `lazyTabs`.
  The Labels tab carries the label count, as the board draws it.
- `Settings.vue` takes a `tab` prop and draws only that tab's sections; empty draws every section (one page).
- Algemeen keeps the version card first and the sections the board does not give a tab of their own.
- The open tab is the URL fragment (`#labels`) through `tabInFragment` (nextcloud-vue#2487, released in 2.259.0;
  the dependency is raised to `^2.259.0`), so a link opens it, a reload keeps it and a
  change of the fragment opens the tab it names.

## Out of scope

The board redraw of PlBeheer's sections, and the hydra gate (hydra admin-settings-tabs 1.6).
