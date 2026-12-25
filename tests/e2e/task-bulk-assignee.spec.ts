/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the bulk assignee update on the backlog.
 *
 *   @e2e tasks::bulk-assignee-update
 *
 * Three selected tasks get the chosen assignee through "Assign to"; the fourth,
 * left unselected, keeps none. The assignment notifications and the activity
 * entries the scenario also names are produced by OpenRegister's notification
 * engine and Planninq's activity provider: PHPUnit covers them
 * (tests/unit/Service/NotificationSwitchServiceTest.php, tests/unit/Activity).
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)

async function assignedTo(api: APIRequestContext, id: string): Promise<unknown> {
	return (await (await api.get(`${OBJECTS}/task/${id}`)).json()).assignedTo
}

test.describe('Bulk assignee update', () => {
	test.describe.configure({ timeout: 120_000 })

	// @e2e tasks::bulk-assignee-update
	test('"Assign to" sets the assignee on every selected task and no other', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const project = await createObject(api, 'project', { title: `Assign ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
			made.push(['project', project])
			const ids: string[] = []
			for (const title of ['Work A', 'Work B', 'Work C', 'Other D']) {
				const id = await createObject(api, 'task', { title: `${title} ${RUN}`, project, status: 'open' })
				made.push(['task', id])
				ids.push(id)
			}

			await page.goto(new URL(`projects/${project}/backlog`, PLANNINQ_ROOT).toString())
			const rows = page.getByTestId('backlog-row')
			await expect(rows).toHaveCount(4, { timeout: 30_000 })

			for (const title of ['Work A', 'Work B', 'Work C']) {
				await page.locator(`[data-testid="backlog-row"][data-title="${title} ${RUN}"]`).getByRole('checkbox').check({ force: true })
			}
			await expect(page.getByTestId('backlog-bulk-bar')).toContainText('Selected: 3')
			await page.getByTestId('bulk-action').click()
			await page.getByRole('option').filter({ hasText: /^\s*Assign to\s*$/ }).click()
			await page.getByTestId('bulk-value').click()
			await page.getByRole('option').filter({ hasText: new RegExp(ADMIN_USER, 'i') }).first().click()
			await page.getByTestId('bulk-apply').click()
			await expect(page.getByText('Tasks updated: 3', { exact: true })).toBeVisible()

			for (const id of ids.slice(0, 3)) {
				await expect.poll(() => assignedTo(api, id), { timeout: 15_000 }).toBe(ADMIN_USER)
			}
			expect(await assignedTo(api, ids[3])).toBeFalsy()
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})
})
