/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the dashboard's "My projects" and "Due this week" cards
 * (openspec/specs/dashboard-my-work).
 *
 * The suite runs as the admin and makes its own project and tasks, tagged with
 * a run id so whatever else the instance holds does not count.
 */

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, removeObjects } from './portfolio-api.ts'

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

test.describe('Dashboard: my projects and due this week', () => {
	test.describe.configure({ mode: 'serial', timeout: 180_000 })

	const made: Array<[string, string]> = []
	const projectTitle = `Dashboard cards ${RUN}`

	test.beforeAll(async () => {
		const api = await adminApi()
		try {
			const project = await createObject(api, 'project', { title: projectTitle, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER], startDate: '2026-01-01', endDate: '2027-12-31' })
			made.push(['project', project])
			const task = async (title: string, data: object) => {
				made.push(['task', await createObject(api, 'task', { title: `${title} ${RUN}`, project, assignedTo: ADMIN_USER, ...data })])
			}
			await task('Later this week', { status: 'open', dueDate: day(3) })
			await task('Due today', { status: 'open', dueDate: day(0) })
			await task('Next fortnight', { status: 'open', dueDate: day(10) })
			await task('Already done', { status: 'done', dueDate: day(1), completedAt: new Date().toISOString() })
		} finally {
			await api.dispose()
		}
	})

	test.afterAll(async () => {
		const api = await adminApi()
		try {
			await removeObjects(api, made)
		} finally {
			await api.dispose()
		}
	})

	// @e2e dashboard-my-work::recent-projects-list
	test('My projects lists at most five projects, each with its title and done-of-total progress', async ({ page }) => {
		await page.goto(PLANNINQ_ROOT)
		const list = page.getByTestId('dashboard-my-projects')
		await expect(list).toBeVisible({ timeout: 30_000 })
		expect(await list.getByTestId('dashboard-project').count()).toBeLessThanOrEqual(5)

		const entry = list.getByTestId('dashboard-project').filter({ hasText: projectTitle })
		await expect(entry).toHaveCount(1, { timeout: 30_000 })
		await expect(entry.getByTestId('dashboard-project-title')).toHaveText(projectTitle)
		await expect(entry.getByTestId('dashboard-project-count')).toHaveText('1 of 4 tasks done', { timeout: 30_000 })
		const bar = entry.locator('progress')
		await expect(bar).toHaveAttribute('value', '1')
		await expect(bar).toHaveAttribute('max', '4')
	})

	// @e2e dashboard-my-work::tasks-due-this-week
	test('Due this week lists my open tasks due within seven days, soonest first, today highlighted', async ({ page }) => {
		await page.goto(PLANNINQ_ROOT)
		const card = page.getByTestId('dashboard-due-this-week')
		await expect(card).toBeVisible({ timeout: 30_000 })

		const rows = card.getByTestId('dashboard-due-task').filter({ hasText: RUN })
		await expect(rows).toHaveCount(2, { timeout: 30_000 })
		await expect(rows.nth(0)).toContainText(`Due today ${RUN}`)
		await expect(rows.nth(1)).toContainText(`Later this week ${RUN}`)
		for (const index of [0, 1]) {
			await expect(rows.nth(index).getByTestId('dashboard-due-task-title')).toContainText(projectTitle)
		}

		const today = rows.nth(0).getByTestId('dashboard-due-date')
		await expect(today).toHaveText('Today')
		await expect(today).toHaveClass(/planninq-dashboard__due--soon/)
		const later = rows.nth(1).getByTestId('dashboard-due-date')
		await expect(later).not.toHaveClass(/planninq-dashboard__due--soon/)
		await expect(later).not.toHaveText(/^(Today|Tomorrow)$/)
	})
})
