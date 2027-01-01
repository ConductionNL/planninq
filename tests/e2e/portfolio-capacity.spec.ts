/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the declared Portfolio page: both tables read /api/capacity
 * and the portfolio filter narrows them.
 *
 *   @e2e people-capacity::the-view-and-the-filters-narrow-the-report
 */

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)

test('picking a portfolio narrows the project table to its projects', async ({ page }) => {
	test.setTimeout(120_000)
	const api = await adminApi()
	const made: Array<[string, string]> = []
	try {
		const first = await createObject(api, 'projectPortfolio', { title: `Capacity A ${RUN}`, order: 1 })
		const second = await createObject(api, 'projectPortfolio', { title: `Capacity B ${RUN}`, order: 2 })
		made.push(['projectPortfolio', first], ['projectPortfolio', second])
		const base = { status: 'active', owner: ADMIN_USER, members: [ADMIN_USER], startDate: '2026-01-01', endDate: '2027-12-31' }
		const inFirst = await createObject(api, 'project', { ...base, title: `Capacity project A ${RUN}`, portfolio: first })
		const inSecond = await createObject(api, 'project', { ...base, title: `Capacity project B ${RUN}`, portfolio: second })
		made.push(['project', inFirst], ['project', inSecond])
		made.push(['task', await createObject(api, 'task', { title: `Capacity task A ${RUN}`, project: inFirst, assignedTo: ADMIN_USER, status: 'open' })])
		made.push(['task', await createObject(api, 'task', { title: `Capacity task B ${RUN}`, project: inSecond, assignedTo: ADMIN_USER, status: 'open' })])

		await page.goto(new URL('portfolio', PLANNINQ_ROOT).toString())
		await expect(page.getByRole('cell', { name: `Capacity project A ${RUN}` })).toBeVisible({ timeout: 30_000 })
		await expect(page.getByRole('cell', { name: `Capacity project B ${RUN}` })).toBeVisible()

		await page.getByLabel('Portfolio').first().click()
		await page.getByRole('option', { name: `Capacity A ${RUN}` }).click()

		await expect(page.getByRole('cell', { name: `Capacity project A ${RUN}` })).toBeVisible({ timeout: 30_000 })
		await expect(page.getByRole('cell', { name: `Capacity project B ${RUN}` })).toHaveCount(0)
	} finally {
		await removeObjects(api, made)
		await api.dispose()
	}
})
