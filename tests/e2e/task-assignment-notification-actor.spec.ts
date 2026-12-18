/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for who gets an assignment notification (tasks).
 *
 *   @e2e tasks::assignment-notification-sent
 *
 * A second user assigns a task to the admin: the admin gets a notification.
 * The admin assigning a task to themselves gets none.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'
import { idOf, JSON_HEADERS, userApi } from './time-fixtures.ts'

const RUN = Date.now().toString(36).slice(-6)
const PASSWORD = `Planninq-e2e-${RUN}!`
const NOTIFICATIONS = '/ocs/v2.php/apps/notifications/api/v2/notifications?format=json'

/**
 * The subjects of the admin's current notifications. Each read runs the job queue once,
 * because OpenRegister delivers the notification through a queued job.
 *
 * @param api The admin context.
 */
async function subjects(api: APIRequestContext): Promise<string[]> {
	await api.get('/cron.php')
	const res = await api.get(NOTIFICATIONS)
	if (!res.ok()) {
		return []
	}
	const body = await res.json()
	return (body?.ocs?.data ?? []).map((row: { subject?: string }) => String(row.subject ?? ''))
}

test.describe('Assignment notification, who gets it', () => {
	test('someone else assigning notifies the assignee, assigning to yourself does not', async () => {
		test.setTimeout(150_000)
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

			// THEN the admin gets a task_assigned notification that names the task.
			await expect.poll(async () => (await subjects(admin)).some((s) => s.includes(`Door Bob ${RUN}`)), { timeout: 60_000 }).toBe(true)

			// AND the admin assigning a task to themselves is not notified.
			const own = await createObject(admin, 'task', { title: `Zelf ${RUN}`, status: 'open', project })
			made.push(['task', own])
			await admin.patch(`${OBJECTS}/task/${own}`, { data: { assignedTo: ADMIN_USER } })
			await subjects(admin)
			await new Promise((resolve) => setTimeout(resolve, 8_000))
			expect((await subjects(admin)).some((s) => s.includes(`Zelf ${RUN}`))).toBe(false)
		} finally {
			await bobApi?.dispose()
			await removeObjects(admin, made)
			await admin.delete(`/ocs/v2.php/cloud/users/${bob}`, { failOnStatusCode: false })
			await admin.dispose()
		}
	})
})
