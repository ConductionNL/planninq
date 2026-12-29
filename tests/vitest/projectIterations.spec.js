/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The roadmap's iterations section: its order, its progress line, and what start, reopen and
 * close ask the store for and when they reload or tell the user the save failed.
 *
 * @spec openspec/changes/iterations/tasks.md#task-3.3
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { loadSfcWithImports } from './support/sfc.js'

const SECTION = new URL('../../src/components/ProjectIterations.vue', import.meta.url)

const store = { fetchIterations: vi.fn(), saveIteration: vi.fn(), closeIteration: vi.fn() }
const showError = vi.fn()

describe('the roadmap iterations section', async () => {
	const { options } = await loadSfcWithImports(SECTION, {
		vue: async () => ({}),
		modules: {
			'@nextcloud/dialogs': { showError },
			'../store/projects.js': { useProjectsStore: () => store },
		},
	})

	/**
	 * The section as a component instance would see it, with its methods bound.
	 *
	 * @param {object} [data] Props and data to start from.
	 * @return {object} The instance stand-in.
	 */
	function section(data = {}) {
		const vm = {
			projectId: 'p1',
			tasks: [],
			iterations: [],
			busy: false,
			t: (_app, text, vars = {}) => text.replace(/\{(\w+)\}/g, (_, key) => vars[key]),
			n: (_app, one, many, count, vars = {}) => (count === 1 ? one : many).replace(/\{(\w+)\}/g, (_, key) => vars[key]),
			...data,
		}
		for (const [name, method] of Object.entries(options.methods)) {
			vm[name] = method.bind(vm)
		}
		vm.load = vi.fn(async () => {})
		return vm
	}

	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('lists iterations by start date, undated ones last', () => {
		const iterations = [
			{ id: 'c', name: 'Backlog' },
			{ id: 'b', name: 'Sprint 2', startDate: '2026-02-01' },
			{ id: 'a', name: 'Sprint 1', startDate: '2026-01-01' },
		]
		const vm = section({ iterations })

		expect(options.computed.sortedIterations.call(vm).map((iteration) => iteration.id)).toEqual(['a', 'b', 'c'])
	})

	it('reads the project\'s iterations from the store', async () => {
		const vm = section()
		store.fetchIterations.mockResolvedValue([{ id: 'a' }])
		await options.methods.load.call(vm)

		expect(store.fetchIterations).toHaveBeenCalledWith('p1')
		expect(vm.iterations).toEqual([{ id: 'a' }])
	})

	it('counts the finished tasks of an open iteration, singular for one task', () => {
		const iteration = { id: 'a', status: 'active' }
		const tasks = [
			{ status: 'done', iteration: 'a' },
			{ status: 'open', iteration: 'a' },
			{ status: 'done', iteration: 'other' },
		]

		expect(section({ tasks }).progressText(iteration)).toBe('1 of 2 tasks done')
		expect(section({ tasks: [tasks[0]] }).progressText(iteration)).toBe('1 of 1 task done')
	})

	it('shows a closed iteration\'s last snapshot, not its tasks as they are now', () => {
		const iteration = { id: 'a', status: 'closed', snapshots: [{ version: 1, done: 1, total: 4 }, { version: 2, done: 3, total: 4 }] }
		const tasks = [{ status: 'open', iteration: 'a' }]

		expect(section({ tasks }).progressText(iteration)).toBe('3 of 4 tasks done')
	})

	it('names the state, a missing one as planned', () => {
		const vm = section()

		expect(vm.statusLabel('active')).toBe('Active')
		expect(vm.statusLabel('closed')).toBe('Closed')
		expect(vm.statusLabel(undefined)).toBe('Planned')
	})

	it('says "No date" without dates and writes a span with them', () => {
		const vm = section()

		expect(vm.spanText({})).toBe('No date')
		expect(vm.spanText({ startDate: '2026-01-05', endDate: '2026-01-19' })).toMatch(/^.+ to .+$/)
		expect(vm.formatDate('')).toBe('?')
	})

	it('starts an iteration with a status-only save and reloads', async () => {
		const vm = section()
		store.saveIteration.mockResolvedValue({ id: 'a' })
		await vm.setStatus({ id: 'a', name: 'Sprint 1' }, 'active')

		expect(store.saveIteration).toHaveBeenCalledWith({ id: 'a', status: 'active' })
		expect(vm.load).toHaveBeenCalledTimes(1)
		expect(vm.busy).toBe(false)
		expect(showError).not.toHaveBeenCalled()
	})

	it('tells the user when a start or reopen could not be saved, and does not reload', async () => {
		const vm = section()
		store.saveIteration.mockResolvedValue(null)
		await vm.setStatus({ id: 'a' }, 'active')

		expect(showError).toHaveBeenCalledWith('Could not save the iteration. Please try again.')
		expect(vm.load).not.toHaveBeenCalled()
		expect(vm.busy).toBe(false)
	})

	it('closes an iteration through the server action and reloads', async () => {
		const vm = section()
		const iteration = { id: 'a' }
		store.closeIteration.mockResolvedValue({ ok: true })
		await vm.close(iteration)

		expect(store.closeIteration).toHaveBeenCalledWith(iteration)
		expect(vm.load).toHaveBeenCalledTimes(1)
		expect(showError).not.toHaveBeenCalled()
	})

	it('tells the user when a close failed, and does not reload', async () => {
		const vm = section()
		store.closeIteration.mockResolvedValue({ ok: false })
		await vm.close({ id: 'a' })

		expect(showError).toHaveBeenCalledWith('Could not close the iteration. Please try again.')
		expect(vm.load).not.toHaveBeenCalled()
		expect(vm.busy).toBe(false)
	})

	it('closes the dialog and reloads once an iteration is saved', () => {
		const vm = section({ editing: { iteration: null } })
		options.methods.onSaved.call(vm)

		expect(vm.editing).toBeNull()
		expect(vm.load).toHaveBeenCalledTimes(1)
	})
})
