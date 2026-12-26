/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E (UI-only) coverage for the week view of the planning board
 * (openspec/changes/archive/2026-12-05-add-week-view-to-planning-board/specs/kanban-board/spec.md):
 *
 *   @e2e kanban-board::switch-to-week-view
 *   @e2e kanban-board::reload-returns-to-the-week-view
 *   @e2e kanban-board::switch-back-to-kanban-view
 *   @e2e kanban-board::seven-day-columns-are-shown
 *   @e2e kanban-board::a-task-without-a-day-is-shown-as-unscheduled
 *   @e2e kanban-board::a-task-assigned-to-the-current-user-is-marked
 *   @e2e kanban-board::the-mark-is-not-colour-alone
 *   @e2e kanban-board::dragging-a-task-to-another-day-moves-it
 *   @e2e kanban-board::the-new-day-survives-a-reload
 *   @e2e kanban-board::a-task-without-a-day-can-be-scheduled-by-dragging
 *   @e2e kanban-board::the-day-view-shows-the-moved-task-on-its-new-day
 *   @e2e kanban-board::a-task-appears-in-the-column-of-its-day
 *   @e2e kanban-board::a-task-outside-the-current-week-is-not-shown-in-a-day-column
 *   @e2e kanban-board::an-empty-day-column-is-shown-as-empty
 *   @e2e kanban-board::a-task-assigned-to-someone-else-is-not-marked
 *   @e2e kanban-board::an-unassigned-task-is-not-marked
 *   @e2e kanban-board::a-failed-write-reverts-the-card
 *   @e2e kanban-board::dropping-a-task-on-its-own-day-changes-nothing
 *
 * Each test builds its own project (the admin and a colleague as members)
 * with three tasks: one of the admin's on Monday of this week, one of the
 * colleague's on Tuesday, and one of the colleague's without a due date, so no
 * test depends on what the shared fixture happens to hold this week and none
 * can skip. Day columns carry their YYYY-MM-DD key as `data-date`, so the test
 * addresses Monday and Wednesday of the current week without depending on the
 * locale. The day view is the project calendar opened on that day (`?date=`),
 * whose day cells carry the same `data-date` key.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, createUser, removeObjects, removeUser } from './portfolio-api.ts'

const COLLEAGUE = 'week-view-colleague'

/**
 * The YYYY-MM-DD key of a day of the current week (0 = Monday).
 *
 * @param offset days after Monday
 * @return the date key
 */
function dayOfThisWeek(offset: number): string {
	const d = new Date()
	d.setHours(12, 0, 0, 0)
	d.setDate(d.getDate() - ((d.getDay() + 6) % 7) + offset)
	const pad = (n: number) => String(n).padStart(2, '0')
	return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}

interface WeekProject {
	id: string
	mine: string
	theirs: string
	unscheduled: string
}

let api: APIRequestContext
let made: Array<[string, string]> = []
let project: WeekProject

test.beforeEach(async () => {
	api = await adminApi()
	made = []
	await createUser(api, COLLEAGUE)
	const run = Date.now()
	const id = await createObject(api, 'project', { title: `Weekplanning ${run}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, COLLEAGUE] })
	made.push(['project', id])
	const column = await createObject(api, 'column', { title: 'To do', order: 0, wipLimit: null, type: 'active', status: 'open', project: id })
	made.push(['column', column])
	const task = async (title: string, extra: Record<string, unknown>) => {
		const taskId = await createObject(api, 'task', { title, status: 'open', project: id, column, ...extra })
		made.push(['task', taskId])
		return title
	}
	project = {
		id,
		mine: await task(`Offerte nalopen ${run}`, { assignedTo: ADMIN_USER, dueDate: dayOfThisWeek(0) }),
		theirs: await task(`Leverancier bellen ${run}`, { assignedTo: COLLEAGUE, dueDate: dayOfThisWeek(1) }),
		unscheduled: await task(`Planning bespreken ${run}`, { assignedTo: COLLEAGUE }),
	}
})

test.afterEach(async () => {
	await removeObjects(api, made)
	await removeUser(api, COLLEAGUE)
	await api.dispose()
})

/**
 * Open the test project's board in the week view, once its cards are drawn.
 *
 * @param page the Playwright page
 * @return the week board
 */
async function openWeek(page: Page, cards = 3) {
	await page.goto(new URL(`projects/${project.id}`, PLANNINQ_ROOT).toString())
	await page.getByTestId('view-week').click()
	await expect(page).toHaveURL(/view=week/)
	const week = page.getByTestId('week-board')
	await expect(week.getByTestId('week-task-card')).toHaveCount(cards)
	return week
}

/**
 * One more task in the test project, removed with the rest in afterEach.
 *
 * @param title the task title
 * @param extra fields beside title, status and project
 * @return the title
 */
async function extraTask(title: string, extra: Record<string, unknown>): Promise<string> {
	const id = await createObject(api, 'task', { title, status: 'open', project: project.id, ...extra })
	made.push(['task', id])
	return title
}

/** Whether a request writes a task (the store's update path). */
function isTaskWrite(method: string, url: string): boolean {
	return ['PUT', 'PATCH', 'POST'].includes(method) && /\/api\/objects\//.test(url)
}

const card = (scope, title: string) => scope.locator(`[data-testid="week-task-card"][data-title="${title}"]`)

test.describe('Planning board — week view', () => {
	test('the week view shows seven day columns and an Unscheduled area, and survives a reload', async ({ page }) => {
		const week = await openWeek(page)
		await expect(week.getByTestId('week-day-column')).toHaveCount(7)
		await expect(week.getByTestId('week-day-column').first()).toHaveAttribute('data-date', dayOfThisWeek(0))
		await expect(week.getByTestId('week-unscheduled')).toBeVisible()

		await page.reload()
		await expect(page.getByTestId('week-board').getByTestId('week-day-column')).toHaveCount(7)

		await page.getByTestId('view-board').click()
		await expect(page).not.toHaveURL(/view=week/)
		await expect(page.locator('[data-cy="kanban-board"]')).toBeVisible()
	})

	test('a task without a due date is shown under Unscheduled and in no day column', async ({ page }) => {
		const week = await openWeek(page)
		await expect(card(week.getByTestId('week-unscheduled'), project.unscheduled)).toHaveCount(1)
		await expect(card(week.getByTestId('week-day-column'), project.unscheduled)).toHaveCount(0)
		await expect(card(week.locator(`[data-date="${dayOfThisWeek(0)}"]`), project.mine)).toHaveCount(1)
	})

	test('a task assigned to the current user carries the text mark, a colleague\'s does not', async ({ page }) => {
		const week = await openWeek(page)
		const mark = card(week, project.mine).getByTestId('current-user-mark')
		await expect(mark).toHaveCount(1)
		await expect(mark).toHaveText(/\S/)
		await expect(card(week, project.theirs).getByTestId('current-user-mark')).toHaveCount(0)
		await expect(card(week, project.unscheduled).getByTestId('current-user-mark')).toHaveCount(0)
	})

	test('dragging a card to another day moves it and the move survives a reload', async ({ page }) => {
		const week = await openWeek(page)
		const wednesday = dayOfThisWeek(2)

		await card(week, project.mine).dragTo(week.locator(`[data-date="${wednesday}"]`))
		await expect(card(page.locator(`[data-date="${wednesday}"]`), project.mine)).toHaveCount(1)

		await page.reload()
		await expect(card(page.locator(`[data-date="${wednesday}"]`), project.mine)).toHaveCount(1)
		await expect(card(page.locator(`[data-date="${dayOfThisWeek(0)}"]`), project.mine)).toHaveCount(0)
	})

	test('a task without a day is scheduled by dragging it onto a day', async ({ page }) => {
		const week = await openWeek(page)
		const thursday = dayOfThisWeek(3)

		await card(week.getByTestId('week-unscheduled'), project.unscheduled).dragTo(week.locator(`[data-date="${thursday}"]`))
		await expect(card(page.locator(`[data-date="${thursday}"]`), project.unscheduled)).toHaveCount(1)

		await page.reload()
		await expect(card(page.locator(`[data-date="${thursday}"]`), project.unscheduled)).toHaveCount(1)
		await expect(card(page.getByTestId('week-unscheduled'), project.unscheduled)).toHaveCount(0)
	})

	test('after a drag, the day view of the new day lists the task', async ({ page }) => {
		const week = await openWeek(page)
		const wednesday = dayOfThisWeek(2)

		await card(week, project.mine).dragTo(week.locator(`[data-date="${wednesday}"]`))
		await expect(card(page.locator(`[data-date="${wednesday}"]`), project.mine)).toHaveCount(1)

		await page.goto(new URL(`projects/${project.id}/calendar?date=${wednesday}`, PLANNINQ_ROOT).toString())
		await expect(page.getByTestId('calendar-grid').locator(`td[data-date="${wednesday}"]`)).toContainText(project.mine)
	})

	// @e2e kanban-board::a-task-appears-in-the-column-of-its-day
	test('a task due on Wednesday is in the Wednesday column and in no other', async ({ page }) => {
		const wednesday = dayOfThisWeek(2)
		const due = await extraTask(`Raadsvoorstel schrijven ${Date.now()}`, { assignedTo: ADMIN_USER, dueDate: wednesday })
		const week = await openWeek(page, 4)
		await expect(card(week.locator(`[data-date="${wednesday}"]`), due)).toHaveCount(1)
		await expect(card(week.getByTestId('week-day-column'), due)).toHaveCount(1)
		await expect(card(week.getByTestId('week-unscheduled'), due)).toHaveCount(0)
	})

	// @e2e kanban-board::a-task-outside-the-current-week-is-not-shown-in-a-day-column
	test('a task due next week is in none of the seven day columns', async ({ page }) => {
		const nextWeek = await extraTask(`Volgende week ${Date.now()}`, { assignedTo: ADMIN_USER, dueDate: dayOfThisWeek(9) })
		const week = await openWeek(page)
		await expect(week.getByTestId('week-day-column')).toHaveCount(7)
		await expect(card(week.getByTestId('week-day-column'), nextWeek)).toHaveCount(0)
		await expect(week.locator(`[data-date="${dayOfThisWeek(9)}"]`)).toHaveCount(0)
		// The three tasks of this week are drawn, so the board did load.
		await expect(card(week.locator(`[data-date="${dayOfThisWeek(0)}"]`), project.mine)).toHaveCount(1)
	})

	// @e2e kanban-board::an-empty-day-column-is-shown-as-empty
	test('Saturday without tasks shows its empty state, the other columns keep theirs', async ({ page }) => {
		const week = await openWeek(page)
		const saturday = week.locator(`[data-testid="week-day-column"][data-date="${dayOfThisWeek(5)}"]`)
		await expect(saturday).toBeVisible()
		await expect(saturday.getByTestId('week-task-card')).toHaveCount(0)
		await expect(saturday.locator('.week-board__empty')).toBeVisible()
		await expect(saturday.locator('.week-board__empty')).toHaveText(/\S/)
		const monday = week.locator(`[data-testid="week-day-column"][data-date="${dayOfThisWeek(0)}"]`)
		await expect(card(monday, project.mine)).toHaveCount(1)
		await expect(monday.locator('.week-board__empty')).toHaveCount(0)
		await expect(week.getByTestId('week-day-column')).toHaveCount(7)
	})

	// @e2e kanban-board::a-task-assigned-to-someone-else-is-not-marked
	test('a colleague\'s task on Tuesday carries no current-user mark', async ({ page }) => {
		const week = await openWeek(page)
		const tuesday = week.locator(`[data-date="${dayOfThisWeek(1)}"]`)
		await expect(card(tuesday, project.theirs)).toHaveCount(1)
		await expect(card(tuesday, project.theirs).getByTestId('current-user-mark')).toHaveCount(0)
		// The mark exists on this board: the admin's own task carries it.
		await expect(card(week, project.mine).getByTestId('current-user-mark')).toHaveCount(1)
	})

	// @e2e kanban-board::an-unassigned-task-is-not-marked
	test('a task without an assignee carries no current-user mark', async ({ page }) => {
		const nobody = await extraTask(`Niemands taak ${Date.now()}`, { dueDate: dayOfThisWeek(1) })
		const week = await openWeek(page, 4)
		await expect(card(week, nobody)).toHaveCount(1)
		await expect(card(week, nobody).getByTestId('current-user-mark')).toHaveCount(0)
		await expect(card(week, project.mine).getByTestId('current-user-mark')).toHaveCount(1)
	})

	// @e2e kanban-board::a-failed-write-reverts-the-card
	test('a refused write puts the card back on Monday and says so', async ({ page }) => {
		const week = await openWeek(page)
		const wednesday = dayOfThisWeek(2)
		let refused = 0
		await page.route('**/*', async (route) => {
			const req = route.request()
			if (isTaskWrite(req.method(), req.url())) {
				refused++
				await route.fulfill({ status: 500, contentType: 'application/json', body: '{"message":"refused by the test"}' })
				return
			}
			await route.fallback()
		})
		await card(week, project.mine).dragTo(week.locator(`[data-date="${wednesday}"]`))
		await expect.poll(() => refused).toBeGreaterThan(0)
		await expect(page.getByText(/The task could not be moved to/i).first()).toBeVisible()
		await expect(card(page.locator(`[data-date="${dayOfThisWeek(0)}"]`), project.mine)).toHaveCount(1)
		await expect(card(page.locator(`[data-date="${wednesday}"]`), project.mine)).toHaveCount(0)
		await page.unroute('**/*')

		// Nothing was stored: a reload still shows Monday.
		await page.reload()
		await expect(card(page.locator(`[data-date="${dayOfThisWeek(0)}"]`), project.mine)).toHaveCount(1)
	})

	// @e2e kanban-board::dropping-a-task-on-its-own-day-changes-nothing
	test('dropping a card on its own day sends no update and leaves it there', async ({ page }) => {
		const week = await openWeek(page)
		const monday = dayOfThisWeek(0)
		const writes: string[] = []
		page.on('request', (req) => {
			if (isTaskWrite(req.method(), req.url())) {
				writes.push(`${req.method()} ${req.url()}`)
			}
		})
		await card(week, project.mine).dragTo(week.locator(`[data-testid="week-day-column"][data-date="${monday}"]`))
		await page.waitForTimeout(1500)
		expect(writes).toEqual([])
		await expect(card(page.locator(`[data-date="${monday}"]`), project.mine)).toHaveCount(1)

		// Counter-check: a drop on another day does send one.
		await card(week, project.mine).dragTo(week.locator(`[data-date="${dayOfThisWeek(2)}"]`))
		await expect.poll(() => writes.length).toBeGreaterThan(0)
	})
})
