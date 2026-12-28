/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The backlog's bulk bar: the five bulk actions and the values each one offers. The bar
 * only says what to change; the backlog applies it.
 *
 * @spec openspec/changes/tasks-search-and-bulk/tasks.md#task-2.3
 */
import { describe, expect, it } from 'vitest'
import { BULK_STATUSES } from '../../src/utils/bulkHelpers.js'
import { loadSfcWithImports } from './support/sfc.js'

const BAR = new URL('../../src/components/BacklogBulkBar.vue', import.meta.url)

describe('the backlog bulk bar', async () => {
	const { options } = await loadSfcWithImports(BAR, {
		vue: async () => ({}),
		modules: { '@nextcloud/l10n': { translate: (_app, text) => text } },
	})

	/**
	 * The bar's computed values for an action, over these people and labels.
	 *
	 * @param {string} action The chosen action.
	 * @param {object} [extra] Props to add (people, labels).
	 * @return {{values: Array<object>, label: string, actions: Array<object>}} What the bar offers.
	 */
	function bar(action, extra = {}) {
		const vm = { action, people: [], labels: [], ...extra }
		for (const name of ['actionOptions', 'valueOptions', 'valueLabel']) {
			Object.defineProperty(vm, name, { get: options.computed[name].bind(vm) })
		}
		return { values: vm.valueOptions, label: vm.valueLabel, actions: vm.actionOptions }
	}

	it('offers the five bulk actions', () => {
		expect(bar('status').actions.map((option) => option.id)).toEqual(['status', 'assign', 'priority', 'labelAdd', 'labelRemove'])
	})

	it('offers the bulk statuses, named, for the status action', () => {
		const { values, label } = bar('status')

		expect(values.map((option) => option.id)).toEqual(BULK_STATUSES)
		expect(values.every((option) => typeof option.label === 'string' && option.label !== '')).toBe(true)
		expect(label).toBe('Status')
	})

	it('offers Unassigned first and then the project people for the assign action', () => {
		const people = [{ id: 'anna', label: 'Anna' }, { id: 'joris', label: 'Joris' }]
		const { values, label } = bar('assign', { people })

		expect(values).toEqual([{ id: '', label: 'Unassigned' }, ...people])
		expect(label).toBe('Assign to')
	})

	it('offers the four priorities, most urgent first, for the priority action', () => {
		expect(bar('priority').values.map((option) => option.id)).toEqual(['urgent', 'high', 'normal', 'low'])
	})

	it('offers the labels by title for adding and for removing a label', () => {
		const labels = [{ id: 'l1', title: 'Design' }, { id: 'l2', title: 'Bug' }]

		for (const action of ['labelAdd', 'labelRemove']) {
			expect(bar(action, { labels }).values).toEqual([{ id: 'l1', label: 'Design' }, { id: 'l2', label: 'Bug' }])
		}
		expect(bar('labelAdd', { labels }).label).toBe('Add label')
		expect(bar('labelRemove', { labels }).label).toBe('Remove label')
	})
})
