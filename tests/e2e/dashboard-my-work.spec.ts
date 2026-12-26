/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the dashboard's task figures and the My tasks page
 * (openspec/specs/dashboard-my-work).
 *
 *   @e2e dashboard-my-work::dashboard-kpi-cards
 *   @e2e dashboard-my-work::display-my-work
 *   @e2e dashboard-my-work::quick-status-update-from-my-work
 *   @e2e dashboard-my-work::navigate-to-task-detail-from-my-work
 *   @e2e dashboard-my-work::empty-my-work
 *
 * The suite runs as the admin. The figures include whatever else the instance
 * holds for the admin, so they are read before the suite's own tasks are made
 * and the difference is asserted.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { signedInPage } from './fresh-user.ts'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, createUser, OBJECTS, removeObjects, removeUser } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)
const MY_TASKS = new URL('my-tasks', PLANNINQ_ROOT).toString()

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
 * A dashboard figure's tile.
 *
 * @param page The page.
 * @param label The figure's label.
 */
function tile(page: Page, label: string) {
	return page.locator('.cn-stat-widget, [data-testid="cn-stat-widget"]').filter({ hasText: label }).first()
}

/**
 * The number a dashboard figure shows.
 *
 * @param page The page.
 * @param label The figure's label.
 */
async function figure(page: Page, label: string): Promise<number> {
	await expect(tile(page, label)).toContainText(/\d/, { timeout: 30_000 })
	return Number((await tile(page, label).innerText()).match(/\d+/)?.[0] ?? NaN)
}

const FIGURES = [
	{ label: 'My open tasks', group: 'open', heading: 'Open' },
	{ label: 'My overdue tasks', group: 'overdue', heading: 'Overdue' },
	{ label: 'My tasks in progress', group: 'in_progress', heading: 'In progress' },
	{ label: 'Completed today', group: 'completed_today', heading: 'Completed today' },
]

test.describe('Dashboard and My tasks', () => {
	test.describe.configure({ timeout: 180_000 })

	test('the four task figures count my tasks and each opens My tasks narrowed to it', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			await page.goto(PLANNINQ_ROOT)
			const before: Record<string, number> = {}
			for (const { label } of FIGURES) {
				before[label] = await figure(page, label)
			}

			const project = await createObject(api, 'project', { title: `Figures ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER], startDate: '2026-01-01', endDate: '2027-12-31' })
			made.push(['project', project])
			const task = async (title: string, data: object) => {
				made.push(['task', await createObject(api, 'task', { title: `${title} ${RUN}`, project, assignedTo: ADMIN_USER, ...data })])
			}
			await task('Late permit', { status: 'open', dueDate: day(-3), priority: 'high' })
			await task('Busy inspection', { status: 'in_progress', dueDate: day(20) })
			await task('Finished letter', { status: 'done', completedAt: new Date().toISOString() })

			await page.goto(PLANNINQ_ROOT)
			await expect.poll(() => figure(page, 'My open tasks'), { timeout: 30_000 }).toBe(before['My open tasks'] + 2)
			expect(await figure(page, 'My overdue tasks')).toBe(before['My overdue tasks'] + 1)
			expect(await figure(page, 'My tasks in progress')).toBe(before['My tasks in progress'] + 1)
			expect(await figure(page, 'Completed today')).toBe(before['Completed today'] + 1)

			const expected: Record<string, string[]> = {
				open: ['Late permit', 'Busy inspection'],
				overdue: ['Late permit'],
				in_progress: ['Busy inspection'],
				completed_today: ['Finished letter'],
			}
			for (const { label, group, heading } of FIGURES) {
				await page.goto(PLANNINQ_ROOT)
				await tile(page, label).click()
				await expect(page).toHaveURL(new RegExp(`/my-tasks\\?group=${group}$`))
				await expect(page.getByTestId('my-work-figure')).toContainText(heading)
				const rows = page.getByTestId('my-work-row').filter({ hasText: RUN })
				await expect(rows).toHaveCount(expected[group].length, { timeout: 30_000 })
				for (const title of expected[group]) {
					await expect(rows.filter({ hasText: `${title} ${RUN}` })).toHaveCount(1)
				}
			}
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})

	test('My tasks groups my tasks into Overdue, This week and Later, most urgent first', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const project = await createObject(api, 'project', { title: `Groups ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER], startDate: '2026-01-01', endDate: '2027-12-31' })
			made.push(['project', project])
			const task = async (title: string, data: object) => {
				made.push(['task', await createObject(api, 'task', { title: `${title} ${RUN}`, status: 'open', project, assignedTo: ADMIN_USER, ...data })])
			}
			// Created out of priority order on purpose.
			await task('Overdue low', { dueDate: day(-5), priority: 'low' })
			await task('Overdue urgent', { dueDate: day(-2), priority: 'urgent' })
			await task('Today task', { dueDate: day(0), priority: 'high' })
			await task('Someday task', { dueDate: day(40), priority: 'normal' })
			await task('Running task', { dueDate: day(40), priority: 'normal', status: 'in_progress' })

			await page.goto(MY_TASKS)
			const overdue = page.getByTestId('my-work-group-overdue').getByTestId('my-work-row').filter({ hasText: RUN })
			await expect(overdue).toHaveCount(2, { timeout: 30_000 })
			await expect(overdue.nth(0)).toContainText(`Overdue urgent ${RUN}`)
			await expect(overdue.nth(1)).toContainText(`Overdue low ${RUN}`)
			await expect(page.getByTestId('my-work-group-week').getByTestId('my-work-row').filter({ hasText: RUN })).toHaveCount(1)
			await expect(page.getByTestId('my-work-group-week')).toContainText(`Today task ${RUN}`)
			await expect(page.getByTestId('my-work-group-later').getByTestId('my-work-row').filter({ hasText: RUN })).toHaveCount(2)
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})

	test('a status changed on My tasks is saved without leaving, and a title opens the task with Back returning here', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const project = await createObject(api, 'project', { title: `Status ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER], startDate: '2026-01-01', endDate: '2027-12-31' })
			made.push(['project', project])
			const task = await createObject(api, 'task', { title: `Call the applicant ${RUN}`, status: 'open', project, assignedTo: ADMIN_USER, dueDate: day(0) })
			made.push(['task', task])

			await page.goto(MY_TASKS)
			const row = page.getByTestId('my-work-row').filter({ hasText: `Call the applicant ${RUN}` })
			await expect(row).toBeVisible({ timeout: 30_000 })
			await row.getByTestId('my-work-status').click()
			await page.getByRole('option').filter({ hasText: /^\s*Blocked\s*$/ }).click()
			await expect(page).toHaveURL(/\/my-tasks$/)
			await expect(row.getByTestId('my-work-status')).toContainText('Blocked')
			await expect.poll(async () => (await (await api.get(`${OBJECTS}/task/${task}`)).json()).status, { timeout: 15_000 }).toBe('blocked')

			// The saved status is what the page reads back after a reload.
			await page.reload()
			await expect(page.getByTestId('my-work-row').filter({ hasText: `Call the applicant ${RUN}` }).getByTestId('my-work-status')).toContainText('Blocked', { timeout: 30_000 })

			// The title opens the task page; the browser's Back returns to My tasks.
			await page.getByTestId('my-work-row').filter({ hasText: `Call the applicant ${RUN}` }).getByTestId('my-work-title').click()
			await expect(page).toHaveURL(new RegExp(`/projects/${project}/tasks/${task}`))
			await expect(page.getByText(`Call the applicant ${RUN}`).first()).toBeVisible({ timeout: 30_000 })
			await page.goBack()
			await expect(page).toHaveURL(/\/my-tasks$/)
			await expect(page.getByTestId('my-work-row').filter({ hasText: `Call the applicant ${RUN}` })).toBeVisible({ timeout: 30_000 })
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})

	test('a user with no tasks sees the empty state, and Browse projects opens the projects', async ({ browser }) => {
		const api = await adminApi()
		const uid = `empty-${RUN}`
		await createUser(api, uid)
		const { context, page } = await signedInPage(browser, uid, `Planninq-e2e-${uid}!`)
		try {
			await page.goto(MY_TASKS)
			const empty = page.getByTestId('my-work-empty')
			await expect(empty).toBeVisible({ timeout: 30_000 })
			await expect(empty).toContainText('No tasks assigned to you')
			await expect(page.getByTestId('my-work-row')).toHaveCount(0)
			await empty.getByTestId('my-work-browse').click()
			await expect(page).toHaveURL(/\/apps\/planninq\/projects/)
		} finally {
			await context.close()
			await removeUser(api, uid)
			await api.dispose()
		}
	})
})
