/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the tasks capability: a backlog task is assigned to a
 * kanban column.
 *
 *   @e2e tasks::assign-task-to-column
 *   @e2e kanban-board::drag-task-from-backlog-to-board
 *
 * The task's column is stored, not only drawn: a second, independent browser
 * session (a fresh context that loads the board from the server) finds the
 * card in that column, and the backlog no longer lists it.
 *
 * Backlog rows are not draggable in the UI; the move goes through the row's
 * "Task actions" menu, which writes the same `column` reference.
 */

import { expect, test } from '@playwright/test'
import { inputByTestId, openFixtureProjectBoard } from './nav.ts'

test.describe('Assign task to column', () => {
	// @e2e tasks::assign-task-to-column
	test('a backlog task moved to Review is stored there for every board view', async ({ page, browser }) => {
		const title = `Assign me ${Date.now()}`
		const projectId = await openFixtureProjectBoard(page)
		await page.getByTestId('project-tab-backlog').click()
		await inputByTestId(page, 'backlog-new-task').fill(title)
		await page.getByTestId('backlog-add').click()
		const row = page.locator(`[data-testid="backlog-row"][data-title="${title}"]`)
		await expect(row).toHaveCount(1)

		await row.getByRole('button', { name: 'Task actions' }).click()
		await page.getByRole('menuitem', { name: 'Review' }).click()
		await expect(row).toHaveCount(0)

		// A second session loads the board from the server.
		const other = await browser.newContext({ storageState: 'tests/e2e/.auth/admin.json' })
		try {
			const view = await other.newPage()
			await openFixtureProjectBoard(view)
			const inReview = view
				.locator('section.kanban-column[data-column="Review"]')
				.locator(`[data-testid="task-card"][data-title="${title}"]`)
			await expect(inReview).toHaveCount(1)
			await expect(view.locator(`[data-testid="task-card"][data-title="${title}"]`)).toHaveCount(1)
		} finally {
			await other.close()
		}

		// Put the task back so the other specs see the seed unchanged.
		await page.goBack()
		const card = page
			.locator('section.kanban-column[data-column="Review"]')
			.locator(`[data-testid="task-card"][data-title="${title}"]`)
		await card.getByRole('button', { name: 'Move task to another column' }).click()
		await page.getByRole('menuitem', { name: 'Move to backlog' }).click()
		await expect(page.locator(`[data-testid="task-card"][data-title="${title}"]`)).toHaveCount(0)
		expect(projectId).toBeTruthy()
	})
})
