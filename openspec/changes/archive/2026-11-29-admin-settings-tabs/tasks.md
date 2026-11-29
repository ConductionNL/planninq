# Tasks: admin-settings-tabs

## 1. The tab list

- [x] 1.1 `AdminRoot.vue`: the shell gets `tabs` (general, labels, reminders, working-days, code-forges, the board
      PlBeheer strip), `look="board"`, `tabsVariant="underline"` and `lazyTabs`; Labels carries the label count.

## 2. One tab per panel

- [x] 2.1 `Settings.vue` takes a `tab` prop: Labels holds Label management and its dialogs, Herinneringen the
      due-date reminder section, Werkdagen the working calendar, Codeforges the code forges; every other section
      stays on Algemeen. Empty draws every section.
- [x] 2.2 vitest on the tab list, the slots and the section split.
- [x] 2.3 The e2e specs that open a moved section open its tab (`#<id>`).

## 3. Follow-ups

- [x] 3.1 `tabInFragment` (nextcloud-vue#2487, released in 2.259.0; the dependency is raised to it), the e2e
      links open `#<id>`.
- [x] 3.2 Live, own sandbox (NC 34 on PostgreSQL 16, OpenRegister main): `admin-settings-tabs.spec.ts` 3/3 on
      `#labels` and a fragment change; label-management, working-calendar, admin-settings and the admin part of
      forge-links green on their tabs; axe (WCAG 2.1 A/AA) clean on all five tabs (new test in
      `accessibility-axe.spec.ts`). Inherited, same on development: the reminder toggle in the user settings dialog,
      forge-links' task-page test, axe on the project board.
- [x] 3.3 The pixel pass against PlBeheer and the settings-floor speed check (sandbox reference stack): the
      head now draws the board (title per tab, path line with the version, Documentation, one column); General's
      first content waited for GET /api/settings queued behind the page, now carried in the initial state;
      every tab within the floor (core Sharing) + 150 ms, numbers in #1385. Sections themselves: out of scope.
