/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E (UI-only) coverage for the task basics (openspec/specs/tasks/spec.md):
 *
 *   @e2e tasks::create-a-task
 *   @e2e tasks::mark-task-as-done
 *   @e2e tasks::wip-limit-exceeded
 *   @e2e tasks::task-priority-filter-on-board
 *   @e2e tasks::search-tasks-by-title
 *
 * Each test builds its own project (the admin and a colleague as members),
 * so nothing depends on the shared fixture, and removes it again. What the
 * server stores is read back through the OpenRegister API.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { inputByTestId, PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, createUser, OBJECTS, removeObjects, removeUser } from './portfolio-api.ts'

const RUN = `tc${Date.now().toString(36).slice(-6)}`
const COLLEAGUE = `taken-${RUN}`

let api: APIRequestContext
let made: Array<[string, string]> = []
let project: string
let columns: Record<string, string>

test.beforeEach(async () => {
	api = await adminApi()
	made = []
	await createUser(api, COLLEAGUE)
	project = await createObject(api, 'project', { title: `Taken ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, COLLEAGUE] })
	made.push(['project', project])
	columns = {}
	for (const [order, [title, status, type, wipLimit]] of ([['To do', 'open', 'active', null], ['In progress', 'in_progress', 'active', 3], ['Done', 'done', 'done', null]] as const).entries()) {
		const column = await createObject(api, 'column', { title, order, status, type, wipLimit, project })
		made.push(['column', column])
		columns[title] = column
	}
})

test.afterEach(async () => {
	await removeObjects(api, made)
	await removeUser(api, COLLEAGUE)
	await api.dispose()
})

/** A task of the project, removed afterwards. */
async function task(title: string, extra: Record<string, unknown> = {}): Promise<string> {
	const id = await createObject(api, 'task', { title, status: 'open', project, ...extra })
	made.push(['task', id])
	return id
}

/** A stored task. */
async function stored(id: string): Promise<Record<string, any>> {
	return (await api.get(`${OBJECTS}/task/${id}`)).json()
}

/** Open the board once `cards` cards are drawn. */
async function openBoard(page: Page, cards: number): Promise<Locator> {
	await page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
	const board = page.locator('[data-cy="kanban-board"]')
	await expect(board.getByTestId('task-card')).toHaveCount(cards, { timeout: 30_000 })
	return board
}

const lane = (scope: Locator | Page, title: string): Locator => scope.locator(`section.kanban-column[data-column="${title}"]`)
const card = (scope: Locator | Page, title: string): Locator => scope.locator(`[data-testid="task-card"][data-title="${title}"]`)

test.describe('Tasks on the board and in the backlog', () => {
	test('a task made in the backlog is stored open, normal, without a column, and stays off the board', async ({ page }) => {
		// @e2e tasks::create-a-task
		await page.goto(new URL(`projects/${project}/backlog`, PLANNINQ_ROOT).toString())
		const title = `Vergunning nalopen ${RUN}`
		const created = page.waitForResponse((r) => r.request().method() === 'POST' && /\/planninq\/task(?:\?|$)/.test(r.url()))
		await inputByTestId(page, 'backlog-new-task').fill(title)
		await page.getByTestId('backlog-add').click()
		const body = await (await created).json()
		const id = String(body.id ?? body['@self']?.id)
		made.push(['task', id])

		await expect(page.locator(`[data-testid="backlog-row"][data-title="${title}"]`)).toHaveCount(1)
		const saved = await stored(id)
		expect(saved.status).toBe('open')
		expect(saved.priority).toBe('normal')
		expect(saved.column ?? null).toBeNull()

		const board = await openBoard(page, 0)
		await expect(card(board, title)).toHaveCount(0)
	})

	test('moving an in-progress task to the done column finishes it and stamps completedAt', async ({ page }) => {
		// @e2e tasks::mark-task-as-done
		const title = `Afronden ${RUN}`
		const id = await task(title, { status: 'in_progress', column: columns['In progress'], columnOrder: 0 })
		const started = Date.now()
		const board = await openBoard(page, 1)
		await card(board, title).getByRole('button', { name: 'Move task to another column' }).click()
		await page.getByRole('menuitem', { name: 'Done', exact: true }).click()
		await expect(card(lane(board, 'Done'), title)).toHaveCount(1)

		await expect.poll(async () => (await stored(id)).status, { timeout: 15_000 }).toBe('done')
		const completedAt = Date.parse(String((await stored(id)).completedAt))
		expect(Number.isNaN(completedAt)).toBe(false)
		expect(completedAt).toBeGreaterThanOrEqual(started - 120_000)
		expect(completedAt).toBeLessThanOrEqual(Date.now() + 120_000)
	})

	test('dragging a fourth task into a column with WIP limit 3 warns and still places it', async ({ page }) => {
		// @e2e tasks::wip-limit-exceeded
		for (const n of [1, 2, 3]) {
			await task(`Bezig ${n} ${RUN}`, { status: 'in_progress', column: columns['In progress'], columnOrder: n })
		}
		const fourth = `Nog een ${RUN}`
		const id = await task(fourth, { column: columns['To do'], columnOrder: 0 })
		const board = await openBoard(page, 4)
		const busy = lane(board, 'In progress')
		await expect(busy.getByTestId('column-count')).toHaveText(/^\s*3 \/ 3\s*$/)
		await expect(busy.locator('.kanban-column__header--over')).toHaveCount(0)

		await card(board, fourth).dragTo(busy.locator('.kanban-column__body'))
		await expect(card(busy, fourth)).toHaveCount(1)
		await expect(busy.locator('.kanban-column__header--over')).toHaveCount(1)
		await expect(busy.getByTestId('column-count')).toContainText('4 / 3')
		await expect(busy.getByTestId('column-count')).toContainText('over limit')
		await expect.poll(async () => (await stored(id)).column).toBe(columns['In progress'])
	})

	test('the urgent filter leaves only urgent tasks on the board', async ({ page }) => {
		// @e2e tasks::task-priority-filter-on-board
		await task(`Spoed A ${RUN}`, { priority: 'urgent', column: columns['To do'], columnOrder: 0 })
		await task(`Spoed B ${RUN}`, { priority: 'urgent', column: columns['In progress'], columnOrder: 0, status: 'in_progress' })
		await task(`Gewoon ${RUN}`, { priority: 'normal', column: columns['To do'], columnOrder: 1 })
		const board = await openBoard(page, 3)
		await page.getByTestId('filter-priority').click()
		await page.getByRole('option').filter({ hasText: 'Urgent' }).click()
		await page.keyboard.press('Escape')
		await expect(board.getByTestId('task-card')).toHaveCount(2)
		await expect(card(board, `Gewoon ${RUN}`)).toHaveCount(0)
		await expect(card(board, `Spoed A ${RUN}`)).toHaveCount(1)
		await expect(card(board, `Spoed B ${RUN}`)).toHaveCount(1)
	})

	test('the board search matches title and description, ignores case, and needs no reload', async ({ page }) => {
		// @e2e tasks::search-tasks-by-title
		await task(`Raadsbesluit ${RUN}`, { column: columns['To do'], columnOrder: 0 })
		await task(`Brief ${RUN}`, { description: 'Over het RAADSBESLUIT van maart', column: columns['To do'], columnOrder: 1 })
		await task(`Iets anders ${RUN}`, { column: columns['To do'], columnOrder: 2 })
		const board = await openBoard(page, 3)
		await page.evaluate(() => {
			(window as any).__plSamePage = true
		})
		const search = inputByTestId(page, 'board-search')
		await search.fill('raadsbesluit')
		await expect(board.getByTestId('task-card')).toHaveCount(2)
		await expect(card(board, `Raadsbesluit ${RUN}`)).toHaveCount(1)
		await expect(card(board, `Brief ${RUN}`)).toHaveCount(1)
		await expect(card(board, `Iets anders ${RUN}`)).toHaveCount(0)
		expect(await page.evaluate(() => (window as any).__plSamePage === true)).toBe(true)
	})
})
