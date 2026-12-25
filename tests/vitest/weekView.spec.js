/*!
 * The week view of the board (add-week-view-to-planning-board): the page view
 * read from and written to the route query, and the PATCH a drop on a day
 * column writes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-add-week-view-to-planning-board/specs/kanban-board/spec.md
 */

import { describe, expect, it } from 'vitest'
import { PAGE_VIEWS, pageView, pageViewQuery } from '../../src/utils/boardView.js'
import { dayMoveFor, isAssignedToUser } from '../../src/utils/taskHelpers.js'

describe('pageView', () => {
	it('reads list and week from the query', () => {
		expect(pageView({ view: 'list' })).toBe('list')
		expect(pageView({ view: 'week' })).toBe('week')
	})

	it('opens the board for no view, an unknown view or no query', () => {
		expect(pageView({})).toBe('board')
		expect(pageView({ view: 'calendar' })).toBe('board')
		expect(pageView(null)).toBe('board')
		expect(PAGE_VIEWS[0]).toBe('board')
	})
})

describe('pageViewQuery', () => {
	it('sets the view and keeps the filters', () => {
		expect(pageViewQuery({ label: 'bug', assignee: 'me' }, { view: 'week' })).toEqual({ label: 'bug', assignee: 'me', view: 'week' })
	})

	it('drops the view for the board and for an unknown view', () => {
		expect(pageViewQuery({ view: 'week', label: 'bug' }, { view: 'board' })).toEqual({ label: 'bug' })
		expect(pageViewQuery({ view: 'list' }, { view: 'nonsense' })).toEqual({})
	})

	it('reads back what it writes, so a reload returns to the same view', () => {
		for (const view of PAGE_VIEWS) {
			expect(pageView(pageViewQuery({ due: 'overdue' }, { view }))).toBe(view)
		}
	})
})

describe('dayMoveFor', () => {
	it('writes the target day as the due date', () => {
		expect(dayMoveFor({ id: 't', dueDate: '2026-06-15' }, '2026-06-17')).toEqual({ dueDate: '2026-06-17' })
	})

	it('schedules an unscheduled task on the day it is dropped on', () => {
		expect(dayMoveFor({ id: 't' }, '2026-06-17')).toEqual({ dueDate: '2026-06-17' })
	})

	it('writes nothing for a drop on the day the task already has', () => {
		expect(dayMoveFor({ id: 't', dueDate: '2026-06-17' }, '2026-06-17')).toBeNull()
		expect(dayMoveFor({ id: 't', dueDate: '2026-06-17T09:00:00Z' }, '2026-06-17')).toBeNull()
	})

	it('writes nothing without a task or a day', () => {
		expect(dayMoveFor(null, '2026-06-17')).toBeNull()
		expect(dayMoveFor({ id: 't' }, '')).toBeNull()
	})
})

describe('isAssignedToUser', () => {
	it('marks a task whose responsible is the user', () => {
		expect(isAssignedToUser({ assignedTo: 'anna' }, 'anna')).toBe(true)
	})

	it('does not mark a task of someone else, an unassigned task, or without a user', () => {
		expect(isAssignedToUser({ assignedTo: 'bram' }, 'anna')).toBe(false)
		expect(isAssignedToUser({}, 'anna')).toBe(false)
		expect(isAssignedToUser({ assignedTo: '' }, '')).toBe(false)
		expect(isAssignedToUser(null, 'anna')).toBe(false)
	})
})
