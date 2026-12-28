/*!
 * The projects store's fetchProjects on a refused read: the list's error
 * state ("Could not load projects" + Retry) needs `error` set, and the shared
 * object store answers a refused collection read with [] rather than a throw.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/projects/spec.md
 */

import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const world = vi.hoisted(() => ({ failure: null }))

vi.mock('@conduction/nextcloud-vue', () => ({ buildHeaders: () => ({}) }))
vi.mock('@nextcloud/auth', () => ({ getCurrentUser: () => ({ uid: 'anna' }) }))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn() }))
vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
vi.mock('@nextcloud/initial-state', () => ({ loadState: (app, key, fallback) => fallback }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
vi.mock('../../src/store/objectStore.js', () => ({
	useObjectStore: () => ({
		registerObjectType: () => {},
		objectTypeRegistry: {},
		getError: () => null,
		// Like the shared store: a refusal goes to the outcome sink and the list read answers [].
		fetchCollection: async (schema, params, options) => {
			if (world.failure) {
				if (options?.outcome) {
					options.outcome.error = world.failure
				}
				return []
			}
			return [{ id: 'p1', members: ['anna'] }]
		},
	}),
}))

const { useProjectsStore } = await import('../../src/store/projects.js')

describe('fetchProjects on a refused read', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		world.failure = null
		vi.spyOn(console, 'error').mockImplementation(() => {})
	})

	it('sets error and returns no projects when the server refuses', async () => {
		world.failure = { status: 500, message: 'An unexpected server error occurred. Please try again.' }
		const store = useProjectsStore()
		await expect(store.fetchProjects()).resolves.toEqual([])
		expect(store.error).toBe('An unexpected server error occurred. Please try again.')
		expect(store.loading).toBe(false)
	})

	it('clears the error again on a successful retry', async () => {
		world.failure = { status: 503, message: 'down' }
		const store = useProjectsStore()
		await store.fetchProjects()
		world.failure = null
		await store.fetchProjects()
		expect(store.error).toBeNull()
	})
})
