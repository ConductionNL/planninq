/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The built-in reports, in a browser (built-in-reports).
 *
 * app-chrome.spec.ts already checks that the Reports page lists its cards and
 * that the task report renders a digit. This file goes one step further: a
 * card opens its report, and the three counts on the Task status report are
 * the counts the register holds, moved by exactly the tasks this test adds.
 *
 *   @e2e built-in-reports::a-user-opens-a-report-from-the-reports-page
 *   @e2e built-in-reports::the-report-shows-real-counts
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36)

/**
 * How many tasks the register holds with `status`.
 *
 * @param api The admin context.
 * @param status The task status.
 */
async function countTasks(api: APIRequestContext, status: string): Promise<number> {
	const res = await api.get(`${OBJECTS}/task`, { params: { status, _limit: 1 } })
	expect(res.ok(), `count ${status}: ${res.status()}`).toBe(true)
	const body = await res.json()
	return Number(body.total ?? body.results?.length ?? 0)
}

/**
 * The number a stat card on the report shows.
 *
 * @param page The page.
 * @param label The card's label.
 */
async function cardValue(page: Page, label: string): Promise<number> {
	const card = page.locator('.cn-kpi-card').filter({ has: page.locator('.cn-kpi-card__title', { hasText: new RegExp(`^\\s*${label}\\s*$`) }) }).first()
	const value = card.locator('.cn-stat-widget__value').first()
	await expect(value).toHaveText(/^\s*\d[\d.,\s]*$/, { timeout: 30_000 })
	return Number((await value.innerText()).replace(/[^\d]/g, ''))
}

test.describe('Built-in reports', () => {
	test('the Task status card on the Reports page opens the Task status report', async ({ page }) => {
		await page.goto(new URL('reports', PLANNINQ_ROOT).toString())
		const main = page.locator('.cn-reports-page').first()
		await expect(main).toBeVisible({ timeout: 30_000 })
		await main.getByText('Task status', { exact: true }).first().click()
		await expect(page).toHaveURL(/\/apps\/planninq\/reports\/tasks(\?|$)/, { timeout: 15_000 })
		await expect(page.getByRole('heading', { name: 'Task status' }).first()).toBeVisible({ timeout: 30_000 })
		await expect(page.locator('.cn-kpi-card__title', { hasText: /^\s*Blocked\s*$/ }).first()).toBeVisible({ timeout: 30_000 })
	})

	test('the Open, In progress and Blocked counts are the register counts', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const before = {
				open: await countTasks(api, 'open'),
				in_progress: await countTasks(api, 'in_progress'),
				blocked: await countTasks(api, 'blocked'),
			}
			const project = await createObject(api, 'project', { title: `Rapport ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
			made.push(['project', project])
			// One open, two in progress, three blocked: three different deltas, so a
			// card that reads the wrong status cannot pass by accident.
			const add: Array<[string, number]> = [['open', 1], ['in_progress', 2], ['blocked', 3]]
			for (const [status, n] of add) {
				for (let i = 0; i < n; i++) {
					made.push(['task', await createObject(api, 'task', { title: `${status} ${i} ${RUN}`, project, status })])
				}
			}

			await page.goto(new URL('reports/tasks', PLANNINQ_ROOT).toString())
			await expect(page.getByRole('heading', { name: 'Task status' }).first()).toBeVisible({ timeout: 30_000 })

			expect(await cardValue(page, 'Open')).toBe(before.open + 1)
			expect(await cardValue(page, 'In progress')).toBe(before.in_progress + 2)
			expect(await cardValue(page, 'Blocked')).toBe(before.blocked + 3)

			// The By status donut splits the tasks per status: it renders a chart, not its empty label.
			const donut = page.locator('.cn-dashboard-page, main').first()
			await expect(donut.getByText('By status', { exact: true }).first()).toBeVisible()
			await expect(donut.getByText('No tasks yet')).toHaveCount(0)
		} finally {
			await removeObjects(api, made)
		}
	})
})
