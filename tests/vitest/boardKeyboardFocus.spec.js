/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A keyboard move ("Move to…", "Move up/down") puts focus back on the moved
 * card, and the board template carries the empty-board state and the WIP
 * limit tooltip.
 *
 * @spec openspec/specs/platform-baseline/spec.md
 * @spec openspec/specs/kanban-board/spec.md
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { loadSfcWithImports } from './support/sfc.js'

const url = new URL('../../src/views/ProjectBoard.vue', import.meta.url)
const { options } = await loadSfcWithImports(url, { vue: async () => ({}) })

/**
 * A board as far as the move methods need it, with one card on the page.
 *
 * @return {object}
 */
function board() {
	const focused = []
	const button = { focus: () => focused.push('t1') }
	const vm = {
		focused,
		selectors: [],
		$nextTick: async () => {},
		$el: {
			querySelector: (selector) => {
				vm.selectors.push(selector)
				return selector.includes('"t1"') ? button : null
			},
		},
	}
	for (const [name, method] of Object.entries(options.methods)) {
		vm[name] = method.bind(vm)
	}
	vm.applyMove = async () => {}
	vm.patchTasks = async () => {}
	vm.tasksOfColumn = () => []
	return vm
}

describe('ProjectBoard keyboard move', () => {
	it('returns focus to the card after Move to another lane', async () => {
		const vm = board()
		await vm.moveTask({ id: 't1' }, { id: 'done' })
		expect(vm.selectors).toEqual(['[data-task-id="t1"] .kanban-column__card-open'])
		expect(vm.focused).toEqual(['t1'])
	})

	it('returns focus to the card after a step in its lane', async () => {
		const vm = board()
		await vm.stepCard({ id: 't1' }, { id: 'todo' }, 1)
		expect(vm.focused).toEqual(['t1'])
	})

	it('does nothing when the card is no longer on the board', async () => {
		const vm = board()
		await vm.focusCard({ id: 'gone' })
		expect(vm.focused).toEqual([])
	})
})

describe('ProjectBoard template', () => {
	const source = readFileSync(url, 'utf8')

	it('says "No columns yet" on a board without columns and offers its owner the first column', () => {
		expect(source).toMatch(/v-else-if="!columns\.length"[\s\S]*?'No columns yet'[\s\S]*?mayEditColumns && !readOnly[\s\S]*?'Add column'/)
	})

	it('explains an exceeded WIP limit in the lane header tooltip', () => {
		expect(source).toContain("t('planninq', 'WIP limit ({limit}) exceeded', { limit: column.wipLimit })")
	})
})
