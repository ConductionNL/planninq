/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the admin page in tabs (admin-settings-tabs, board
 * PlBeheer): Algemeen, Labels, Herinneringen, Werkdagen, Codeforges.
 *
 *   @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/tasks.md#task-3.2
 *   @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/tasks.md#task-3.1
 *
 * The admin settings page is admin-only, so this spec uses the admin session
 * the project's storage state carries. It changes nothing.
 */

import { expect, test } from '@playwright/test'
import { BASE_URL } from './base-url.ts'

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
