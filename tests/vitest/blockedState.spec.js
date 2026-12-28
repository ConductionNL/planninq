/*!
 * Blocking and unblocking a task (blocked-task-reason-and-filter): the
 * blockedStatePatch helper, the store's optimistic setTaskBlocked with only
 * fetch and the Nextcloud globals stood in for, and the board filter's blocked
 * dimension.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-blocked-task-reason-and-filter/specs/kanban-board/spec.md
 */

import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@conduction/nextcloud-vue', () => ({ buildHeaders: () => ({}) }))
vi.mock('@nextcloud/auth', () => ({ getCurrentUser: () => ({ uid: 'anna' }) }))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn() }))
vi.mock('@nextcloud/initial-state', () => ({ loadState: (app, key, fallback) => fallback }))
vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
vi.mock('../../src/store/objectStore.js', () => ({ useObjectStore: () => ({ registerObjectType: () => {}, objectTypeRegistry: {} }) }))

const { blockedDraftChanged, blockedMark, blockedStatePatch } = await import('../../src/utils/taskHelpers.js')
const { BLOCKED, decodeFilter, emptyFilter, encodeFilter, isBlockedOnly, matchesFilter, withBlockedOnly } = await import('../../src/utils/boardFilter.js')
const { useProjectsStore } = await import('../../src/store/projects.js')

describe('blockedStatePatch', () => {
	it('blocks with the trimmed reason', () => {
		expect(blockedStatePatch(true, '  waiting on design ')).toEqual({ status: 'blocked', blockedReason: 'waiting on design' })
	})

	it('blocks without a reason when none or only spaces were entered', () => {
		expect(blockedStatePatch(true, '')).toEqual({ status: 'blocked', blockedReason: null })
		expect(blockedStatePatch(true, '   ')).toEqual({ status: 'blocked', blockedReason: null })
		expect(blockedStatePatch(true, undefined)).toEqual({ status: 'blocked', blockedReason: null })
	})

	it('unblocks to open and clears the reason', () => {
		expect(blockedStatePatch(false, 'waiting on design')).toEqual({ status: 'open', blockedReason: null })
	})
})

describe('setTaskBlocked', () => {
	let fetchMock

	beforeEach(() => {
		setActivePinia(createPinia())
		fetchMock = vi.fn()
		globalThis.fetch = fetchMock
	})

	afterEach(() => {
		delete globalThis.fetch
	})

	it('patches status and reason and shows the new state at once', async () => {
		const task = { id: 't-1', status: 'in_progress' }
		fetchMock.mockResolvedValue({ ok: true, json: async () => ({ id: 't-1', status: 'blocked', blockedReason: 'waiting on design' }) })

		const result = await useProjectsStore().setTaskBlocked(task, { blocked: true, reason: 'waiting on design' })

		expect(result.ok).toBe(true)
		expect(result.task.blockedReason).toBe('waiting on design')
		expect(task).toEqual({ id: 't-1', status: 'blocked', blockedReason: 'waiting on design' })
		const [url, init] = fetchMock.mock.calls[0]
		expect(url).toBe('/apps/openregister/api/objects/planninq/task/t-1')
		expect(init.method).toBe('PATCH')
		expect(JSON.parse(init.body)).toEqual({ status: 'blocked', blockedReason: 'waiting on design' })
	})

	it('clears the reason in the same write when the task is unblocked', async () => {
		const task = { id: 't-1', status: 'blocked', blockedReason: 'waiting on design' }
		fetchMock.mockResolvedValue({ ok: true, json: async () => ({ id: 't-1', status: 'open', blockedReason: null }) })

		await useProjectsStore().setTaskBlocked(task, { blocked: false })

		expect(JSON.parse(fetchMock.mock.calls[0][1].body)).toEqual({ status: 'open', blockedReason: null })
		expect(task.status).toBe('open')
		expect(task.blockedReason).toBeNull()
	})

	it('puts the previous status and reason back when the write is refused', async () => {
		const task = { id: 't-1', status: 'in_progress' }
		fetchMock.mockResolvedValue({ ok: false, status: 403, json: async () => ({ message: 'Forbidden' }), text: async () => '' })

		const result = await useProjectsStore().setTaskBlocked(task, { blocked: true, reason: 'waiting on design' })

		expect(result).toEqual({ ok: false })
		expect(task).toEqual({ id: 't-1', status: 'in_progress', blockedReason: null })
	})
})

describe('the blocked filter dimension', () => {
	const BLOCKED_BUG = { id: 'a', status: 'blocked', labels: ['bug'] }
	const BLOCKED_FEATURE = { id: 'b', status: 'blocked', labels: ['feature'] }
	const OPEN = { id: 'c', status: 'open', labels: ['bug'] }
	const TASKS = [BLOCKED_BUG, BLOCKED_FEATURE, OPEN]

	it('shows every task while it is off', () => {
		expect(TASKS.filter((task) => matchesFilter(task, emptyFilter(), 'anna')).map((task) => task.id)).toEqual(['a', 'b', 'c'])
		expect(isBlockedOnly(emptyFilter())).toBe(false)
	})

	it('shows only blocked tasks while it is on, and clearing it restores the board', () => {
		const on = withBlockedOnly(emptyFilter(), true)
		expect(isBlockedOnly(on)).toBe(true)
		expect(TASKS.filter((task) => matchesFilter(task, on, 'anna')).map((task) => task.id)).toEqual(['a', 'b'])
		const off = withBlockedOnly(on, false)
		expect(TASKS.filter((task) => matchesFilter(task, off, 'anna')).map((task) => task.id)).toEqual(['a', 'b', 'c'])
	})

	it('composes with the label filter', () => {
		const filter = withBlockedOnly({ ...emptyFilter(), label: { op: 'is', values: ['bug'] } }, true)
		expect(TASKS.filter((task) => matchesFilter(task, filter, 'anna')).map((task) => task.id)).toEqual(['a'])
	})

	it('matches nothing on a board without blocked tasks', () => {
		expect([OPEN].filter((task) => matchesFilter(task, withBlockedOnly(emptyFilter(), true), 'anna'))).toEqual([])
	})

	it('survives the page address', () => {
		const query = encodeFilter(withBlockedOnly(emptyFilter(), true))
		expect(query.blocked).toBe(BLOCKED)
		expect(isBlockedOnly(decodeFilter(query))).toBe(true)
	})
})

describe('blockedMark', () => {
	it('is null for a task that is not blocked, even with a leftover reason', () => {
		expect(blockedMark({ status: 'open', blockedReason: 'waiting on design' })).toBeNull()
		expect(blockedMark(null)).toBeNull()
	})

	it('carries the reason line of a blocked task, empty without a reason', () => {
		expect(blockedMark({ status: 'blocked', blockedReason: 'waiting on design' })).toEqual({ text: 'waiting on design', full: 'waiting on design', truncated: false })
		expect(blockedMark({ status: 'blocked' })).toEqual({ text: '', full: '', truncated: false })
	})

	it('shortens a long reason and keeps the full text', () => {
		const reason = 'x'.repeat(120)
		const mark = blockedMark({ status: 'blocked', blockedReason: reason })
		expect(mark.truncated).toBe(true)
		expect(mark.full).toBe(reason)
	})
})

describe('blockedDraftChanged', () => {
	const BLOCKED = { status: 'blocked', blockedReason: 'waiting on design' }
	const OPEN = { status: 'open' }

	it('sees no change while the draft matches the stored task', () => {
		expect(blockedDraftChanged(BLOCKED, { blocked: true, reason: ' waiting on design ' })).toBe(false)
		expect(blockedDraftChanged(OPEN, { blocked: false, reason: 'typed but switched off' })).toBe(false)
	})

	it('sees a change when the switch or the reason differs', () => {
		expect(blockedDraftChanged(OPEN, { blocked: true, reason: '' })).toBe(true)
		expect(blockedDraftChanged(BLOCKED, { blocked: false, reason: 'waiting on design' })).toBe(true)
		expect(blockedDraftChanged(BLOCKED, { blocked: true, reason: 'waiting on legal' })).toBe(true)
		expect(blockedDraftChanged({ status: 'blocked' }, { blocked: true, reason: '' })).toBe(false)
	})
})
