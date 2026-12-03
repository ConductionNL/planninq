## ADDED Requirements

### Requirement: A client opens the documents of their project (REQ-PC-016)

A project MAY carry `clientDocuments`, a list of papers the client may see, each
naming a file attached to the project with its title and optionally its date,
status (`signed`, `final`, `read`), number of pages and version. The
`client`/`customer` manifest's `clientProjects` collection MUST declare
`documents` with provider `clientProjectDocuments`, which MUST answer only the
listed papers whose file is attached, in the list's order, each with a short
line in the reader's language (type, day and month, pages from two, version)
and its status in words with a tone. A file attached to the project but not
listed MUST NOT be answered. The project page MUST show them in a documents
block.

#### Scenario: Wilma's papers

- GIVEN Wilma Brands' project with five listed PDFs, the quote signed with six pages
- WHEN she opens her project page in Dutch
- THEN "Documenten" lists the five, the quote as "Offerte OFF-2026-0146, getekend" with "pdf · 4 november · 6 blz." and "Getekend"
- AND choosing it downloads the PDF

#### Scenario: an internal file

- GIVEN a spreadsheet attached to the project that the list does not name
- THEN the provider does not answer it

#### Scenario: in English

- WHEN the page is in English
- THEN the card is headed "Documents" and the quote's line reads "pdf · November 4 · 6 pages" with "Signed"
