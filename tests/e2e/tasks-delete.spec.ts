/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for deleting a task (openspec/specs/tasks/spec.md):
 *
 *   @e2e tasks::delete-a-task
 *
 * The admin deletes a task without logged time while a second project member
 * has the board open; a task with logged time is cancelled instead and keeps
 * its hours. Hours live on humaniq, so that half skips without it.
 */

import type { LoggedHours } from './logged-hours.ts'

import { expect, test } from '@playwright/test'
import { signedInPage } from './fresh-user.ts'
import { HUMANIQ_TIME_ENTRIES, humaniqEnabled, logHours, removeLoggedHours } from './logged-hours.ts'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = `td${Date.now().toString(36).slice(-6)}`
const MEMBER = `lid-${RUN}`
const PASSWORD = `Planninq-e2e-${RUN}!`

test.describe('Tasks: delete', () => {
	test.describe.configure({ timeout: 180_000 })

	test('a deleted task leaves the board, the backlog and the store; a task with hours is cancelled instead', async ({ page, browser }) => {
		// @e2e tasks::delete-a-task
		const api = await adminApi()
		const made: Array<[string, string]> = []
		const booked: LoggedHours[] = []
		try {
			expect((await api.post('/ocs/v2.php/cloud/users', { data: { userid: MEMBER, password: PASSWORD } })).ok()).toBe(true)
			const project = await createObject(api, 'project', { title: `Opruimen ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, MEMBER] })
			made.push(['project', project])
			const column = await createObject(api, 'column', { title: 'Te doen', order: 0, status: 'open', type: 'active', project })
			made.push(['column', column])
			const doomed = `Weg ermee ${RUN}`
			const plain = await createObject(api, 'task', { title: doomed, status: 'open', project, column, columnOrder: 0 })
			made.push(['task', plain])
			const keeper = `Blijft staan ${RUN}`
			const kept = await createObject(api, 'task', { title: keeper, status: 'open', project, column, columnOrder: 1 })
			made.push(['task', kept])

			// GIVEN the second member has the board open and sees both cards.
			const member = await signedInPage(browser, MEMBER, PASSWORD)
			await member.page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
			const memberCard = member.page.locator(`[data-testid="task-card"][data-title="${doomed}"]`)
			await expect(memberCard).toHaveCount(1, { timeout: 30_000 })

			// WHEN the admin deletes the task without logged time and confirms the dialog.
			await page.goto(new URL(`projects/${project}/tasks/${plain}`, PLANNINQ_ROOT).toString())
			await page.getByTestId('task-delete').first().click()
			const dialog = page.getByRole('dialog', { name: 'Delete task' })
			await expect(dialog).toContainText(`Delete "${doomed}"?`)
			await dialog.getByTestId('task-delete-confirm').click()

			// THEN it is gone from the store, from the admin's board and backlog...
			await expect(page).toHaveURL(new RegExp(`projects/${project}$`))
			expect((await api.get(`${OBJECTS}/task/${plain}`, { failOnStatusCode: false })).status()).toBe(404)
			await expect(page.locator(`[data-testid="task-card"][data-title="${keeper}"]`)).toHaveCount(1, { timeout: 30_000 })
			await expect(page.locator(`[data-testid="task-card"][data-title="${doomed}"]`)).toHaveCount(0)
			await page.goto(new URL(`projects/${project}/backlog`, PLANNINQ_ROOT).toString())
			await expect(page.locator('nav.project-backlog__breadcrumb')).toBeVisible({ timeout: 30_000 })
			await expect(page.locator(`[data-testid="backlog-row"][data-title="${doomed}"]`)).toHaveCount(0)

			// ...and from the member's board, on their next look.
			await member.page.reload()
			await expect(member.page.locator(`[data-testid="task-card"][data-title="${keeper}"]`)).toHaveCount(1, { timeout: 30_000 })
			await expect(memberCard).toHaveCount(0)
			await member.context.close()

			// A task WITH logged time is not deleted: the dialog offers Cancel task and the hours stay.
			test.skip(!(await humaniqEnabled(api)), 'humaniq is not enabled on this instance, so no task can carry logged time')
			booked.push(await logHours(api, { task: kept, project, user: ADMIN_USER, minutes: 90, date: '2026-10-05' }))
			await page.goto(new URL(`projects/${project}/tasks/${kept}`, PLANNINQ_ROOT).toString())
			await expect(page.locator('.task-detail__entry')).toHaveCount(1, { timeout: 30_000 })
			await page.getByTestId('task-delete').first().click()
			const timed = page.getByRole('dialog', { name: 'Delete task' })
			await expect(timed.getByTestId('task-delete-has-time')).toContainText('has logged time, so it cannot be deleted')
			await expect(timed.getByTestId('task-delete-confirm')).toHaveCount(0)
			await timed.getByTestId('task-delete-cancel-task').click()
			await expect.poll(async () => (await (await api.get(`${OBJECTS}/task/${kept}`)).json()).status, { timeout: 15_000 }).toBe('cancelled')
			const hours = await api.get(`${HUMANIQ_TIME_ENTRIES}/${booked[0].owner}`)
			expect(hours.ok()).toBe(true)
			expect(Number((await hours.json()).hours)).toBe(1.5)
		} finally {
			await removeLoggedHours(api, booked)
			await removeObjects(api, made.reverse())
			await api.delete(`/ocs/v2.php/cloud/users/${MEMBER}`, { failOnStatusCode: false })
			await api.dispose()
		}
	})
})
