# Custom page cleanup

## Why
Pages that duplicate another page or only redirect cost conversion work and give users two places for one thing (ConductionNL/planninq#1978).

## What changes
- The project wiki is one manifest page on `/projects/:id/wiki/:pageId?`. The separate `ProjectWikiPage` entry is removed; a wiki page link opens the same page with the page id in the route.
- The `Boards` picker is not removed in this change: it also lists and creates cross-project views, which `/projects` does not offer. It stays until a Projects index action carries that function (see the progress comment on #1978).
