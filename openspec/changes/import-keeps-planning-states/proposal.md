# Import keeps planning states

## Why
An integriq flow writes as its run identity, so planninq's guards read an import as a person's write. `IterationCloseGuardListener` puts `closed` back, `ReleaseShipGuardListener` puts `released` and `releasedAt` back, and `WorkItemKeyListener` gives a new task the next number of its project. A sprint that is closed in Jira stays planned in planninq, and a task loses its Jira key.

## What changes
- A shared check, `OpenRegisterImportScope`, reads OpenRegister's historic-import scope (the one an object-write step opens for `lifecycle: import`) and trusts it only when the writing account is in the sync group: app setting `import_sync_group`, default `integriq-sync`, the group integriq's sync account belongs to.
- `lifecycle: import` is step configuration, so the scope on its own proves nothing about who writes. Without the group check any account able to author or run a flow step could close iterations and ship releases.
- The three guards treat a sync account's write inside that scope as trusted: the closed state, the released state with its `releasedAt` and the sent task key are stored as sent. A released release without `releasedAt` gets the server time.
- A person's write is guarded as before, inside the import scope or not.

## Impact
Planninq only. On an OpenRegister without the scope, no write counts as an import. An instance must put integriq's sync account in the group `integriq-sync` (or set `import_sync_group`); an empty setting trusts no import.
