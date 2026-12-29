/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The week view of the planning board: seven day columns that each name their day and count
 * their tasks, a task on the day it is due, a task of the current user marked "Mine", cards
 * that cannot be dragged on a read-only board, and an Unscheduled area for tasks without a
 * day, so no task disappears from the week.
 *
 * @spec openspec/changes/archive/2026-12-05-add-week-view-to-planning-board/specs/kanban-board/spec.md
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const BOARD = new URL('../../src/components/WeekBoard.vue', import.meta.url)

// The board reads the current user, the dialogs package and the projects store, and its cards
// look up display names, which node cannot load here.
const modules = {
	'@nextcloud/auth': { getCurrentUser: () => ({ uid: 'karin' }) },
	'@nextcloud/dialogs': { showError: () => {} },
	'../store/projects.js': { useProjectsStore: () => ({}) },
	'../utils/userNames.js': { displayNames: async () => ({}) },
}

const weekStart = new Date(2026, 11, 16)
const tasks = [
	{ id: 't1', title: 'Hang banners', dueDate: '2026-12-14', assignedTo: 'karin' },
	{ id: 't2', title: 'Print flyers', dueDate: '2026-12-14', assignedTo: 'jeroen' },
	{ id: 't3', title: 'Book the stage', dueDate: '2026-12-18' },
	{ id: 't4', title: 'Thank the crew' },
	{ id: 't5', title: 'Next week task', dueDate: '2026-12-28' },
]

/**
 * Render the board.
 *
 * @param {object} props The props on top of the tasks and the week.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(props = {}) {
	const { html } = await renderScene(BOARD, { modules, props: { tasks, weekStart, ...props } })
	return html
}

/**
 * The HTML of the day column of a date.
 *
 * @param {string} html The rendered HTML.
 * @param {string} date The day, as YYYY-MM-DD.
 * @return {string} The column.
 */
function column(html, date) {
	return html.split(`data-date="${date}"`)[1].split('</section>')[0]
}

describe('the week board', () => {
	it('has seven day columns from Monday to Sunday, each a named region', async () => {
		const html = await render()

		expect(html.match(/data-testid="week-day-column"/g)).toHaveLength(7)
		expect(html).toContain('data-date="2026-12-14"')
		expect(html).toContain('data-date="2026-12-20"')
		expect(html).not.toContain('data-date="2026-12-13"')
		expect(html).not.toContain('data-date="2026-12-21"')
	})

	it('puts a task in the column of the day it is due and counts the tasks of the day', async () => {
		const html = await render()

		const monday = column(html, '2026-12-14')
		expect(monday).toContain('Hang banners')
		expect(monday).toContain('Print flyers')
		expect(monday).toMatch(/week-board__day-count" aria-hidden="true">\s*2\s*</)
		expect(column(html, '2026-12-18')).toContain('Book the stage')
		expect(column(html, '2026-12-18')).not.toContain('Hang banners')
	})

	it('says "No tasks" in a day without tasks', async () => {
		const html = await render()

		expect(column(html, '2026-12-15')).toContain('No tasks')
		expect(column(html, '2026-12-14')).not.toContain('No tasks')
	})

	it('shows a task without a due date in the Unscheduled area, and leaves out one due outside the week', async () => {
		const html = await render()
		const unscheduled = html.split('data-testid="week-unscheduled"')[1]

		expect(unscheduled).toContain('Unscheduled')
		expect(unscheduled).toContain('Thank the crew')
		expect(html).not.toContain('Next week task')
	})

	it('says "No tasks" in the Unscheduled area when every task has a day', async () => {
		const html = await render({ tasks: [tasks[0]] })

		expect(html.split('data-testid="week-unscheduled"')[1]).toContain('No tasks')
	})

	it('marks only the tasks of the current user as "Mine"', async () => {
		const html = await render()

		expect(html.match(/data-testid="current-user-mark"/g)).toHaveLength(1)
		expect(column(html, '2026-12-14').split('Print flyers')[0]).toContain('Mine')
	})

	it('lets cards be dragged, and holds them in place on a read-only board', async () => {
		const open = await render()
		const locked = await render({ readOnly: true })

		expect(open.match(/draggable="true"/g)).toHaveLength(4)
		expect(open).not.toContain('draggable="false"')
		expect(locked.match(/draggable="false"/g)).toHaveLength(4)
		expect(locked).not.toContain('draggable="true"')
	})
})
