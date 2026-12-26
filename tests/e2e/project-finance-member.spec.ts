/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for what a plain member sees of a project's money
 * (openspec/specs/project-delivery/spec.md):
 *
 *   @e2e project-delivery::members-do-not-see-the-money
 *
 * The admin (owner) gives a project a fixed price, planned dates and a cost
 * line. A plain member opens the finance tab: the billing model and the dates
 * show, no amount does, and their session reads no finance lines. The owner on
 * the same tab is the control that sees the budget.
 */

import { expect, test } from '@playwright/test'
import { signedInPage } from './fresh-user.ts'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'
import { userApi } from './time-fixtures.ts'

const RUN = `fm${Date.now().toString(36).slice(-6)}`
const MEMBER = `lid-${RUN}`
const PASSWORD = `Planninq-e2e-${RUN}!`

test.describe('Project finance: members', () => {
	test.describe.configure({ timeout: 180_000 })

	test('a member sees the billing model and the planned dates, but no amount and no finance lines', async ({ page, browser }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			expect((await api.post('/ocs/v2.php/cloud/users', { data: { userid: MEMBER, password: PASSWORD } })).ok()).toBe(true)
			const project = await createObject(api, 'project', {
				title: `Geheim budget ${RUN}`,
				status: 'active',
				owner: ADMIN_USER,
				members: [ADMIN_USER, MEMBER],
				billingModel: 'fixedPrice',
				budgetAmount: 56000,
				startDate: '2027-02-01',
				endDate: '2027-06-30',
			})
			made.push(['project', project])
			made.push(['financeLine', await createObject(api, 'financeLine', { project, kind: 'actual', category: 'Materials', amount: 1500, source: 'manual' })])
			const finance = new URL(`projects/${project}/finance`, PLANNINQ_ROOT).toString()

			// Control: the owner sees the budget on this tab.
			await page.goto(finance)
			await expect(page.getByTestId('finance-budget')).toContainText('56', { timeout: 30_000 })

			// GIVEN a plain member, WHEN they open /projects/:id/finance.
			const member = await signedInPage(browser, MEMBER, PASSWORD)
			await member.page.goto(finance)

			// THEN the tab shows the billing model and the planned dates.
			await expect(member.page.getByTestId('finance-billing-model-value')).toContainText(/Fixed price/i, { timeout: 30_000 })
			await expect(member.page.getByTestId('finance-planned-dates')).toContainText('2027-02-01')
			await expect(member.page.getByTestId('finance-planned-dates')).toContainText('2027-06-30')

			// AND no amount is shown.
			await expect(member.page.getByTestId('finance-no-money')).toBeVisible()
			await expect(member.page.getByTestId('finance-budget')).toHaveCount(0)
			await expect(member.page.getByTestId('finance-category-table')).toHaveCount(0)
			await expect(member.page.locator('#content')).not.toContainText('56.000')
			await expect(member.page.locator('#content')).not.toContainText('1.500')

			// AND a GET on the finance lines with the member's session returns no lines.
			const query = `${OBJECTS}/financeLine?project=${project}`
			const control = await api.get(query)
			expect(((await control.json())?.results ?? []).length, 'the owner reads the line').toBeGreaterThan(0)
			const memberApi = await userApi(MEMBER, PASSWORD)
			try {
				const res = await memberApi.get(query, { failOnStatusCode: false })
				const lines = res.ok() ? ((await res.json())?.results ?? []) : []
				expect(lines).toHaveLength(0)
			} finally {
				await memberApi.dispose()
			}
			await member.context.close()
		} finally {
			await removeObjects(api, made.reverse())
			await api.delete(`/ocs/v2.php/cloud/users/${MEMBER}`, { failOnStatusCode: false })
			await api.dispose()
		}
	})
})
