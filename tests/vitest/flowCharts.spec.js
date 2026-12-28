/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The flow reports of a project or portfolio: the cumulative flow diagram with a table view
 * of the same numbers, the note about tasks without history, and the lead and cycle time of
 * finished tasks with the slowest ones.
 *
 * @spec openspec/changes/archive/2026-10-01-portfolio-flow-reports/tasks.md#task-2.1
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const CHARTS = new URL('../../src/components/FlowCharts.vue', import.meta.url)

const columns = [{ id: 'c1', title: 'To do' }, { id: 'c2', title: 'Doing' }, { id: 'c3', title: 'Done' }]
const flowDays = [
	{ date: '2026-12-01', counts: { c1: 4, c2: 1 } },
	{ date: '2026-12-02', counts: { c1: 3, c2: 2, c3: 1 } },
]
const finished = [
	{ id: 't1', title: 'Hang banners', cycleDays: 2, leadDays: 3 },
	{ id: 't2', title: 'Print flyers', cycleDays: 5, leadDays: 6 },
]
const summary = {
	finished: 2,
	estimated: 1,
	lead: { average: 4.5, p85: 6 },
	cycle: { average: 3.5, p85: 5 },
	slowest: [{ id: 't2', projectId: 'p1', key: 'PL-2', title: 'Print flyers', cycleDays: 5, leadDays: 6 }],
}

/**
 * Render the charts.
 *
 * @param {object} props The props on top of the columns and days.
 * @param {object} data The data to start from.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(props = {}, data = {}) {
	const { html } = await renderScene(CHARTS, { props: { columns, flowDays, finished, summary, ...props }, data })
	return html
}

// The test renderer prints a text's {placeholders} as they are, so these specs check the text and
// the elements, not the interpolated numbers.
describe('the flow charts', () => {
	it('draws one band per column with a legend, as a picture with a text name', async () => {
		const html = await render()

		expect(html).toContain('role="img"')
		expect(html).toContain('aria-label="Tasks per column per day"')
		expect(html.match(/<path /g)).toHaveLength(3)
		expect(html).toContain('To do')
		expect(html).toContain('Doing')
		expect(html).not.toContain('data-testid="flow-table"')
		expect(html).toContain('Show as table')
	})

	it('gives the same numbers as a table with a row per day and a cell per column', async () => {
		const html = await render({}, { asTable: true })

		expect(html).toContain('data-testid="flow-table"')
		expect(html).toContain('Show as chart')
		expect(html).not.toContain('<path ')
		const rows = html.split('<tr>').slice(2)
		expect(rows).toHaveLength(2)
		expect(rows[0]).toContain('2026-12-01')
		expect(rows[0].match(/<td[^>]*>\s*(\d+)\s*<\/td>/g).map((cell) => cell.replace(/<[^>]+>/g, '').trim())).toEqual(['4', '1', '0'])
		expect(rows[1].match(/<td[^>]*>\s*(\d+)\s*<\/td>/g).map((cell) => cell.replace(/<[^>]+>/g, '').trim())).toEqual(['3', '2', '1'])
	})

	it('says how many tasks have no recorded history, only when there are some', async () => {
		expect(await render({ withoutHistory: 3 })).toContain('Tasks without recorded history in this period')
		expect(await render({ withoutHistory: 0 })).not.toContain('without recorded history')
		expect(await render({ withoutHistory: 0, summary: { ...summary, estimated: 0 } })).not.toContain('estimated from their history')
	})

	it('says nothing was finished instead of showing times when no task finished', async () => {
		const html = await render({ summary: { finished: 0, estimated: 0, lead: {}, cycle: {}, slowest: [] } })

		expect(html).toContain('No tasks were finished in this period.')
		expect(html).not.toContain('data-testid="flow-finished"')
		expect(html).not.toContain('Slowest tasks')
	})

	it('shows the finished count, the cycle and lead times in days and the estimate note', async () => {
		const html = await render()

		expect(html).toMatch(/data-testid="flow-finished">\s*2\s*</)
		expect(html).toMatch(/data-testid="flow-cycle-average">\s*\S+ days\s*</)
		expect(html).toMatch(/data-testid="flow-cycle-p85">\s*\S+ days\s*</)
		expect(html).toContain('Tasks whose finish time was estimated from their history')
	})

	it('lists the slowest tasks with their key, title and times, and draws a dot per finished task', async () => {
		const html = await render()

		expect(html).toContain('data-testid="flow-slowest"')
		expect(html).toContain('PL-2 Print flyers')
		expect(html).toContain('flow-charts__times')
		expect(html.match(/<circle /g)).toHaveLength(2)
		expect(html).toContain('flow-charts__line--p85')
	})
})
