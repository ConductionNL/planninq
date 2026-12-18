# Integration Tests (Newman / Postman)

This directory contains Newman/Postman test collections for API integration testing.

## Enabling in CI

In `.github/workflow-sync.yml` (under `quality:`), set:

```yaml
enable-newman: true
```

## Running locally

```bash
npm install -g newman
newman run tests/integration/planninq.postman_collection.json \
  --env-var base_url=http://nextcloud.local \
  --env-var admin_user=admin \
  --env-var admin_password=admin
```

The variable names (`base_url`, `admin_user`, `admin_password`) match what the CI workflow passes.
In CI the server runs on `http://localhost:8080` (PHP built-in server); locally use `http://nextcloud.local`.

File uploads name their fixture relative to this directory (`../fixtures/...`), because CI runs newman from `tests/integration`. Run newman from there too, or an upload request fails with "file load error".

## Structure

Add your Postman collection JSON files to this directory. The CI runner picks up
all `*.postman_collection.json` files automatically.

## Route reach collections

`planninq-api-reach-read` and `planninq-api-reach-write` call every route of planninq's own API
(`appinfo/routes.php`, including the OpenRegister AppHost standard routes; the `/api/v1` aliases and
the SPA routes excluded). Per route: an anonymous call that must be refused (the public routes answer
anonymously), a non-admin call (refused where the route is admin-only) and an admin call that checks the
status and body shape, with a made-up id for the not-found error path and an empty body for the
missing-fields refusal. `00 setup` creates its own non-admin user and app passwords, `99 teardown`
revokes them; no demo data is needed.

Admin calls left out on purpose, because an empty body would change the shared instance's
configuration: `POST/PUT /api/settings`, `POST /api/settings/load`, `POST /api/setup/config`.
Their anonymous and non-admin refusals are still asserted. `PUT /api/settings/retention` has its
success path in `planninq-api-flows` (folder `70 retention settings`), which reads the current pick
first and puts it back at the end.

`planninq-api-flows` folder `80 leave a project` gives `POST /api/projects/{projectId}/leave` its success
path: the only member is refused (422), a second manager is added, the owner leaves and the project passes
to that manager. Folder `90 ship a release` does the same for `POST /api/releases/{releaseId}/ship`: an
unknown choice and a same or unknown target are refused (400), `move` moves the unfinished tasks only,
`keep` leaves them. A non-member leave is not asserted there: on SQLite the non-admin RBAC read uses
`JSON_CONTAINS` and answers 500, which says nothing about planninq.

Folder `10 seeded project: success paths` in the write collection creates its own project through
`POST /api/projects` plus a dated task, reads the project timeline, the multi-project timeline, the flow
and the case-handover status as the owner, checks that a non-member is refused on that real project,
deletes it and checks it is gone.

Folder `95 MS Project import` in `planninq-api-flows` gives `POST /api/projects/{projectId}/import/msproject` (and `/preview`) their success path on a project of its own: the preview counts the plan and stores no task, the import creates 2 phases, 8 tasks and subtasks and 3 links and reads them back, a second import updates in place (no task twice), a missing file (400 `noFile`), a file that is no plan (422 `notAPlan`), an unknown project (404), a non-owner (403) and an anonymous caller (401) are refused. The upload reads `tests/fixtures/msproject/contractor-plan.xml` relative to the working directory, so run newman from the repository root (`--working-dir .`).

Folder `96 board import` gives `GET /api/import/boards` and `POST /api/import/boards/{tool}` their success path: the Jira CSV (3 lanes, 4 tasks) and the Trello JSON (3 lanes, 3 tasks, the closed list and the untitled card left out and named in `losses`) each create a project that is read back through OpenRegister (tasks, lanes) and deleted again. A missing file (400), an unknown tool and a file of the wrong format (422), a non-admin (403) and an anonymous caller (401) are refused. Assignees named in the exports have no account on a clean instance, which the losses list says.

Request budget exceptions (Nextcloud core setup calls, the store routes, which ask the remote
registry on every call, and project create/delete, which save or delete object by object) are dated in `tests/performance/budget.json`.

## planninq-api-parameter-range

An int `limit` outside 1..500 (Nextcloud's dispatcher range check) answers 400
problem-details JSON `{"error": "parameter_out_of_range", "parameter", "value", "min", "max"}`
since the ParameterRangeMiddleware, never the HTML 500 page. Asserted on the one planninq
action that takes one, `GET /api/timetable/sessions`: bounds 1 and 500, the default,
0/501/1000/-2/abc, the range checked before the criteria, the no-criteria and bad-date
400s, a non-admin user (a list; 400 out of range) and an anonymous caller (401). Seeds
its own user and removes it. With the middleware unregistered 21 of 48 assertions fail.
Generated by `gen_pn_range.py` (cov tools on the state branch).

## Body shapes in planninq-api-reach-write (12 Dec 2026)

The 49 requests that asserted only a status now also pin what came back, guarded on
that status: an error body's `error`/`message` string and its keys, a success body's
top-level keys and JSON types, an array, or the Content-Type of a non-JSON answer.
Recorded twice on a clean Nextcloud 34 + PostgreSQL 16 with `strengthen.py` (cov
tools on the state branch).

## planninq-api-error-paths

Per resource with a refusable input, the refusal planninq gives (status, problem body, the reason), the same call as
the non-admin user and anonymously, and a read-back that a refused write stored nothing: preferences (a key that
sanitises to nothing is 400, an object value is 400, a 74-character key is stored and read back instead of a 500),
store publish (403 `forbidden`), project key availability, unknown project/portfolio timeline and flow (403, no
existence leak), and the idempotent label delete. Generated by `cov/tools/newman-flows/gen_pn_errors.py` on the
`sig-pipeline/state` branch of OpenRegister. Lenient answers left unasserted: `PUT /api/settings`,
`PUT /api/settings/retention` and `POST /api/setup/config` accept unknown or malformed fields with 200.

## planninq-api-flows (13 Dec 2026)

Seeded success paths for planninq's own board and task actions, which the reach collections only call with a
made-up id. It creates its own project (`POST /api/projects`), two lanes, two phases, four tasks, a dependency and a log entry, drives each action to a
stored result and reads it back through OpenRegister, then deletes the project again:

| Route | Success path | Refusals asserted |
| --- | --- | --- |
| `POST /api/projects/{id}/tasks/order` | card moved to lane B with order and status, read back | unknown card, foreign lane, patch without card fields (400 `planninq-invalid-order`, card unchanged); non-member; anonymous 401 |
| `POST /api/projects/{id}/columns/order` | lane B before lane A, stored order read back | foreign column 400; non-member |
| `POST /api/tasks/{id}/duplicate` | 201 "Copy of …", reopened, in the same project, with its own copy of the subtask | unknown id 404; non-member |
| `DELETE /api/tasks/{id}` | `?subtasks=detach` deletes 1 and leaves the child without a parent; the default deletes the copy with its subtask (2) | unknown choice 400 `planninq-invalid-choice`; non-member |
| `POST /api/columns/{id}/remove` | `{moved: 1}`, the card takes the target lane's status, the lane is gone | foreign target 400 `planninq-invalid-target`; non-member; removed lane 404 |
| `POST /api/projects/{id}/copy` | 201 with the asked title and the caller as owner; a copy of every task (none of them the source's); `parts.tasks: false` copies no task | no title 400; unknown id 404; non-member answered like a missing project (404) |
| `POST /api/projects/{id}/phases/move` | phase moved one place up, answered and stored order | step other than ±1 or unknown phase 400 `planninq-invalid-choice`; non-member |
| `POST /api/projects/{id}/schedule` | `{written: 1, failed: null}`, dates read back; a blocked task scheduled after its blocker is written | start after due or foreign task 400 `planninq-invalid-schedule`; start before the blocker is due 409 `planninq-schedule-conflict` (dates unchanged); non-member |
| `POST /api/log-entries/{id}/actions` | 201: an action task in the entry's project (the caller's `project`/`issueType` overridden), linked on the stored entry | unknown entry 404; non-member refused and nothing linked |

77 requests, 132 assertions; green three times on NC34 + OpenRegister main (sqlite, `php -S`). Mutation-checked:
lane status not applied on removal, lane order not saved, subtasks not copied, detach keeping the parent: 5 red; copy ignoring the requested parts: 1 red; phase swap, blocker check and schedule write removed: 5 red; caller's project/issueType winning on a log-entry action: 2 red.
`POST /api/projects/{id}/leave` is not in it yet: on the sqlite sandbox OpenRegister's RBAC lookup for a non-admin
caller needs `JSON_CONTAINS` and answers 500, so it could not be verified there; add it on a PostgreSQL stack.
Generator: `cov/tools/newman-flows/gen_pq.py` on the state branch.
