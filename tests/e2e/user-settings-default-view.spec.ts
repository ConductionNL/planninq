/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Browser proof of the user settings dialog's contents and of the default project view
 * a person picks there (admin-user-settings, User settings dialog).
 *
 *   @e2e admin-user-settings::open-user-settings-dialog
 *   @e2e admin-user-settings::change-default-view
 *   @e2e admin-user-settings::settings-persist-across-sessions
 *
 * STATE. Each test builds its own project with one column and one task, and removes it in
 * `finally`. The admin's `default_view` and `notify_assigned` are put back to the board and
 * on in `finally`, so later specs open projects on the board as before.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { signedInPage } from './fresh-user.ts'
import { openPlanninqSettingsDialog, PLANNINQ_ROOT, switchByTestId } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, removeObjects } from './portfolio-api.ts'

const SETTINGS = '/index.php/apps/planninq/api/settings'
const USER_SETTINGS = '/index.php/apps/planninq/api/settings/user'
const RUN = Date.now().toString(36).slice(-6)

/**
 * The stored settings as the settings endpoint answers them for the admin.
 *
 * @param api The admin context.
 * @return The settings object.
 */
async function stored(api: Awaited<ReturnType<typeof adminApi>>): Promise<Record<string, unknown>> {
	const body = await (await api.get(SETTINGS)).json()
	return (body?.settings ?? body) as Record<string, unknown>
}

/**
 * A project with one column and one task, for the view tests.
 *
 * @param api The admin context.
 * @param made The objects to remove afterwards.
 * @return The project id and the task title.
 */
async function project(api: Awaited<ReturnType<typeof adminApi>>, made: Array<[string, string]>): Promise<{ id: string, task: string }> {
	const id = await createObject(api, 'project', { title: `Weergave ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
	made.push(['project', id])
	const column = await createObject(api, 'column', { title: 'Te doen', order: 0, type: 'active', status: 'open', project: id })
	made.push(['column', column])
	const task = `Taak in de lijst ${RUN}`
	made.push(['task', await createObject(api, 'task', { title: task, status: 'open', priority: 'normal', project: id, column, columnOrder: 0 })])
	return { id, task }
}

/**
 * Which page view a project shows: the list table, the week board or the kanban board.
 *
 * @param page The page.
 * @return 'list', 'week' or 'board'.
 */
async function shownView(page: Page): Promise<string> {
	const list = page.getByTestId('board-list')
	const week = page.getByTestId('week-board')
	const board = page.locator('[data-cy="kanban-board"]')
	await expect(list.or(week).or(board).first()).toBeVisible({ timeout: 30_000 })
	if (await list.isVisible()) {
		return 'list'
	}
	return (await week.isVisible()) ? 'week' : 'board'
}

const NAMES: Record<string, string> = { board: 'Board', list: 'List', week: 'Week' }
const radio = (page: Page, view: string) => page.getByTestId('default-view').getByRole('radio', { name: NAMES[view], exact: true })
const radioLabel = (page: Page, view: string) => page.getByTestId('default-view').getByText(NAMES[view], { exact: true })

test.describe('User settings dialog: contents and the default project view', () => {
	test('the gear entry opens the app settings dialog with the notification switches and the default view choice', async ({ page }) => {
		const api = await adminApi()
		try {
			expect((await api.post(USER_SETTINGS, { data: { notify_assigned: true, default_view: 'board' } })).ok()).toBe(true)
			await page.goto(PLANNINQ_ROOT)
			await openPlanninqSettingsDialog(page)

			// An app settings dialog (navigation of sections), not a plain dialog.
			const dialog = page.locator('.app-settings').first()
			await expect(dialog).toBeVisible({ timeout: 30_000 })
			await expect(dialog.locator('.app-settings__navigation')).toBeVisible()

			// Notifications: the assignment switch and the due reminder switch.
			await expect(dialog.getByText('Notify me when a task is assigned to me')).toBeVisible()
			await expect(dialog.getByText('Notify me 1 day before a task\'s due date')).toBeVisible()
			await expect(dialog.locator('input[data-testid="notify-assigned"]')).toBeChecked()

			// Display: the default view, Board, List or Week, as the board's switch names them.
			const views = dialog.getByTestId('default-view')
			await expect(views).toContainText('Default project view')
			await expect(views.locator('input[type="radio"]')).toHaveCount(3)
			expect(await views.getByRole('radio').evaluateAll((els) => els.map((el) => (el as HTMLInputElement).value))).toEqual(['board', 'list', 'week'])
			for (const view of ['board', 'list', 'week']) {
				await expect(radio(page, view)).toHaveCount(1)
			}
			await expect(radio(page, 'board')).toBeChecked()
			await expect(radio(page, 'list')).not.toBeChecked()
		} finally {
			await api.dispose()
		}
	})

	test('choosing List is stored; a project link without a view opens the list, a link that names a view opens that view', async ({ page }) => {
		test.setTimeout(120_000)
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			expect((await api.post(USER_SETTINGS, { data: { default_view: 'board' } })).ok()).toBe(true)
			const { id, task } = await project(api, made)
			const url = new URL(`projects/${id}`, PLANNINQ_ROOT).toString()

			// CONTROL: before the choice the project opens on the board.
			await page.goto(url)
			expect(await shownView(page)).toBe('board')

			await openPlanninqSettingsDialog(page)
			const saved = page.waitForResponse((r) => r.url().includes('/api/settings/user') && r.request().method() === 'POST')
			await radioLabel(page, 'list').click()
			const request = (await saved).request()
			expect(request.postDataJSON()).toMatchObject({ default_view: 'list' })
			await expect(radio(page, 'list')).toBeChecked()
			expect((await stored(api)).default_view).toBe('list')

			// The next time the project is opened without a view in its link: the list.
			await page.goto(url)
			expect(await shownView(page)).toBe('list')
			expect(page.url()).not.toContain('view=')
			await expect(page.locator(`[data-testid="board-list-row"][data-title="${task}"]`)).toBeVisible()
			await expect(page.getByTestId('view-list')).toHaveAttribute('aria-pressed', 'true')

			// A link that names a view still opens that view.
			await page.goto(`${url}?view=board`)
			expect(await shownView(page)).toBe('board')
			await expect(page.locator(`[data-testid="task-card"][data-title="${task}"]`)).toBeVisible()
			await page.goto(`${url}?view=week`)
			expect(await shownView(page)).toBe('week')
		} finally {
			await api.post(USER_SETTINGS, { data: { default_view: 'board' } })
			await removeObjects(api, made)
			await api.dispose()
		}
	})

	test('the assignment switch off and the List default are still there in a new browser session', async ({ page, browser }) => {
		test.setTimeout(150_000)
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			expect((await api.post(USER_SETTINGS, { data: { notify_assigned: true, default_view: 'board' } })).ok()).toBe(true)
			const { id } = await project(api, made)

			// Set both in the dialog of this session.
			await page.goto(PLANNINQ_ROOT)
			await openPlanninqSettingsDialog(page)
			const off = page.waitForResponse((r) => r.url().includes('/api/settings/user') && r.request().method() === 'POST')
			await switchByTestId(page, 'notify-assigned').click()
			expect((await off).ok()).toBe(true)
			const list = page.waitForResponse((r) => r.url().includes('/api/settings/user') && r.request().method() === 'POST')
			await radioLabel(page, 'list').click()
			expect((await list).ok()).toBe(true)

			// A new browser session: fresh context, a fresh login.
			const fresh = await signedInPage(browser, ADMIN_USER, process.env.NC_ADMIN_PASS ?? process.env.ADMIN_PASSWORD ?? 'admin')
			try {
				await fresh.page.goto(PLANNINQ_ROOT)
				await openPlanninqSettingsDialog(fresh.page)
				await expect(fresh.page.locator('input[data-testid="notify-assigned"]')).not.toBeChecked({ timeout: 30_000 })
				await expect(radio(fresh.page, 'list')).toBeChecked()
				await expect(radio(fresh.page, 'board')).not.toBeChecked()
				await fresh.page.keyboard.press('Escape')
				await fresh.page.goto(new URL(`projects/${id}`, PLANNINQ_ROOT).toString())
				expect(await shownView(fresh.page)).toBe('list')
			} finally {
				await fresh.context.close()
			}
		} finally {
			await api.post(USER_SETTINGS, { data: { notify_assigned: true, default_view: 'board' } })
			await removeObjects(api, made)
			await api.dispose()
		}
	})
})
