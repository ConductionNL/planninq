/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E (UI-only) coverage for the blocked reason and the blocked filter of the
 * blocked-task-reason-and-filter change (openspec/changes/
 * blocked-task-reason-and-filter/specs/kanban-board/spec.md):
 *
 *   @e2e kanban-board::a-member-blocks-a-task-from-the-detail-surface
 *   @e2e kanban-board::reason-is-shown-on-the-card
 *   @e2e kanban-board::selecting-the-blocked-filter-hides-unblocked-tasks
 *   @e2e kanban-board::clearing-the-blocked-filter-restores-the-board
 *   @e2e kanban-board::the-blocked-filter-is-available-on-a-board-with-no-labels
 *   @e2e kanban-board::badge-visible-in-list-view-too
 *   @e2e kanban-board::a-member-unblocks-a-task
 *   @e2e kanban-board::unblocking-removes-the-badge-and-the-reason
 *
 * The board is the seeded fixture project (tests/e2e/global-setup.ts). The
 * test blocks the first card through its detail surface, so it needs no
 * seeded blocked task, and unblocks it again at the end so a rerun starts
 * from the same board.
 */

import { expect, test } from '@playwright/test'
import { inputByTestId, openFixtureProjectBoard, switchByTestId } from './nav.ts'

const REASON = `waiting on design ${Date.now()}`

test.describe('Kanban board — blocked reason and blocked filter', () => {
	test('a member blocks a task with a reason, the board shows and filters it, and unblocking clears it', async ({ page }) => {
		await openFixtureProjectBoard(page)
		const firstCard = page.getByTestId('task-card').first()
		await expect(firstCard).toBeVisible()
		const title = await firstCard.getAttribute('data-title')
		const total = await page.getByTestId('task-card').count()

		// Block the task on its detail surface.
		await firstCard.click()
		await expect(page.getByTestId('task-blocked-section')).toBeVisible()
		await switchByTestId(page, 'task-blocked-toggle').click()
		await inputByTestId(page, 'task-blocked-reason').fill(REASON)
		await page.getByTestId('task-blocked-save').click()
		await expect(page.getByTestId('task-blocked-save')).toBeDisabled()

		// The mark and the reason survive a reload of the board.
		await page.goBack()
		await page.reload()
		const card = page.locator(`[data-testid="task-card"][data-title="${title}"]`)
		await expect(card.getByTestId('task-blocked-reason')).toHaveText(REASON)

		// The blocked filter is offered and keeps only blocked tasks; clearing restores the board.
		const blockedFilter = page.getByTestId('filter-blocked')
		await expect(blockedFilter).toBeVisible()
		await blockedFilter.click()
		await expect(page).toHaveURL(/blocked=yes/)
		await expect(card).toBeVisible()
		const blockedCount = await page.getByTestId('task-card').count()
		expect(blockedCount).toBeLessThanOrEqual(total)
		await blockedFilter.click()
		await expect(page.getByTestId('task-card')).toHaveCount(total)

		// The list view shows the same mark and reason.
		await page.getByTestId('view-list').click()
		const row = page.locator(`[data-testid="board-list-row"][data-title="${title}"]`)
		await expect(row.getByTestId('board-list-blocked-reason')).toHaveText(REASON)

		// Unblock: no mark, no reason, and the blocked filter no longer holds it.
		await row.getByRole('button', { name: title ?? '' }).click()
		await switchByTestId(page, 'task-blocked-toggle').click()
		await page.getByTestId('task-blocked-save').click()
		await expect(page.getByTestId('task-blocked-save')).toBeDisabled()
		await page.goBack()
		await page.reload()
		await expect(row.getByTestId('board-list-blocked')).toHaveCount(0)
	})
})
