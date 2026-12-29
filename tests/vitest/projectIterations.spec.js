/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The iterations list on a project's roadmap: an empty note, one row per iteration in
 * start-date order with its status and progress, Start only on a planned iteration, Reopen
 * on a closed one and Close on the others. The helpers behind it are tested in
 * iterations.spec.js.
 *
 * @spec openspec/changes/iterations/tasks.md#task-3.3
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const ITERATIONS = new URL('../../src/components/ProjectIterations.vue', import.meta.url)

const modules = {
	'../store/projects.js': { useProjectsStore: () => ({ fetchIterations: async () => [] }) },
	'../mixins/reloadOn.js': { default: () => ({}) },
}

/**
 * Render the iterations of a project.
 *
 * @param {Array<object>} iterations The iterations the component holds.
 * @param {Array<object>} tasks The project's tasks.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(iterations, tasks = []) {
	const { html } = await renderScene(ITERATIONS, { modules, props: { projectId: 'p1', tasks }, data: { iterations } })
	return html
}

describe('the project iterations', () => {
	it('says there are no iterations yet, and offers a new one', async () => {
		const html = await render([])

		expect(html).toContain('No iterations yet')
		expect(html).not.toContain('data-testid="iteration-list"')
		expect(html).toContain('data-testid="iteration-new"')
	})

	it('lists the iterations by start date, undated ones last', async () => {
		const html = await render([
			{ id: 'c', name: 'Undated' },
			{ id: 'b', name: 'Second', startDate: '2026-02-01' },
			{ id: 'a', name: 'First', startDate: '2026-01-01' },
		])

		const order = ['iteration-row-a', 'iteration-row-b', 'iteration-row-c'].map((id) => html.indexOf(id))
		expect(order.every((position) => position > -1)).toBe(true)
		expect([...order].sort((x, y) => x - y)).toEqual(order)
	})

	it('shows the name, the goal and "No date" for an iteration without dates', async () => {
		const html = await render([{ id: 'a', name: 'Sprint 1', goal: 'Ship the board' }])

		expect(html).toContain('Sprint 1')
		expect(html).toContain('Ship the board')
		expect(html).toContain('No date')
	})

	it('shows the date span instead of "No date" once a start date is set', async () => {
		const html = await render([{ id: 'a', name: 'Sprint 1', startDate: '2026-03-02' }])

		expect(html).toContain('{start} to {end}')
		expect(html).not.toContain('No date')
	})

	it('offers Start and Close on a planned iteration, with the status as Planned', async () => {
		const html = await render([{ id: 'a', name: 'Sprint 1' }])

		expect(html).toContain('data-testid="iteration-start"')
		expect(html).toContain('data-testid="iteration-close"')
		expect(html).not.toContain('data-testid="iteration-reopen"')
		expect(html).toContain('Planned')
	})

	it('offers only Close on an active iteration', async () => {
		const html = await render([{ id: 'a', name: 'Sprint 1', status: 'active' }])

		expect(html).not.toContain('data-testid="iteration-start"')
		expect(html).toContain('data-testid="iteration-close"')
		expect(html).toContain('Active')
	})

	it('offers Reopen, not Close, on a closed iteration', async () => {
		const html = await render([{ id: 'a', name: 'Sprint 1', status: 'closed' }])

		expect(html).toContain('data-testid="iteration-reopen"')
		expect(html).not.toContain('data-testid="iteration-close"')
		expect(html).toContain('Closed')
	})

	it('disables Start and Close on a planned row, and Reopen on a closed one, only while a save is running', async () => {
		const scene = (iterations, busy) => renderScene(ITERATIONS, { modules, props: { projectId: 'p1' }, data: { iterations, busy } })
		const planned = [{ id: 'a', name: 'S' }]
		const closed = [{ id: 'b', name: 'S', status: 'closed' }]

		for (const [iterations, ids] of [[planned, ['iteration-start', 'iteration-close']], [closed, ['iteration-reopen']]]) {
			const busy = (await scene(iterations, true)).html
			const idle = (await scene(iterations, false)).html
			for (const id of ids) {
				expect(busy).toContain(`:data-testid="${id}" :disabled="true"`)
				expect(idle).toContain(`:data-testid="${id}" :disabled="false"`)
			}
		}
	})
})
