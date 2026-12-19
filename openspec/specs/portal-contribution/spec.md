---
capability: portal-contribution
status: implemented
built_by: openspec/changes/archive/2026-10-07-portal-contribution
---

# portal-contribution Specification

**Status**: implemented
**Scope**: planninq
**OpenSpec changes**:
- [portal-contribution](../../changes/archive/2026-10-07-portal-contribution/) _(archived 2026-10-07)_ — plain ADR-046 provider class (external-employee audience) + unit tests (kind: code, depends_on portal-identity)

## Purpose

Planninq's ADR-046 portal contribution: one plain, dependency-free provider class
(`OCA\Planninq\Portal\PortalContributionProvider`) that declares, for the single
`external-employee` (contractor) audience, the contractor-scoped OpenRegister
reads (tasks, time entries, projects — scoped by `contractorRef` /
`contractorRefs`) and the whitelisted log-time create-action. The class is inert
without portaliq (duck-typed by FQCN) and `depends_on` the `portal-identity`
change for the UUID scoping properties it reads.

## Requirements

Detailed requirements (REQ-PC-001 … REQ-PC-003) are defined in the active
change's delta spec —
[`openspec/changes/portal-contribution/specs/portal-contribution/spec.md`](../../changes/portal-contribution/specs/portal-contribution/spec.md)
— and merge here by `openspec sync` when the change is archived. The umbrella
requirement below anchors the capability until then.

### Requirement: Planninq ships the ADR-046 contractor portal contribution (REQ-PC-000)

The app MUST serve its entire portal contribution through the single plain,
dependency-free `OCA\Planninq\Portal\PortalContributionProvider` class (duck-typed
by FQCN, inert without portaliq), which MUST declare the `external-employee`
audience and a fail-closed, field-projected manifest scoped exclusively by the
`contractorRef` claim. No other portal logic, UI, or dependency may exist in
planninq, and no Nextcloud-uid identity field may appear in any read projection or
create whitelist (ADR-046 A4).

#### Scenario: Contribution surface is exactly the provider

- GIVEN a planninq checkout at this capability's `in-progress` (or later) status
- WHEN portaliq's registry (contract v2) discovers and duck-types the provider
- THEN the whole contribution resolves from `lib/Portal/PortalContributionProvider.php`, scoped by the `contractorRef`/`contractorRefs` properties owned by the `portal-identity` capability
- AND removing that class removes the contribution without affecting any other app behaviour
- @e2e exclude backend-only contract surface with no planninq UI; the portal renders inside portaliq — covered by PHPUnit (tests/unit/Portal/PortalContributionProviderTest.php)

### Requirement: Provider is a plain, dependency-free class (REQ-PC-001)

The app MUST ship `OCA\Planninq\Portal\PortalContributionProvider` as a plain PHP
class: no imports from portaliq, no `implements` clause, no `info.xml`
dependency on portaliq, no parent class, and no constructor dependencies.
Portaliq discovers it by convention FQCN and duck-types it via `method_exists`
(never `instanceof`), so without portaliq installed the class MUST be inert and
MUST NOT change any app behaviour (ADR-046 amendment A1).

#### Scenario: Provider constructs standalone

- GIVEN a PHP runtime where portaliq is not installed and no portaliq class is autoloadable
- WHEN `new PortalContributionProvider()` is called
- THEN the class instantiates without error
- AND it declares no `implements` clause, no parent, no constructor, and no `use` of any portaliq symbol
- @e2e exclude backend-only contract class with no planninq UI surface; the portal renders inside portaliq — covered by PHPUnit (tests/unit/Portal/PortalContributionProviderTest.php)

### Requirement: Provider declares both v2 and v1 audience methods (REQ-PC-003)

The provider MUST implement `getAudiences(): array` returning
`['external-employee']` (contract v2, preferred by the registry) AND
`getAudience(): string` returning `'external-employee'` (v1 fallback), so it
works against both registry generations (ADR-046 amendment A2).

#### Scenario: Audience methods agree

- GIVEN a constructed provider
- WHEN `getAudiences()` and `getAudience()` are called
- THEN `getAudiences()` returns exactly `['external-employee']`
- AND `getAudience()` returns `'external-employee'`
- AND the v1 primary audience is one of the v2 audiences
- @e2e exclude backend-only contract methods with no planninq UI surface — covered by PHPUnit (tests/unit/Portal/PortalContributionProviderTest.php)

### Requirement: Contribution is a declarative contractor manifest (REQ-PC-002)

`getContribution(array $subject): ?array` MUST return `null` unless
`$subject['audience']` is exactly `'external-employee'`. For an external-employee
subject it MUST return a declarative manifest labelled `'Planninq'` with:

- collection `contractorTasks` — register `planninq`, schema `task`, `scopeField`
  `contractorRef`, `scopeClaim` `contractorRef`, listable, `fields` projected to
  `title, description, status, priority, project, dueDate, startDate,
  completedAt, labels`;
- collection `contractorTimeEntries` — schema `timeEntry`, `scopeField`
  `contractorRef`, `scopeClaim` `contractorRef`, listable, `fields`
  `task, date, duration, description`;
- collection `contractorProjects` — schema `project`, `scopeField`
  `contractorRefs`, `scopeClaim` `contractorRef`, listable, `fields`
  `title, description, status, color, icon, labels`;
- create-action `logTime` — `type: 'create'`, schema `timeEntry`, `fields`
  whitelist exactly `['task', 'date', 'duration', 'description']`;
- empty `notifications`;
- NO `minTrust` on any collection or action (default low).

The manifest MUST be pure data — no callbacks, no service calls. No read
projection and no create whitelist may contain a Nextcloud-uid identity field
(`assignedTo`, `user`, `owner`, `members`, `defaultAssignee`) — ADR-046 A4. All
subject identity is server-derived by portaliq and MUST NOT be echoed back or
trusted from the client.

#### Scenario: External-employee subject receives the manifest

- GIVEN a subject array with `audience` `'external-employee'`, a `subjectRef` UUID, an organisation and a `low` trust level
- WHEN `getContribution($subject)` is called
- THEN it returns a manifest labelled `'Planninq'` whose collections are `contractorTasks`, `contractorTimeEntries` and `contractorProjects`
- AND the task/timeEntry collections scope by `contractorRef` and the project collection by `contractorRefs`, all with `scopeClaim` `contractorRef`
- AND a `logTime` create-action whose `fields` whitelist is exactly `task`, `date`, `duration`, `description`
- AND `notifications` is empty and no collection declares `minTrust`
- @e2e exclude manifest is consumed and rendered by portaliq, not by any planninq UI — covered by PHPUnit (tests/unit/Portal/PortalContributionProviderTest.php)

#### Scenario: Non-contractor subject receives null

- GIVEN a subject array whose `audience` is `'client'`, `'customer'`, any other value, or absent
- WHEN `getContribution($subject)` is called
- THEN it returns `null`
- @e2e exclude backend-only fail-closed filter with no planninq UI surface — covered by PHPUnit (tests/unit/Portal/PortalContributionProviderTest.php)

#### Scenario: No projected field leaks internal identity

- GIVEN the external-employee manifest
- WHEN every collection's `fields` projection and the `logTime` create whitelist are inspected against `planninq_register.json`
- THEN every listed field is a real property of its schema
- AND none of them is a Nextcloud-uid identity field (`assignedTo`, `user`, `owner`, `members`, `defaultAssignee`)
- @e2e exclude backend-only projection logic with no planninq UI surface — covered by the provider test's drift-pin + A4-leak guard (tests/unit/Portal/PortalContributionProviderTest.php)

### Requirement: A client reads their own projects and follows them through the project (REQ-PC-010)

The provider MUST serve the `client` (an organisation) and `customer` (a household) audiences with one read-only manifest. The
client's projects MUST be the `project` rows whose `client` equals the
account's claim `planninq.clientRef`. The `projectPhase` and `task` rows MUST be
read through a one-hop reverse join on those projects (`via` on
`project.client`, `match: scopeField`), never by a field copied onto them. An
account without the claim MUST read nothing. Every collection MUST be
field-projected and MUST NOT carry Nextcloud user ids, budget, billing,
health, board or case fields.

#### Scenario: Wilma follows her heat pump

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/PortalContributionProviderTest.php::testClientReadsTheirProjectsAndFollowsThemThroughTheProject (phpunit): the three collections read the client's projects and, one hop through them, the phases and visits

- GIVEN a project whose `client` is the pipelinq client of Wilma Brands, with six phases and five tasks
- AND Wilma's portal account (audience `customer`) holding `claims.planninq.clientRef` with that client's uuid
- WHEN she opens "Mijn project"
- THEN she sees that project, its steps in order and the visits with their dates
- AND nothing of another client's projects

#### Scenario: no claim, no rows

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/PortalContributionProviderTest.php::testClientReadsTheirProjectsAndFollowsThemThroughTheProject (phpunit): every collection is scoped on the `clientRef` claim, which portaliq reads as no rows without it

- GIVEN a `client` or `customer` account without `claims.planninq.clientRef`
- WHEN it reads any of the three collections
- THEN it gets no rows

### Requirement: A client's portal opens on their own overview (REQ-PC-011)

The `client`/`customer` manifest MUST carry exactly one page with `home: true`,
kept out of the menu, that opens with a greeting block without an action of
its own, followed by the client's latest three visits (newest first, as dated
rows with their status in words) and their project as a card, with a link to
the project page. Every field a block names MUST be one its collection
projects.

#### Scenario: Wilma on the day of the commissioning

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/PortalContributionProviderTest.php::testClientOverviewIsTheHomePage (phpunit): one home page, greeting first, the latest three visits newest first, every status in words

- GIVEN Wilma Brands signed in on the installer's portal, her heat pump project active, a visit yesterday, one today and one tomorrow
- WHEN she opens `/mijn`
- THEN it greets her by her first name
- AND lists tomorrow's, today's and yesterday's visit with their dates and status ("Gepland", "Gedaan")
- AND shows "Warmtepomp Dijkweg 14" as "Loopt", with a link to "Mijn project"

### Requirement: The client's project page reads as steps (REQ-PC-012)

The client's project page MUST show the project as a card with its status in
words, its phases under "Zo gaat het verder" as dated rows in their order with
their status in words ("Klaar", "Nu bezig", "Nog te doen"), and its visits
under "Je afspraken" as dated rows.

#### Scenario: Wilma opens Mijn project

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/PortalContributionProviderTest.php::testClientProjectPageReadsAsSteps (phpunit): the project as a card, its phases and visits as dated rows with their status in words

- GIVEN Wilma's heat pump project with six phases, four done and the commissioning today
- WHEN she opens "Mijn project"
- THEN she reads the phases from "Adviesgesprek bij de klant thuis" (Klaar) to "Oplevering, slotfactuur en subsidie" (Nog te doen), "Inbedrijfstelling en uitleg" as "Nu bezig"

### Requirement: A client sees what was installed at their address (REQ-PC-013)

The `client`/`customer` manifest MUST carry a collection of the
installations whose `client` equals the account's client claim, projecting
only name, address, status, installed on, in use from, warranty in years and
note, and its overview MUST list them as rows with their status in words and
a sub line: while planned or being installed the address, when it goes into
use and the warranty; once in use the address, when it was placed and the note.

#### Scenario: Wilma on the day of the commissioning (client sees what was installed at their address)

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/PortalContributionProviderTest.php::testClientOverviewListsTheirInstallations (phpunit)

- GIVEN Wilma Brands signed in on the installer's portal, her heat pump being installed and in use from today, her solar panels in use since June 2024
- WHEN she opens `/mijn`
- THEN "Je installaties" lists "Warmtepomp Thermoflux 8 kW, buffervat 200 l" as "In aanbouw" with "Dijkweg 14 · in bedrijf vanaf" today "· garantie 5 jaar"
- AND "Zonnepanelen, 12 stuks 430 Wp" as "In gebruik" with "Dijkweg 14 · geplaatst" in June 2024 "· opbrengst dit jaar 4.620 kWh"

#### Scenario: another client's installation stays out

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/PortalContributionProviderTest.php::testClientOverviewListsTheirInstallations (phpunit): the installations are read on the client claim itself, so another client's never reach the list

- GIVEN Garage Van Rijn's planned roof panels
- WHEN Wilma opens `/mijn`
- THEN they are not listed

### Requirement: A client sees who comes on the next visit (REQ-PC-014)

The `client`/`customer` manifest MUST carry a collection of the client's visits
that projects the person responsible and the people who come along only as
`render: user` columns, so the portal answers their names and never their user
ids. The project page MUST show the next visit still to come (status open or in
progress, earliest start first) with the initials of the person responsible,
the sentence "{name} is coming, with {names}" in the reader's language and the
note the planner wrote for the client; without a coming visit the block MUST
leave the page.

#### Scenario: Wilma on the day of the commissioning (client sees who comes on the next visit)

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/PortalContributionProviderTest.php::testClientProjectPageSaysWhoComes (phpunit): names only, as `render: user` columns, never user ids

- GIVEN Wilma Brands' survey and both mounting days done, and the commissioning today open, assigned to Kees Rozendaal with Niek van Doorn and Youssef Haddaoui, its client note "eerste monteur warmtepompen, F-gassen gecertificeerd · hij belt een half uur voor hij er is"
- WHEN she opens her project page in Dutch
- THEN "Wie er komt" shows "KR", "Kees Rozendaal komt, met Niek van Doorn en Youssef Haddaoui" and that note
- AND no user id of the three reaches her browser

#### Scenario: in English

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/PortalContributionProviderTest.php::testClientProjectPageSaysWhoComes and tests/unit/Portal/PortalManifestWordsTest.php::testEnglishPortalReadsEnglish (phpunit)

- WHEN the page is in English
- THEN the block reads "Who is coming" and "Kees Rozendaal is coming, with Niek van Doorn and Youssef Haddaoui"

### Requirement: A client sees what to prepare for the next visit (REQ-PC-015)

A task MAY carry `clientPreparation`, up to twenty short texts the client reads
before the visit. The `client`/`customer` manifest's visits collection MUST
project it, and the project page MUST show the next visit still to come (status
open or in progress, earliest start first) with its date and title and those
texts as a list under it; without a coming visit the block MUST leave the page.

#### Scenario: Wilma on the day of the commissioning (client sees what to prepare for the next visit)

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/PortalContributionProviderTest.php::testClientProjectPageListsWhatToPrepare (phpunit)

- GIVEN Wilma Brands' commissioning today open, with five points such as "De meterkast is bereikbaar en er is een vrije groep (dat hebben we op dag 2 al gedaan)."
- WHEN she opens her project page in Dutch
- THEN "Wat je kunt voorbereiden" shows the commissioning, dated today, with the five points under it

#### Scenario: in English (client sees what to prepare for the next visit)

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/PortalManifestWordsTest.php::testEnglishPortalReadsEnglish and tests/unit/Portal/PortalContributionProviderTest.php::testClientProjectPageListsWhatToPrepare (phpunit)

- WHEN the page is in English
- THEN the block is headed "What you can prepare"; the points stay as the planner wrote them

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

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/ClientProjectDocumentsTest.php::testListsTheNamedFilesWithTheirLineAndStatus (phpunit): only the listed papers with their file, in order, with line and status

- GIVEN Wilma Brands' project with five listed PDFs, the quote signed with six pages
- WHEN she opens her project page in Dutch
- THEN "Documenten" lists the five, the quote as "Offerte OFF-2026-0146, getekend" with "pdf · 4 november · 6 blz." and "Getekend"
- AND choosing it downloads the PDF

#### Scenario: an internal file

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/ClientProjectDocumentsTest.php::testListsTheNamedFilesWithTheirLineAndStatus (phpunit): the unlisted spreadsheet is not answered

- GIVEN a spreadsheet attached to the project that the list does not name
- THEN the provider does not answer it

#### Scenario: in English (client opens the documents of their project)

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/ClientProjectDocumentsTest.php::testEnglishPutsTheMonthFirst (phpunit)

- WHEN the page is in English
- THEN the card is headed "Documents" and the quote's line reads "pdf · November 4 · 6 pages" with "Signed"

### Requirement: A client reads the money of their project (REQ-PC-017)

A `clientMoneyLine` names a project, a name and what the client reads, and
optionally an amount, a note, a callout and an order. The `client`/`customer` manifest MUST
declare a collection `clientMoney` over it, scoped to the client's own projects
through the project's `client` (one-hop join), not listable, projecting only the
name, what the client reads, the note, the callout, the order and the project. The project
page MUST show it as rows headed "Money and subsidy" after the documents, sorted
by order: the name as the title, what the client reads beside it and the note
under it, and nothing when the project has no lines. A line's callout MUST stand
once as an info callout under all the lines (portaliq `calloutField`), not under
that line. planninq's internal
`financeLine` MUST NOT be read by the portal.

#### Scenario: Wilma's money

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/PortalContributionProviderTest.php::testClientProjectPageShowsMoneyAndSubsidy (phpunit)

- GIVEN Wilma Brands' project with six money lines
- WHEN she opens her project page in Dutch
- THEN "Geld en subsidie" lists "Offerte, geaccepteerd 4 november" with "€ 16.400 incl. btw", the deposit, the final invoice, the extra thermostat with "€ 185, open tot 12 december", "Subsidie ISDE 2026" with "€ 2.850 verwacht", and "Wie vraagt aan" with "Zuidwaard, met je machtiging van 4 november"
- AND under the lines stands the callout "De subsidie wordt op jouw rekening gestort, meestal binnen acht weken na de aanvraag. ..." (board zuidwaard/PtProject)

#### Scenario: another client's project

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/PortalContributionProviderTest.php::testClientProjectPageShowsMoneyAndSubsidy (phpunit): the money is read through the client's own projects (`via` on project.client)

- GIVEN a money line on a project of another client
- THEN Wilma does not see it

#### Scenario: in English (client reads the money of their project)

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/PortalManifestWordsTest.php::testEnglishPortalReadsEnglish and tests/unit/Portal/PortalContributionProviderTest.php::testClientProjectPageShowsMoneyAndSubsidy (phpunit)

- WHEN the page is in English
- THEN the card is headed "Money and subsidy"; the lines read as the office wrote them

### Requirement: A client may follow their project by its reference and their postcode

The provider MUST answer `lookupByReference` only for exactly one project whose `clientReference`
equals the reference and whose client's address holds the postcode. The answer MUST carry the
project title, the reference, where it stands (the phase under way, else the first one to come),
the next open appointment from today with the engineer's first name only, and the steps; it MUST
NOT carry amounts, surnames, addresses or internal fields. Every other case MUST answer null, and
a postcode that does not match MUST NOT read the project's phases or tasks.

#### Scenario: Wilma Brands on the day of the commissioning

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Service/ProjectReferenceLookupTest.php::testTheRightPairShowsTheProject (phpunit)
- GIVEN project Warmtepomp Dijkweg 14 with `clientReference` ZI-2026-0917 for a client at 2999 DA
- WHEN the provider is asked for ZI-2026-0917 and 2999DA in Dutch
- THEN it answers Stand "Inbedrijfstelling en uitleg", Volgende afspraak "Vandaag: ..." and Monteur "Kees"

#### Scenario: Another postcode

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Service/ProjectReferenceLookupTest.php::testEveryMissIsNull and testAMissReadsNothingMore (phpunit)
- GIVEN the same project
- WHEN the provider is asked for ZI-2026-0917 and 2999DB
- THEN it answers null

### Requirement: The client's portal pages read in the reader's language

The words of the `client` and `customer` manifest that a visitor reads (page and block labels, the
page group and the status value names) MUST be catalogue keys translated through planninq's own
IL10N for the language of the request, which portaliq sets to the portal's language. A Dutch portal
MUST read them in Dutch and an English one in English. Identifiers, field names and tones MUST NOT
be translated.

#### Scenario: Wilma Brands reads Mijn Zuidwaard in English

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/PortalManifestWordsTest.php::testEnglishPortalReadsEnglish (phpunit)
- GIVEN a portal with locales nl and en
- WHEN the client's overview is read with `?lang=en`
- THEN the blocks read "Your appointments", "My project" and "Everything about your project", and an active project reads "Under way"

#### Scenario: The same overview in Dutch

- @e2e exclude the portal renders inside portaliq, planninq owns the manifest contract it renders from; covered by tests/unit/Portal/PortalManifestWordsTest.php::testDutchPortalReadsDutch (phpunit)
- GIVEN the same portal
- WHEN the overview is read in Dutch
- THEN the blocks read "Je afspraken", "Mijn project" and "Alles over je project", and an active project reads "Loopt"

## Notes

- Discovery is pull-based from portaliq (`method_exists`, never `instanceof`);
  planninq registers nothing in `lib/AppInfo/Application.php`.
- No inbox: planninq task notifications are Nextcloud `IManager` notifications
  keyed by the NC uid `assignedTo`, not a per-subject OR collection scoped by
  `contractorRef`.
- Related ADRs: hydra ADR-046 (+ amendment A1–A6), ADR-022, ADR-005.

### Requirement: The client's installations stand on the portal's details page

Planninq MUST contribute a client page `clientAddress` with `detailsSection: true` and `menu: false`: the client's installations (`clientInstallations`) as rows with their status, address, dates and warranty, and a link to "My project" beside the heading, so the portal draws them on the client's details page ("Mijn gegevens") and nowhere in the menu.

#### Scenario: Wilma reads her installations under Mijn gegevens
- GIVEN Wilma Brands has her heat pump (being installed) and her 2024 solar panels (in use)
- WHEN she opens Mijn gegevens in Mijn Zuidwaard
- THEN she reads "Je installaties" with both, each with its line and status, and "Mijn project" beside the heading, as board zuidwaard/PtAccount
- @e2e exclude pinned by the portal contribution golden; checked live on Nextcloud 34 + PostgreSQL 16 with portaliq's `detailsSection`

### Requirement: The client tells the technician how to get in

Planninq MUST declare `installation.accessNote`, a text the client writes, and contribute on `clientAddress` a block "Access for the technician" over `clientAccess`: the client's own installations (scoped by `client`) with only their name and access note, an intro, and the row action `changeAccessNote`, a `type: update` action whose only field is `accessNote`. Portaliq re-proves the client owns the installation and re-stamps the scope field, so a client can change no other field and no other client's installation.

#### Scenario: Wilma changes how the technician gets in
- GIVEN Wilma Brands' heat pump carries "Bel aan bij de voordeur. De binnenunit staat op zolder, …"
- WHEN she opens Mijn gegevens in Mijn Zuidwaard, presses "Wijzigen" on the heat pump and saves a new text
- THEN the block "Toegang voor de monteur" shows the new text, and the installation's other fields are unchanged, as board zuidwaard/PtAccount
- @e2e exclude pinned by PortalContributionProviderTest and the portal contribution golden; checked live on Nextcloud 34 + PostgreSQL 16

#### Scenario: The technician reads how to get in on the job

- @e2e exclude the rows are computed by a pure helper the task page renders; covered by tests/vitest/taskInstallation.spec.js (vitest)
- GIVEN the fault at Schoolstraat 9 is done at Van Laar's heat pump, whose access note reads "Achterom, de sleutel ligt bij de buren op nummer 7"
- WHEN Youssef opens that task in Planninq
- THEN the task's fields show "Installatie" (the heat pump · Schoolstraat 9) and "Toegang voor de monteur" with that note, as board zuidwaard/PnJob 'Toegang'; a task without an installation shows neither, and an installation without a note shows no access row
