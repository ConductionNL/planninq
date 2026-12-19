/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for who gets an assignment notification (tasks).
 *
 *   @e2e tasks::assignment-notification-sent
 *
 * A second user assigns a task to the admin: the admin sees the notification
 * in Nextcloud's notifications menu. The admin assigning a task to themselves
 * sees none.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { runJobQueue } from './job-queue.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'
import { idOf, JSON_HEADERS, userApi } from './time-fixtures.ts'

const RUN = Date.now().toString(36).slice(-6)
const PASSWORD = `Planninq-e2e-${RUN}!`

/**
 * Run the job queue, reload and open the notifications menu in the header.
 *
 * @param page The admin's page.
 * @param api  A request context to run the queue with.
 */
async function openNotifications(page: Page, api: APIRequestContext): Promise<void> {
	await runJobQueue(api)
	await page.goto('/index.php/apps/dashboard/')
	const trigger = page.locator('#notifications').getByRole('button').first()
	await expect(trigger).toBeVisible({ timeout: 30_000 })
	await trigger.click()
}

test.describe('Assignment notification, who gets it', () => {
	test('someone else assigning notifies the assignee, assigning to yourself does not', async ({ page }) => {
		test.setTimeout(240_000)
		const admin = await adminApi()
		const bob = `assigner-${RUN}`
		const made: Array<[string, string]> = []
		let bobApi: APIRequestContext | null = null
		try {
			await admin.post('/index.php/apps/planninq/api/settings/user', { data: { notify_assigned: true } })
			expect((await admin.post('/ocs/v2.php/cloud/users', { data: { userid: bob, password: PASSWORD } })).ok()).toBe(true)
			const project = await createObject(admin, 'project', { title: `Wie krijgt bericht ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, bob] })
			made.push(['project', project])
			bobApi = await userApi(bob, PASSWORD)

			// GIVEN a member (Bob) creates an unassigned task, WHEN Bob assigns it to the admin.
			const created = await bobApi.post(`${OBJECTS}/task`, { data: { title: `Door Bob ${RUN}`, status: 'open', project }, headers: JSON_HEADERS })
			expect(created.ok(), `task: ${created.status()}`).toBe(true)
			const task = await idOf(created)
			made.push(['task', task])
			const assigned = await bobApi.patch(`${OBJECTS}/task/${task}`, { data: { assignedTo: ADMIN_USER }, headers: JSON_HEADERS })
			expect(assigned.ok(), `assign: ${assigned.status()}`).toBe(true)

			// THEN the admin's notifications menu shows the assignment, naming the task.
			await expect(async () => {
				await openNotifications(page, admin)
				await expect(page.getByText(`Task "Door Bob ${RUN}" was assigned to you`)).toBeVisible({ timeout: 5_000 })
			}).toPass({ timeout: 120_000 })

			// AND the admin assigning a task to themselves is not notified.
			const own = await createObject(admin, 'task', { title: `Zelf ${RUN}`, status: 'open', project })
			made.push(['task', own])
			expect((await admin.patch(`${OBJECTS}/task/${own}`, { data: { assignedTo: ADMIN_USER } })).ok()).toBe(true)
			await runJobQueue(admin)
			await openNotifications(page, admin)
			await expect(page.getByText(`Task "Door Bob ${RUN}" was assigned to you`)).toBeVisible()
			await expect(page.getByText(`Zelf ${RUN}`)).toHaveCount(0)
		} finally {
			await bobApi?.dispose()
			await removeObjects(admin, made)
			await admin.delete(`/ocs/v2.php/cloud/users/${bob}`, { failOnStatusCode: false })
			await admin.dispose()
		}
	})
})
