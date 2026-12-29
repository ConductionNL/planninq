/*!
 * ProjectIterations: starting, reopening and closing an iteration go through the
 * store, a refusal shows an error, and the list reloads only after a success.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/iterations/tasks.md#task-3.3
 */

import { describe, expect, it, vi } from 'vitest'
import { loadSfcWithImports } from './support/sfc.js'

/**
 * The component's options, with the store and the error toast replaced.
 *
 * @param {object} store - the store's methods
 * @param {Function} showError - the toast
 * @return {Promise<object>} the component options
 */
async function component(store, showError = vi.fn()) {
	const { options } = await loadSfcWithImports(new URL('../../src/components/ProjectIterations.vue', import.meta.url), {
		modules: {
			'@nextcloud/dialogs': { showError },
			'../store/projects.js': { useProjectsStore: () => store },
		},
	})
	return options
}

/**
 * A component instance stand-in: the methods bound to a plain object.
 *
 * @param {object} options - the component options
 * @param {object} extra - extra state
 * @return {object} the instance
 */
function instance(options, extra = {}) {
	const vm = { projectId: 'p1', tasks: [], iterations: [], editing: null, busy: false, t: (_app, text) => text, n: (_app, one, many, count) => (count === 1 ? one : many), ...extra }
	for (const [name, method] of Object.entries(options.methods)) {
		vm[name] = method.bind(vm)
	}
	vm.load = vi.fn()
	return vm
}

describe('ProjectIterations actions', () => {
	it('starts an iteration with a status-only save and reloads', async () => {
		const store = { saveIteration: vi.fn().mockResolvedValue({ id: 'i1' }) }
		const vm = instance(await component(store))
		await vm.setStatus({ id: 'i1', name: 'S1' }, 'active')
		expect(store.saveIteration).toHaveBeenCalledWith({ id: 'i1', status: 'active' })
		expect(vm.busy).toBe(false)
		expect(vm.load).toHaveBeenCalledTimes(1)
	})

	it('shows an error and does not reload when the save is refused', async () => {
		const showError = vi.fn()
		const store = { saveIteration: vi.fn().mockResolvedValue(null) }
		const vm = instance(await component(store, showError))
		await vm.setStatus({ id: 'i1' }, 'active')
		expect(showError).toHaveBeenCalledWith('Could not save the iteration. Please try again.')
		expect(vm.load).not.toHaveBeenCalled()
		expect(vm.busy).toBe(false)
	})

	it('closes through the server close action and reloads', async () => {
		const iteration = { id: 'i2' }
		const store = { closeIteration: vi.fn().mockResolvedValue({ ok: true }) }
		const vm = instance(await component(store))
		await vm.close(iteration)
		expect(store.closeIteration).toHaveBeenCalledWith(iteration)
		expect(vm.load).toHaveBeenCalledTimes(1)
	})

	it('shows an error and does not reload when closing fails', async () => {
		const showError = vi.fn()
		const store = { closeIteration: vi.fn().mockResolvedValue({ ok: false }) }
		const vm = instance(await component(store, showError))
		await vm.close({ id: 'i2' })
		expect(showError).toHaveBeenCalledWith('Could not close the iteration. Please try again.')
		expect(vm.load).not.toHaveBeenCalled()
		expect(vm.busy).toBe(false)
	})

	it('loads the project\'s iterations from the store', async () => {
		const store = { fetchIterations: vi.fn().mockResolvedValue([{ id: 'a' }]) }
		const options = await component(store)
		const vm = { projectId: 'p9', iterations: [] }
		await options.methods.load.call(vm)
		expect(store.fetchIterations).toHaveBeenCalledWith('p9')
		expect(vm.iterations).toEqual([{ id: 'a' }])
	})

	it('leaves the editor and reloads once an iteration is saved', async () => {
		const options = await component({})
		const vm = { editing: { iteration: null }, load: vi.fn() }
		options.methods.onSaved.call(vm)
		expect(vm.editing).toBeNull()
		expect(vm.load).toHaveBeenCalledTimes(1)
	})

	it('words the date span and the status', async () => {
		const options = await component({})
		const vm = instance(options)
		expect(vm.spanText({})).toBe('No date')
		expect(vm.statusLabel(undefined)).toBe('Planned')
		expect(vm.statusLabel('closed')).toBe('Closed')
		expect(vm.formatDate('')).toBe('?')
	})
})
