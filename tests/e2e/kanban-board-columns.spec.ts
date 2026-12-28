/*!
 * SPDX-FileCopyrightText: 2026 Planninq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E (UI-only) coverage for the column scenarios of the kanban-board spec
 * (openspec/specs/kanban-board/spec.md, gate-19 e2e-coverage):
 *
 *   @e2e kanban-board::column-management
 *   @e2e kanban-board::delete-column-with-tasks
 *
 * Column management: the owner adds a column with a title and a WIP limit and
 * it is appended to the board with that limit shown. Delete column with tasks:
 * removing a column that holds cards asks where the cards go; the column stays
 * until the owner confirms, and "Backlog" clears the cards' column.
 */

import { expect, test } from '@playwright/test'
import { inputByTestId, openFixtureProjectBoard } from './nav.ts'

async function openBoard(page) {
	await openFixtureProjectBoard(page)
	const board = page.locator('[data-cy="kanban-board"]')
	await expect(board).toHaveCount(1)
	return board
}

function lane(board, title: string) {
	return board.locator(`section.kanban-column[data-column="${title}"]`)
}

async function addColumn(page, board, title: string, wipLimit?: string) {
	await page.getByTestId('add-column').click()
	await inputByTestId(page, 'column-name').fill(title)
	if (wipLimit !== undefined) {
		await inputByTestId(page, 'column-wip-limit').fill(wipLimit)
	}
	await page.getByTestId('column-save').click()
	await expect(lane(board, title)).toHaveCount(1)
}

async function removeColumn(page, board, title: string) {
	await lane(board, title).getByTestId('column-actions').click()
	await page.getByRole('menuitem', { name: 'Remove column' }).click()
}

test.describe('Kanban board — column management', () => {
	// @e2e kanban-board::column-management
	test('a new column with a WIP limit is appended to the board and shows its limit', async ({ page }) => {
		const board = await openBoard(page)
		const title = `Triage ${Date.now()}`
		const before = await board.locator('section.kanban-column h3.kanban-column__title').count()

		await addColumn(page, board, title, '2')

		const titles = (await board.locator('section.kanban-column h3.kanban-column__title').allTextContents()).map((s) => s.trim())
		expect(titles).toHaveLength(before + 1)
		expect(titles.at(-1)).toBe(title)
		await expect(lane(board, title).getByTestId('column-count')).toContainText('0 / 2')

		// Persisted: it is still there, with its limit, after a reload.
		await page.reload()
		const reloaded = await openBoard(page)
		await expect(lane(reloaded, title)).toHaveCount(1)
		await expect(lane(reloaded, title).getByTestId('column-count')).toContainText('0 / 2')

		// Clean up so the other specs see the seeded columns.
		await removeColumn(page, reloaded, title)
		await page.getByTestId('column-remove-confirm').click()
		await expect(lane(reloaded, title)).toHaveCount(0)
	})
})

test.describe('Kanban board — delete a column with tasks', () => {
	// @e2e kanban-board::delete-column-with-tasks
	test('removing a column that holds a card asks where it goes, and Backlog takes it', async ({ page }) => {
		const board = await openBoard(page)
		const title = `Holding ${Date.now()}`
		await addColumn(page, board, title)

		// Put the card in progress into the new column (the seed leaves To do empty).
		const card = lane(board, 'In progress').getByTestId('task-card').first()
		const taskTitle = await card.getAttribute('data-title')
		await card.getByRole('button', { name: 'Move task to another column' }).click()
		await page.getByRole('menuitem', { name: title }).click()
		await expect(lane(board, title).locator(`[data-title="${taskTitle}"]`)).toHaveCount(1)

		// The dialog asks for a destination before anything is deleted.
		await removeColumn(page, board, title)
		const target = page.getByTestId('column-remove-target')
		await expect(target).toBeVisible()
		await expect(lane(board, title)).toHaveCount(1)

		// Pick the backlog and confirm.
		await target.click()
		await page.getByRole('option', { name: 'Backlog' }).click()
		await page.getByTestId('column-remove-confirm').click()
		await expect(lane(board, title)).toHaveCount(0)

		// The card left the board: no lane holds it any more, and the backlog does.
		await expect(board.locator(`[data-title="${taskTitle}"]`)).toHaveCount(0)
		await page.getByTestId('project-tab-backlog').click()
		await expect(page.locator(`[data-testid="backlog-row"][data-title="${taskTitle}"]`)).toHaveCount(1)

		// Put the card back on the board for the other specs.
		await page.locator(`[data-testid="backlog-row"][data-title="${taskTitle}"]`).getByRole('button', { name: 'Task actions' }).click()
		await page.getByRole('menuitem', { name: 'In progress' }).click()
		await expect(page.locator(`[data-testid="backlog-row"][data-title="${taskTitle}"]`)).toHaveCount(0)
	})
})
