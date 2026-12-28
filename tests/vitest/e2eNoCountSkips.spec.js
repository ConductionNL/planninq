/*!
 * After global-setup seeds the fixtures, a missing board, card or label is a
 * regression, so no Playwright spec may skip because an element count is too
 * low. `test.skip()` stays for a genuine absence (planninq or an optional app
 * not installed), which never depends on how many elements a page shows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/test-e2e-reality/spec.md
 */

import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, relative } from 'node:path'
import { describe, expect, it } from 'vitest'

const ROOT = join(__dirname, '..', '..')
const E2E = join(ROOT, 'tests', 'e2e')

/**
 * Every Playwright spec file under a directory.
 *
 * @param {string} dir The directory.
 * @return {Array<string>}
 */
function specFiles(dir) {
	return readdirSync(dir).flatMap((name) => {
		const path = join(dir, name)
		if (statSync(path).isDirectory()) {
			return specFiles(path)
		}
		return name.endsWith('.spec.ts') ? [path] : []
	})
}

/**
 * The condition (first argument) of every `test.skip(` call in a source.
 *
 * @param {string} source The file contents.
 * @return {Array<string>}
 */
export function skipConditions(source) {
	const conditions = []
	const marker = 'test.skip('
	let at = source.indexOf(marker)
	while (at !== -1) {
		let depth = 0
		let i = at + marker.length
		const start = i
		for (; i < source.length; i++) {
			const ch = source[i]
			if (ch === '(' || ch === '[' || ch === '{') {
				depth++
			} else if (ch === ')' || ch === ']' || ch === '}') {
				if (depth === 0) {
					break
				}
				depth--
			} else if (ch === ',' && depth === 0) {
				break
			}
		}
		conditions.push(source.slice(start, i).trim())
		at = source.indexOf(marker, i)
	}
	return conditions
}

/**
 * Whether a skip condition depends on how many elements a page showed: a
 * locator `.count()` or a `count` variable holding one. A configuration list
 * read from the API (`categories.length`) is an environment signal, not a
 * seeded fixture, so it is not a count guard.
 *
 * @param {string} condition The first argument of a `test.skip(` call.
 * @return {boolean}
 */
export function isCountGuard(condition) {
	return /\bcount\b|\.count\(\)/i.test(condition)
}

describe('test-e2e-reality: a regression after seeding fails the suite, not skips it', () => {
	it('finds a count-based skip guard in a spec source', () => {
		const source = [
			"test.skip((await board.count()) === 0, 'no board')",
			"test.skip(res === null || res.status() >= 400, 'Planninq not installed')",
			"test.skip(count <= 2, 'the seed holds fewer than three movable cards')",
		].join('\n')
		const guards = skipConditions(source).filter(isCountGuard)
		expect(guards).toEqual([
			'(await board.count()) === 0',
			'count <= 2',
		])
	})

	it('keeps an environment-absence skip', () => {
		expect(isCountGuard('res === null || res.status() >= 400')).toBe(false)
		expect(isCountGuard("!(await appEnabled(admin, 'thematiq'))")).toBe(false)
		expect(isCountGuard('(before.categories ?? []).length === 0')).toBe(false)
	})

	it('no Playwright spec skips because an element count is too low', () => {
		const offenders = specFiles(E2E).flatMap((file) => skipConditions(readFileSync(file, 'utf8'))
			.filter(isCountGuard)
			.map((condition) => `${relative(ROOT, file)}: test.skip(${condition}, ...)`))
		expect(offenders).toEqual([])
	})
})
