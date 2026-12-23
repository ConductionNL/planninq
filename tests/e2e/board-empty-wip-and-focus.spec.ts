/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E (UI-only) coverage for the board fixes of #1565:
 *
 *   @e2e kanban-board::empty-board-no-columns-yet
 *   @e2e kanban-board::wip-limit-visual-warning
 *   @e2e platform-baseline::a-keyboard-user-moves-a-card
 *
 * Each test builds its own project and removes it again; what the server
 * stores is read back through the OpenRegister API.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = `bf${Date.now().toString(36).slice(-6)}`

let api: APIRequestContext
let made: Array<[string, string]> = []

test.beforeEach(async () => {
	api = await adminApi()
	made = []
})

test.afterEach(async () => {
	await removeObjects(api, made)
	await api.dispose()
})

/** Make an object of this test and remember it for clean-up. */
async function make(schema: string, data: Record<string, unknown>): Promise<string> {
	const id = await createObject(api, schema, data)
	made.push([schema, id])
	return id
}

/** A project with To do, In progress (WIP 3) and Done. */
async function boardProject(): Promise<{ id: string, columns: Record<string, string> }> {
	const id = await make('project', { title: `Bord ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
	const columns: Record<string, string> = {}
	for (const [order, [title, status, type, wipLimit]] of ([['To do', 'open', 'active', null], ['In progress', 'in_progress', 'active', 3], ['Done', 'done', 'done', null]] as const).entries()) {
		columns[title] = await make('column', { title, order, status, type, wipLimit, project: id })
	}
	return { id, columns }
}

/** Open a board once `cards` cards are drawn. */
async function openBoard(page: Page, id: string, cards: number): Promise<Locator> {
	await page.goto(new URL(`projects/${id}`, PLANNINQ_ROOT).toString())
	const kanban = page.locator('[data-cy="kanban-board"]')
	await expect(kanban.getByTestId('task-card')).toHaveCount(cards, { timeout: 30_000 })
	return kanban
}

const lane = (scope: Locator, title: string): Locator => scope.locator(`section.kanban-column[data-column="${title}"]`)

test.describe('Board: no columns, the WIP limit and keyboard focus', () => {
	test('a project without columns says No columns yet and offers its owner the first column', async ({ page }) => {
		// @e2e kanban-board::empty-board-no-columns-yet
		const id = await make('project', { title: `Leeg ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
		await page.goto(new URL(`projects/${id}`, PLANNINQ_ROOT).toString())
		const empty = page.getByTestId('board-no-columns')
		await expect(empty).toBeVisible({ timeout: 30_000 })
		await expect(empty).toContainText('No columns yet')
		await expect(page.locator('section.kanban-column')).toHaveCount(0)
		const add = page.getByTestId('add-first-column')
		await expect(add).toBeVisible()
		await expect(add).toHaveText(/Add column/)
		await add.click()
		await expect(page.getByRole('dialog').first()).toBeVisible()
	})

	test('a fourth card dragged into a WIP-3 lane turns its header over the limit with the tooltip, and is placed', async ({ page }) => {
		// @e2e kanban-board::wip-limit-visual-warning
		const b = await boardProject()
		for (const n of [1, 2, 3]) {
			await make('task', { title: `Bezig ${n} ${RUN}`, status: 'in_progress', project: b.id, column: b.columns['In progress'], columnOrder: n })
		}
		const fourth = `Vierde ${RUN}`
		const id = await make('task', { title: fourth, status: 'open', project: b.id, column: b.columns['To do'], columnOrder: 0 })
		const kanban = await openBoard(page, b.id, 4)
		const busy = lane(kanban, 'In progress')
		const header = busy.locator('header.kanban-column__header')
		await expect(header).not.toHaveClass(/kanban-column__header--over/)
		await expect(header).not.toHaveAttribute('title', /.+/)

		await kanban.locator(`[data-testid="task-card"][data-title="${fourth}"]`).dragTo(busy.locator('.kanban-column__body'))
		await expect(busy.locator(`[data-testid="task-card"][data-title="${fourth}"]`)).toHaveCount(1)
		await expect(header).toHaveClass(/kanban-column__header--over/)
		await expect(header).toHaveAttribute('title', 'WIP limit (3) exceeded')
		await expect.poll(async () => (await (await api.get(`${OBJECTS}/task/${id}`)).json()).column).toBe(b.columns['In progress'])
	})

	test('Tab reaches the card, Move to… puts it in Done as a drag would, and focus comes back to the card', async ({ page }) => {
		// @e2e platform-baseline::a-keyboard-user-moves-a-card
		const b = await boardProject()
		const title = `Toetsenbord ${RUN}`
		const id = await make('task', { title, status: 'open', project: b.id, column: b.columns['To do'], columnOrder: 0 })
		const kanban = await openBoard(page, b.id, 1)
		const card = kanban.locator(`[data-testid="task-card"][data-title="${title}"]`)

		// From the card's own control, Tab reaches its Move to… control.
		await card.getByRole('button', { name: title, exact: true }).focus()
		const move = card.getByRole('button', { name: 'Move task to another column' })
		for (let i = 0; i < 6; i++) {
			if (await move.evaluate((el) => el === document.activeElement || el.contains(document.activeElement))) {
				break
			}
			await page.keyboard.press('Tab')
		}
		await expect(move).toBeFocused()
		await page.keyboard.press('Enter')
		const done = page.getByRole('menuitem', { name: 'Done', exact: true })
		await done.focus()
		await page.keyboard.press('Enter')

		await expect(lane(kanban, 'Done').locator(`[data-testid="task-card"][data-title="${title}"]`)).toHaveCount(1)
		await expect.poll(async () => (await (await api.get(`${OBJECTS}/task/${id}`)).json()).column).toBe(b.columns.Done)
		await expect.poll(() => page.evaluate((t) => {
			const el = document.activeElement
			return el !== null && el.closest(`[data-testid="task-card"][data-title="${t}"]`) !== null
		}, title)).toBe(true)
	})
})
