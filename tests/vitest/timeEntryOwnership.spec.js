/*!
 * Who may edit or delete a time entry: its owner and an admin, nobody else.
 * The store hides the controls the schema's per-owner guard would refuse, so
 * UserB (not an admin) gets no edit or delete on UserA's entry. A refused
 * write leaves the entry as it was (timeEntriesStore.spec.js, "returns null
 * and keeps the entry when the server refuses").
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/time-tracking/spec.md
 *
 *   @e2e time-tracking::user-cannot-edit-or-delete-another-users-time-entry
 */

import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@conduction/nextcloud-vue', () => ({ buildHeaders: () => ({}) }))
globalThis.OC = { appswebroots: { humaniq: '/apps/humaniq' } }
let signedIn = { uid: 'userB', isAdmin: false }
vi.mock('@nextcloud/auth', () => ({ getCurrentUser: () => signedIn }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
vi.mock('../../src/store/objectStore.js', () => ({ useObjectStore: () => ({ registerObjectType: () => {}, objectTypeRegistry: {}, saveObject: vi.fn(), errors: {} }) }))

const { useTimeEntriesStore } = await import('../../src/store/timeEntries.js')

describe('timeEntries store canModify', () => {
	let store
	const entryOfUserA = { id: 'te-1', user: 'userA', project: 'p1', duration: 60 }

	beforeEach(() => {
		setActivePinia(createPinia())
		store = useTimeEntriesStore()
		signedIn = { uid: 'userB', isAdmin: false }
	})

	it('lets the owner edit and delete their own entry', () => {
		signedIn = { uid: 'userA', isAdmin: false }
		expect(store.canModify(entryOfUserA)).toBe(true)
	})

	it('gives another user who is not an admin no edit or delete on the entry', () => {
		expect(store.canModify(entryOfUserA)).toBe(false)
	})

	it('lets an admin modify any entry', () => {
		signedIn = { uid: 'root', isAdmin: true }
		expect(store.canModify(entryOfUserA)).toBe(true)
	})

	it('refuses everyone when nobody is signed in and the entry has no owner', () => {
		signedIn = null
		expect(store.canModify({ id: 'te-2', project: 'p1' })).toBe(false)
	})
})
