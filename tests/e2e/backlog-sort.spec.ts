/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for sorting the backlog by due date (openspec/specs/backlog).
 *
 *   @e2e backlog::sort-by-due-date
 */

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)

test('sorting the backlog by due date lists 1, 2, 3 October and turns dragging off with a hint', async ({ page }) => {
	const api = await adminApi()
	const made: Array<[string, string]> = []
	try {
		const project = await createObject(api, 'project', { title: `Backlog sort ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER], startDate: '2026-01-01', endDate: '2027-12-31' })
		made.push(['project', project])
		// Created in the order 3, 1, 2 October, so rank order differs from due order.
		for (const day of ['03', '01', '02']) {
			made.push(['task', await createObject(api, 'task', { title: `Due ${day} ${RUN}`, project, assignedTo: ADMIN_USER, status: 'open', dueDate: `2027-10-${day}` })])
		}
		await page.goto(new URL(`projects/${project}/backlog`, PLANNINQ_ROOT).toString())
		const rows = page.getByTestId('backlog-row')
		const titles = () => rows.evaluateAll((els) => els.map((el) => el.getAttribute('data-title')))
		await expect(rows).toHaveCount(3, { timeout: 30_000 })
		await expect(rows.first()).toHaveAttribute('draggable', 'true')
		await expect(page.getByText('Sort by rank to reorder')).toHaveCount(0)

		await page.getByTestId('backlog-sort').click()
		await page.getByRole('option', { name: 'Due date' }).click()

		await expect.poll(titles).toEqual([`Due 01 ${RUN}`, `Due 02 ${RUN}`, `Due 03 ${RUN}`])
		await expect(page.getByText('Sort by rank to reorder')).toBeVisible()
		for (let i = 0; i < 3; i++) {
			await expect(rows.nth(i)).toHaveAttribute('draggable', 'false')
		}
	} finally {
		await removeObjects(api, made)
		await api.dispose()
	}
})
