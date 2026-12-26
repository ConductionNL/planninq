/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the board-columns capability: a new project's board follows
 * the admin's default columns, and the last of them is the done column.
 *
 *   @e2e board-columns::the-admin-changed-the-defaults
 *
 * The admin setting is stored through the settings endpoint (the editor itself
 * is covered by admin-user-settings.spec.ts); the project is created in the UI.
 * The previous setting is put back afterwards.
 */

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { adminApi, OBJECTS, removeObjects } from './portfolio-api.ts'

const SETTINGS = '/index.php/apps/planninq/api/settings'

test.describe('Board columns from the admin defaults', () => {
	// @e2e board-columns::the-admin-changed-the-defaults
	test('defaults Intake, Work, Closed give the new project that board, with Closed as done', async ({ page }) => {
		test.setTimeout(120_000)
		const api = await adminApi()
		const body = await (await api.get(SETTINGS)).json()
		const previous = String(body?.default_columns ?? body?.settings?.default_columns ?? '')
		const made: Array<[string, string]> = []
		const run = Date.now()
		try {
			expect((await api.post(SETTINGS, { data: { default_columns: JSON.stringify(['Intake', 'Work', 'Closed']) } })).ok()).toBe(true)

			await page.goto(new URL('projects', PLANNINQ_ROOT).toString())
			await page.getByRole('button', { name: 'New project' }).click()
			const dialog = page.getByRole('dialog', { name: 'New project' })
			await dialog.getByRole('textbox', { name: 'Project title' }).fill(`Defaults ${run}`)
			await dialog.getByRole('button', { name: 'Create project' }).click()
			await expect(page).toHaveURL(/\/projects\/[0-9a-f-]{36}/, { timeout: 30_000 })
			const id = /\/projects\/([0-9a-f-]{36})/.exec(page.url())?.[1] as string
			made.push(['project', id])

			// The board shows exactly the three columns, in order.
			const board = page.locator('[data-cy="kanban-board"]')
			await expect(board).toHaveCount(1)
			await expect.poll(async () => (await board.locator('section.kanban-column h3.kanban-column__title').allTextContents()).map((t) => t.trim()))
				.toEqual(['Intake', 'Work', 'Closed'])

			// Closed is the done column; the others are not.
			const columns = (await (await api.get(`${OBJECTS}/column?project=${id}&_limit=50`)).json())?.results ?? []
			for (const column of columns) {
				made.push(['column', column.id ?? column['@self']?.id])
			}
			const typeOf = (title: string) => columns.find((c: { title?: string }) => c.title === title)?.type
			expect(typeOf('Closed')).toBe('done')
			expect(typeOf('Intake')).not.toBe('done')
			expect(typeOf('Work')).not.toBe('done')
		} finally {
			await api.post(SETTINGS, { data: { default_columns: previous } })
			await removeObjects(api, made)
			await api.dispose()
		}
	})
})
