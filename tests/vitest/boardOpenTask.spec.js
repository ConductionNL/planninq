/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Opening a task from the board: the card reaches the task page by click, by
 * Enter and by Space, and by the keyboard-only button, all through the one
 * method, so the keyboard and the mouse land in the same place.
 *
 * @spec openspec/specs/kanban-board/spec.md
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { loadSfcWithImports } from './support/sfc.js'

const url = new URL('../../src/views/ProjectBoard.vue', import.meta.url)
const { options } = await loadSfcWithImports(url, { vue: async () => ({}) })

/**
 * A board with a recording router, as far as navigateToTask needs it.
 *
 * @param {object} [extra] Fields of the board, such as `project` or `$route`.
 * @return {object}
 */
function board(extra = {}) {
	const pushed = []
	const vm = {
		pushed,
		$router: { push: (location) => pushed.push(location) },
		$route: { params: { id: 'from-url' } },
		project: { id: 'p1' },
		...extra,
	}
	vm.navigateToTask = options.methods.navigateToTask.bind(vm)
	return vm
}

describe('Scenario: Mouse user opens a task\'s detail view / Keyboard user opens a task\'s detail view', () => {
	it('goes to the TaskDetail route of the project and the task', () => {
		const vm = board()
		vm.navigateToTask({ id: 't9' })
		expect(vm.pushed).toEqual([{ name: 'TaskDetail', params: { id: 'p1', taskId: 't9' } }])
	})

	it('falls back to the project id in the URL when the project is not loaded', () => {
		const vm = board({ project: null })
		vm.navigateToTask({ id: 't9' })
		expect(vm.pushed).toEqual([{ name: 'TaskDetail', params: { id: 'from-url', taskId: 't9' } }])
	})

	it('goes nowhere without a task', () => {
		const vm = board()
		vm.navigateToTask(null)
		expect(vm.pushed).toEqual([])
	})
})

describe('the board card is wired to that one method', () => {
	const source = readFileSync(url, 'utf8')

	it('opens on a click, on Enter and on Space of the card itself', () => {
		expect(source).toContain('@click="navigateToTask(task)"')
		expect(source).toContain('@keydown.enter.self="navigateToTask(task)"')
		expect(source).toContain('@keydown.space.self.prevent="navigateToTask(task)"')
	})

	it('makes the card reachable by Tab and names it for a screen reader', () => {
		expect(source).toMatch(/data-testid="task-card"[\s\S]*?role="button"\s+tabindex="0"/)
		expect(source).toMatch(/class="kanban-column__card-open hidden-visually"\s+:aria-label="task\.title"[\s\S]*?@click\.stop="navigateToTask\(task\)"/)
	})
})
