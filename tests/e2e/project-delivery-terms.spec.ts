/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for how the project list shows delivery terms.
 *
 *   @e2e project-delivery::an-internal-project-needs-none-of-it
 *   @e2e project-delivery::a-client-project-carries-its-terms
 *
 * Both projects are stored through the object API (the GIVEN/WHEN), then the
 * project list is read as the owner (the THEN).
 */

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36)

test.describe('Project delivery terms in the list', () => {
	// @e2e project-delivery::an-internal-project-needs-none-of-it
	test('an internal project shows neither a budget nor a billable marker', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const title = `Intern ${RUN}`
			made.push(['project', await createObject(api, 'project', { title, status: 'active', managers: [ADMIN_USER], members: [ADMIN_USER] })])
			await page.goto(new URL('projects', PLANNINQ_ROOT).toString())
			const row = page.locator('li', { hasText: title })
			await expect(row).toBeVisible()
			await expect(row).not.toContainText('Billable')
			await expect(row.getByLabel(/^Budget:/)).toHaveCount(0)
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})

	// @e2e project-delivery::a-client-project-carries-its-terms
	test('a client project shows the billable marker and the formatted budget', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const title = `Klant ${RUN}`
			const id = await createObject(api, 'project', {
				title,
				status: 'active',
				managers: [ADMIN_USER],
				members: [ADMIN_USER],
				billable: true,
				budgetAmount: 56000,
				billingModel: 'fixedPrice',
			})
			made.push(['project', id])
			const stored = await (await api.get(`/index.php/apps/openregister/api/objects/planninq/project/${id}`)).json()
			expect(stored.billable).toBe(true)
			expect(stored.budgetAmount).toBe(56000)
			await page.goto(new URL('projects', PLANNINQ_ROOT).toString())
			const row = page.locator('li', { hasText: title })
			await expect(row).toContainText('Billable')
			await expect(row.getByLabel(/^Budget:/)).toContainText(/56[.,\u202f\u00a0]?000/)
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})
})
