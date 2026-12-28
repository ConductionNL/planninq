/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A board column names itself and its card count in text, so a screen reader
 * that moves into the column hears the title and the count.
 *
 * @spec openspec/specs/platform-baseline/spec.md
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { loadSfcWithImports } from './support/sfc.js'

const url = new URL('../../src/views/ProjectBoard.vue', import.meta.url)
const { options } = await loadSfcWithImports(url, { vue: async () => ({}) })

/**
 * A board whose column holds the given number of cards.
 *
 * @param {number} cards How many cards the column holds.
 * @return {object}
 */
function board(cards) {
	const vm = { tasksOfColumn: () => Array.from({ length: cards }, (_, i) => ({ id: `t${i}` })) }
	vm.wipFor = options.methods.wipFor.bind(vm)
	return vm
}

describe('Scenario: A screen-reader user hears the column count', () => {
	it('gives a column of three cards the count "3"', () => {
		expect(board(3).wipFor({ id: 'doing', title: 'In progress' })).toEqual({ text: '3', over: false })
	})

	it('keeps the count in text, with its limit when the column has one', () => {
		expect(board(3).wipFor({ id: 'doing', wipLimit: 5 })).toEqual({ text: '3 / 5', over: false })
		expect(board(6).wipFor({ id: 'doing', wipLimit: 5 })).toEqual({ text: '6 / 5', over: true })
	})

	it('puts the title and the count in the column, which is named by its title', () => {
		const source = readFileSync(url, 'utf8')
		expect(source).toMatch(/<section[^>]*class="kanban-column"[\s\S]*?:aria-label="column\.title"/)
		expect(source).toMatch(/<h3 class="kanban-column__title">\s*\{\{ column\.title \}\}\s*<\/h3>\s*<span class="kanban-column__count" data-testid="column-count">\s*\{\{ wipFor\(column\)\.text \}\}/)
	})
})
