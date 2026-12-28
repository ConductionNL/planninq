# Import keeps planning states

## Why
An integriq flow writes as its run identity, so planninq's guards read an import as a person's write. `IterationCloseGuardListener` puts `closed` back, `ReleaseShipGuardListener` puts `released` and `releasedAt` back, and `WorkItemKeyListener` gives a new task the next number of its project. A sprint that is closed in Jira stays planned in planninq, and a task loses its Jira key.

## What changes
- A shared check, `OpenRegisterImportScope`, reads OpenRegister's historic-import scope (the one an object-write step opens for `lifecycle: import`).
- The three guards treat a write inside that scope as trusted: the closed state, the released state with its `releasedAt` and the sent task key are stored as sent. A released release without `releasedAt` gets the server time.
- A person's ordinary write is guarded as before.

## Impact
Planninq only. On an OpenRegister without the scope, no write counts as an import.
