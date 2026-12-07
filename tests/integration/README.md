# Integration Tests (Newman / Postman)

This directory contains Newman/Postman test collections for API integration testing.

## Enabling in CI

In `.github/workflows/code-quality.yml`, set:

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
configuration: `POST/PUT /api/settings`, `POST /api/settings/load`, `POST /api/setup/config`,
`PUT /api/settings/retention`. Their anonymous and non-admin refusals are still asserted.

Folder `10 seeded project: success paths` in the write collection creates its own project through
`POST /api/projects` plus a dated task, reads the project timeline, the multi-project timeline, the flow
and the case-handover status as the owner, checks that a non-member is refused on that real project,
deletes it and checks it is gone.

Request budget exceptions (Nextcloud core setup calls, the store routes, which ask the remote
registry on every call, and project create/delete, which save or delete object by object) are dated in `tests/performance/budget.json`.
