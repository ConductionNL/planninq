/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E (UI-only) coverage for what a user with no projects, or with projects
 * but no tasks, sees on the project list, the dashboard and My tasks:
 *
 *   @e2e projects::empty-project-list
 *   @e2e dashboard-my-work::dashboard-new-user-with-no-projects
 *   @e2e dashboard-my-work::dashboard-member-of-projects-but-no-assigned-tasks
 *   @e2e my-work::nothing-assigned
 *
 * Every user and project is the test's own and is removed afterwards.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { signedInPage } from './fresh-user.ts'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, createUser, removeObjects, removeUser } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)
const PROJECTS = new URL('projects', PLANNINQ_ROOT).toString()
const MY_TASKS = new URL('my-tasks', PLANNINQ_ROOT).toString()

const FIGURES = ['My open tasks', 'My overdue tasks', 'My tasks in progress', 'Completed today']

/**
 * The number a dashboard figure shows.
 *
 * @param page The page.
 * @param label The figure's label.
 */
async function figure(page: Page, label: string): Promise<number> {
	const tile = page.locator('.cn-stat-widget, [data-testid="cn-stat-widget"]').filter({ hasText: label }).first()
	await expect(tile).toContainText(/\d/, { timeout: 30_000 })
	return Number((await tile.innerText()).match(/\d+/)?.[0] ?? NaN)
}

test.describe('Empty states for a user without projects or tasks', () => {
	test.describe.configure({ timeout: 180_000 })

	test('a user in no project sees "No projects yet" on the project list, with a way to create the first one', async ({ browser }) => {
		const api = await adminApi()
		const uid = `nolist-${RUN}`
		await createUser(api, uid)
		const { context, page } = await signedInPage(browser, uid, `Planninq-e2e-${uid}!`)
		try {
			await page.goto(PROJECTS)
			const empty = page.locator('.empty-content').filter({ hasText: 'No projects yet' })
			await expect(empty).toBeVisible({ timeout: 30_000 })
			await expect(empty.getByRole('button', { name: 'Create your first project' })).toBeVisible()
			// Nothing but the empty state: no project row is listed.
			await expect(page.getByText(`Empty list ${RUN}`)).toHaveCount(0)
		} finally {
			await context.close()
			await removeUser(api, uid)
			await api.dispose()
		}
	})

	test('on the dashboard a user in no project sees "No projects yet" with Create project, and every figure reads 0', async ({ browser }) => {
		const api = await adminApi()
		const uid = `nodash-${RUN}`
		await createUser(api, uid)
		const { context, page } = await signedInPage(browser, uid, `Planninq-e2e-${uid}!`)
		try {
			await page.goto(PLANNINQ_ROOT)
			const empty = page.getByTestId('dashboard-no-projects')
			await expect(empty).toBeVisible({ timeout: 30_000 })
			await expect(empty).toContainText('No projects yet')
			await expect(page.getByTestId('dashboard-my-projects')).toHaveCount(0)
			await expect(page.getByTestId('dashboard-due-this-week')).toHaveCount(0)
			for (const label of FIGURES) {
				expect(await figure(page, label), label).toBe(0)
			}

			// Create project opens the new-project form on the project list.
			await page.getByTestId('dashboard-create-project').click()
			await expect(page).toHaveURL(/\/projects\?new=1/)
		} finally {
			await context.close()
			await removeUser(api, uid)
			await api.dispose()
		}
	})

	test('a member of a project with no task assigned sees 0 figures, "No tasks due this week" and the project', async ({ browser }) => {
		const api = await adminApi()
		const uid = `notasks-${RUN}`
		await createUser(api, uid)
		const made: Array<[string, string]> = []
		const title = `Quiet project ${RUN}`
		made.push(['project', await createObject(api, 'project', { title, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, uid], startDate: '2026-01-01', endDate: '2027-12-31' })])
		const { context, page } = await signedInPage(browser, uid, `Planninq-e2e-${uid}!`)
		try {
			await page.goto(PLANNINQ_ROOT)
			await expect(page.getByTestId('dashboard-no-due-tasks')).toContainText('No tasks due this week', { timeout: 30_000 })
			for (const label of FIGURES) {
				expect(await figure(page, label), label).toBe(0)
			}
			// The empty due list does not hide the projects.
			await expect(page.getByTestId('dashboard-no-projects')).toHaveCount(0)
			await expect(page.getByTestId('dashboard-project').filter({ hasText: title })).toHaveCount(1)
		} finally {
			await context.close()
			await removeObjects(api, made)
			await removeUser(api, uid)
			await api.dispose()
		}
	})

	test('My tasks for a member with nothing assigned says so and offers Browse projects', async ({ browser }) => {
		const api = await adminApi()
		const uid = `nowork-${RUN}`
		await createUser(api, uid)
		const made: Array<[string, string]> = []
		const project = await createObject(api, 'project', { title: `Unassigned ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, uid], startDate: '2026-01-01', endDate: '2027-12-31' })
		made.push(['project', project])
		// A task in the user's project that is assigned to someone else is not "mine".
		made.push(['task', await createObject(api, 'task', { title: `Someone else's ${RUN}`, status: 'open', project, assignedTo: ADMIN_USER })])
		const { context, page } = await signedInPage(browser, uid, `Planninq-e2e-${uid}!`)
		try {
			await page.goto(MY_TASKS)
			const empty = page.getByTestId('my-work-empty')
			await expect(empty).toBeVisible({ timeout: 30_000 })
			await expect(empty).toContainText('No tasks assigned to you')
			await expect(page.getByTestId('my-work-row')).toHaveCount(0)
			await expect(empty.getByTestId('my-work-browse')).toContainText('Browse projects')
		} finally {
			await context.close()
			await removeObjects(api, made)
			await removeUser(api, uid)
			await api.dispose()
		}
	})
})
