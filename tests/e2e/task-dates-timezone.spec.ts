/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the task-dates capability: a due date is a calendar day,
 * read in the viewer's own time zone.
 *
 *   @e2e task-dates::a-viewer-west-of-utc-sees-the-same-day
 *
 * The browser runs in America/New_York with its clock fixed at 20:00 on
 * 30 September (already 1 October in UTC). A task due 2026-09-30 must show
 * "Due soon", not "Overdue"; a task due 2026-09-29 still shows "Overdue".
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, removeObjects } from './portfolio-api.ts'

test.use({ timezoneId: 'America/New_York' })

let api: APIRequestContext
let made: Array<[string, string]> = []

test.afterEach(async () => {
	await removeObjects(api, made)
	await api.dispose()
})

test.describe('Task dates in the viewer time zone', () => {
	// @e2e task-dates::a-viewer-west-of-utc-sees-the-same-day
	test('a task due on the viewer\'s today is "Due soon" even when UTC is already tomorrow', async ({ page }) => {
		api = await adminApi()
		made = []
		const run = Date.now()
		const project = await createObject(api, 'project', { title: `Zones ${run}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
		made.push(['project', project])
		const column = await createObject(api, 'column', { title: 'Te doen', order: 0, type: 'active', status: 'open', project })
		made.push(['column', column])
		for (const [order, [key, dueDate]] of [['today', '2026-09-30'], ['earlier', '2026-09-29']].entries()) {
			const id = await createObject(api, 'task', {
				title: `Zone ${key} ${run}`,
				status: 'open',
				priority: 'normal',
				project,
				column,
				columnOrder: order,
				dueDate,
			})
			made.push(['task', id])
		}

		// 2026-09-30 20:00 in New York is 2026-10-01 00:00 UTC.
		await page.clock.install({ time: new Date('2026-10-01T00:00:00Z') })
		await page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
		const board = page.locator('[data-cy="kanban-board"]')
		await expect(board.getByTestId('task-card')).toHaveCount(2)

		const chip = (key: string) => board.locator(`[data-testid="task-card"][data-title="Zone ${key} ${run}"] .task-card__due-date-badge`)
		await expect(chip('today')).toContainText('Due soon')
		await expect(chip('today')).not.toContainText('Overdue')
		await expect(chip('earlier')).toContainText('Overdue')
	})
})
