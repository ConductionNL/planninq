/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the dashboard's My projects and Due this week panels and the
 * grouping on My tasks (openspec/specs/dashboard-my-work).
 *
 *   @e2e dashboard-my-work::recent-projects-list
 *   @e2e dashboard-my-work::tasks-due-this-week
 *   @e2e dashboard-my-work::display-my-work
 *   @e2e dashboard-my-work::dashboard-new-user-with-no-projects
 *   @e2e dashboard-my-work::dashboard-member-of-projects-but-no-assigned-tasks
 *
 * The admin's tests read only rows that carry this run's id, so whatever else the
 * instance holds does not change the outcome. The two empty-dashboard tests sign
 * in as a fresh user, whose dashboard holds only what the test gives it.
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

const FIGURES = ['My open tasks', 'My overdue tasks', 'My tasks in progress', 'Completed today']

/**
 * Every task figure on the dashboard reads 0.
 *
 * @param page The page.
 */
async function expectAllFiguresZero(page: Page): Promise<void> {
	for (const label of FIGURES) {
		await expect(tile(page, label)).toBeVisible({ timeout: 30_000 })
		await expect.poll(async () => (await tile(page, label).innerText()).match(/\d+/)?.[0], { timeout: 30_000 }).toBe('0')
	}
}

test.describe('Dashboard panels and My tasks groups', () => {
	test.describe.configure({ timeout: 180_000 })

	test('My projects shows each active project with its done/total progress, and a title opens its board', async ({ browser }) => {
		// A fresh member, so this project is among their five however many the instance holds.
		const api = await adminApi()
		const uid = `progress-${RUN}`
		const made: Array<[string, string]> = []
		await createUser(api, uid)
		const { context, page } = await signedInPage(browser, uid, `Planninq-e2e-${uid}!`)
		try {
			const project = await createObject(api, 'project', { title: `Progress ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, uid], startDate: '2026-01-01', endDate: '2027-12-31' })
			made.push(['project', project])
			for (const [title, status] of [['Draft', 'open'], ['Review', 'in_progress'], ['Ship', 'done']]) {
				made.push(['task', await createObject(api, 'task', { title: `${title} ${RUN}`, project, assignedTo: uid, status })])
			}
			// A cancelled task does not count towards the progress.
			made.push(['task', await createObject(api, 'task', { title: `Dropped ${RUN}`, project, assignedTo: uid, status: 'cancelled' })])
			// An archived project is not listed.
			// A project starts active, so this one is archived after it is made.
			const archived = await createObject(api, 'project', { title: `Archived ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, uid], startDate: '2026-01-01', endDate: '2027-12-31' })
			made.push(['project', archived])
			const res = await api.patch(`${OBJECTS}/project/${archived}`, { data: { status: 'archived' } })
			expect(res.ok(), await res.text()).toBeTruthy()

			await page.goto(PLANNINQ_ROOT)
			const row = page.getByTestId('dashboard-project').filter({ hasText: `Progress ${RUN}` })
			await expect(row).toBeVisible({ timeout: 30_000 })
			await expect(page.getByTestId('dashboard-project').filter({ hasText: `Archived ${RUN}` })).toHaveCount(0)
			await expect(row.getByTestId('dashboard-project-title')).toHaveText(`Progress ${RUN}`)
			await expect(row.getByTestId('dashboard-project-count')).toHaveText('1 of 3 tasks done')
			const bar = row.locator('progress')
			await expect(bar).toHaveAttribute('value', '1')
			await expect(bar).toHaveAttribute('max', '3')

			await row.getByTestId('dashboard-project-title').click()
			await expect(page).toHaveURL(new RegExp(`/projects/${project}`))
		} finally {
			await context.close()
			await removeObjects(api, made)
			await removeUser(api, uid)
			await api.dispose()
		}
	})

	test('Due this week lists my open tasks of the next seven days by due date, today highlighted, the rest left out', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const project = await createObject(api, 'project', { title: `Week ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER], startDate: '2026-01-01', endDate: '2027-12-31' })
			made.push(['project', project])
			const task = async (title: string, data: object) => {
				made.push(['task', await createObject(api, 'task', { title: `${title} ${RUN}`, project, assignedTo: ADMIN_USER, status: 'open', ...data })])
			}
			// Made out of order, so the list's order comes from the due dates.
			await task('Site visit', { dueDate: day(5) })
			await task('Call supplier', { dueDate: day(0) })
			await task('Order parts', { dueDate: day(2) })
			await task('Far away', { dueDate: day(20) })
			await task('Already late', { dueDate: day(-2) })
			await task('Already shipped', { dueDate: day(1), status: 'done' })
			await task('Nobody yet', { dueDate: day(1), assignedTo: undefined })

			await page.goto(PLANNINQ_ROOT)
			const rows = page.getByTestId('dashboard-due-task').filter({ hasText: RUN })
			await expect(rows).toHaveCount(3, { timeout: 30_000 })
			await expect(rows.getByTestId('dashboard-due-task-title')).toContainText([
				`Call supplier ${RUN}`,
				`Order parts ${RUN}`,
				`Site visit ${RUN}`,
			])
			// Each row names its project.
			for (let i = 0; i < 3; i++) {
				await expect(rows.nth(i)).toContainText(`Week ${RUN}`)
			}
			// Today's task is highlighted; one five days out is not.
			await expect(rows.nth(0).getByTestId('dashboard-due-date')).toHaveClass(/planninq-dashboard__due--soon/)
			await expect(rows.nth(2).getByTestId('dashboard-due-date')).not.toHaveClass(/planninq-dashboard__due--soon/)
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})

	test('My tasks groups open tasks as Overdue, Due this week and Later, each sorted by priority', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const project = await createObject(api, 'project', { title: `Groups ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER], startDate: '2026-01-01', endDate: '2027-12-31' })
			made.push(['project', project])
			const other = await createObject(api, 'project', { title: `Groups two ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER], startDate: '2026-01-01', endDate: '2027-12-31' })
			made.push(['project', other])
			const task = async (title: string, data: object) => {
				made.push(['task', await createObject(api, 'task', { title: `${title} ${RUN}`, project, assignedTo: ADMIN_USER, status: 'open', ...data })])
			}
			await task('Late low', { dueDate: day(-3), priority: 'low' })
			await task('Late urgent', { dueDate: day(-2), priority: 'urgent', project: other })
			await task('Today normal', { dueDate: day(0), priority: 'normal' })
			await task('Today high', { dueDate: day(0), priority: 'high', project: other })
			await task('Undated low', { priority: 'low' })
			await task('Next month urgent', { dueDate: day(40), priority: 'urgent' })
			await task('Late but done', { dueDate: day(-3), priority: 'urgent', status: 'done' })

			await page.goto(MY_TASKS)
			const group = (id: string) => page.getByTestId(`my-work-group-${id}`)
			const titles = (id: string) => group(id).getByTestId('my-work-row').filter({ hasText: RUN }).getByTestId('my-work-title')
			await expect(titles('overdue')).toHaveText([`Late urgent ${RUN}`, `Late low ${RUN}`], { timeout: 30_000 })
			await expect(titles('week')).toHaveText([`Today high ${RUN}`, `Today normal ${RUN}`])
			await expect(titles('later')).toHaveText([`Next month urgent ${RUN}`, `Undated low ${RUN}`])
			await expect(group('overdue')).toContainText('Overdue')
			await expect(group('week')).toContainText('Due this week')
			await expect(group('later')).toContainText('Later')
			// Tasks of both projects are on the one page, each with its project.
			await expect(group('overdue').getByTestId('my-work-row').filter({ hasText: `Late urgent ${RUN}` }).getByTestId('my-work-project')).toHaveText(`Groups two ${RUN}`)
			// A done task is in no group.
			await expect(page.getByTestId('my-work-row').filter({ hasText: `Late but done ${RUN}` })).toHaveCount(0)
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})

	test('a user in no project sees No projects yet with Create project, and every figure at 0', async ({ browser }) => {
		const api = await adminApi()
		const uid = `noproj-${RUN}`
		await createUser(api, uid)
		const { context, page } = await signedInPage(browser, uid, `Planninq-e2e-${uid}!`)
		try {
			await page.goto(PLANNINQ_ROOT)
			const empty = page.getByTestId('dashboard-no-projects')
			await expect(empty).toBeVisible({ timeout: 30_000 })
			await expect(empty).toContainText('No projects yet')
			// The empty state replaces both My projects and Due this week.
			await expect(page.getByTestId('dashboard-my-projects')).toHaveCount(0)
			await expect(page.getByTestId('dashboard-no-due-tasks')).toHaveCount(0)
			await expect(page.getByText('Due this week', { exact: true })).toHaveCount(0)
			await expectAllFiguresZero(page)

			await empty.getByTestId('dashboard-create-project').click()
			await expect(page).toHaveURL(/\/projects\?new=1/)
		} finally {
			await context.close()
			await removeUser(api, uid)
			await api.dispose()
		}
	})

	test('a member of a project with no task of their own sees the project, No tasks due this week and figures at 0', async ({ browser }) => {
		const api = await adminApi()
		const uid = `member-${RUN}`
		const made: Array<[string, string]> = []
		await createUser(api, uid)
		const { context, page } = await signedInPage(browser, uid, `Planninq-e2e-${uid}!`)
		try {
			const project = await createObject(api, 'project', { title: `Shared ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, uid], startDate: '2026-01-01', endDate: '2027-12-31' })
			made.push(['project', project])
			// The project has a task due tomorrow, but it is the admin's.
			made.push(['task', await createObject(api, 'task', { title: `Admin's call ${RUN}`, project, assignedTo: ADMIN_USER, status: 'open', dueDate: day(1) })])

			await page.goto(PLANNINQ_ROOT)
			const row = page.getByTestId('dashboard-project').filter({ hasText: `Shared ${RUN}` })
			await expect(row).toBeVisible({ timeout: 30_000 })
			await expect(row.getByTestId('dashboard-project-count')).toHaveText('0 of 1 task done')
			await expect(page.getByTestId('dashboard-no-projects')).toHaveCount(0)
			const none = page.getByTestId('dashboard-no-due-tasks')
			await expect(none).toBeVisible()
			await expect(none).toContainText('No tasks due this week')
			await expect(page.getByTestId('dashboard-due-task')).toHaveCount(0)
			await expectAllFiguresZero(page)
		} finally {
			await context.close()
			await removeObjects(api, made)
			await removeUser(api, uid)
			await api.dispose()
		}
	})
})
