/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Vitest tests for iterations: the pure helpers, the board's iteration
 * filter, the case-task scope of the projects leaf, and the projects store's
 * iteration actions with the object store and fetch replaced.
 *
 * @spec openspec/changes/iterations/tasks.md#task-3.1
 */
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { caseTaskParams, guardCaseTasks, referencedIds } from '../../src/integrations/projectScope.js'
import { decodeFilter, emptyFilter, encodeFilter, matchesFilter, NO_ITERATION } from '../../src/utils/boardFilter.js'
import { iterationChoices, iterationFormProblem, iterationPayload, iterationProgress, lastSnapshot, sortIterations } from '../../src/utils/iterationHelpers.js'

const collections = {}
vi.mock('@conduction/nextcloud-vue', () => ({ buildHeaders: () => ({}) }))
vi.mock('@nextcloud/auth', () => ({ getCurrentUser: () => ({ uid: 'anna' }) }))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn() }))
vi.mock('@nextcloud/l10n', () => ({ translate: (app, text, vars = {}) => text.replace(/\{(\w+)\}/g, (m, k) => vars[k] ?? m) }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
vi.mock('../../src/store/objectStore.js', () => ({
	useObjectStore: () => ({
		registerObjectType: () => {},
		objectTypeRegistry: {},
		fetchCollection: async (schema, filters) => (filters._page > 1 ? [] : (collections[schema] || []).filter((row) => !filters.project || row.project === filters.project)),
	}),
}))

const { useProjectsStore } = await import('../../src/store/projects.js')

const TASKS = [
	{ id: 't1', status: 'done', iteration: 'i1' },
	{ id: 't2', status: 'cancelled', iteration: { id: 'i1' } },
	{ id: 't3', status: 'open', iteration: 'i1' },
	{ id: 't4', status: 'open', iteration: 'i2' },
	{ id: 't5', status: 'open' },
]

describe('iteration helpers', () => {
	it('counts done and cancelled tasks of an open iteration (scenario: progress)', () => {
		expect(iterationProgress({ id: 'i1', status: 'active' }, TASKS)).toEqual({ done: 2, total: 3, snapshot: false })
	})

	it('reads a closed iteration from its last snapshot, not its tasks', () => {
		const closed = { id: 'i1', status: 'closed', snapshots: [{ version: 2, done: 3, total: 4 }, { version: 1, done: 1, total: 4 }] }
		expect(lastSnapshot(closed)).toEqual({ version: 2, done: 3, total: 4 })
		expect(iterationProgress(closed, TASKS)).toEqual({ done: 3, total: 4, snapshot: true })
		expect(lastSnapshot({ snapshots: 'x' })).toBeNull()
	})

	it('offers only open iterations of the task\'s own project, plus its current one', () => {
		const iterations = [
			{ id: 'a', name: 'Sprint 2', project: 'p1', status: 'active', startDate: '2027-01-18' },
			{ id: 'b', name: 'Sprint 1', project: 'p1', status: 'closed', startDate: '2027-01-04' },
			{ id: 'c', name: 'Sprint 9', project: 'p2', status: 'planned' },
			{ id: 'd', name: 'Sprint 3', project: 'p1' },
		]
		expect(iterationChoices({ project: 'p1' }, iterations).map((i) => i.id)).toEqual(['a', 'd'])
		expect(iterationChoices({ project: 'p1', iteration: 'b' }, iterations).map((i) => i.id)).toEqual(['b', 'a', 'd'])
	})

	it('sorts by start date, undated last, then by name', () => {
		expect(sortIterations([{ name: 'B' }, { name: 'A' }, { name: 'Z', startDate: '2027-01-01' }]).map((i) => i.name)).toEqual(['Z', 'A', 'B'])
	})

	it('builds the save payload without status or snapshots, and checks the form', () => {
		expect(iterationPayload({ name: ' Sprint 12 ', goal: '', startDate: '2027-01-04', endDate: '' }, 'p1'))
			.toEqual({ name: 'Sprint 12', project: 'p1', goal: null, startDate: '2027-01-04', endDate: null })
		expect(iterationFormProblem({ name: '' })).toBe('name')
		expect(iterationFormProblem({ name: 'S', startDate: '2027-01-10', endDate: '2027-01-04' })).toBe('dates')
		expect(iterationFormProblem({ name: 'S', startDate: '2027-01-04', endDate: '2027-01-10' })).toBe('')
	})
})

describe('board filter: iteration', () => {
	const ids = (filter) => TASKS.filter((task) => matchesFilter(task, filter, 'anna')).map((task) => task.id)

	it('shows only the tasks of the chosen iteration (scenario: filter by iteration)', () => {
		expect(ids({ ...emptyFilter(), iteration: { op: 'is', values: ['i1'] } })).toEqual(['t1', 't2', 't3'])
		expect(ids({ ...emptyFilter(), iteration: { op: 'is', values: [NO_ITERATION] } })).toEqual(['t5'])
		expect(ids({ ...emptyFilter(), iteration: { op: 'isNot', values: ['i1'] } })).toEqual(['t4', 't5'])
	})

	it('keeps the iteration in the page address', () => {
		const filter = { ...emptyFilter(), iteration: { op: 'is', values: ['i1', 'i2'] } }
		expect(encodeFilter(filter)).toEqual({ iteration: 'i1,i2' })
		expect(decodeFilter({ iteration: 'i1,i2' })).toEqual(filter)
	})
})

describe('projects leaf on a case: the case\'s planninq tasks', () => {
	it('reads tasks by zaakUuid and drops rows of another case', () => {
		expect(caseTaskParams('case-1')).toEqual({ zaakUuid: 'case-1' })
		expect(guardCaseTasks([{ id: 'a', zaakUuid: 'case-1' }, { id: 'b', zaakUuid: 'case-2' }, null], 'case-1').map((t) => t.id)).toEqual(['a'])
		expect(guardCaseTasks([{ id: 'a', zaakUuid: 'case-1' }], '')).toEqual([])
	})

	it('collects the distinct iterations and releases the tasks point at', () => {
		const tasks = [{ iteration: 'i1', release: { id: 'r1' } }, { iteration: 'i1' }, { iteration: null, release: 'r2' }]
		expect(referencedIds(tasks, 'iteration')).toEqual(['i1'])
		expect(referencedIds(tasks, 'release')).toEqual(['r1', 'r2'])
	})
})

describe('projects store: iterations', () => {
	let store
	let calls
	beforeEach(() => {
		setActivePinia(createPinia())
		store = useProjectsStore()
		for (const key of Object.keys(collections)) {
			delete collections[key]
		}
		calls = []
		globalThis.fetch = vi.fn(async (url, init) => {
			calls.push([init.method, url, init.body ? JSON.parse(init.body) : null])
			return { ok: true, status: 200, json: async () => ({ id: url.split('/').pop(), ...(init.body ? JSON.parse(init.body) : {}) }) }
		})
	})
	afterEach(() => {
		delete globalThis.fetch
	})

	it('reads the iterations of one project', async () => {
		collections.iteration = [{ id: 'i1', project: 'p1' }, { id: 'i9', project: 'p2' }]
		expect((await store.fetchIterations('p1')).map((iteration) => iteration.id)).toEqual(['i1'])
	})

	it('creates an iteration with POST and edits one with PATCH', async () => {
		await store.saveIteration({ name: 'Sprint 12', project: 'p1' })
		await store.saveIteration({ id: 'i1', status: 'active' })
		expect(calls).toEqual([
			['POST', '/apps/openregister/api/objects/planninq/iteration', { name: 'Sprint 12', project: 'p1' }],
			['PATCH', '/apps/openregister/api/objects/planninq/iteration/i1', { status: 'active' }],
		])
	})

	it('closes through the server action, and reports a refusal', async () => {
		expect(await store.closeIteration({ id: 'i1' })).toEqual({ ok: true })
		expect(calls).toEqual([['POST', '/apps/planninq/api/iterations/i1/close', null]])
		globalThis.fetch = vi.fn(async () => ({ ok: false, status: 409, json: async () => ({}) }))
		expect(await store.closeIteration({ id: 'i1' })).toEqual({ ok: false })
	})

	it('sets and clears a task\'s iteration with only that field', async () => {
		store.updateTask = vi.fn(async (id, patch) => ({ id, ...patch }))
		await store.setTaskIteration('t1', 'i1')
		await store.setTaskIteration('t1', null)
		expect(store.updateTask.mock.calls).toEqual([['t1', { iteration: 'i1' }], ['t1', { iteration: null }]])
	})
})
