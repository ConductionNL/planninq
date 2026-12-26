/*!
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
 * The WIP-limit test builds its own project with a limited Review column.
 */

import { expect, test } from '@playwright/test'
import { inputByTestId, openFixtureProjectBoard, PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)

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
	//
	// Its own project, so the limit and the cards do not depend on the fixture
	// board: the seed only fills missing columns, and a fresh install's default
	// Review column carries no WIP limit.
	test('a lane over its WIP limit says so and still takes the card', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const project = await createObject(api, 'project', { title: `WIP ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
			made.push(['project', project])
			const todo = await createObject(api, 'column', { title: 'To do', project, order: 0, type: 'active', status: 'open' })
			made.push(['column', todo])
			made.push(['column', await createObject(api, 'column', { title: 'Review', project, order: 1, wipLimit: 2, type: 'active', status: 'in_progress' })])
			for (let i = 0; i < 3; i++) {
				made.push(['task', await createObject(api, 'task', { title: `WIP card ${i} ${RUN}`, project, column: todo, columnOrder: i, status: 'open' })])
			}

			await page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
			const board = page.locator('[data-cy="kanban-board"]')
			const todoCards = lane(board, 'To do').getByTestId('task-card')
			const review = lane(board, 'Review')
			await expect(todoCards).toHaveCount(3, { timeout: 30_000 })
			for (let i = 0; i < 3; i++) {
				await todoCards.first().getByRole('button', { name: 'Move task to another column' }).click()
				await page.getByRole('menuitem', { name: 'Review' }).click()
				await expect(review.getByTestId('task-card')).toHaveCount(i + 1)
			}
			await expect(review.getByTestId('column-count')).toContainText('3 / 2')
			await expect(review.getByTestId('column-count')).toContainText('over limit')
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})

	// @e2e board-columns::reorder-with-the-keyboard
	test('Move up puts a card above its neighbour, also after a reload', async ({ page }) => {
		const board = await openBoard(page)
		const cards = lane(board, 'To do').getByTestId('task-card')
		// The seed puts two cards in To do; fewer is a regression, not an absence.
		await expect(cards.nth(1)).toBeVisible()
		const second = await cards.nth(1).getAttribute('data-title')
		await cards.nth(1).getByRole('button', { name: 'Move task to another column' }).click()
		await page.getByRole('menuitem', { name: 'Move up' }).click()
		await expect(cards.first()).toHaveAttribute('data-title', second as string)

		await page.reload()
		const reloaded = await openBoard(page)
		await expect(lane(reloaded, 'To do').getByTestId('task-card').first()).toHaveAttribute('data-title', second as string)
	})
})
