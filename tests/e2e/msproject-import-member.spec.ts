/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for who may import a Microsoft Project plan
 * (openspec/specs/msproject-import/spec.md):
 *
 *   @e2e msproject-import::a-member-who-is-not-the-owner-cannot-import
 *
 * A project member who is not the owner opens the project's timeline: there is
 * no import button, and their client's call to the import endpoint is refused.
 * The admin on the same timeline is the control that has the button.
 */

import { expect, test } from '@playwright/test'
import { signedInPage } from './fresh-user.ts'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, removeObjects } from './portfolio-api.ts'
import { userApi } from './time-fixtures.ts'

const RUN = `mi${Date.now().toString(36).slice(-6)}`
const MEMBER = `lid-${RUN}`
const PASSWORD = `Planninq-e2e-${RUN}!`

test.describe('Import from Microsoft Project: owner only', () => {
	test.describe.configure({ timeout: 180_000 })

	test('a member who is not the owner gets no import button and the endpoint refuses them', async ({ page, browser }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			expect((await api.post('/ocs/v2.php/cloud/users', { data: { userid: MEMBER, password: PASSWORD } })).ok()).toBe(true)
			const project = await createObject(api, 'project', { title: `Plan van de eigenaar ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, MEMBER] })
			made.push(['project', project])
			const timeline = new URL(`projects/${project}/timeline`, PLANNINQ_ROOT).toString()

			// Control: the owner gets the button on this timeline.
			await page.goto(timeline)
			await expect(page.getByTestId('msproject-import-open')).toBeVisible({ timeout: 30_000 })

			// GIVEN a member who is not the owner, WHEN they open the project's timeline.
			const member = await signedInPage(browser, MEMBER, PASSWORD)
			await member.page.goto(timeline)
			await expect(member.page.getByTestId('project-tab-timeline')).toBeVisible({ timeout: 30_000 })
			await expect(member.page).toHaveURL(new RegExp(`/projects/${project}/timeline$`))

			// THEN there is no "Import from Microsoft Project" button.
			await expect(member.page.getByTestId('msproject-import-open')).toHaveCount(0)
			await expect(member.page.getByText('Import from Microsoft Project')).toHaveCount(0)

			// AND a request from their client to the import endpoint is refused.
			const memberApi = await userApi(MEMBER, PASSWORD)
			try {
				for (const endpoint of ['import/msproject/preview', 'import/msproject']) {
					const res = await memberApi.post(`/index.php/apps/planninq/api/projects/${project}/${endpoint}`, { failOnStatusCode: false })
					expect(res.status(), endpoint).toBe(403)
				}
			} finally {
				await memberApi.dispose()
			}
			await member.context.close()
		} finally {
			await removeObjects(api, made)
			await api.delete(`/ocs/v2.php/cloud/users/${MEMBER}`, { failOnStatusCode: false })
			await api.dispose()
		}
	})
})
