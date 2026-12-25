/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the Due soonest table on the Task status report
 * (openspec/specs/built-in-reports).
 *
 *   @e2e built-in-reports::due-soonest-lists-open-tasks-by-date
 */

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36)

test('Due soonest lists three open tasks in date order and leaves a blocked task out', async ({ page }) => {
	const api = await adminApi()
	const made: Array<[string, string]> = []
	try {
		const project = await createObject(api, 'project', { title: `Due soonest ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
		made.push(['project', project])
		// Dates long before any other task's, so the table of 8 shows exactly these.
		// Created 3, 1, 2 so the order on screen is the date order, not creation order.
		for (const day of ['03', '01', '02']) {
			made.push(['task', await createObject(api, 'task', { title: `Nov ${day} ${RUN}`, project, status: 'open', assignedTo: ADMIN_USER, dueDate: `1999-11-${day}` })])
		}
		// Earliest of all, but blocked: it must not appear.
		made.push(['task', await createObject(api, 'task', { title: `Blocked ${RUN}`, project, status: 'blocked', assignedTo: ADMIN_USER, dueDate: '1999-10-01' })])

		await page.goto(new URL('reports/tasks', PLANNINQ_ROOT).toString())
		await expect(page.getByRole('heading', { name: 'Task status' }).first()).toBeVisible({ timeout: 30_000 })
		const table = page.locator('table, [role="table"]').filter({ hasText: `Nov 01 ${RUN}` }).first()
		await expect(table).toBeVisible({ timeout: 30_000 })
		const mine = async () => (await table.locator('tbody tr, [role="row"]').allInnerTexts())
			.map((text) => text.match(new RegExp(`(Nov 0\\d) ${RUN}`))?.[1])
			.filter(Boolean)
		await expect.poll(mine).toEqual(['Nov 01', 'Nov 02', 'Nov 03'])
		await expect(page.getByText(`Blocked ${RUN}`)).toHaveCount(0)
	} finally {
		await removeObjects(api, made)
		await api.dispose()
	}
})
