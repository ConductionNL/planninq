/*!
 * The legacy OpenRegister object store (src/store/modules/object.js), the one
 * initializeStores configures with the objects and schemas base URLs: it keeps
 * its base URLs, records object types, and fetches a typed collection with the
 * request token, warning and logging instead of throwing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/app-shell-and-data-store/spec.md#requirement-generic-openregister-object-store-mvp
 */

import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { useObjectStore } from '../../src/store/modules/object.js'

const BASE = '/index.php/apps/openregister/api/objects'

let store = null

beforeEach(() => {
	setActivePinia(createPinia())
	vi.stubGlobal('OC', { requestToken: 'token-123' })
	vi.stubGlobal('window', { location: { origin: 'https://nc.example' } })
	store = useObjectStore()
	store.configure({ baseUrl: BASE, schemaBaseUrl: '/index.php/apps/openregister/api/schemas' })
})

afterEach(() => {
	vi.unstubAllGlobals()
	vi.restoreAllMocks()
})

describe('legacy object store', () => {
	it('keeps the base URLs configure() is given', () => {
		expect(store.baseUrl).toBe(BASE)
		expect(store.schemaBaseUrl).toBe('/index.php/apps/openregister/api/schemas')
	})

	it('records a registered type and gives it an empty list once', () => {
		store.registerObjectType('task', 'task', 'planninq')

		expect(store.objectTypes.task).toEqual({ schema: 'task', register: 'planninq' })
		expect(store.objects.task).toEqual([])

		store.objects.task = [{ id: 't1' }]
		store.registerObjectType('task', 'task', 'planninq')
		expect(store.objects.task).toEqual([{ id: 't1' }])
	})

	it('fetches a typed collection with register, schema, params and the request token, toggling loading', async () => {
		store.registerObjectType('task', 'task', 'planninq')
		const seen = []
		vi.stubGlobal('fetch', vi.fn(async (url, options) => {
			seen.push({ url: new URL(url), token: options.headers.requesttoken, loading: store.loading.task })
			return { ok: true, json: async () => ({ results: [{ id: 't1' }] }) }
		}))

		const result = await store.fetchObjects('task', { _limit: '20' })

		expect(result).toEqual([{ id: 't1' }])
		expect(store.objects.task).toEqual([{ id: 't1' }])
		expect(seen).toHaveLength(1)
		expect(seen[0].url.pathname).toBe(BASE)
		expect(Object.fromEntries(seen[0].url.searchParams)).toEqual({ register: 'planninq', schema: 'task', _limit: '20' })
		expect(seen[0].token).toBe('token-123')
		expect(seen[0].loading).toBe(true)
		expect(store.loading.task).toBe(false)
	})

	it('stores the raw answer when it has no results', async () => {
		store.registerObjectType('label', 'label', 'planninq')
		vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, json: async () => [{ id: 'l1' }] })))

		expect(await store.fetchObjects('label')).toEqual([{ id: 'l1' }])
	})

	it('warns and returns [] without a request for an unregistered type', async () => {
		const fetchSpy = vi.fn()
		vi.stubGlobal('fetch', fetchSpy)
		const warn = vi.spyOn(console, 'warn').mockImplementation(() => {})

		expect(await store.fetchObjects('nothing')).toEqual([])
		expect(fetchSpy).not.toHaveBeenCalled()
		expect(warn).toHaveBeenCalledWith(expect.stringContaining('"nothing"'))
	})

	it('logs a network error and returns [] with loading reset', async () => {
		store.registerObjectType('task', 'task', 'planninq')
		vi.stubGlobal('fetch', vi.fn(async () => {
			throw new Error('offline')
		}))
		const error = vi.spyOn(console, 'error').mockImplementation(() => {})

		expect(await store.fetchObjects('task')).toEqual([])
		expect(error).toHaveBeenCalledWith(expect.stringContaining('task'), expect.any(Error))
		expect(store.loading.task).toBe(false)
	})
})
