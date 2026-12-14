/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the dashboard KPI cards and the My tasks view
 * (dashboard-my-work).
 *
 *   @e2e dashboard-my-work::dashboard-kpi-cards
 *   @e2e dashboard-my-work::display-my-work
 *   @e2e dashboard-my-work::navigate-to-task-detail-from-my-work
 *
 * The suite runs as the admin. The dashboard counts whatever else the instance
 * holds for the admin, so the figures are read before and after the suite's own
 * tasks are made and the difference is asserted; the groups and their order are
 * read only on the rows carrying this run's marker.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)

/**
 * A date relative to today, as YYYY-MM-DD.
 *
 * @param days Days from today.
 */
function day(days: number): string {
	const date = new Date()
	date.setDate(date.getDate() + days)
	return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

/**
 * The number a dashboard KPI card shows.
 *
 * @param page The page.
 * @param label The card's label.
 */
async function figure(page: Page, label: string): Promise<number> {
	const tile = page.locator('.cn-stat-widget, [data-testid="cn-stat-widget"]').filter({ hasText: label }).first()
	await expect(tile).toBeVisible({ timeout: 30_000 })
	await expect(tile).toContainText(/\d/, { timeout: 30_000 })
	return Number((await tile.innerText()).match(/\d+/)?.[0] ?? NaN)
}

test.describe('Dashboard KPI cards and My tasks', () => {
	test('KPI cards count the tasks, My tasks groups and orders them, a title opens the task', async ({ page }) => {
		test.setTimeout(240_000)
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			await page.goto(PLANNINQ_ROOT)
			const before = {
				open: await figure(page, 'My open tasks'),
				overdue: await figure(page, 'My overdue tasks'),
				progress: await figure(page, 'My tasks in progress'),
			}

			const project = await createObject(api, 'project', { title: `Dashboard ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER], startDate: '2026-01-01', endDate: '2026-12-31' })
			made.push(['project', project])
			const task = async (title: string, data: object) => {
				const id = await createObject(api, 'task', { title: `${title} ${RUN}`, status: 'open', project, assignedTo: ADMIN_USER, ...data })
				made.push(['task', id])
				return id
			}
			// Created out of priority order on purpose.
			await task('Overdue low', { dueDate: day(-5), priority: 'low' })
			await task('Overdue urgent', { dueDate: day(-2), priority: 'urgent' })
			const today = await task('Today task', { dueDate: day(0), priority: 'high' })
			await task('Someday task', { dueDate: day(40), priority: 'normal' })
			await task('Running task', { dueDate: day(40), priority: 'normal', status: 'in_progress' })

			// KPI cards: each counts its tasks, and a card opens My tasks narrowed to it.
			await page.goto(PLANNINQ_ROOT)
			await expect.poll(() => figure(page, 'My open tasks'), { timeout: 30_000 }).toBe(before.open + 5)
			expect(await figure(page, 'My overdue tasks')).toBe(before.overdue + 2)
			expect(await figure(page, 'My tasks in progress')).toBe(before.progress + 1)
			await page.locator('.cn-stat-widget, [data-testid="cn-stat-widget"]').filter({ hasText: 'My overdue tasks' }).first().click()
			await expect(page).toHaveURL(/\/my-tasks\?group=overdue/)
			await expect(page.getByTestId('my-work-row').filter({ hasText: RUN })).toHaveCount(2, { timeout: 30_000 })

			// Display My Work: Overdue, This week and Later, urgent above low inside Overdue.
			await page.goto(new URL('my-tasks', PLANNINQ_ROOT).toString())
			const overdue = page.getByTestId('my-work-group-overdue').getByTestId('my-work-row').filter({ hasText: RUN })
			await expect(overdue).toHaveCount(2, { timeout: 30_000 })
			await expect(overdue.nth(0)).toContainText(`Overdue urgent ${RUN}`)
			await expect(overdue.nth(1)).toContainText(`Overdue low ${RUN}`)
			await expect(page.getByTestId('my-work-group-week').getByTestId('my-work-row').filter({ hasText: RUN })).toHaveCount(1)
			await expect(page.getByTestId('my-work-group-week')).toContainText(`Today task ${RUN}`)
			await expect(page.getByTestId('my-work-group-later').getByTestId('my-work-row').filter({ hasText: RUN })).toHaveCount(2)

			// The title opens the task detail, and Back returns to My tasks.
			await page.getByTestId('my-work-row').filter({ hasText: `Today task ${RUN}` }).getByTestId('my-work-title').click()
			await expect(page).toHaveURL(new RegExp(`/tasks/${today}`))
			await page.goBack()
			await expect(page).toHaveURL(/\/my-tasks/)
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})
})
