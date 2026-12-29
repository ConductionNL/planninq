/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The two scenarios of the board-list capability: the list shows every card
 * of the board in lane order with its column and survives a reload through
 * the page address, and it follows the label filter.
 *
 * @spec openspec/specs/board-list/spec.md#scenario-switch-to-the-list
 * @spec openspec/specs/board-list/spec.md#scenario-the-list-follows-the-label-filter
 */
import { describe, expect, it } from 'vitest'
import { emptyFilter, matchesFilter } from '../../src/utils/boardFilter.js'
import { pageView, pageViewQuery } from '../../src/utils/boardView.js'
import { boardListRows } from '../../src/utils/columnHelpers.js'

const columns = [
	{ id: 'done', title: 'Done', order: 2, type: 'done' },
	{ id: 'todo', title: 'To do', order: 1, type: 'active' },
]

const tasks = [
	{ id: 'a', title: 'Intake', column: 'todo', order: 1, labels: ['urgent-client'], status: 'open' },
	{ id: 'b', title: 'Review', column: 'todo', order: 2, labels: [], status: 'open' },
	{ id: 'c', title: 'Permit sent', column: 'done', order: 1, labels: [], status: 'done' },
]

describe('board-list: switch to the list', () => {
	it('lists the three cards, the To do cards first, each with its column', () => {
		const rows = boardListRows(tasks, columns)
		expect(rows.map((row) => row.task.id)).toEqual(['a', 'b', 'c'])
		expect(rows.map((row) => row.column.title)).toEqual(['To do', 'To do', 'Done'])
	})

	it('keeps the list in the page address, so a reload still shows it', () => {
		const query = pageViewQuery({ project: 'p1' }, { view: 'list' })
		expect(query).toEqual({ project: 'p1', view: 'list' })
		expect(pageView(query)).toBe('list')
	})

	it('shows the board again when the list choice is dropped', () => {
		expect(pageView(pageViewQuery({ view: 'list' }, { view: 'board' }))).toBe('board')
	})
})

describe('board-list: the list follows the label filter', () => {
	it('shows only the card that carries the picked label', () => {
		const filter = { ...emptyFilter(), label: { op: 'is', values: ['urgent-client'] } }
		const visible = tasks.filter((task) => matchesFilter(task, filter, 'anna'))
		const rows = boardListRows(visible, columns)
		expect(rows.map((row) => row.task.id)).toEqual(['a'])
		expect(rows[0].column.title).toBe('To do')
	})

	it('lists no card when no card carries the label', () => {
		const filter = { ...emptyFilter(), label: { op: 'is', values: ['nobody'] } }
		const visible = tasks.filter((task) => matchesFilter(task, filter, 'anna'))
		expect(boardListRows(visible, columns)).toEqual([])
	})
})
