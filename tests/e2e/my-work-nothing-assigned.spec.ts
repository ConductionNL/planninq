/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E (UI-only) coverage for My tasks when a project member has nothing assigned:
 *
 *   @e2e my-work::nothing-assigned
 *
 * Every user and project is the test's own and is removed afterwards.
 */

import { expect, test } from '@playwright/test'
import { signedInPage } from './fresh-user.ts'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, createUser, removeObjects, removeUser } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)
const MY_TASKS = new URL('my-tasks', PLANNINQ_ROOT).toString()

test.describe('My tasks for a member with nothing assigned', () => {
	test.describe.configure({ timeout: 180_000 })

	test('My tasks for a member with nothing assigned says so and offers Browse projects', async ({ browser }) => {
		const api = await adminApi()
		const uid = `nowork-${RUN}`
		await createUser(api, uid)
		const made: Array<[string, string]> = []
		const project = await createObject(api, 'project', { title: `Unassigned ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, uid], startDate: '2026-01-01', endDate: '2027-12-31' })
		made.push(['project', project])
		// A task in the user's project that is assigned to someone else is not "mine".
		made.push(['task', await createObject(api, 'task', { title: `Someone else's ${RUN}`, status: 'open', project, assignedTo: ADMIN_USER })])
		const { context, page } = await signedInPage(browser, uid, `Planninq-e2e-${uid}!`)
		try {
			await page.goto(MY_TASKS)
			const empty = page.getByTestId('my-work-empty')
			await expect(empty).toBeVisible({ timeout: 30_000 })
			await expect(empty).toContainText('No tasks assigned to you')
			await expect(page.getByTestId('my-work-row')).toHaveCount(0)
			await expect(empty.getByTestId('my-work-browse')).toContainText('Browse projects')
		} finally {
			await context.close()
			await removeObjects(api, made)
			await removeUser(api, uid)
			await api.dispose()
		}
	})
})
