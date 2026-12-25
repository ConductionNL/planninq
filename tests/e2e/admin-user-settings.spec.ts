/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Browser proof of the admin page's default columns and register setup, and of the
 * assignment switch in the user settings dialog (admin-user-settings).
 *
 *   @e2e admin-user-settings::view-admin-settings
 *   @e2e admin-user-settings::configure-default-columns
 *   @e2e admin-user-settings::openregister-initialization
 *   @e2e admin-user-settings::toggle-task-assignment-notifications
 *
 * STATE. The column test stores `default_columns` and puts the value it found back in
 * `finally`, and removes the project it made with its columns. The switch test turns the
 * admin's `notify_assigned` off and back on, and removes the project and tasks it made.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from './base-url.ts'
import { openPlanninqSettingsDialog, PLANNINQ_ROOT, switchByTestId } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const PAGE = `${BASE_URL}/index.php/settings/admin/planninq`
const SETTINGS = '/index.php/apps/planninq/api/settings'
const NOTIFICATIONS = '/ocs/v2.php/apps/notifications/api/v2/notifications?format=json'
const RUN = Date.now().toString(36).slice(-6)

/**
 * The stored default columns, as the settings endpoint answers them.
 *
 * @param api The admin context.
 * @return The raw JSON string.
 */
async function storedColumns(api: APIRequestContext): Promise<string> {
	const body = await (await api.get(SETTINGS)).json()
	return String(body?.default_columns ?? body?.settings?.default_columns ?? '')
}

/**
 * The subjects of the admin's notifications, after the job queue ran once.
 *
 * @param api The admin context.
 * @return The subjects.
 */
async function subjects(api: APIRequestContext): Promise<string[]> {
	await api.get('/cron.php')
	const res = await api.get(NOTIFICATIONS)
	if (!res.ok()) {
		return []
	}
	return ((await res.json())?.ocs?.data ?? []).map((row: { subject?: string }) => String(row.subject ?? ''))
}

test.describe('Admin settings: default columns and register setup', () => {
	test('the default columns show as an editable list; adding, removing and reordering is stored and a new project gets them', async ({ page }) => {
		test.setTimeout(120_000)
		const api = await adminApi()
		const previous = await storedColumns(api)
		const made: Array<[string, string]> = []
		const start = ['Intake', 'Bezig', 'Klaar']
		try {
			expect((await api.post(SETTINGS, { data: { default_columns: JSON.stringify(start) } })).ok()).toBe(true)
			await page.goto(PAGE)
			// The version card and the section with the stored value as an editable list.
			await expect(page.locator('.cn-version-info').first()).toBeVisible({ timeout: 30_000 })
			await expect(page.locator('.cn-version-info').first()).toContainText(/\d+\.\d+\.\d+/)
			const section = page.locator('.columns-editor')
			await expect(page.getByRole('heading', { name: 'Default project configuration' })).toBeVisible()
			const inputs = section.locator('input.column-input')
			await expect(inputs).toHaveCount(3)
			for (const [index, title] of start.entries()) {
				await expect(inputs.nth(index)).toHaveValue(title)
				await expect(inputs.nth(index)).toBeEditable()
			}

			// Add one, remove the first, move the last one up.
			await section.getByRole('button', { name: /Add column/ }).click()
			await expect(inputs).toHaveCount(4)
			await inputs.nth(3).fill(`Archief ${RUN}`)
			await section.getByRole('button', { name: 'Remove column' }).first().click()
			await expect(inputs).toHaveCount(3)
			await section.getByRole('button', { name: 'Move up' }).nth(2).click()
			const expected = ['Bezig', `Archief ${RUN}`, 'Klaar']
			const saved = page.waitForResponse((r) => r.url().includes('/apps/planninq/api/settings') && r.request().method() === 'POST')
			await page.locator('form:has(.columns-editor)').getByRole('button', { name: 'Save' }).click()
			expect((await saved).ok()).toBe(true)
			await expect(page.locator('form:has(.columns-editor) .success-message')).toBeVisible()
			expect(JSON.parse(await storedColumns(api))).toEqual(expected)

			// The stored list survives a reload.
			await page.reload()
			await expect(inputs).toHaveCount(3, { timeout: 30_000 })
			for (const [index, title] of expected.entries()) {
				await expect(inputs.nth(index)).toHaveValue(title)
			}

			// A project created afterwards gets these columns, in this order, on its board.
			await page.goto(new URL('projects', PLANNINQ_ROOT).toString())
			await page.getByRole('button', { name: 'New project' }).click()
			const dialog = page.getByRole('dialog', { name: 'New project' })
			await dialog.getByRole('textbox', { name: 'Project title' }).fill(`Kolommen ${RUN}`)
			await dialog.getByRole('button', { name: 'Create project' }).click()
			await expect(page).toHaveURL(/\/projects\/[0-9a-f-]{36}/, { timeout: 30_000 })
			const id = /\/projects\/([0-9a-f-]{36})/.exec(page.url())?.[1] as string
			made.push(['project', id])
			const columns = (await (await api.get(`${OBJECTS}/column?project=${id}&_limit=50`)).json())?.results ?? []
			for (const column of columns) {
				made.push(['column', column.id ?? column['@self']?.id])
			}
			const titles = [...columns]
				.sort((a: { order?: number }, b: { order?: number }) => Number(a.order ?? 0) - Number(b.order ?? 0))
				.map((column: { title?: string }) => column.title)
			expect(titles).toEqual(expected)
		} finally {
			await api.post(SETTINGS, { data: { default_columns: previous } })
			await removeObjects(api, made)
		}
	})

	test('the register setup section says OpenRegister is there and Initialize register imports the register', async ({ page }) => {
		test.setTimeout(120_000)
		await page.goto(PAGE)
		await expect(page.getByRole('heading', { name: 'Register setup' })).toBeVisible({ timeout: 30_000 })
		await expect(page.getByText('OpenRegister is available')).toBeVisible()
		await expect(page.getByText('OpenRegister is not installed or enabled')).toHaveCount(0)
		const init = page.getByRole('button', { name: 'Initialize register' })
		await expect(init).toBeEnabled()
		const answered = page.waitForResponse((r) => /\/apps\/planninq\/api\/settings\/(load|initialize|import)/.test(r.url()) && r.request().method() === 'POST', { timeout: 90_000 })
		await init.click()
		expect((await answered).ok()).toBe(true)
		await expect(page.locator('.register-init .success-message')).toBeVisible({ timeout: 60_000 })
		await expect(page.locator('.register-init .error-message')).toHaveCount(0)
	})
})

test.describe('User settings dialog: assignment notifications', () => {
	test('turning "Notify me when a task is assigned to me" off is stored and stops the notification', async ({ page }) => {
		test.setTimeout(150_000)
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			expect((await api.post('/index.php/apps/planninq/api/settings/user', { data: { notify_assigned: true } })).ok()).toBe(true)
			await page.goto(PLANNINQ_ROOT)
			await openPlanninqSettingsDialog(page)
			const input = page.locator('input[data-testid="notify-assigned"]')
			await expect(input).toBeChecked({ timeout: 30_000 })
			const saved = page.waitForResponse((r) => r.url().includes('/api/settings/user') && r.request().method() === 'POST')
			await switchByTestId(page, 'notify-assigned').click()
			expect((await saved).ok()).toBe(true)
			await expect(input).not.toBeChecked()

			// Stored for the user: the dialog shows it off after a reload.
			await page.reload()
			await openPlanninqSettingsDialog(page)
			await expect(page.locator('input[data-testid="notify-assigned"]')).not.toBeChecked({ timeout: 30_000 })

			// A task assigned to the admin now sends no notification.
			const project = await createObject(api, 'project', { title: `Stil ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
			made.push(['project', project])
			const quiet = await createObject(api, 'task', { title: `Stille taak ${RUN}`, project, status: 'open', assignedTo: ADMIN_USER })
			made.push(['task', quiet])
			await new Promise((resolve) => setTimeout(resolve, 5_000))
			expect((await subjects(api)).some((s) => s.includes(`Stille taak ${RUN}`))).toBe(false)

			// CONTROL: switched back on in the dialog, the next assignment does notify.
			const back = page.waitForResponse((r) => r.url().includes('/api/settings/user') && r.request().method() === 'POST')
			await switchByTestId(page, 'notify-assigned').click()
			expect((await back).ok()).toBe(true)
			const loud = await createObject(api, 'task', { title: `Luide taak ${RUN}`, project, status: 'open', assignedTo: ADMIN_USER })
			made.push(['task', loud])
			await expect.poll(async () => (await subjects(api)).some((s) => s.includes(`Luide taak ${RUN}`)), { timeout: 60_000 }).toBe(true)
		} finally {
			await api.post('/index.php/apps/planninq/api/settings/user', { data: { notify_assigned: true } })
			await removeObjects(api, made)
		}
	})
})
