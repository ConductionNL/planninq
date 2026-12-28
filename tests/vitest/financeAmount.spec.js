/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * One cell of a finance table: the amount as euros, nothing for a missing amount, and
 * the words "over budget" for an overrun of the remaining column, so an overrun does
 * not rest on colour alone.
 *
 * @spec openspec/changes/portfolio-finance/tasks.md#task-2.2
 */
import { describe, expect, it } from 'vitest'
import { formatEuro } from '../../src/utils/finance.js'
import { loadSfcWithImports } from './support/sfc.js'
import { renderScene } from './support/ssr.js'

const CELL = new URL('../../src/components/FinanceAmount.vue', import.meta.url)

/**
 * Render a cell for this row and column.
 *
 * @param {object} row The table row.
 * @param {string} column The column.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(row, column) {
	const { html } = await renderScene(CELL, { props: { row, column } })
	return html
}

describe('a finance table cell', () => {
	it('shows a number as euros', async () => {
		const html = await render({ budget: 12500 }, 'budget')

		expect(html).toContain('class="finance-amount"')
		expect(html).toContain(formatEuro(12500))
		expect(html).not.toContain('over budget')
	})

	it('shows an empty cell when the row has no amount in the column', async () => {
		expect(await render({}, 'forecast')).toBe('<span></span>')
		expect(await render({ forecast: null }, 'forecast')).toBe('<span></span>')
		expect(await render({ forecast: '300' }, 'forecast')).toBe('<span></span>')
	})

	it('words an overrun of the remaining column as over budget, not as a negative amount', async () => {
		const html = await render({ remaining: -2400, over: true }, 'remaining')

		expect(html).toContain('finance-amount finance-amount--over')
		// The scene's translation stand-in keeps the {amount} placeholder in its text.
		expect(html).toContain('{amount} over budget')
		expect(html).not.toContain(formatEuro(-2400))
	})

	it('shows the remaining amount plainly when the row is not over budget', async () => {
		const html = await render({ remaining: 800, over: false }, 'remaining')

		expect(html).toContain(formatEuro(800))
		expect(html).not.toContain('over budget')
		expect(html).not.toContain('finance-amount--over')
	})

	it('does not word an overrun in another column than remaining', async () => {
		const html = await render({ actual: -50, over: true }, 'actual')

		expect(html).not.toContain('over budget')
		expect(html).toContain(formatEuro(-50))
	})

	it('hands the positive overrun to the euro formatter', async () => {
		const { options } = await loadSfcWithImports(CELL, { vue: async () => ({}) })
		const cell = { row: { remaining: -2400, over: true }, column: 'remaining' }
		cell.value = options.computed.value.call(cell)

		expect(cell.value).toBe(-2400)
		expect(options.methods.euro.call(cell, -cell.value)).toBe(formatEuro(2400))
	})
})
