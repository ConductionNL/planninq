## 1. Data

- [x] 1.1 `project.clientDocuments` in planninq_register.json, project 0.20.0, register 0.47.0
- [x] 1.2 Wilma Brands' project carries five PDFs (lib/Settings/example-sets/zuidwaard/) and lists them in lib/Settings/example-sets/zuidwaard.json

## 2. Portal

- [x] 2.1 `clientProjects` declares `documents` (provider `clientProjectDocuments`); `ClientProjectDocuments` lists the named, attached files with meta, status and tone
- [x] 2.2 Project page block "Documents" (portaliq `documents` block on the open project)
- [x] 2.3 9 keys in 37 locales; `emptyLabel` translated by PortalManifestWords

## 3. Verify

- [x] 3.1 Unit tests: ClientProjectDocumentsTest, provider and register goldens, register version
- [x] 3.2 Live: Wilma's project page on Mijn Zuidwaard shows the five documents and one opens, nl and en (NC 34 + PostgreSQL 16, OpenRegister main ebb14b81, portaliq development 9d61e9dd, pipelinq 6e4bf97, shillinq development)
