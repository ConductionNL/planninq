/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Vitest unit tests for sorting the board list view (kanban-board switch-to-list-view).
 *
 * @spec openspec/specs/kanban-board/spec.md
 */
import { describe, expect, it } from 'vitest'
import { sortBoardListRows } from '../../src/utils/columnHelpers.js'

const todo = { id: 'c1', title: 'To do' }
const doing = { id: 'c2', title: 'Doing' }

const rows = [
	{ column: todo, task: { id: 't1', title: 'beta', assignedTo: 'zoe', dueDate: '2026-12-20', status: 'open', priority: 'low' } },
	{ column: todo, task: { id: 't2', title: 'Alpha', status: 'blocked', priority: 'urgent' } },
	{ column: doing, task: { id: 't3', title: 'gamma', assignedTo: 'adam', dueDate: '2026-12-14', status: 'in_progress' } },
	{ column: doing, task: { id: 't4', title: 'delta', assignedTo: 'zoe', dueDate: '2026-12-14', status: 'done', priority: 'high' } },
]
const ids = (list) => list.map((row) => row.task.id)

describe('sortBoardListRows', () => {
	it('keeps board order without a known key', () => {
		expect(ids(sortBoardListRows(rows, { key: '' }))).toEqual(['t1', 't2', 't3', 't4'])
		expect(ids(sortBoardListRows(rows, { key: 'labels' }))).toEqual(['t1', 't2', 't3', 't4'])
		expect(sortBoardListRows(rows)).toBe(rows)
	})

	it('sorts titles case-insensitively, both ways', () => {
		expect(ids(sortBoardListRows(rows, { key: 'title', dir: 'asc' }))).toEqual(['t2', 't1', 't4', 't3'])
		expect(ids(sortBoardListRows(rows, { key: 'title', dir: 'desc' }))).toEqual(['t3', 't4', 't1', 't2'])
	})

	it('sorts assignees by display name and puts unassigned last either way', () => {
		const names = { zoe: 'Anna Zoe', adam: 'Bert Adam' }
		expect(ids(sortBoardListRows(rows, { key: 'assignee', dir: 'asc', names }))).toEqual(['t1', 't4', 't3', 't2'])
		expect(ids(sortBoardListRows(rows, { key: 'assignee', dir: 'desc', names }))).toEqual(['t3', 't1', 't4', 't2'])
	})

	it('sorts due dates with equal dates in board order and no date last', () => {
		expect(ids(sortBoardListRows(rows, { key: 'dueDate', dir: 'asc' }))).toEqual(['t3', 't4', 't1', 't2'])
		expect(ids(sortBoardListRows(rows, { key: 'dueDate', dir: 'desc' }))).toEqual(['t1', 't3', 't4', 't2'])
	})

	it('sorts status in lifecycle order and priority by weight (missing is normal)', () => {
		expect(ids(sortBoardListRows(rows, { key: 'status', dir: 'asc' }))).toEqual(['t1', 't3', 't2', 't4'])
		expect(ids(sortBoardListRows(rows, { key: 'priority', dir: 'desc' }))).toEqual(['t2', 't4', 't3', 't1'])
	})

	it('sorts by lane order for the column', () => {
		expect(ids(sortBoardListRows(rows, { key: 'column', dir: 'desc' }))).toEqual(['t3', 't4', 't1', 't2'])
	})

	it('does not change the rows it was given', () => {
		const copy = [...rows]
		sortBoardListRows(rows, { key: 'title', dir: 'asc' })
		expect(rows).toEqual(copy)
	})
})
