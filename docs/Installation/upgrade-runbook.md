# Upgrade runbook

Steps an operator runs by hand on a deployment after an upgrade. Planninq never runs them itself, because each one removes data from the instance.

## Prune the retired `timeEntry` schema

Since logged hours moved to humaniq, the repair step `MoveLoggedHoursToHumaniq` turns every planninq `timeEntry` row into one humaniq `TimeEntry` plus one planninq `plannedTimeEntry` that references it. The old `timeEntry` schema then holds nothing and can go.

1. Upgrade planninq with humaniq installed and enabled, and let the repair step run (`occ maintenance:repair` runs it again if needed; a second run creates nothing).
2. Check that the hours show on the Timesheet.
3. Prune the schema:

   ```bash
   occ openregister:schemas:prune-retired --app=planninq --slug=timeEntry
   ```

The command refuses while the schema still owns objects, so it cannot remove hours that were not moved. When it refuses, run the repair step again and look in the log for the rows it skipped.
