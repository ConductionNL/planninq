# i18n-locale-completeness Specification

## Purpose
Every string planninq shows can be read in Dutch, English and every other required locale: the catalogues stay at parity, and every string the frontend translates has a catalogue entry. Built by fix-l10n-parity-gate (2026-09-29).

## Requirements

### Requirement: Required-locale translation parity is enforced in CI

Every key present in `l10n/en.json` MUST have a non-empty, real translation in
every locale file listed as "required" by `tests/l10n/check-l10n-parity.js`
(the official language of every EU country plus Russian and Turkish — 33
locales beyond English/Dutch). The parity check MUST run as part of the
planninq CI pipeline (via an `npm run check:l10n` script), not merely exist as
an unwired local script, so a newly-added English string that is not
back-filled into the required locales fails the pipeline instead of shipping
silently.

**Feature tier**: MVP

#### Scenario: New English key is added without a translation

- GIVEN a developer adds a new `t('planninq', '…')` call introducing a key not
  yet present in any locale file
- WHEN `npm run check:l10n` runs in CI
- THEN the pipeline MUST fail, naming the missing key and every required
  locale that lacks it
- @e2e exclude A CI gate with no screen; covered by tests/vitest/l10nParityGate.spec.js 'fails on a new English key no locale has, naming the key and every locale that lacks it', which runs the real check-l10n-parity.js (vitest)

#### Scenario: All required locales are at parity

- GIVEN every required locale's `l10n/<locale>.json` contains a non-empty
  translation for every key in `l10n/en.json`
- WHEN `npm run check:l10n` runs
- THEN it MUST exit 0
- @e2e exclude A CI gate with no screen; covered by tests/vitest/l10nParityGate.spec.js 'exits 0 when every required locale translates every key' and by `npm run check:l10n` on the real catalogues in CI (vitest)

#### Scenario: A locale carries a value identical to the English source

- GIVEN a required locale carries a value equal to the English source for a
  key (a cognate, proper noun or acronym, such as "CSV" or "Planninq")
- WHEN the parity check runs
- THEN the key MUST count as translated and the check MUST NOT fail on it
- AND a key that is absent or empty in that same locale MUST still fail the
  check, so only a written value passes
- @e2e exclude A CI gate with no screen; covered by tests/vitest/l10nParityGate.spec.js 'accepts a value identical to English as translated, while a missing key in the same locale still fails', which runs the real check-l10n-parity.js (vitest)

### Requirement: Every translated string in the source has a catalogue entry

Every literal string the frontend passes to `t('planninq', ...)` MUST have an entry in `l10n/en.json`, so the parity check covers it and every required locale translates it. A test MUST fail when one is missing.

#### Scenario: A new string is used in a component without a catalogue entry

- @e2e exclude covered by tests/vitest/l10nSourceCoverage.spec.js 'fails on a component string without a catalogue entry, naming the file and the string' (vitest)

- **GIVEN** a component calls `t('planninq', 'Go to projects')`
- **AND** `l10n/en.json` has no entry for it
- **WHEN** the unit tests run
- **THEN** `tests/vitest/l10nSourceCoverage.spec.js` fails and names the file and the string
