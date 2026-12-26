/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for opening an in-app route directly
 * (openspec/specs/app-shell-and-data-store).
 *
 *   @e2e app-shell-and-data-store::serve-the-spa-for-a-deep-link
 */

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)

test('a project backlog URL opened directly serves the app, which resolves that route', async ({ page }) => {
	const api = await adminApi()
	const made: Array<[string, string]> = []
	try {
		const project = await createObject(api, 'project', { title: `Deep link ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER], startDate: '2026-01-01', endDate: '2027-12-31' })
		made.push(['project', project])
		made.push(['task', await createObject(api, 'task', { title: `Backlog item ${RUN}`, project, assignedTo: ADMIN_USER, status: 'open' })])
		const url = new URL(`projects/${project}/backlog`, PLANNINQ_ROOT).toString()

		// The server answers the deep URL itself with the app's page, not a 404.
		const response = await page.goto(url)
		expect(response?.status()).toBe(200)
		expect(response?.headers()['content-type']).toContain('text/html')

		// The client router then lands on that project's backlog, not on the dashboard.
		await expect(page).toHaveURL(new RegExp(`/projects/${project}/backlog$`))
		await expect(page.getByRole('heading', { name: 'Backlog', exact: true })).toBeVisible({ timeout: 30_000 })
		await expect(page.locator('.project-backlog__breadcrumb')).toContainText(`Deep link ${RUN}`, { timeout: 30_000 })
		await expect(page.getByTestId('backlog-row').filter({ hasText: `Backlog item ${RUN}` })).toBeVisible({ timeout: 30_000 })

		// A reload of the same URL keeps the same page.
		await page.reload()
		await expect(page.getByTestId('backlog-row').filter({ hasText: `Backlog item ${RUN}` })).toBeVisible({ timeout: 30_000 })
	} finally {
		await removeObjects(api, made)
		await api.dispose()
	}
})
