/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for my-work "The Nextcloud dashboard shows my active projects
 * through OpenRegister's integrations widget": planninq registers no dashboard
 * widget of its own; its planninq-projects leaf renders inside OpenRegister's
 * integrations widget and lists only active projects, each opening the project.
 *
 *   @e2e my-work::active-projects-on-the-nextcloud-dashboard
 */

import { expect, test } from '@playwright/test'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)

test.describe('Projects on the Nextcloud dashboard', () => {
	test.describe.configure({ timeout: 120_000 })

	// @e2e my-work::active-projects-on-the-nextcloud-dashboard
	test('lists the active project, not the closed one, and opens it in planninq', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const active = `Handhaving ${RUN}`
			const closed = `Vergunningen 2025 ${RUN}`
			const activeId = await createObject(api, 'project', { title: active, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
			made.push(['project', activeId])
			// A project starts active (lifecycle); close it the way a user does.
			const closedId = await createObject(api, 'project', { title: closed, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
			made.push(['project', closedId])
			const closing = await api.patch(`${OBJECTS}/project/${closedId}`, { data: { status: 'completed' } })
			expect(closing.ok(), `close project: ${closing.status()}`).toBe(true)

			// Place OpenRegister's integrations widget on this user's dashboard.
			const layout = await api.post('/ocs/v2.php/apps/dashboard/api/v3/layout', {
				data: { layout: ['openregister-integrations'] },
				headers: { 'OCS-APIRequest': 'true' },
			})
			expect(layout.ok(), `dashboard layout: ${layout.status()}`).toBe(true)

			await page.goto('/index.php/apps/dashboard/')
			const card = page.locator('.cn-integration-widget-grid__cell').filter({ has: page.locator('.pq-projects-widget') })
			await expect(card).toHaveCount(1, { timeout: 45_000 })
			const expand = card.getByRole('button', { name: 'Expand' })
			if (await expand.count() > 0) {
				await expand.click()
			}

			await expect(card.getByText(active)).toBeVisible({ timeout: 30_000 })
			await expect(card.getByText(closed)).toHaveCount(0)

			await card.getByText(active).click()
			await expect(page).toHaveURL(new RegExp(`/apps/planninq/projects/${activeId}`))
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})
})
