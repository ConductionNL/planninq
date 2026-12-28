/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The task page follows its task live: one subscription per task, no second
 * subscribe while one is in flight, a stale late subscription dropped, and the
 * refetched task bridged into the active task.
 *
 * @spec openspec/specs/realtime-updates/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { loadSfcWithImports } from './support/sfc.js'

const objectStore = {
	subscribe: vi.fn(),
	unsubscribe: vi.fn(),
	getObject: vi.fn(),
}

const { options } = await loadSfcWithImports(
	new URL('../../src/views/TaskDetail.vue', import.meta.url),
	{
		modules: {
			'../store/objectStore.js': { useObjectStore: () => objectStore },
			vue: { defineAsyncComponent: () => ({}) },
			pinia: { mapState: () => ({}) },
		},
		vue: async () => ({}),
	},
)

/**
 * A task page as far as the live methods need it.
 *
 * @param {object} extra State to add to the fake page
 * @return {object}
 */
function page(extra = {}) {
	const vm = {
		liveHandle: null,
		liveKey: '',
		livePendingKey: '',
		liveEpoch: 0,
		liveUnwatch: null,
		taskId: 'task-1',
		projectsStore: { _objectStore: vi.fn(), activeTask: null },
		watchers: [],
		$watch(source, callback) {
			this.watchers.push({ source, callback })
			return () => {}
		},
		...extra,
	}
	for (const [name, method] of Object.entries(options.methods)) {
		vm[name] = method.bind(vm)
	}
	return vm
}

describe('TaskDetail live subscription', () => {
	beforeEach(() => {
		objectStore.subscribe = vi.fn(async () => ({ id: 'h1' }))
		objectStore.unsubscribe = vi.fn()
		objectStore.getObject = vi.fn()
	})

	it('subscribes once per task and bridges a refetched task into the active task', async () => {
		const vm = page()
		await vm.syncLiveSubscription()
		await vm.syncLiveSubscription()
		expect(objectStore.subscribe).toHaveBeenCalledTimes(1)
		expect(objectStore.subscribe).toHaveBeenCalledWith('task', 'task-1')
		expect(vm.liveKey).toBe('task::task-1')
		vm.watchers[0].callback({ id: 'task-1', title: 'fresh' })
		expect(vm.projectsStore.activeTask).toEqual({
			id: 'task-1',
			title: 'fresh',
		})
		vm.liveKey = 'task::other'
		vm.watchers[0].callback({ id: 'task-1', title: 'late' })
		expect(vm.projectsStore.activeTask.title).toBe('fresh')
	})

	it('does not subscribe again while a subscribe for the same task is in flight', async () => {
		const vm = page({ livePendingKey: 'task::task-1' })
		await vm.syncLiveSubscription()
		expect(objectStore.subscribe).not.toHaveBeenCalled()
	})

	it('drops a subscription that resolves after a release', async () => {
		let resolve = () => {}
		objectStore.subscribe = vi.fn(() => new Promise((done) => {
			resolve = () => done({ id: 'late' })
		}))
		const vm = page()
		const syncing = vm.syncLiveSubscription()
		vm.releaseLiveSubscription()
		resolve()
		await syncing
		expect(objectStore.unsubscribe).toHaveBeenCalledWith({ id: 'late' })
		expect(vm.liveHandle).toBeNull()
	})

	it('clears its state when the subscribe fails', async () => {
		const warn = vi.spyOn(console, 'warn').mockImplementation(() => {})
		objectStore.subscribe = vi.fn(async () => {
			throw new Error('down')
		})
		const vm = page()
		await vm.syncLiveSubscription()
		expect(vm.liveKey).toBe('')
		expect(vm.livePendingKey).toBe('')
		expect(vm.liveHandle).toBeNull()
		warn.mockRestore()
	})

	it('releases the subscription when the page has no task', async () => {
		const vm = page({
			taskId: '',
			liveHandle: { id: 'h0' },
			liveKey: 'task::x',
		})
		await vm.syncLiveSubscription()
		expect(objectStore.unsubscribe).toHaveBeenCalledWith({ id: 'h0' })
		expect(vm.liveKey).toBe('')
	})
})
