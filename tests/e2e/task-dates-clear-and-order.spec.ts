/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @e2e openspec/specs/task-dates/spec.md
 *
 * Clearing a due date on the task page, and a start date after the due date
 * being refused. Each test seeds its own project, column and task as the
 * admin and removes them.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { inputByTestId, PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)

let api: APIRequestContext
let made: Array<[string, string]> = []
let project: string
let column: string

test.describe.configure({ timeout: 120_000 })

test.beforeEach(async () => {
	api = await adminApi()
	made = []
	project = await createObject(api, 'project', { title: `Datums ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
	made.push(['project', project])
	column = await createObject(api, 'column', { title: 'To do', project, order: 0, status: 'open' })
	made.push(['column', column])
})

test.afterEach(async () => {
	await removeObjects(api, made)
	await api.dispose()
})

/** A day relative to today as YYYY-MM-DD. */
function day(offset: number): string {
	const d = new Date()
	d.setDate(d.getDate() + offset)
	return d.toISOString().slice(0, 10)
}

async function stored(task: string, field: string): Promise<string> {
	const body = await (await api.get(`${OBJECTS}/task/${task}`)).json()
	return String(body[field] ?? '').slice(0, 10)
}

test('clearing the due date on the task page stores none and takes the badge off the card', async ({ page }) => {
	// @e2e task-dates::clear-a-due-date
	const title = `Leeg ${RUN}`
	const task = await createObject(api, 'task', { title, project, column, columnOrder: 0, status: 'open', dueDate: day(1) })
	made.push(['task', task])

	// Precondition: the card carries the due badge.
	await page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
	const card = page.locator(`[data-testid="task-card"][data-title="${title}"]`)
	await expect(card).toContainText('Due soon', { timeout: 30_000 })

	await page.goto(new URL(`projects/${project}/tasks/${task}`, PLANNINQ_ROOT).toString())
	const due = inputByTestId(page, 'task-due-date')
	await expect(due).toBeVisible({ timeout: 30_000 })
	await expect(due).toHaveValue(day(1))
	await due.fill('')
	await due.blur()
	await expect.poll(() => stored(task, 'dueDate'), { timeout: 15_000 }).toBe('')

	await page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
	await expect(card).toBeVisible({ timeout: 30_000 })
	await expect(card).not.toContainText('Due soon')
	await expect(card).not.toContainText('Overdue')
})

test('a start date after the due date is refused with a message and not saved', async ({ page }) => {
	// @e2e task-dates::a-start-after-the-due-date-is-refused
	const task = await createObject(api, 'task', { title: `Volgorde ${RUN}`, project, column, columnOrder: 0, status: 'open', dueDate: '2026-10-10' })
	made.push(['task', task])

	await page.goto(new URL(`projects/${project}/tasks/${task}`, PLANNINQ_ROOT).toString())
	const start = inputByTestId(page, 'task-start-date')
	await expect(start).toBeVisible({ timeout: 30_000 })
	await start.fill('2026-10-12')
	await start.blur()
	await expect(page.getByText('The start date is after the due date.')).toBeVisible()
	// Nothing saved: no write about the task goes out in the time a save would
	// take (not networkidle: Nextcloud keeps polling, ADR-074 rule 4), then read the task.
	const wrote = await page
		.waitForRequest((req) => req.method() !== 'GET' && req.url().includes(task), { timeout: 3_000 })
		.then(() => true, () => false)
	expect(wrote, 'a refused start date is not saved').toBe(false)
	expect(await stored(task, 'startDate')).toBe('')
	expect(await stored(task, 'dueDate')).toBe('2026-10-10')

	// Control: a start before the due date is saved and the message goes.
	await start.fill('2026-10-01')
	await start.blur()
	await expect.poll(() => stored(task, 'startDate'), { timeout: 15_000 }).toBe('2026-10-01')
	await expect(page.getByText('The start date is after the due date.')).toHaveCount(0)
})

test('a start and due date set on the task page place the bar on the timeline', async ({ page }) => {
	// @e2e task-dates::the-start-date-places-the-timeline-bar
	const title = `Balk ${RUN}`
	const task = await createObject(api, 'task', { title, project, column, columnOrder: 0, status: 'open' })
	made.push(['task', task])

	await page.goto(new URL(`projects/${project}/tasks/${task}`, PLANNINQ_ROOT).toString())
	const due = inputByTestId(page, 'task-due-date')
	await expect(due).toBeVisible({ timeout: 30_000 })
	await due.fill('2026-10-10')
	await due.blur()
	await expect.poll(() => stored(task, 'dueDate'), { timeout: 15_000 }).toBe('2026-10-10')
	const start = inputByTestId(page, 'task-start-date')
	await start.fill('2026-10-01')
	await start.blur()
	await expect.poll(() => stored(task, 'startDate'), { timeout: 15_000 }).toBe('2026-10-01')

	await page.goto(new URL(`projects/${project}/timeline`, PLANNINQ_ROOT).toString())
	const bar = page.locator(`[data-testid="timeline-bar"][data-task-id="${task}"]`)
	await expect(bar).toBeVisible({ timeout: 30_000 })
	await expect(bar).toHaveAttribute('aria-label', `${title}, from October 1 to October 10`)
	const box = await bar.boundingBox()
	const first = await page.locator('.project-timeline__tick[data-date="2026-10-01"]').boundingBox()
	const last = await page.locator('.project-timeline__tick[data-date="2026-10-10"]').boundingBox()
	expect(box && first && last).toBeTruthy()
	// The bar starts on the first day's column and ends with the tenth day's.
	expect(Math.abs(box!.x - first!.x)).toBeLessThanOrEqual(1)
	expect(Math.abs((box!.x + box!.width) - (last!.x + last!.width))).toBeLessThanOrEqual(1)
})
