/*!
 * The l10n parity gate (tests/l10n/check-l10n-parity.js, `npm run check:l10n`)
 * run for real on small fixture catalogues: a key English has and a locale
 * lacks fails the gate and is named with that locale, and a complete set
 * passes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/i18n-locale-completeness/spec.md#requirement-required-locale-translation-parity-is-enforced-in-ci
 */

import { spawnSync } from 'node:child_process'
import { mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { afterEach, describe, expect, it } from 'vitest'

const GATE = join(__dirname, '..', 'l10n', 'check-l10n-parity.js')

let dir = null

/**
 * Write an OC.L10N.register catalogue and its source JSON for one locale.
 *
 * @param {string} root The app root.
 * @param {string} locale The locale.
 * @param {object} translations The translations.
 * @return {void}
 */
function catalogue(root, locale, translations) {
	writeFileSync(join(root, 'l10n', `${locale}.js`), `OC.L10N.register("planninq", ${JSON.stringify(translations)}, "nplurals=2; plural=(n != 1);");\n`)
	writeFileSync(join(root, 'l10n', 'source', `${locale}.json`), JSON.stringify({ translations }))
}

/**
 * Run the real gate in a fixture app with nl and de required.
 *
 * @param {object} byLocale Translations per locale, en included.
 * @return {{status: number, out: string}}
 */
function runGate(byLocale) {
	dir = mkdtempSync(join(tmpdir(), 'l10n-gate-'))
	mkdirSync(join(dir, 'l10n', 'source'), { recursive: true })
	for (const [locale, translations] of Object.entries(byLocale)) {
		catalogue(dir, locale, translations)
	}
	const run = spawnSync(process.execPath, [GATE], {
		cwd: dir,
		encoding: 'utf8',
		env: { ...process.env, L10N_REQUIRED_LOCALES: 'nl,de', L10N_APP_ID: 'planninq' },
	})
	return { status: run.status, out: `${run.stdout}${run.stderr}` }
}

afterEach(() => {
	if (dir !== null) {
		rmSync(dir, { recursive: true, force: true })
		dir = null
	}
})

describe('l10n parity gate', () => {
	it('fails on a new English key no locale has, naming the key and every locale that lacks it', () => {
		const { status, out } = runGate({
			en: { Projects: 'Projects', 'Go to projects': 'Go to projects' },
			nl: { Projects: 'Projecten' },
			de: { Projects: 'Projekte' },
		})

		expect(status).toBe(1)
		expect(out).toContain('FAIL')
		expect(out).toMatch(/ nl: 1 missing key/)
		expect(out).toMatch(/ de: 1 missing key/)
		expect(out).toContain('missing: "Go to projects"')
	})

	it('exits 0 when every required locale translates every key', () => {
		const { status, out } = runGate({
			en: { Projects: 'Projects', 'Go to projects': 'Go to projects' },
			nl: { Projects: 'Projecten', 'Go to projects': 'Naar projecten' },
			de: { Projects: 'Projekte', 'Go to projects': 'Zu den Projekten' },
		})

		expect(status).toBe(0)
		expect(out).toContain('OK')
	})

	it('fails on an empty value, so a blank placeholder is not accepted as a translation', () => {
		const { status, out } = runGate({
			en: { Projects: 'Projects' },
			nl: { Projects: '' },
			de: { Projects: 'Projekte' },
		})

		expect(status).toBe(1)
		expect(out).toContain('empty:   "Projects"')
	})

	it('accepts a value identical to English as translated, while a missing key in the same locale still fails', () => {
		const identicalOnly = runGate({
			en: { CSV: 'CSV', Projects: 'Projects' },
			nl: { CSV: 'CSV', Projects: 'Projecten' },
			de: { CSV: 'CSV', Projects: 'Projekte' },
		})
		expect(identicalOnly.status).toBe(0)
		expect(identicalOnly.out).toContain('OK')
		rmSync(dir, { recursive: true, force: true })
		dir = null

		const withGap = runGate({
			en: { CSV: 'CSV', Projects: 'Projects' },
			nl: { CSV: 'CSV' },
			de: { CSV: 'CSV', Projects: 'Projekte' },
		})
		expect(withGap.status).toBe(1)
		expect(withGap.out).toMatch(/ nl: 1 missing key/)
		expect(withGap.out).toContain('missing: "Projects"')
		expect(withGap.out).not.toContain('missing: "CSV"')
	})
})
