/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for adding a comment to a task.
 *
 *   @e2e task-collaboration::add-a-comment-to-a-task
 *
 * A member writes a comment on the Comments tab and submits it. It is stored
 * through OpenRegister's notes API (read back from the endpoint) and appears in
 * the tab with the author's name and the time it was written.
 */

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

test.describe('Task comments', () => {
	test.describe.configure({ timeout: 120_000 })

	// @e2e task-collaboration::add-a-comment-to-a-task
	test('a submitted comment is stored as a note and listed with its author and time', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const project = await createObject(api, 'project', { title: `Comments ${Date.now()}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
			made.push(['project', project])
			const task = await createObject(api, 'task', { title: 'Needs a comment', status: 'open', project })
			made.push(['task', task])

			await page.goto(new URL(`projects/${project}/tasks/${task}`, PLANNINQ_ROOT).toString())
			await page.getByRole('tab', { name: /Comments/i }).click()
			const panel = page.getByRole('tabpanel', { name: /Comments/i })
			const body = `Waiting on the API contract ${Date.now()}`
			await panel.getByRole('textbox').first().fill(body)
			await panel.getByRole('button', { name: /^Add note$/i }).click()

			const note = panel
				.getByRole('list', { name: /^Note by .* and its replies$/i })
				.getByRole('listitem')
				.filter({ hasText: body })
			await expect(note).toHaveCount(1)
			// The author's name and a date and time, in the same list item.
			await expect(note).toContainText(ADMIN_USER, { ignoreCase: true })
			await expect(note).toContainText(/\d{1,2}[:.]\d{2}/)

			// Stored through the notes API, not only drawn.
			const stored = await (await api.get(`${OBJECTS}/task/${task}/notes`)).json()
			const messages = JSON.stringify(stored)
			expect(messages).toContain(body)
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})
})
