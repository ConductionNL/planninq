/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for working on a task together in its sidebar
 * (openspec/specs/task-collaboration): a comment on the Comments tab, and the
 * task's audit trail on the Activity tab.
 *
 *   @e2e task-collaboration::field-change-appears-in-the-audit-trail
 *   @e2e task-collaboration::audit-trail-is-read-only
 *
 * The comment part checks that a note is stored and listed with its author; it
 * carries no anchor for add-a-comment-to-a-task, whose relative timestamp the
 * tab does not draw (it shows the full date).
 *
 * Runs as the admin, on a project and task the spec makes and removes again.
 */

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)

test.describe('Task collaboration in the sidebar', () => {
	test.describe.configure({ timeout: 180_000 })

	test('a comment is stored and shown with its author, and a status change shows in the read-only audit trail', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const project = await createObject(api, 'project', { title: `Together ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER], startDate: '2026-01-01', endDate: '2027-12-31' })
			made.push(['project', project])
			const task = await createObject(api, 'task', { title: `Shared task ${RUN}`, status: 'open', project, assignedTo: ADMIN_USER })
			made.push(['task', task])

			// The status goes from open to in_progress.
			const current = await (await api.get(`${OBJECTS}/task/${task}`)).json()
			const res = await api.put(`${OBJECTS}/task/${task}`, { data: { ...current, status: 'in_progress' } })
			expect(res.ok(), `status change: ${res.status()}`).toBe(true)

			await page.goto(new URL(`projects/${project}/tasks/${task}`, PLANNINQ_ROOT).toString())
			const sidebar = page.getByTestId('cn-object-sidebar')
			await expect(sidebar).toBeVisible({ timeout: 30_000 })

			// Comments: write one and submit it.
			const text = `Waiting on the API contract ${RUN}`
			await sidebar.getByRole('tab', { name: 'Comments' }).click()
			const notes = page.getByTestId('cn-object-sidebar-tab-notes')
			const box = notes.getByRole('textbox', { name: 'Note' })
			await box.click()
			await page.keyboard.type(text)
			await expect(box).toContainText(text)
			await notes.getByRole('button', { name: 'Add note' }).click()
			const row = notes.locator('li').filter({ hasText: text }).first()
			await expect(row).toBeVisible({ timeout: 30_000 })
			await expect(row).toContainText(ADMIN_USER)
			// Stored through OpenRegister's notes API: it is there after a reload.
			const stored = await (await api.get(`${OBJECTS}/task/${task}/notes`)).json()
			expect(JSON.stringify(stored)).toContain(text)
			await page.reload()
			await page.getByTestId('cn-object-sidebar').getByRole('tab', { name: 'Comments' }).click()
			await expect(page.getByTestId('cn-object-sidebar-tab-notes').locator('li').filter({ hasText: text }).first()).toBeVisible({ timeout: 30_000 })

			// Activity: the update entry names the user and the status change.
			await page.getByTestId('cn-object-sidebar').getByRole('tab', { name: 'Activity' }).click()
			const trail = page.getByTestId('cn-object-sidebar-tab-audit-trail')
			const entries = trail.locator('.cn-audit-entry')
			await expect(entries.first()).toBeVisible({ timeout: 30_000 })
			const count = await entries.count()
			let found = false
			for (let i = 0; i < count && !found; i++) {
				const entry = entries.nth(i)
				await entry.locator('.list-item, [role="listitem"], a, li').first().click()
				const change = entry.locator('.cn-audit-details__change').filter({ has: page.locator('.cn-audit-details__field', { hasText: /^status$/ }) })
				if (await change.count() > 0) {
					await expect(change.locator('.cn-audit-details__old')).toHaveText('open')
					await expect(change.locator('.cn-audit-details__arrow')).toHaveText('→')
					await expect(change.locator('.cn-audit-details__new')).toHaveText('in_progress')
					await expect(entry.locator('.cn-audit-details')).toContainText(ADMIN_USER)
					await expect(entry.locator('.cn-audit-details')).toContainText(/\d{4}/)
					found = true
				}
			}
			expect(found, 'an audit entry with status: open → in_progress').toBe(true)

			// Read-only: no entry offers an edit or a delete.
			await expect(trail.getByRole('button', { name: /edit|delete|remove/i })).toHaveCount(0)
			await expect(trail.getByRole('menuitem', { name: /edit|delete|remove/i })).toHaveCount(0)
			await expect(trail.locator('[contenteditable="true"], textarea, input[type="text"]:not(.cn-audit-filters__date)')).toHaveCount(0)
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})
})
