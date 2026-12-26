/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Planninq root page loads for any signed-in user, not only an admin:
 * a fresh account without admin rights opens /apps/planninq/ and gets the
 * app shell with the dashboard on it.
 *
 *   @e2e app-shell-and-data-store::render-the-dashboard-page
 *
 * The user is made through the OCS API and removed afterwards.
 */

import { expect, test } from '@playwright/test'
import { signedInPage } from './fresh-user.ts'
import { PLANNINQ_ROOT } from './nav.ts'
import { adminApi, createUser, removeUser } from './portfolio-api.ts'

const UID = `e2eshell${Date.now().toString(36).slice(-6)}`

test('a signed-in user without admin rights loads the Planninq dashboard page', async ({ browser }) => {
	test.setTimeout(120_000)
	const api = await adminApi()
	await createUser(api, UID)
	try {
		const { context, page } = await signedInPage(browser, UID, `Planninq-e2e-${UID}!`)
		const response = await page.goto(PLANNINQ_ROOT)
		expect(response?.status(), 'the root route answers the page').toBe(200)
		await expect(page).toHaveURL(/\/apps\/planninq\/?$/)

		// The shell is mounted: the app navigation and the dashboard's figures and panels.
		await expect(page.getByRole('navigation', { name: 'Main navigation' }).getByRole('link', { name: 'Dashboard' })).toBeVisible({ timeout: 30_000 })
		await expect(page.getByRole('region', { name: 'My open tasks' })).toBeVisible({ timeout: 30_000 })
		const panels = page.getByRole('group', { name: 'dashboard-panels' })
		await expect(panels.getByRole('region', { name: 'My projects' })).toBeVisible()
		await expect(panels.getByRole('button', { name: 'Go to projects' })).toBeVisible()
		await context.close()
	} finally {
		await removeUser(api, UID)
		await api.dispose()
	}
})
