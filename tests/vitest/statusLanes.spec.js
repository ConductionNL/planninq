/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The status lanes of the cross-project board: one lane per task status with its count,
 * an empty note for a lane with no task, a move menu on every card the viewer may move,
 * and a drop that asks for a move only when the lane differs and the card is movable.
 * The component only emits `move` and `open`; the page does the write.
 *
 * @spec openspec/changes/archive/2026-09-30-boards-cross-project-board/tasks.md#task-2.1
 */
import { describe, expect, it } from 'vitest'
import { loadSfcWithImports } from './support/sfc.js'
import { renderScene } from './support/ssr.js'

const LANES = new URL('../../src/components/StatusLanes.vue', import.meta.url)

const tasks = {
	open: [{ id: 't1', title: 'Write the brief', status: 'open', project: 'p1' }],
	in_progress: [{ id: 't2', title: 'Build the board', status: 'in_progress', project: 'p1' }, { id: 't3', title: 'Review it', status: 'in_progress', project: 'p1' }],
}

/**
 * Render the lanes for these props.
 *
 * @param {object} props The props.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(props) {
	const { html } = await renderScene(LANES, { props })
	return html
}

describe('the status lanes', () => {
	it('renders one lane per status with its count and the task cards', async () => {
		const html = await render({ lanes: tasks })

		for (const status of ['open', 'in_progress', 'blocked', 'done', 'cancelled']) {
			expect(html).toContain(`data-status="${status}"`)
		}
		expect(html.match(/data-testid="lane-count">(\d+)</g)).toEqual(['data-testid="lane-count">1<', 'data-testid="lane-count">2<', 'data-testid="lane-count">0<', 'data-testid="lane-count">0<', 'data-testid="lane-count">0<'])
		expect(html.match(/data-testid="task-card"/g)).toHaveLength(3)
		expect(html).toContain('data-title="Build the board"')
	})

	it('says "No tasks" in each empty lane and titles the lanes in words', async () => {
		const html = await render({ lanes: tasks })

		expect(html.match(/No tasks/g)).toHaveLength(3)
		for (const title of ['Open', 'In progress', 'Blocked', 'Done', 'Cancelled']) {
			expect(html).toContain(`aria-label="${title}"`)
		}
	})

	it('offers a move menu to the four other lanes on a card the viewer may move', async () => {
		const html = await render({ lanes: { open: tasks.open } })

		expect(html.match(/data-testid="move-to-[a-z_]+"/g)).toEqual([
			'data-testid="move-to-in_progress"',
			'data-testid="move-to-blocked"',
			'data-testid="move-to-done"',
			'data-testid="move-to-cancelled"',
		])
		expect(html).toContain('draggable="true"')
	})

	it('offers no move menu and no drag on a card the viewer may not move', async () => {
		const html = await render({ lanes: { open: tasks.open }, movable: () => false })

		expect(html).not.toContain('data-testid="move-to-')
		expect(html).toContain('draggable="false"')
		expect(html).not.toContain('draggable="true"')
	})
})

describe('dropping a card on a lane', async () => {
	const { options } = await loadSfcWithImports(LANES, { vue: async () => ({}) })

	/**
	 * A stand-in for the component with a dragged task and a record of what it emitted.
	 *
	 * @param {object|null} dragged The card being dragged.
	 * @param {boolean} movable Whether the viewer may move it.
	 * @return {object} The stand-in with its `emitted` list.
	 */
	function lanes(dragged, movable = true) {
		const vm = {
			dragged,
			dropTarget: 'done',
			movable: () => movable,
			emitted: [],
			$emit: (...args) => vm.emitted.push(args),
		}
		vm.canMove = options.methods.canMove.bind(vm)
		return vm
	}

	it('asks for a move to the lane when the card sits in another lane', () => {
		const task = { id: 't1', status: 'open' }
		const vm = lanes(task)

		options.methods.onDrop.call(vm, 'done')

		expect(vm.emitted).toEqual([['move', task, 'done']])
		expect(vm.dragged).toBeNull()
		expect(vm.dropTarget).toBeNull()
	})

	it('asks for nothing when the card is dropped on its own lane', () => {
		const vm = lanes({ id: 't1', status: 'done' })

		options.methods.onDrop.call(vm, 'done')

		expect(vm.emitted).toEqual([])
	})

	it('asks for nothing when the viewer may not move the card, or nothing was dragged', () => {
		const refused = lanes({ id: 't1', status: 'open' }, false)
		const nothing = lanes(null)

		options.methods.onDrop.call(refused, 'done')
		options.methods.onDrop.call(nothing, 'done')

		expect(refused.emitted).toEqual([])
		expect(nothing.emitted).toEqual([])
	})

	it('clears the drop highlight only when the lane left is the highlighted one', () => {
		const vm = lanes(null)

		options.methods.onDragLeave.call(vm, 'open')
		expect(vm.dropTarget).toBe('done')

		options.methods.onDragLeave.call(vm, 'done')
		expect(vm.dropTarget).toBeNull()
	})
})
