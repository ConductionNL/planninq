# Proposal: client-sees-project-documents

## Why

Board [zuidwaard/PtProject](https://identity.conduction.nl/screens/board?id=zuidwaard/PtProject) gives the client's project page a card "Documenten": the signed quote, the subsidy mandate, the installation drawing, the heat-loss calculation and the manual, each with a short line ("pdf · 4 november · 6 pagina's") and a status pill (Getekend, Definitief, Lezen). Mijn Zuidwaard's "Mijn project" had no documents at all (demo-business 14:14Z, demo-portals 08:26Z notes).

portaliq already draws such a card: a collection may declare `documents` with a provider method, and a `documents` block lists what that method answers for the open record, with `meta`, `status` and `statusTone` per entry. What was missing is planninq's half.

## What Changes

- `project.clientDocuments` (project 0.20.0, register 0.47.0): the papers the client sees, each naming a file attached to the project by its name, with title, date, status (`signed`, `final`, `read`), pages and version. A file attached to the project but not named in the list stays internal.
- `clientProjects` declares `documents` with provider `clientProjectDocuments`; `PortalContributionProvider::clientProjectDocuments()` answers through `ClientProjectDocuments`, which reads the project and its files and returns entries with a line in the reader's language ("pdf · 4 november · 6 blz.", "pdf · November 4 · 6 pages") and a translated status.
- The project page gets a `documents` block "Documents" after the appointments, per record (`eachRecord`): portaliq keeps a documents block off a page that is not a record page unless it is per record.
- `PortalManifestWords` translates `emptyLabel` like the other visible words.
- The zuidwaard set attaches five PDFs to Wilma Brands' project and lists them.

## Not in this change

- "Alles downloaden" (portaliq `bulkDownload` needs a bundle file; planninq has none to offer yet).
- A paper that is still to come ("Opleverrapport en garantiebewijs, volgt"): portaliq lists a document only with its file.
