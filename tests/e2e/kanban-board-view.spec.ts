/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E (UI-only) coverage for the kanban board itself
 * (openspec/specs/kanban-board/spec.md, Kanban Board View and View Toggle):
 *
 *   @e2e kanban-board::display-board
 *   @e2e kanban-board::mouse-user-opens-a-tasks-detail-view
 *   @e2e kanban-board::keyboard-user-opens-a-tasks-detail-view
 *   @e2e kanban-board::keyboard-user-moves-a-task-between-columns
 *   @e2e kanban-board::drag-and-drop-task-to-column
 *   @e2e kanban-board::drag-and-drop-still-works-unchanged
 *   @e2e kanban-board::empty-board-no-tasks-yet
 *   @e2e kanban-board::switch-to-list-view
 *   @e2e kanban-board::update-task-from-list-view
 *   @e2e kanban-board::switching-views-keeps-the-active-filter
 *
 * Each test builds its own project: three columns in a set order (the middle
 * one with a WIP limit of 3), a label, the admin and a colleague as members,
 * and two tasks in the first column (the admin's, urgent, labelled, due
 * yesterday; the colleague's, normal). Nothing depends on the shared fixture.
 * A refused write is simulated by answering the task update with HTTP 500 in
 * the browser, so the rollback path runs without breaking the server.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, createUser, removeObjects, removeUser } from './portfolio-api.ts'

const COLLEAGUE = 'kanban-view-colleague'

let api: APIRequestContext
let made: Array<[string, string]> = []
let board: {
	id: string
	columns: string[]
	mine: { id: string, title: string }
	theirs: { id: string, title: string }
	label: string
}

/** Yesterday as YYYY-MM-DD: an overdue due date, so the card shows its due badge. */
function yesterday(): string {
	const d = new Date()
	d.setDate(d.getDate() - 1)
	const pad = (n: number) => String(n).padStart(2, '0')
	return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}

test.beforeEach(async () => {
	api = await adminApi()
	made = []
	await createUser(api, COLLEAGUE)
	const run = Date.now()
	const id = await createObject(api, 'project', { title: `Kanban ${run}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, COLLEAGUE] })
	made.push(['project', id])
	const titles = ['Te doen', 'Mee bezig', 'Klaar']
	const columnIds: string[] = []
	for (const [order, title] of titles.entries()) {
		const column = await createObject(api, 'column', {
			title,
			order,
			wipLimit: order === 1 ? 3 : null,
			type: order === 2 ? 'done' : 'active',
			status: order === 2 ? 'done' : 'open',
			project: id,
		})
		made.push(['column', column])
		columnIds.push(column)
	}
	const labelTitle = `Spoed ${run}`
	const label = await createObject(api, 'label', { title: labelTitle, color: '#B00020' })
	made.push(['label', label])
	const mineTitle = `Begroting controleren ${run}`
	const mine = await createObject(api, 'task', {
		title: mineTitle,
		status: 'open',
		priority: 'urgent',
		project: id,
		column: columnIds[0],
		columnOrder: 0,
		assignedTo: ADMIN_USER,
		dueDate: yesterday(),
		labels: [label],
	})
	made.push(['task', mine])
	const theirsTitle = `Notulen uitwerken ${run}`
	const theirs = await createObject(api, 'task', {
		title: theirsTitle,
		status: 'open',
		priority: 'normal',
		project: id,
		column: columnIds[0],
		columnOrder: 1,
		assignedTo: COLLEAGUE,
	})
	made.push(['task', theirs])
	board = { id, columns: titles, mine: { id: mine, title: mineTitle }, theirs: { id: theirs, title: theirsTitle }, label: labelTitle }
})

test.afterEach(async () => {
	await removeObjects(api, made)
	await removeUser(api, COLLEAGUE)
	await api.dispose()
})

/**
 * Open the test project's kanban board once both cards are drawn.
 *
 * @param page the Playwright page
 * @return the board
 */
async function openBoard(page: Page): Promise<Locator> {
	await page.goto(new URL(`projects/${board.id}`, PLANNINQ_ROOT).toString())
	const kanban = page.locator('[data-cy="kanban-board"]')
	await expect(kanban.getByTestId('task-card')).toHaveCount(2)
	return kanban
}

const lane = (scope: Locator | Page, title: string): Locator => scope.locator(`section.kanban-column[data-column="${title}"]`)
const card = (scope: Locator | Page, title: string): Locator => scope.locator(`[data-testid="task-card"][data-title="${title}"]`)

/**
 * Whether a request writes a task: a board move goes through the lane order
 * endpoint (`/api/projects/{id}/tasks/order`), other edits through the object API.
 */
function isTaskWrite(method: string, url: string): boolean {
	return ['PUT', 'PATCH', 'POST'].includes(method) && (/\/api\/projects\/[^/]+\/tasks\/order/.test(url) || /\/api\/objects\/planninq\/task\//.test(url))
}

/**
 * Answer every task write with HTTP 500 until the returned function is called.
 *
 * @param page the Playwright page
 * @return how many writes were refused, and a function that lifts the refusal
 */
async function refuseWrites(page: Page): Promise<{ count: () => number, lift: () => Promise<void> }> {
	let refused = 0
	const handler = async (route) => {
		const req = route.request()
		if (isTaskWrite(req.method(), req.url())) {
			refused++
			await route.fulfill({ status: 500, contentType: 'application/json', body: '{"message":"refused by the test"}' })
			return
		}
		await route.fallback()
	}
	await page.route('**/*', handler)
	return { count: () => refused, lift: () => page.unroute('**/*', handler) }
}

const detailUrl = (taskId: string): RegExp => new RegExp(`/projects/${board.id}/tasks/${taskId}(?:[?#]|$)`)

test.describe('Kanban board view', () => {
	// @e2e kanban-board::display-board
	test('columns in their order, each card with title, person, due date, priority and label, and a count with the WIP limit', async ({ page }) => {
		const kanban = await openBoard(page)
		const titles = (await kanban.locator('section.kanban-column h3.kanban-column__title').allTextContents()).map((t) => t.trim())
		expect(titles.slice(0, 3)).toEqual(board.columns)

		const mine = card(kanban, board.mine.title)
		await expect(mine.locator('.task-card__title')).toContainText(board.mine.title)
		await expect(mine.getByTestId('task-card-people').locator('.avatardiv, [class*="avatar"]').first()).toBeVisible()
		await expect(mine.locator('.task-card__due-date-badge')).toBeVisible()
		await expect(mine.locator('.task-card__priority-badge')).toBeVisible()
		await expect(mine.locator('.task-card__priority-badge')).toContainText(/urgent/i)
		await expect(mine.getByTestId('task-label-chip')).toContainText(board.label)
		// The colleague's card has no due date, so no due badge.
		await expect(card(kanban, board.theirs.title).locator('.task-card__due-date-badge')).toHaveCount(0)

		await expect(lane(kanban, board.columns[0]).getByTestId('column-count')).toHaveText(/^\s*2\s*$/)
		await expect(lane(kanban, board.columns[1]).getByTestId('column-count')).toHaveText(/^\s*0 \/ 3\s*$/)
	})

	// @e2e kanban-board::mouse-user-opens-a-tasks-detail-view
	test('a click on a card opens its detail view', async ({ page }) => {
		const kanban = await openBoard(page)
		await card(kanban, board.mine.title).locator('.task-card__title').click()
		await expect(page).toHaveURL(detailUrl(board.mine.id))
		await expect(page.getByText(board.mine.title).first()).toBeVisible()
	})

	// @e2e kanban-board::keyboard-user-opens-a-tasks-detail-view
	test('Enter on the focused card opens the same detail view a click reaches', async ({ page }) => {
		const kanban = await openBoard(page)
		const open = card(kanban, board.theirs.title).getByRole('button', { name: board.theirs.title, exact: true })
		await open.focus()
		await expect(open).toBeFocused()
		await page.keyboard.press('Enter')
		await expect(page).toHaveURL(detailUrl(board.theirs.id))

		// Space does the same.
		await page.goBack()
		const again = card(page.locator('[data-cy="kanban-board"]'), board.theirs.title).getByRole('button', { name: board.theirs.title, exact: true })
		await again.focus()
		await page.keyboard.press(' ')
		await expect(page).toHaveURL(detailUrl(board.theirs.id))
	})

	// @e2e kanban-board::keyboard-user-moves-a-task-between-columns
	test('Move to… moves the card to another column, keeps it after a reload, and rolls back a refused write', async ({ page }) => {
		const kanban = await openBoard(page)
		const move = card(kanban, board.mine.title).getByRole('button', { name: 'Move task to another column' })
		await move.focus()
		await page.keyboard.press('Enter')
		await page.getByRole('menuitem', { name: board.columns[1] }).click()
		await expect(card(lane(kanban, board.columns[1]), board.mine.title)).toHaveCount(1)
		await expect(card(lane(kanban, board.columns[0]), board.mine.title)).toHaveCount(0)
		await expect(page).not.toHaveURL(/\/tasks\//)

		await page.reload()
		await expect(card(lane(page, board.columns[1]), board.mine.title)).toHaveCount(1)

		// A refused write puts the card back where it was.
		const refusal = await refuseWrites(page)
		await card(lane(page, board.columns[1]), board.mine.title).getByRole('button', { name: 'Move task to another column' }).click()
		await page.getByRole('menuitem', { name: board.columns[2] }).click()
		await expect.poll(refusal.count).toBeGreaterThan(0)
		await expect(card(lane(page, board.columns[1]), board.mine.title)).toHaveCount(1)
		await expect(card(lane(page, board.columns[2]), board.mine.title)).toHaveCount(0)
		await refusal.lift()
	})

	// @e2e kanban-board::drag-and-drop-task-to-column
	// @e2e kanban-board::drag-and-drop-still-works-unchanged
	test('dragging a card to another column moves it at once, stores it, and a refused drop reverts', async ({ page }) => {
		const kanban = await openBoard(page)
		const writes: string[] = []
		page.on('request', (req) => {
			if (isTaskWrite(req.method(), req.url())) {
				writes.push(req.postData() ?? '')
			}
		})
		await card(kanban, board.theirs.title).dragTo(lane(kanban, board.columns[1]).locator('.kanban-column__body'))
		await expect(card(lane(kanban, board.columns[1]), board.theirs.title)).toHaveCount(1)
		await expect(card(lane(kanban, board.columns[0]), board.theirs.title)).toHaveCount(0)
		// The drag did not open the card.
		await expect(page).not.toHaveURL(/\/tasks\//)
		await expect.poll(() => writes.some((body) => body.includes('column'))).toBe(true)
		await expect(lane(kanban, board.columns[1]).getByTestId('column-count')).toHaveText(/^\s*1 \/ 3\s*$/)

		await page.reload()
		await expect(card(lane(page, board.columns[1]), board.theirs.title)).toHaveCount(1)

		const refusal = await refuseWrites(page)
		await card(lane(page, board.columns[1]), board.theirs.title).dragTo(lane(page, board.columns[2]).locator('.kanban-column__body'))
		await expect.poll(refusal.count).toBeGreaterThan(0)
		await expect(card(lane(page, board.columns[1]), board.theirs.title)).toHaveCount(1)
		await expect(card(lane(page, board.columns[2]), board.theirs.title)).toHaveCount(0)
		await refusal.lift()
		await page.reload()
		await expect(card(lane(page, board.columns[1]), board.theirs.title)).toHaveCount(1)
	})

	// @e2e kanban-board::empty-board-no-tasks-yet
	test('an empty column says so and adds a task to that column', async ({ page }) => {
		const kanban = await openBoard(page)
		const empty = lane(kanban, board.columns[2])
		await expect(empty.locator('.kanban-column__empty')).toBeVisible()
		await expect(empty.locator('.kanban-column__empty')).toHaveText(/\S/)
		await expect(lane(kanban, board.columns[0]).locator('.kanban-column__empty')).toHaveCount(0)

		const title = `Afronden ${Date.now()}`
		const field = empty.locator('input[data-testid="quick-add"], [data-testid="quick-add"] input').first()
		const created = page.waitForResponse((r) => r.request().method() === 'POST' && /\/task(?:\?|$)/.test(new URL(r.url()).pathname + (new URL(r.url()).search ? '?' : '')))
		await field.fill(title)
		await field.press('Enter')
		const body = await (await created).json().catch(() => ({}))
		const newId = body?.id ?? body?.['@self']?.id
		if (newId) {
			made.push(['task', String(newId)])
		}
		await expect(card(empty, title)).toHaveCount(1)
		await expect(empty.locator('.kanban-column__empty')).toHaveCount(0)
		await page.reload()
		await expect(card(lane(page, board.columns[2]), title)).toHaveCount(1)
	})
})

test.describe('Kanban board — list view and the view toggle', () => {
	// @e2e kanban-board::switch-to-list-view
	test('the list toggle shows a sortable flat list of the cards, kept in the URL across a reload', async ({ page }) => {
		await openBoard(page)
		await page.getByTestId('view-list').click()
		await expect(page).toHaveURL(/view=list/)
		await expect(page.getByTestId('view-list')).toHaveAttribute('aria-pressed', 'true')
		const list = page.getByTestId('board-list')
		await expect(list).toBeVisible()
		await expect(page.locator('[data-cy="kanban-board"]')).toHaveCount(0)

		// The columns the spec names, in that order (the lane comes last).
		const headings = (await list.locator('thead th').allInnerTexts()).map((text) => text.trim())
		expect(headings.slice(0, 6)).toEqual(['Title', 'Assignee', 'Due date', 'Status', 'Priority', 'Labels'])

		// One row per card, each with the task's own values.
		const rows = list.getByTestId('board-list-row')
		await expect(rows).toHaveCount(2)
		const mine = list.locator(`[data-testid="board-list-row"][data-title="${board.mine.title}"]`)
		const cells = (await mine.locator('td').allInnerTexts()).map((text) => text.trim())
		expect(cells[0]).toBe(board.mine.title)
		expect(cells[1]).toBe(ADMIN_USER)
		expect(cells[2]).toBe(yesterday())
		expect(cells[3]).toBe('Open')
		expect(cells[4]).toBe('Urgent')
		expect(cells[5]).toBe(board.label)
		const theirs = list.locator(`[data-testid="board-list-row"][data-title="${board.theirs.title}"]`)
		await expect(theirs.getByTestId('board-list-assignee')).toHaveText(COLLEAGUE)
		await expect(theirs.getByTestId('board-list-labels')).toHaveText('')

		// Sortable: title ascending, then descending, then back to board order.
		const order = () => rows.evaluateAll((els) => els.map((el) => el.getAttribute('data-title')))
		const title = list.locator('th', { has: page.getByTestId('board-list-sort-title') })
		await expect(title).toHaveAttribute('aria-sort', 'none')
		await page.getByTestId('board-list-sort-title').click()
		await expect(title).toHaveAttribute('aria-sort', 'ascending')
		await expect.poll(order).toEqual([board.mine.title, board.theirs.title])
		await page.getByTestId('board-list-sort-title').click()
		await expect(title).toHaveAttribute('aria-sort', 'descending')
		await expect.poll(order).toEqual([board.theirs.title, board.mine.title])
		await page.getByTestId('board-list-sort-title').click()
		await expect(title).toHaveAttribute('aria-sort', 'none')
		await expect.poll(order).toEqual([board.mine.title, board.theirs.title])

		// The view is in the URL: a reload opens the list again.
		await page.reload()
		await expect(page.getByTestId('board-list')).toBeVisible({ timeout: 30_000 })
		await expect(page.getByTestId('board-list-row')).toHaveCount(2)
		await expect(page.locator('[data-cy="kanban-board"]')).toHaveCount(0)
	})

	// @e2e kanban-board::update-task-from-list-view
	test('a row in the list view opens the task, and Back returns to the list view', async ({ page }) => {
		await openBoard(page)
		await page.getByTestId('view-list').click()
		await expect(page).toHaveURL(/view=list/)
		const row = page.locator(`[data-testid="board-list-row"][data-title="${board.mine.title}"]`)
		await expect(row).toBeVisible()
		await row.getByRole('button', { name: board.mine.title }).click()
		await expect(page).toHaveURL(detailUrl(board.mine.id))
		await page.goBack()
		await expect(page).toHaveURL(/view=list/)
		await expect(page.getByTestId('board-list')).toBeVisible()
		await expect(page.locator('[data-cy="kanban-board"]')).toHaveCount(0)
	})

	// @e2e kanban-board::switching-views-keeps-the-active-filter
	test('an assignee filter on the board still applies in the week view', async ({ page }) => {
		const kanban = await openBoard(page)
		await page.getByTestId('filter-assignee').click()
		await page.getByRole('option').filter({ hasText: 'Me' }).click()
		await page.keyboard.press('Escape')
		await expect(kanban.getByTestId('task-card')).toHaveCount(1)
		await expect(card(kanban, board.mine.title)).toHaveCount(1)

		await page.getByTestId('view-week').click()
		await expect(page).toHaveURL(/view=week/)
		const week = page.getByTestId('week-board')
		await expect(week.getByTestId('week-task-card')).toHaveCount(1)
		await expect(week.locator(`[data-testid="week-task-card"][data-title="${board.mine.title}"]`)).toHaveCount(1)
		await expect(week.locator(`[data-testid="week-task-card"][data-title="${board.theirs.title}"]`)).toHaveCount(0)
	})
})
