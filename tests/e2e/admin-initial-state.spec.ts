/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin page carries the settings in its initial state and the open tab
 * draws from them; only a page without them reads the settings first.
 *
 *   @e2e admin-user-settings::the-open-tab-draws-without-waiting-for-the-settings-read
 */

import { expect, test } from '@playwright/test'
import { BASE_URL } from './base-url.ts'

const PAGE = `${BASE_URL}/index.php/settings/admin/planninq`
const SETTINGS_READ = /\/apps\/planninq\/api\/settings(\?|$)/

test.describe('Admin page initial state', () => {
	test('the open tab draws although the settings read never answers', async ({ page }) => {
		let reads = 0
		await page.route(SETTINGS_READ, async (route) => {
			if (route.request().method() === 'GET') {
				reads++
				await route.abort()
				return
			}
			await route.continue()
		})
		await page.goto(PAGE)
		await expect(page.getByTestId('cn-admin-settings-tabs')).toBeVisible({ timeout: 30_000 })
		await expect(page.locator('#allow-project-creation')).toBeVisible()
		expect(reads).toBe(0)
	})

	test('a page without the settings reads them before it draws the tab', async ({ page }) => {
		let reads = 0
		page.on('request', (request) => {
			if (request.method() === 'GET' && SETTINGS_READ.test(request.url())) {
				reads++
			}
		})
		// Drop the settings payload from the page's initial state.
		await page.route(PAGE, async (route) => {
			const response = await route.fetch()
			const html = (await response.text()).replace(
				/<input[^>]*id="initial-state-planninq-settings"[^>]*>/,
				'',
			)
			await route.fulfill({ response, body: html })
		})
		await page.goto(PAGE)
		await expect(page.getByTestId('cn-admin-settings-tabs')).toBeVisible({ timeout: 30_000 })
		await expect(page.locator('#allow-project-creation')).toBeVisible()
		expect(reads).toBeGreaterThan(0)
	})
})
