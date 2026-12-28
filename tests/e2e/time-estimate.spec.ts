/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @e2e openspec/specs/time-tracking/spec.md
 *
 * The estimate on a task: typed on the task detail, stored as minutes on the
 * task, shown back in hours and minutes and on the board's card, and refused
 * with an inline error when it does not parse. Each test builds its own
 * project with one column and one task, as the admin, and removes them.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

let api: APIRequestContext
let made: Array<[string, string]> = []
let project: string
let taskId: string
const title = `Schatting ${Date.now().toString(36)}`

test.beforeEach(async () => {
	api = await adminApi()
	made = []
	project = await createObject(api, 'project', { title: `Uren ${Date.now()}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
	made.push(['project', project])
	const column = await createObject(api, 'column', { title: 'Te doen', order: 0, wipLimit: null, type: 'active', project })
	made.push(['column', column])
	taskId = await createObject(api, 'task', { title, status: 'open', project, column, columnOrder: 0 })
	made.push(['task', taskId])
})

test.afterEach(async () => {
	await removeObjects(api, made)
	await api.dispose()
})

/** The stored estimate of the task, in minutes. */
async function storedMinutes(): Promise<unknown> {
	const res = await api.get(`${OBJECTS}/task/${taskId}`)
	expect(res.ok()).toBe(true)
	return (await res.json()).estimatedDuration
}

async function openTask(page: Page): Promise<{ input: Locator, save: Locator }> {
	await page.goto(new URL(`projects/${project}/tasks/${taskId}`, PLANNINQ_ROOT).toString())
	const input = page.getByTestId('estimate-input').locator('input').or(page.locator('input[data-testid="estimate-input"]')).first()
	await expect(input).toBeVisible({ timeout: 30_000 })
	return { input, save: page.getByRole('button', { name: 'Save estimate' }) }
}

test('an estimate typed on the task is stored in minutes and shown on the board card', async ({ page }) => {
	// @e2e time-tracking::set-estimate-on-task
	const { input, save } = await openTask(page)
	await input.fill('2h 30m')
	await save.click()
	await expect.poll(storedMinutes).toBe(150)
	await expect(input).toHaveValue('2h 30m')

	await page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
	const card = page.locator(`[data-testid="task-card"][data-title="${title}"]`)
	await expect(card).toBeVisible({ timeout: 30_000 })
	await expect(card.locator('.task-card__estimate-badge')).toContainText('2h 30m')
})

test('each accepted format is stored as whole minutes and shown back in hours and minutes', async ({ page }) => {
	// @e2e time-tracking::estimate-input-accepted-formats
	const { input, save } = await openTask(page)
	const cases: Array<[string, number, string]> = [
		['2h 30m', 150, '2h 30m'],
		['150m', 150, '2h 30m'],
		['1.5h', 90, '1h 30m'],
		['90', 90, '1h 30m'],
		['2h', 120, '2h'],
	]
	for (const [typed, minutes, shown] of cases) {
		await input.fill(typed)
		await expect(save, typed).toBeEnabled()
		await save.click()
		await expect.poll(storedMinutes, { message: typed }).toBe(minutes)
		await expect(input, typed).toHaveValue(shown)
	}
})

test('an estimate that does not parse shows an inline error and is not saved', async ({ page }) => {
	// @e2e time-tracking::estimate-input-invalid-format
	const { input, save } = await openTask(page)
	await input.fill('45m')
	await save.click()
	await expect.poll(storedMinutes).toBe(45)

	for (const typed of ['lots', '-5', '0']) {
		await input.fill(typed)
		await expect(page.getByText('Enter a valid estimate (e.g. 2h 30m, 90m, 1.5h)'), typed).toBeVisible()
		await expect(save, typed).toBeDisabled()
	}
	// The stored estimate is still the last valid one.
	expect(await storedMinutes()).toBe(45)
	// Control: a valid value clears the error and enables the button again.
	await input.fill('1h')
	await expect(page.getByText('Enter a valid estimate (e.g. 2h 30m, 90m, 1.5h)')).toHaveCount(0)
	await expect(save).toBeEnabled()
})
