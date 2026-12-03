## 1. Data

- [x] 1.1 `task.clientNote` in planninq_register.json, task 0.15.0, register 0.45.0
- [x] 1.2 Wilma Brands' commissioning visit carries its client note in lib/Settings/example-sets/zuidwaard.json

## 2. Portal

- [x] 2.1 Collection `clientVisits`: assignedTo and sharedWith as `render: user` columns, not listable
- [x] 2.2 Project page block "Who is coming": rowsWhen, limit 1, avatarField, titleTemplate, client note
- [x] 2.3 PortalManifestWords translates titleTemplate; 4 keys in 37 locales

## 3. Verify

- [x] 3.1 Unit tests: provider (A4 allows a uid only under a `render: user` column), golden, register
- [x] 3.2 Live: Wilma's project page on Mijn Zuidwaard shows the card, nl and en
