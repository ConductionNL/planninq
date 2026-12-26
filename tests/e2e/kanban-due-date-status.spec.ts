/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E (UI-only) coverage for how a card's due date is classified
 * (openspec/specs/kanban-board/spec.md, Due Date Status):
 *
 *   @e2e kanban-board::task-with-no-due-date
 *   @e2e kanban-board::task-due-date-far-in-the-future
 *   @e2e kanban-board::task-due-date-approaching
 *   @e2e kanban-board::task-due-date-is-today
 *   @e2e kanban-board::task-due-date-exactly-2-days-away
 *   @e2e kanban-board::task-is-overdue
 *
 * The spec words these as calls of `dueDateStatus`; the user-visible result of
 * that call is the chip on the card, so each scenario is checked on screen:
 * "approaching" is the "Due soon" chip, "overdue" the "Overdue" chip and `null`
 * no chip at all. One project holds one task per scenario, so the boundaries
 * (today, +2 days approaching, +5 days quiet, yesterday overdue) are asserted
 * against each other on the same board.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, removeObjects } from './portfolio-api.ts'

let api: APIRequestContext
let made: Array<[string, string]> = []
let projectId: string
let run: number

/**
 * A date offset from today as YYYY-MM-DD, in the browser's local calendar.
 *
 * @param days days from today (negative for the past)
 * @return the local calendar day
 */
function day(days: number): string {
	const d = new Date()
	d.setDate(d.getDate() + days)
	const pad = (n: number) => String(n).padStart(2, '0')
	return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}

/** The task titles, one per scenario. */
const title = (key: string): string => `Due ${key} ${run}`

const TASKS: Array<{ key: string, due: number | null }> = [
	{ key: 'none', due: null },
	{ key: 'plus5', due: 5 },
	{ key: 'plus1', due: 1 },
	{ key: 'today', due: 0 },
	{ key: 'plus2', due: 2 },
	{ key: 'minus1', due: -1 },
]

test.beforeEach(async () => {
	api = await adminApi()
	made = []
	run = Date.now()
	projectId = await createObject(api, 'project', { title: `Due dates ${run}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
	made.push(['project', projectId])
	const column = await createObject(api, 'column', { title: 'Te doen', order: 0, type: 'active', status: 'open', project: projectId })
	made.push(['column', column])
	for (const [order, task] of TASKS.entries()) {
		const id = await createObject(api, 'task', {
			title: title(task.key),
			status: 'open',
			priority: 'normal',
			project: projectId,
			column,
			columnOrder: order,
			...(task.due === null ? {} : { dueDate: day(task.due) }),
		})
		made.push(['task', id])
	}
})

test.afterEach(async () => {
	await removeObjects(api, made)
	await api.dispose()
})

/**
 * Open the test project's board once every card is drawn.
 *
 * @param page the Playwright page
 * @return the board
 */
async function openBoard(page: Page): Promise<Locator> {
	await page.goto(new URL(`projects/${projectId}`, PLANNINQ_ROOT).toString())
	const kanban = page.locator('[data-cy="kanban-board"]')
	await expect(kanban.getByTestId('task-card')).toHaveCount(TASKS.length)
	return kanban
}

const card = (board: Locator, key: string): Locator => board.locator(`[data-testid="task-card"][data-title="${title(key)}"]`)

test.describe('Kanban board — due date status', () => {
	// @e2e kanban-board::task-with-no-due-date
	test('a task without a due date carries no due chip', async ({ page }) => {
		const board = await openBoard(page)
		await expect(card(board, 'none')).toBeVisible()
		await expect(card(board, 'none').locator('.task-card__due-date-badge')).toHaveCount(0)
	})

	// @e2e kanban-board::task-due-date-far-in-the-future
	test('a task due in 5 days carries no due chip', async ({ page }) => {
		const board = await openBoard(page)
		await expect(card(board, 'plus5')).toBeVisible()
		await expect(card(board, 'plus5').locator('.task-card__due-date-badge')).toHaveCount(0)
	})

	// @e2e kanban-board::task-due-date-approaching
	test('a task due tomorrow shows the "Due soon" chip', async ({ page }) => {
		const board = await openBoard(page)
		const chip = card(board, 'plus1').locator('.task-card__due-date-badge')
		await expect(chip).toHaveCount(1)
		await expect(chip).toContainText('Due soon')
	})

	// @e2e kanban-board::task-due-date-is-today
	test('a task due today shows the "Due soon" chip, not "Overdue"', async ({ page }) => {
		const board = await openBoard(page)
		const chip = card(board, 'today').locator('.task-card__due-date-badge')
		await expect(chip).toHaveCount(1)
		await expect(chip).toContainText('Due soon')
		await expect(chip).not.toContainText('Overdue')
	})

	// @e2e kanban-board::task-due-date-exactly-2-days-away
	test('a task due in exactly 2 days shows the "Due soon" chip', async ({ page }) => {
		const board = await openBoard(page)
		const chip = card(board, 'plus2').locator('.task-card__due-date-badge')
		await expect(chip).toHaveCount(1)
		await expect(chip).toContainText('Due soon')
	})

	// @e2e kanban-board::task-is-overdue
	test('a task due yesterday shows the "Overdue" chip', async ({ page }) => {
		const board = await openBoard(page)
		const chip = card(board, 'minus1').locator('.task-card__due-date-badge')
		await expect(chip).toHaveCount(1)
		await expect(chip).toContainText('Overdue')
	})
})
