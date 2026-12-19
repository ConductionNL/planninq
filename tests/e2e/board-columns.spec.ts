/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the board-columns capability (boards-configurable-columns):
 * the board runs on the project's own column objects.
 *
 *   @e2e board-columns::a-project-with-a-review-column
 *   @e2e board-columns::add-and-rename-a-column
 *   @e2e board-columns::remove-a-column-with-cards
 *   @e2e board-columns::drop-a-card-on-done
 *   @e2e board-columns::go-over-the-limit
 *   @e2e board-columns::reorder-with-the-keyboard
 *
 * The API-level scenarios (a member cannot change columns, a move through the
 * API is stamped, the admin changed the defaults, an upgraded board) carry a
 * reason-bearing `@e2e exclude` in the spec: PHPUnit covers each on the real
 * listener, service or repair step.
 *
 * The fixture seed (fixtures/seed.ts) creates one project owned by the admin,
 * with its four default columns and tasks placed in To do and In progress.
 */

import { expect, test } from '@playwright/test'
import { inputByTestId, openFixtureProjectBoard } from './nav.ts'

async function openBoard(page) {
	await openFixtureProjectBoard(page)
	const board = page.locator('[data-cy="kanban-board"]')
	await expect(board).toHaveCount(1)
	return board
}

/**
 * The column titles in board order. Only the column headers: a card title is
 * an h3 inside the column too, and the columns load after the board renders,
 * so callers poll this rather than read it once.
 *
 * @param board the kanban board locator
 */
async function columnTitles(board): Promise<string[]> {
	const titles = await board.locator('section.kanban-column h3.kanban-column__title').allTextContents()
	return titles.map((title) => title.trim())
}

function lane(board, title: string) {
	return board.locator(`section.kanban-column[data-column="${title}"]`)
}

test.describe('Board columns', () => {
	// @e2e board-columns::a-project-with-a-review-column
	test('the board shows the project\'s own columns in order', async ({ page }) => {
		const board = await openBoard(page)
		await expect.poll(async () => (await columnTitles(board)).slice(0, 4)).toEqual(['To do', 'In progress', 'Review', 'Done'])
	})

	// @e2e board-columns::add-and-rename-a-column
	// @e2e board-columns::remove-a-column-with-cards
	test('the owner adds, renames and removes a column', async ({ page }) => {
		const board = await openBoard(page)
		await page.getByTestId('add-column').click()
		await inputByTestId(page, 'column-name').fill('Waiting for applicant')
		await page.getByTestId('column-save').click()
		await expect(lane(board, 'Waiting for applicant')).toHaveCount(1)

		await lane(board, 'Waiting for applicant').getByTestId('column-actions').click()
		await page.getByRole('menuitem', { name: 'Edit column' }).click()
		await inputByTestId(page, 'column-name').fill('Waiting')
		await page.getByTestId('column-save').click()
		await expect.poll(async () => (await columnTitles(board)).at(-1)).toBe('Waiting')

		await lane(board, 'Waiting').getByTestId('column-actions').click()
		await page.getByRole('menuitem', { name: 'Remove column' }).click()
		await page.getByTestId('column-remove-confirm').click()
		await expect(lane(board, 'Waiting')).toHaveCount(0)
	})

	// @e2e board-columns::drop-a-card-on-done
	test('moving a card to Done finishes it, also after a reload', async ({ page }) => {
		const board = await openBoard(page)
		const card = lane(board, 'In progress').getByTestId('task-card').first()
		const title = await card.getAttribute('data-title')
		await card.getByRole('button', { name: 'Move task to another column' }).click()
		await page.getByRole('menuitem', { name: 'Done' }).click()
		await expect(lane(board, 'Done').locator(`[data-title="${title}"]`)).toHaveCount(1)

		await page.reload()
		const reloaded = await openBoard(page)
		const done = lane(reloaded, 'Done').locator(`[data-title="${title}"]`)
		await expect(done).toHaveCount(1)

		// Put the card back, so the due-date badge tests still find it in progress.
		await done.getByRole('button', { name: 'Move task to another column' }).click()
		await page.getByRole('menuitem', { name: 'In progress' }).click()
		await expect(lane(reloaded, 'In progress').locator(`[data-title="${title}"]`)).toHaveCount(1)
	})

	// @e2e board-columns::go-over-the-limit
	test('a lane over its WIP limit says so and still takes the card', async ({ page }) => {
		const board = await openBoard(page)
		const review = lane(board, 'Review')
		// Review has a WIP limit of 2 in the seed; fill it to three. The seed puts
		// two cards in To do and one in In progress, so take To do first and
		// then In progress: three movable cards always exist after seeding.
		const movedFrom: Record<string, string> = {}
		for (let i = 0; i < 3; i++) {
			let source = 'To do'
			let card = lane(board, source).getByTestId('task-card').first()
			if (await card.count() === 0) {
				source = 'In progress'
				card = lane(board, source).getByTestId('task-card').first()
			}
			if (await card.count() === 0) {
				break
			}
			movedFrom[(await card.getAttribute('data-title')) ?? ''] = source
			await card.getByRole('button', { name: 'Move task to another column' }).click()
			await page.getByRole('menuitem', { name: 'Review' }).click()
		}
		// After seeding a short lane is a regression, so assert instead of skipping.
		await expect(review.getByTestId('task-card')).toHaveCount(3)
		await expect(review.getByTestId('column-count')).toContainText('3 / 2')
		await expect(review.getByTestId('column-count')).toContainText('over limit')

		// Put each card back in the lane it came from for the other tests.
		while (await review.getByTestId('task-card').count() > 0) {
			const card = review.getByTestId('task-card').first()
			const target = movedFrom[(await card.getAttribute('data-title')) ?? ''] ?? 'To do'
			await card.getByRole('button', { name: 'Move task to another column' }).click()
			await page.getByRole('menuitem', { name: target }).click()
		}
	})

	// @e2e board-columns::reorder-with-the-keyboard
	test('Move up puts a card above its neighbour, also after a reload', async ({ page }) => {
		const board = await openBoard(page)
		const cards = lane(board, 'To do').getByTestId('task-card')
		// The seed puts two cards in To do; fewer is a regression, not an absence.
		expect(await cards.count()).toBeGreaterThanOrEqual(2)
		const second = await cards.nth(1).getAttribute('data-title')
		await cards.nth(1).getByRole('button', { name: 'Move task to another column' }).click()
		await page.getByRole('menuitem', { name: 'Move up' }).click()
		await expect(cards.first()).toHaveAttribute('data-title', second as string)

		await page.reload()
		const reloaded = await openBoard(page)
		await expect(lane(reloaded, 'To do').getByTestId('task-card').first()).toHaveAttribute('data-title', second as string)
	})
})
