## 1. Data

- [x] 1.1 Schema `clientMoneyLine` in planninq_register.json, register 0.48.0
- [x] 1.2 Six lines on Wilma Brands' project in lib/Settings/example-sets/zuidwaard.json; three in the mock register

## 2. Portal

- [x] 2.1 Collection `clientMoney` through the client's projects, not listable
- [x] 2.2 Project page rows block "Money and subsidy" after the documents
- [x] 2.3 4 keys in 37 locales

## 3. Verify

- [x] 3.1 Unit tests: provider, the seed, register and contribution goldens
- [x] 3.2 Live: Wilma's project page on Mijn Zuidwaard shows the card, nl and en, 0 page errors (NC 34.0.6 + PostgreSQL 16, OpenRegister main 246a8e23, portaliq development 75c6814, pipelinq a6ca004, shillinq development)

## 4. The payout note as a callout (board zuidwaard/PtProject)

- [x] 4.1 `clientMoneyLine.callout` (schema 0.2.0, register 0.49.0), 1 key in 37 locales; the ISDE line's payout text moves from `note` to `callout`
- [x] 4.2 The rows block declares `calloutField: callout` (portaliq rows-callout); the collection projects `callout`
- [x] 4.3 Unit tests and goldens; live: the note stands as a callout under the lines, nl and en
