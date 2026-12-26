/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the admin page in tabs (admin-settings-tabs, board
 * PlAdmin): Algemeen, Labels, Herinneringen, Werkdagen, Codeforges.
 *
 *   @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/tasks.md#task-3.2
 *   @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/tasks.md#task-3.1
 *
 *   @e2e admin-user-settings::the-page-opens-on-algemeen
 *   @e2e admin-user-settings::the-head-follows-the-open-tab
 *   @e2e admin-user-settings::a-link-opens-the-labels-tab
 *   @e2e admin-user-settings::each-moved-section-has-its-own-tab
 *   @e2e admin-user-settings::admin-access-only
 *
 * The admin settings page is admin-only, so this spec uses the admin session
 * the project's storage state carries, and one throwaway non-admin account to
 * see the page refused. It changes no setting.
 */

import { expect, test } from '@playwright/test'
import { BASE_URL } from './base-url.ts'
import { signedInPage } from './fresh-user.ts'
import { adminApi } from './portfolio-api.ts'

const PAGE = `${BASE_URL}/index.php/settings/admin/planninq`

test.describe('Admin page in tabs', () => {
	test('the page opens on General with the version card first', async ({ page }) => {
		await page.goto(PAGE)
		const strip = page.getByTestId('cn-admin-settings-tabs')
		await expect(strip).toBeVisible({ timeout: 30_000 })
		const tabs = strip.getByRole('tab')
		await expect(tabs).toHaveCount(5)
		await expect(tabs.first()).toHaveAttribute('aria-selected', 'true')
		await expect(page.locator('#allow-project-creation')).toBeVisible()
		// The version card follows General's sections.
		const version = page.locator('.cn-version-info').first()
		await expect(version).toBeVisible()
		const creation = await page.locator('#allow-project-creation').boundingBox()
		const card = await version.boundingBox()
		expect(card!.y).toBeGreaterThan(creation!.y)
		// The sections of the other tabs are not mounted.
		await expect(page.locator('#due-reminder-lead-hours')).toHaveCount(0)
		await expect(page.getByTestId('working-calendar-settings')).toHaveCount(0)
	})

	test('a link opens the Labels tab with its count', async ({ page }) => {
		await page.goto(`${PAGE}#labels`)
		const strip = page.getByTestId('cn-admin-settings-tabs')
		await expect(strip).toBeVisible({ timeout: 30_000 })
		await expect(strip.getByRole('tab').nth(1)).toHaveAttribute('aria-selected', 'true')
		await expect(page.locator('.label-mgmt')).toBeVisible()
		await expect(page.locator('#allow-project-creation')).toHaveCount(0)
		// The tab carries the number of labels the page lists.
		const rows = await page.locator('.label-mgmt').getByRole('button', { name: 'Delete' }).count()
		expect(rows).toBeGreaterThan(0)
		await expect(strip.getByRole('tab').nth(1)).toContainText(String(rows))
	})

	test('the head names the open tab, its path and the version, with a Documentation link', async ({ page }) => {
		await page.goto(`${PAGE}#labels`)
		await expect(page.getByTestId('cn-admin-settings-tabs')).toBeVisible({ timeout: 30_000 })
		const content = page.locator('#app-content, main').first()
		await expect(content.getByRole('heading', { name: 'Planninq administration: labels' })).toBeVisible()
		await expect(content).toContainText(/Administration settings\s*\/?\s*Planninq\s*\/?\s*Labels/)
		await expect(content).toContainText(/visible to administrators · Planninq \d/)
		await expect(content.getByText('Documentation', { exact: true }).first()).toBeVisible()

		await page.evaluate(() => {
			window.location.hash = 'working-days'
		})
		await expect(content.getByRole('heading', { name: 'Planninq administration: working days' })).toBeVisible()
		await expect(content.getByRole('heading', { name: 'Planninq administration: labels' })).toHaveCount(0)
	})

	test('each moved section sits on its own tab, and only there', async ({ page }) => {
		await page.goto(PAGE)
		const strip = page.getByTestId('cn-admin-settings-tabs')
		await expect(strip).toBeVisible({ timeout: 30_000 })
		const sections: Array<[number, string]> = [
			[2, '#due-reminder-lead-hours'],
			[3, '[data-testid="working-calendar-settings"]'],
			[4, '[data-testid="code-forge-settings"]'],
		]
		for (const [index, selector] of sections) {
			await strip.getByRole('tab').nth(index).click()
			await expect(page.locator(selector)).toBeVisible({ timeout: 30_000 })
			for (const [other, otherSelector] of sections) {
				if (other !== index) {
					await expect(page.locator(otherSelector)).toHaveCount(0)
				}
			}
			// Every other section stays on General.
			await expect(page.locator('#allow-project-creation')).toHaveCount(0)
		}
	})

	test('a user who is not an admin is refused the page and does not see it listed', async ({ browser }) => {
		const api = await adminApi()
		const uid = `geen-admin-${Date.now().toString(36)}`
		const password = `Planninq-e2e-${uid}!`
		try {
			expect((await api.post('/ocs/v2.php/cloud/users', { data: { userid: uid, password }, headers: { 'OCS-APIRequest': 'true' } })).ok()).toBe(true)
			const { context, page } = await signedInPage(browser, uid, password)
			const res = await page.goto(PAGE)
			expect(res?.status()).toBe(403)
			await expect(page.getByTestId('cn-admin-settings-tabs')).toHaveCount(0)
			await page.goto(`${BASE_URL}/index.php/settings/user`)
			await expect(page.locator('#app-navigation, nav').first()).toBeVisible({ timeout: 30_000 })
			await expect(page.locator('a[href*="/settings/admin/planninq"]')).toHaveCount(0)
			await context.close()
		} finally {
			await api.delete(`/ocs/v2.php/cloud/users/${uid}`, { headers: { 'OCS-APIRequest': 'true' }, failOnStatusCode: false })
		}
	})

	test('opening a tab puts it in the address and a reload keeps it', async ({ page }) => {
		await page.goto(PAGE)
		const strip = page.getByTestId('cn-admin-settings-tabs')
		await expect(strip).toBeVisible({ timeout: 30_000 })
		await strip.getByRole('tab').nth(3).click()
		await expect(page.getByTestId('working-calendar-settings')).toBeVisible()
		await expect(page).toHaveURL(/#working-days$/)
		await page.reload()
		await expect(page.getByTestId('working-calendar-settings')).toBeVisible({ timeout: 30_000 })

		// A link to another tab's fragment opens that tab in place.
		await page.evaluate(() => {
			window.location.hash = 'labels'
		})
		await expect(page.locator('.label-mgmt')).toBeVisible()
		await expect(page.getByTestId('working-calendar-settings')).toHaveCount(0)
	})
})
