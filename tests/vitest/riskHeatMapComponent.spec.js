/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The risk heat map: likelihood against impact on the admin's scale. Each cell
 * carries its count and its band as text, so colour is never the only signal.
 *
 * @spec openspec/changes/projects-overview-logs-risks/tasks.md#task-3.2
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const MAP = new URL('../../src/components/RiskHeatMap.vue', import.meta.url)

/**
 * Render the map for these risks and this scale.
 *
 * @param {Array<object>} risks The risks.
 * @param {object} [scale] The risk scale; the default scale when left out.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(risks, scale) {
	const { html } = await renderScene(MAP, { props: scale ? { risks, scale } : { risks } })
	return html
}

/**
 * The text of one cell.
 *
 * @param {string} html The rendered map.
 * @param {number} likelihood The likelihood level.
 * @param {number} impact The impact level.
 * @return {string} The cell's count and band text.
 */
function cell(html, likelihood, impact) {
	const match = html.match(new RegExp(`<td class="([^"]*)" data-testid="risk-cell-${likelihood}-${impact}"><span class="risk-heat-map__count">(\\d+)</span><span class="risk-heat-map__band">([^<]*)</span></td>`))
	return match ? `${match[2]} ${match[3]} ${match[1].split('--')[1]}` : 'missing'
}

describe('the risk heat map', () => {
	it('has a row per impact level and a column per likelihood level, with a caption', async () => {
		const html = await render([])

		expect(html).toContain('<caption>Risks by likelihood and impact</caption>')
		expect(html.match(/<tr>/g)).toHaveLength(6)
		expect(html.match(/data-testid="risk-cell-/g)).toHaveLength(25)
		expect(html).toContain('1. Very low')
		expect(html).toContain('5. Very high')
	})

	it('counts the risks of a likelihood and impact in their cell and says their band in words', async () => {
		const risks = [
			{ likelihood: 5, impact: 5 },
			{ likelihood: 5, impact: 5 },
			{ likelihood: 1, impact: 2 },
			{ likelihood: '3', impact: '3' },
		]
		const html = await render(risks)

		expect(cell(html, 5, 5)).toBe('2 High high')
		expect(cell(html, 1, 2)).toBe('1 Low low')
		expect(cell(html, 3, 3)).toBe('1 Medium medium')
		expect(cell(html, 2, 2)).toBe('0 Low low')
	})

	it('bands a cell by the scale thresholds of the admin', async () => {
		const scale = {
			levels: 3,
			likelihood: ['Rare', 'Possible', 'Likely'],
			impact: ['Minor', 'Moderate', 'Major'],
			thresholds: { medium: 3, high: 6 },
		}
		const html = await render([{ likelihood: 2, impact: 2 }], scale)

		expect(html.match(/data-testid="risk-cell-/g)).toHaveLength(9)
		expect(html).toContain('1. Rare')
		expect(html).toContain('3. Major')
		expect(cell(html, 2, 2)).toBe('1 Medium medium')
		expect(cell(html, 3, 3)).toBe('0 High high')
		expect(cell(html, 1, 1)).toBe('0 Low low')
	})

	it('bands a score equal to a threshold in the higher band', async () => {
		const html = await render([])

		expect(cell(html, 4, 1)).toBe('0 Low low')
		expect(cell(html, 5, 1)).toBe('0 Medium medium')
		expect(cell(html, 3, 4)).toBe('0 High high')
		expect(cell(html, 4, 2)).toBe('0 Medium medium')
	})
})
