/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for who may delete a task (openspec/specs/task-editing/spec.md):
 *
 *   @e2e task-editing::a-plain-member-cannot-delete-someone-elses-task
 *
 * A project member who is neither the reporter nor the project owner opens the
 * admin's task: the task shows, the Delete task action does not, and a DELETE
 * on the objects API is refused. The admin (reporter and owner) on the same page
 * does get the action, so the member's empty result is not a page that failed
 * to draw.
 */

import { expect, test } from '@playwright/test'
import { signedInPage } from './fresh-user.ts'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'
import { userApi } from './time-fixtures.ts'

const RUN = `dm${Date.now().toString(36).slice(-6)}`
const MEMBER = `lid-${RUN}`
const PASSWORD = `Planninq-e2e-${RUN}!`

test.describe('Task editing: delete rights', () => {
	test.describe.configure({ timeout: 180_000 })

	test('a plain member sees the task but no Delete task action, and the API refuses the delete', async ({ page, browser }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			expect((await api.post('/ocs/v2.php/cloud/users', { data: { userid: MEMBER, password: PASSWORD } })).ok()).toBe(true)
			const project = await createObject(api, 'project', { title: `Van een ander ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, MEMBER] })
			made.push(['project', project])
			const title = `Niet van jou ${RUN}`
			const task = await createObject(api, 'task', { title, status: 'open', project, reporter: ADMIN_USER })
			made.push(['task', task])
			const taskUrl = new URL(`projects/${project}/tasks/${task}`, PLANNINQ_ROOT).toString()

			// Control: the admin, reporter and owner, gets the action on this page.
			await page.goto(taskUrl)
			await expect(page.getByText(title).first()).toBeVisible({ timeout: 30_000 })
			await expect(page.getByTestId('task-delete').first()).toBeVisible()

			// GIVEN a member who is neither reporter nor owner, WHEN they open the task page.
			const member = await signedInPage(browser, MEMBER, PASSWORD)
			await member.page.goto(taskUrl)

			// THEN the task shows, without a Delete task action.
			await expect(member.page.getByText(title).first()).toBeVisible({ timeout: 30_000 })
			await expect(member.page.getByTestId('task-delete')).toHaveCount(0)

			// AND a DELETE on the objects API for that task answers 403.
			const memberApi = await userApi(MEMBER, PASSWORD)
			try {
				const res = await memberApi.delete(`${OBJECTS}/task/${task}`, { failOnStatusCode: false })
				expect(res.status()).toBe(403)
			} finally {
				await memberApi.dispose()
			}
			expect((await api.get(`${OBJECTS}/task/${task}`, { failOnStatusCode: false })).ok()).toBe(true)
			await member.context.close()
		} finally {
			await removeObjects(api, made)
			await api.delete(`/ocs/v2.php/cloud/users/${MEMBER}`, { failOnStatusCode: false })
			await api.dispose()
		}
	})
})
