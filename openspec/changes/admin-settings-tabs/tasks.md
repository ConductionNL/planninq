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
- [ ] 3.2 Playwright on `?tab=labels`, axe and the pixel pass against PlBeheer, the settings-floor speed check
      (live, own sandbox).
