/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The person's running timer: shown only while a timer runs (and, on a task page, only when
 * it runs on that task), with the task, the elapsed time as a clock, Stop and Discard, and a
 * status region that is always there for the announcements.
 *
 * @spec openspec/changes/archive/2026-11-24-time-timer-and-work-type/tasks.md#task-1.3
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const TIMER = new URL('../../src/components/RunningTimer.vue', import.meta.url)

const START = Date.parse('2026-12-27T10:00:00Z')
const running = { task: 't1', startedAt: '2026-12-27T10:00:00Z' }

/**
 * Render the timer with this timer in the time entries store.
 *
 * @param {object|null} runningTimer The timer that runs, or null.
 * @param {object} props The props.
 * @param {object} data The data to start from.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(runningTimer, props = {}, data = {}) {
	const modules = {
		'../store/timeEntries.js': { useTimeEntriesStore: () => ({ runningTimer, loadTimer: () => {} }) },
		'../store/objectStore.js': { useObjectStore: () => ({}) },
	}
	const { html } = await renderScene(TIMER, { modules, props, data: { now: START + 3725000, ...data } })
	return html
}

describe('the running timer', () => {
	it('shows nothing but the status region when no timer runs', async () => {
		const html = await render(null)

		expect(html).not.toContain('data-testid="running-timer"')
		expect(html).toContain('role="status"')
	})

	it('shows the task, the elapsed time as a clock and Stop and Discard while a timer runs', async () => {
		const html = await render(running)

		expect(html).toContain('data-testid="running-timer"')
		expect(html).toContain('>t1<')
		expect(html).toMatch(/data-testid="running-timer-clock">1:02:05</)
		expect(html).toContain('data-testid="running-timer-stop"')
		expect(html).toContain('Stop')
		expect(html).toContain('data-testid="running-timer-discard"')
		expect(html).toContain('Discard')
	})

	it('names the task by its title once it is known, and links it when its project is known', async () => {
		const html = await render(running, {}, { taskInfo: { title: 'Hang banners', project: 'p1' } })

		expect(html).toContain('Hang banners')
		expect(html).toContain('<RouterLink')
	})

	it('shows the id as plain text, not a link, until the task is resolved', async () => {
		const html = await render(running)

		expect(html).not.toContain('<RouterLink')
		expect(html).toContain('<span data-testid="running-timer-task">t1</span>')
	})

	it('shows on a task page only when the timer runs on that task', async () => {
		expect(await render(running, { task: 't1' })).toContain('data-testid="running-timer"')
		expect(await render(running, { task: 't2' })).not.toContain('data-testid="running-timer"')
	})

	it('disables Stop and Discard while one of them is working', async () => {
		const idle = await render(running)
		const busy = await render(running, {}, { busy: true })

		expect(idle.match(/:disabled="true"/g)).toBeNull()
		expect(busy.match(/:disabled="true"/g)).toHaveLength(2)
	})
})
