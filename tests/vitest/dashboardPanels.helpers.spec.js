/*!
 * The dashboard's "Due this week" list and project progress (dashboard-my-work).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/dashboard-my-work/spec.md#scenario-tasks-due-this-week
 */

import { describe, expect, it } from 'vitest'
import { dueSoonLabel, dueThisWeek, progressByProject } from '../../src/utils/myWork.js'

// Wednesday 2026-10-07.
const TODAY = new Date('2026-10-07T09:00:00')

describe('dueThisWeek', () => {
	it('lists open tasks due today through six days on, earliest first', () => {
		const tasks = [
			{ id: 'late', title: 'Late', status: 'open', dueDate: '2026-10-06' },
			{ id: 'b', title: 'B', status: 'open', dueDate: '2026-10-09' },
			{ id: 'a', title: 'A', status: 'in_progress', dueDate: '2026-10-09' },
			{ id: 'today', title: 'Today', status: 'open', dueDate: '2026-10-07' },
			{ id: 'edge', title: 'Edge', status: 'open', dueDate: '2026-10-13' },
			{ id: 'next', title: 'Next', status: 'open', dueDate: '2026-10-14' },
			{ id: 'done', title: 'Done', status: 'done', dueDate: '2026-10-08' },
			{ id: 'none', title: 'None', status: 'open' },
		]
		expect(dueThisWeek(tasks, TODAY).map((task) => task.id)).toEqual(['today', 'a', 'b', 'edge'])
	})

	it('copes with nothing', () => {
		expect(dueThisWeek(undefined, TODAY)).toEqual([])
	})
})

describe('dueSoonLabel', () => {
	it('names today and tomorrow, nothing else', () => {
		expect(dueSoonLabel({ dueDate: '2026-10-07' }, TODAY)).toBe('today')
		expect(dueSoonLabel({ dueDate: '2026-10-08T23:00:00' }, TODAY)).toBe('tomorrow')
		expect(dueSoonLabel({ dueDate: '2026-10-09' }, TODAY)).toBe('')
		expect(dueSoonLabel({}, TODAY)).toBe('')
	})
})

describe('progressByProject', () => {
	it('counts done and total per project, cancelled tasks left out', () => {
		const progress = progressByProject([
			{ project: 'p1', status: 'done' },
			{ project: 'p1', status: 'open' },
			{ project: { id: 'p1' }, status: 'cancelled' },
			{ project: 2, status: 'done' },
			{ status: 'open' },
		])
		expect(progress.get('p1')).toEqual({ done: 1, total: 2 })
		expect(progress.get('2')).toEqual({ done: 1, total: 1 })
		expect(progress.size).toBe(2)
	})
})
