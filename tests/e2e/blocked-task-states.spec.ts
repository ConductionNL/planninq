/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E (UI-only) coverage for the blocked state on the kanban board, the
 * cases blocked-task.spec.ts leaves open (openspec/specs/kanban-board/spec.md):
 *
 *   @e2e kanban-board::blocked-badge-shown-on-the-card
 *   @e2e kanban-board::dragging-a-blocked-card-is-not-prevented
 *   @e2e kanban-board::reason-is-stored-and-read-back
 *   @e2e kanban-board::reason-is-optional
 *   @e2e kanban-board::a-task-that-is-not-blocked-has-no-reason-shown
 *   @e2e kanban-board::a-long-reason-is-truncated-but-fully-readable
 *   @e2e kanban-board::a-task-that-is-not-blocked-shows-no-reason
 *   @e2e kanban-board::the-blocked-filter-composes-with-the-label-filter
 *   @e2e kanban-board::the-blocked-filter-shows-an-empty-board-when-nothing-is-blocked
 *   @e2e kanban-board::a-member-without-write-access-cannot-change-the-blocked-state
 *   @e2e kanban-board::a-failed-save-leaves-the-stored-state-unchanged
 *
 * Each test builds its own project (two columns, the admin as owner and a
 * viewer) with the tasks it needs, so nothing depends on the shared fixture,
 * and removes them again. What the server stores is read back through the
 * OpenRegister API after the browser has saved.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { signedInPage } from './fresh-user.ts'
import { inputByTestId, PLANNINQ_ROOT, switchByTestId } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, createUser, removeObjects, removeUser } from './portfolio-api.ts'

const VIEWER = 'blocked-state-viewer'
const OBJECTS = '/index.php/apps/openregister/api/objects/planninq'

let api: APIRequestContext
let made: Array<[string, string]> = []
let project: string
let columns: string[]
let run: number

test.beforeEach(async () => {
	api = await adminApi()
	made = []
	run = Date.now()
	await createUser(api, VIEWER)
	project = await createObject(api, 'project', { title: `Geblokkeerd ${run}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER], viewers: [VIEWER] })
	made.push(['project', project])
	columns = []
	for (const [order, title] of ['Te doen', 'Mee bezig'].entries()) {
		// No mapped status: a card dropped here keeps its own (mappedStatus in columnHelpers.js).
		const column = await createObject(api, 'column', { title, order, wipLimit: null, type: 'active', project })
		made.push(['column', column])
		columns.push(column)
	}
})

test.afterEach(async () => {
	await removeObjects(api, made)
	await removeUser(api, VIEWER)
	await api.dispose()
})

/** Make a task in the first column and remember it for clean-up. */
async function task(title: string, extra: Record<string, unknown> = {}): Promise<string> {
	const id = await createObject(api, 'task', { title, status: 'open', project, column: columns[0], columnOrder: 0, ...extra })
	made.push(['task', id])
	return id
}

/** The task as the server stores it. */
async function stored(id: string): Promise<{ status: string, blockedReason?: string | null }> {
	const res = await api.get(`${OBJECTS}/task/${id}`)
	expect(res.ok()).toBe(true)
	return res.json()
}

/** Open the project's board once `cards` cards are drawn. */
async function openBoard(page: Page, cards: number): Promise<Locator> {
	await page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
	const board = page.locator('[data-cy="kanban-board"]')
	await expect(board.getByTestId('task-card')).toHaveCount(cards)
	return board
}

const card = (scope: Locator | Page, title: string): Locator => scope.locator(`[data-testid="task-card"][data-title="${title}"]`)
const lane = (scope: Locator | Page, title: string): Locator => scope.locator(`section.kanban-column[data-column="${title}"]`)

/** Open a task's detail surface and wait for its blocked section. */
async function openTask(page: Page, id: string): Promise<void> {
	await page.goto(new URL(`projects/${project}/tasks/${id}`, PLANNINQ_ROOT).toString())
	await expect(page.getByTestId('task-blocked-section')).toBeVisible()
}

test.describe('Kanban board — the blocked state on the card', () => {
	// @e2e kanban-board::blocked-badge-shown-on-the-card
	// @e2e kanban-board::a-task-that-is-not-blocked-shows-no-reason
	test('a blocked task shows the Blocked chip and its reason beside its chips, the other task neither', async ({ page }) => {
		const blocked = `Wacht op ontwerp ${run}`
		const open = `Gewoon werk ${run}`
		await task(blocked, { status: 'blocked', blockedReason: 'waiting on design', priority: 'normal' })
		await task(open, { priority: 'normal' })
		const board = await openBoard(page, 2)

		const chip = card(board, blocked).getByTestId('task-card-blocked-chip')
		await expect(chip).toBeVisible()
		await expect(chip).toContainText('Blocked')
		await expect(card(board, blocked).locator('.task-card__priority-badge')).toBeVisible()
		await expect(card(board, blocked).getByTestId('task-blocked-reason')).toHaveText('waiting on design')

		await expect(card(board, open).getByTestId('task-card-blocked-chip')).toHaveCount(0)
		await expect(card(board, open).getByTestId('task-blocked-reason')).toHaveCount(0)
	})

	// @e2e kanban-board::a-task-that-is-not-blocked-has-no-reason-shown
	test('an open task with a leftover reason shows no mark and no reason', async ({ page }) => {
		const title = `Weer open ${run}`
		await task(title, { status: 'open', blockedReason: 'old reason' })
		const board = await openBoard(page, 1)
		await expect(card(board, title).getByTestId('task-card-blocked-chip')).toHaveCount(0)
		await expect(card(board, title).getByTestId('task-blocked-reason')).toHaveCount(0)
		await expect(card(board, title)).not.toContainText('old reason')
	})

	// @e2e kanban-board::a-long-reason-is-truncated-but-fully-readable
	test('a long reason is shortened on the card and carried in full as its tooltip', async ({ page }) => {
		const title = `Lange reden ${run}`
		const reason = 'Waiting on the design review of the new intake form, the legal check of the privacy statement and the sign-off by the team lead before we can continue'
		await task(title, { status: 'blocked', blockedReason: reason })
		const board = await openBoard(page, 1)
		const line = card(board, title).getByTestId('task-blocked-reason')
		await expect(line).toBeVisible()
		await expect(line).toHaveAttribute('title', reason)
		const shortened = await line.evaluate((el) => {
			const visible = (el.textContent ?? '').trim()
			return { clipped: el.scrollWidth > el.clientWidth + 1 || el.scrollHeight > el.clientHeight + 1 || visible.length < 150, visible }
		})
		expect(shortened.clipped).toBe(true)
	})

	// @e2e kanban-board::dragging-a-blocked-card-is-not-prevented
	test('a blocked card can be dragged to another column and keeps its chip', async ({ page }) => {
		const title = `Slepen ${run}`
		const id = await task(title, { status: 'blocked', blockedReason: 'waiting on design' })
		const board = await openBoard(page, 1)
		await card(board, title).dragTo(lane(board, 'Mee bezig').locator('.kanban-column__body'))
		await expect(card(lane(board, 'Mee bezig'), title)).toHaveCount(1)
		await expect(card(lane(board, 'Mee bezig'), title).getByTestId('task-card-blocked-chip')).toBeVisible()

		await page.reload()
		await expect(card(lane(page, 'Mee bezig'), title)).toHaveCount(1)
		await expect(card(lane(page, 'Mee bezig'), title).getByTestId('task-card-blocked-chip')).toBeVisible()
		const after = await stored(id)
		expect(after.status).toBe('blocked')
	})
})

test.describe('Kanban board — blocking on the detail surface', () => {
	// @e2e kanban-board::reason-is-stored-and-read-back
	test('blocking with a reason stores status blocked and the reason', async ({ page }) => {
		const id = await task(`Met reden ${run}`)
		await openTask(page, id)
		await switchByTestId(page, 'task-blocked-toggle').click()
		await inputByTestId(page, 'task-blocked-reason').fill('waiting on design')
		await page.getByTestId('task-blocked-save').click()
		await expect(page.getByTestId('task-blocked-save')).toBeDisabled()
		await expect.poll(async () => (await stored(id)).status).toBe('blocked')
		expect((await stored(id)).blockedReason).toBe('waiting on design')
	})

	// @e2e kanban-board::reason-is-optional
	test('blocking without a reason stores no reason and the card shows no reason line', async ({ page }) => {
		const title = `Zonder reden ${run}`
		const id = await task(title)
		await openTask(page, id)
		await switchByTestId(page, 'task-blocked-toggle').click()
		await page.getByTestId('task-blocked-save').click()
		await expect(page.getByTestId('task-blocked-save')).toBeDisabled()
		await expect.poll(async () => (await stored(id)).status).toBe('blocked')
		expect((await stored(id)).blockedReason ?? '').toBe('')

		const board = await openBoard(page, 1)
		await expect(card(board, title).getByTestId('task-card-blocked-chip')).toBeVisible()
		await expect(card(board, title).getByTestId('task-blocked-reason')).toHaveCount(0)
	})

	// @e2e kanban-board::a-failed-save-leaves-the-stored-state-unchanged
	test('a refused save leaves the stored state as it was and says so', async ({ page }) => {
		const id = await task(`Mislukt ${run}`)
		await openTask(page, id)
		let refused = 0
		await page.route(`**/api/objects/planninq/task/${id}**`, async (route) => {
			if (['PUT', 'PATCH', 'POST'].includes(route.request().method())) {
				refused++
				await route.fulfill({ status: 500, contentType: 'application/json', body: '{"message":"refused by the test"}' })
				return
			}
			await route.fallback()
		})
		await switchByTestId(page, 'task-blocked-toggle').click()
		await inputByTestId(page, 'task-blocked-reason').fill('waiting on design')
		await page.getByTestId('task-blocked-save').click()
		await expect.poll(() => refused).toBeGreaterThan(0)
		await expect(page.getByText('The blocked state could not be saved. Please try again.').first()).toBeVisible()
		const after = await stored(id)
		expect(after.status).toBe('open')
		expect(after.blockedReason ?? '').toBe('')
	})

	// @e2e kanban-board::a-member-without-write-access-cannot-change-the-blocked-state
	test('a viewer sees the blocked state and reason read-only, with no save control', async ({ browser }) => {
		const id = await task(`Alleen lezen ${run}`, { status: 'blocked', blockedReason: 'waiting on design' })
		const { context, page } = await signedInPage(browser, VIEWER, `Planninq-e2e-${VIEWER}!`)
		try {
			await page.goto(new URL(`projects/${project}/tasks/${id}`, PLANNINQ_ROOT).toString())
			await expect(page.getByTestId('task-blocked-section')).toBeVisible({ timeout: 30_000 })
			await expect(page.getByTestId('task-blocked-read-only')).toBeVisible()
			await expect(page.getByTestId('task-blocked-read-only-reason')).toHaveText('waiting on design')
			await expect(page.getByTestId('task-blocked-toggle')).toHaveCount(0)
			await expect(page.getByTestId('task-blocked-save')).toHaveCount(0)
		} finally {
			await context.close()
		}
	})
})

test.describe('Kanban board — the blocked filter', () => {
	// @e2e kanban-board::the-blocked-filter-composes-with-the-label-filter
	test('the blocked filter and the Bug label leave only the blocked Bug task', async ({ page }) => {
		const bug = await createObject(api, 'label', { title: `Bug ${run}`, color: '#B00020' })
		made.push(['label', bug])
		const feature = await createObject(api, 'label', { title: `Feature ${run}`, color: '#1565C0' })
		made.push(['label', feature])
		const blockedBug = `Fout geblokkeerd ${run}`
		const blockedFeature = `Wens geblokkeerd ${run}`
		const openBug = `Fout open ${run}`
		await task(blockedBug, { status: 'blocked', labels: [bug] })
		await task(blockedFeature, { status: 'blocked', labels: [feature] })
		await task(openBug, { labels: [bug] })
		const board = await openBoard(page, 3)

		await page.getByTestId('filter-blocked').click()
		await expect(board.getByTestId('task-card')).toHaveCount(2)
		await page.getByRole('button', { name: `Bug ${run}` }).first().click()
		await expect(board.getByTestId('task-card')).toHaveCount(1)
		await expect(card(board, blockedBug)).toHaveCount(1)
		await expect(card(board, blockedFeature)).toHaveCount(0)
		await expect(card(board, openBug)).toHaveCount(0)
	})

	// @e2e kanban-board::the-blocked-filter-shows-an-empty-board-when-nothing-is-blocked
	test('with nothing blocked, the blocked filter shows no cards and an empty state, not an error', async ({ page }) => {
		await task(`Niets geblokkeerd A ${run}`)
		await task(`Niets geblokkeerd B ${run}`)
		const board = await openBoard(page, 2)
		await page.getByTestId('filter-blocked').click()
		await expect(page).toHaveURL(/blocked=yes/)
		await expect(board.getByTestId('task-card')).toHaveCount(0)
		await expect(board.locator('.kanban-column__empty').first()).toBeVisible()
		await expect(page.getByTestId('filter-count')).toContainText(/0 of 2/)
		await expect(page.locator('.toast-error, .toastify.toast-error')).toHaveCount(0)
	})
})
