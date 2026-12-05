/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E (UI-only) coverage for the week view of the planning board
 * (openspec/changes/add-week-view-to-planning-board/specs/kanban-board/spec.md):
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
 *
 * The board is the seeded fixture project (tests/e2e/global-setup.ts). Day
 * columns carry their YYYY-MM-DD key as `data-date`, so the test addresses
 * Monday and Wednesday of the current week without depending on the locale.
 * The day view is the project calendar opened on that day (`?date=`), whose
 * day cells carry the same `data-date` key.
 */

import { expect, test } from '@playwright/test'
import { openFixtureProjectBoard, PLANNINQ_ROOT } from './nav.ts'

async function openWeek(page) {
	await openFixtureProjectBoard(page)
	await page.getByTestId('view-week').click()
	await expect(page).toHaveURL(/view=week/)
	return page.getByTestId('week-board')
}

test.describe('Planning board — week view', () => {
	test('the week view shows seven day columns and an Unscheduled area, and survives a reload', async ({ page }) => {
		const week = await openWeek(page)
		await expect(week.getByTestId('week-day-column')).toHaveCount(7)
		await expect(week.getByTestId('week-unscheduled')).toBeVisible()

		await page.reload()
		await expect(page.getByTestId('week-board').getByTestId('week-day-column')).toHaveCount(7)

		await page.getByTestId('view-board').click()
		await expect(page).not.toHaveURL(/view=week/)
		await expect(page.locator('[data-cy="kanban-board"]')).toBeVisible()
	})

	test('a task without a due date is shown under Unscheduled and in no day column', async ({ page }) => {
		const week = await openWeek(page)
		const unscheduled = week.getByTestId('week-unscheduled').getByTestId('week-task-card')
		test.skip(await unscheduled.count() === 0, 'the seed has no task without a due date')
		const title = await unscheduled.first().getAttribute('data-title')
		await expect(week.getByTestId('week-day-column').locator(`[data-testid="week-task-card"][data-title="${title}"]`)).toHaveCount(0)
	})

	test('a task assigned to the current user carries the text mark', async ({ page }) => {
		const week = await openWeek(page)
		const marks = week.getByTestId('current-user-mark')
		test.skip(await marks.count() === 0, 'the seed assigns no task in view to the current user')
		await expect(marks.first()).toHaveText(/\S/)
	})

	test('dragging a card to another day moves it and the move survives a reload', async ({ page }) => {
		const week = await openWeek(page)
		const columns = week.getByTestId('week-day-column')
		const monday = columns.nth(0)
		const wednesday = columns.nth(2)
		const wednesdayDate = await wednesday.getAttribute('data-date')

		// Take a card from the Unscheduled area, or from Monday when nothing is unscheduled.
		const unscheduled = week.getByTestId('week-unscheduled').getByTestId('week-task-card')
		const source = await unscheduled.count() > 0 ? unscheduled.first() : monday.getByTestId('week-task-card').first()
		test.skip(await source.count() === 0, 'the seed has no card in the current week or unscheduled')
		const title = await source.getAttribute('data-title')

		await source.dragTo(wednesday)
		const moved = page.locator(`[data-date="${wednesdayDate}"] [data-testid="week-task-card"][data-title="${title}"]`)
		await expect(moved).toHaveCount(1)

		await page.reload()
		await expect(page.locator(`[data-date="${wednesdayDate}"] [data-testid="week-task-card"][data-title="${title}"]`)).toHaveCount(1)
	})

	test('after a drag, the day view of the new day lists the task', async ({ page }) => {
		const projectId = await openFixtureProjectBoard(page)
		await page.getByTestId('view-week').click()
		const week = page.getByTestId('week-board')
		const columns = week.getByTestId('week-day-column')
		const wednesday = columns.nth(2)
		const wednesdayDate = await wednesday.getAttribute('data-date')

		const unscheduled = week.getByTestId('week-unscheduled').getByTestId('week-task-card')
		const source = await unscheduled.count() > 0 ? unscheduled.first() : columns.nth(0).getByTestId('week-task-card').first()
		test.skip(await source.count() === 0, 'the seed has no card in the current week or unscheduled')
		const title = await source.getAttribute('data-title')

		await source.dragTo(wednesday)
		await expect(page.locator(`[data-date="${wednesdayDate}"] [data-testid="week-task-card"][data-title="${title}"]`)).toHaveCount(1)

		await page.goto(new URL(`projects/${projectId}/calendar?date=${wednesdayDate}`, PLANNINQ_ROOT).toString())
		await expect(page.getByTestId('calendar-grid').locator(`td[data-date="${wednesdayDate}"]`)).toContainText(title ?? '')
	})
})
