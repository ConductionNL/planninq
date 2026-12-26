/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the Portfolio landing (openspec/specs/portfolio-dashboard-pmo).
 *
 *   @e2e portfolio-dashboard-pmo::view-the-portfolio-landing
 */

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)

test('the Portfolio landing renders the capacity summary of the user\'s projects', async ({ page }) => {
	const api = await adminApi()
	const made: Array<[string, string]> = []
	try {
		const projectId = await createObject(api, 'project', { title: `Landing ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER], startDate: '2020-01-01', endDate: '2099-12-31' })
		made.push(['project', projectId])
		for (const status of ['open', 'open', 'in_progress']) {
			made.push(['task', await createObject(api, 'task', { title: `Landing task ${RUN}`, project: projectId, assignedTo: ADMIN_USER, status })])
		}

		await page.goto(new URL('portfolio', PLANNINQ_ROOT).toString())
		const row = page.getByTestId(`capacity-person-${ADMIN_USER}`)
		await expect(page.getByTestId('capacity-people')).toBeVisible({ timeout: 30_000 })
		await expect(row.getByTestId('capacity-person-name')).toBeVisible()
		// The seeded fixtures add their own open tasks, so the admin's count is at least ours.
		await expect.poll(async () => Number(await row.getByTestId('capacity-open').innerText())).toBeGreaterThanOrEqual(3)

		// The summary is per project: the project's own row carries its member and open counts.
		await page.getByTestId('capacity-view-project').click()
		const projectRow = page.getByTestId('capacity-project-row').filter({ hasText: `Landing ${RUN}` })
		await expect(projectRow).toHaveCount(1)
		await expect(projectRow.locator('td').nth(0)).toHaveText('1')
		await expect(projectRow.locator('td').nth(1)).toHaveText('3')
		await expect(projectRow.locator('td').nth(2)).toHaveText('0')
	} finally {
		await removeObjects(api, made)
		await api.dispose()
	}
})
