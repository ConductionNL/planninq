/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The project list follows the project collection live: one subscription,
 * none while one is in flight, a stale late subscription dropped, and a
 * refetched collection bridged into the projects store.
 *
 * @spec openspec/specs/realtime-updates/spec.md
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { loadSfcWithImports } from './support/sfc.js'

const objectStore = { subscribe: vi.fn(), unsubscribe: vi.fn(), collections: {} }

const { options } = await loadSfcWithImports(new URL('../../src/views/ProjectList.vue', import.meta.url), {
	modules: { '../store/objectStore.js': { useObjectStore: () => objectStore } },
	vue: async () => ({}),
})

/**
 * A project list as far as the live methods need it.
 *
 * @param {object} extra State to add to the fake page
 * @return {object}
 */
function page(extra = {}) {
	const vm = {
		liveHandle: null,
		livePendingType: '',
		liveEpoch: 0,
		liveUnwatch: null,
		projectsStore: { _objectStore: vi.fn(), applyLiveProjects: vi.fn() },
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

describe('ProjectList live subscription', () => {
	beforeEach(() => {
		objectStore.subscribe = vi.fn(async () => ({ id: 'h1' }))
		objectStore.unsubscribe = vi.fn()
		objectStore.collections = { project: [{ id: 'p1' }] }
	})

	it('subscribes once and bridges a refetched collection into the store', async () => {
		const vm = page()
		await vm.syncLiveSubscription()
		await vm.syncLiveSubscription()
		expect(objectStore.subscribe).toHaveBeenCalledTimes(1)
		expect(objectStore.subscribe).toHaveBeenCalledWith('project')
		expect(vm.watchers[0].source()).toEqual([{ id: 'p1' }])
		vm.watchers[0].callback([{ id: 'p2' }])
		expect(vm.projectsStore.applyLiveProjects).toHaveBeenCalledWith([{ id: 'p2' }])
	})

	it('does not subscribe while a subscribe is in flight', async () => {
		const vm = page({ livePendingType: 'project' })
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
		expect(vm.livePendingType).toBe('')
		expect(vm.liveHandle).toBeNull()
		warn.mockRestore()
	})
})
