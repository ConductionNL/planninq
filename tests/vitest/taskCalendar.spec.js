/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The planning calendar: month, week and list views of the tasks with a date, a task on the
 * day it is due (or the day it starts, said in words), the open view announced as pressed,
 * the project named only when asked, and a list that says when the month has no task.
 *
 * @spec openspec/changes/archive/2026-09-30-planning-calendar/tasks.md#task-1.1
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const CALENDAR = new URL('../../src/components/TaskCalendar.vue', import.meta.url)

// The component reads its texts through the l10n package, which node cannot load.
const modules = {
	'@nextcloud/l10n': {
		translate: (_app, text, vars = {}) => text.replace(/\{(\w+)\}/g, (_match, key) => vars[key]),
	},
}

const tasks = [
	{ id: 't1', title: 'Print flyers', dueDate: '2026-12-10', project: 'p1' },
	{ id: 't2', title: 'Hang banners', startDate: '2026-12-10', project: { id: 'p2' } },
	{ id: 't3', title: 'Undated chore', project: 'p1' },
	{ id: 't4', title: 'Next month task', dueDate: '2027-01-05', project: 'p1' },
]
const projects = { p1: 'Festival', p2: 'Crew' }

/**
 * Render the calendar.
 *
 * @param {object} props The props on top of the tasks and a December 2026 start.
 * @param {object} data The data to start from.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(props = {}, data = {}) {
	const { html } = await renderScene(CALENDAR, { modules, props: { tasks, projects, initialDate: '2026-12-15', ...props }, data })
	return html
}

describe('the task calendar', () => {
	it('opens on a month grid named after the month, with seven weekday headings', async () => {
		const html = await render()

		expect(html).toContain('data-testid="calendar-grid"')
		expect(html).toMatch(/data-testid="calendar-caption"[^>]*>\s*December 2026\s*</)
		expect(html.match(/<th scope="col">/g)).toHaveLength(7)
	})

	it('puts a task on the day it is due, and a task without a due date on the day it starts, in words', async () => {
		const html = await render()

		const cell = (date) => html.split(`data-date="${date}"`)[1].split('</td>')[0]
		expect(cell('2026-12-10')).toContain('Print flyers')
		expect(cell('2026-12-10')).toContain('Hang banners')
		expect(cell('2026-12-10').match(/Starts:/g)).toHaveLength(1)
		expect(cell('2026-12-10').indexOf('Hang banners')).toBeLessThan(cell('2026-12-10').indexOf('Print flyers'))
	})

	it('leaves out tasks without a date, and tasks outside the month in the month grid', async () => {
		const html = await render()

		expect(html).not.toContain('Undated chore')
		expect(html).not.toContain('Next month task')
	})

	it('says which view is open: the month button is pressed and the others are not', async () => {
		const html = await render()

		expect(html).toContain('role="group"')
		expect(html).toContain('aria-label="Calendar view"')
		expect(html).toMatch(/:aria-pressed="true"[^>]*data-testid="calendar-mode-month"|data-testid="calendar-mode-month"[^>]*:aria-pressed="true"/)
		expect(html).toMatch(/:aria-pressed="false"[^>]*data-testid="calendar-mode-week"|data-testid="calendar-mode-week"[^>]*:aria-pressed="false"/)
	})

	it('shows one week of seven days with a caption that names its first and last day, in week view', async () => {
		const html = await render({}, { mode: 'week' })

		expect(html.match(/data-date="/g)).toHaveLength(7)
		expect(html).toMatch(/data-testid="calendar-caption"[^>]*>\s*Week of .+ to .+\s*</)
		expect(html).not.toContain('{start}')
	})

	it('lists the tasks of the month by day in list view, and no grid', async () => {
		const html = await render({}, { mode: 'list' })

		expect(html).toContain('data-testid="calendar-list"')
		expect(html).not.toContain('data-testid="calendar-grid"')
		expect(html.match(/data-testid="calendar-list-task"/g)).toHaveLength(2)
		expect(html).not.toContain('Next month task')
	})

	it('says so when the month has no task with a date, in list view', async () => {
		const html = await render({ tasks: [tasks[3]] }, { mode: 'list' })

		expect(html).toContain('No tasks with a date in this month.')
		expect(html).not.toContain('data-testid="calendar-list-task"')
	})

	it('names the project of a task only when asked to, also for a project given as an object', async () => {
		const quiet = await render()
		const loud = await render({ showProject: true })

		expect(quiet).not.toContain('task-calendar__project')
		expect(loud).toContain('>Festival<')
		expect(loud).toContain('>Crew<')
	})

	it('has Previous, Today and Next buttons', async () => {
		const html = await render()

		for (const name of ['previous', 'today', 'next']) {
			expect(html).toContain(`data-testid="calendar-${name}"`)
		}
	})
})
