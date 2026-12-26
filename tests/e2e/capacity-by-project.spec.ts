/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the per-project capacity summary on the Portfolio view
 * (openspec/specs/capacity-planning-resource).
 *
 *   @e2e capacity-planning-resource::view-capacity-across-my-projects
 *   @e2e capacity-planning-resource::closed-tasks-are-excluded-from-openoverdue-counts
 *   @e2e capacity-planning-resource::overdue-counts-only-open-tasks-past-their-due-date
 */

import { expect, test } from '@playwright/test'
import { inputByTestId, PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, createUser, removeObjects, removeUser } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)
const SECOND = `cap-${RUN}`
const PAST = '2020-01-15'

test('the by-project view lists members, open and overdue per project, counts closed work in neither and sizes a bar by open tasks', async ({ page }) => {
	const api = await adminApi()
	const made: Array<[string, string]> = []
	try {
		await createUser(api, SECOND)
		const project = async (title: string, members: string[]) => {
			const id = await createObject(api, 'project', { title: `${title} ${RUN}`, status: 'active', owner: ADMIN_USER, members, startDate: '2020-01-01', endDate: '2099-12-31' })
			made.push(['project', id])
			return id
		}
		const task = async (projectId: string, data: object) => {
			made.push(['task', await createObject(api, 'task', { title: `Task ${RUN}`, project: projectId, assignedTo: ADMIN_USER, ...data })])
		}
		const big = await project('Capacity big', [ADMIN_USER, SECOND])
		const small = await project('Capacity small', [ADMIN_USER])
		// Open and overdue, in progress and not due, open and due far ahead: 3 open, 1 overdue.
		await task(big, { status: 'open', dueDate: PAST })
		await task(big, { status: 'in_progress' })
		await task(big, { status: 'open', dueDate: '2099-01-01' })
		// Past their due date, but closed: they count in neither column.
		await task(big, { status: 'done', dueDate: PAST })
		await task(big, { status: 'cancelled', dueDate: PAST })
		await task(small, { status: 'open' })

		await page.goto(new URL('portfolio', PLANNINQ_ROOT).toString())
		for (const name of [`Capacity big ${RUN}`, `Capacity small ${RUN}`]) {
			await inputByTestId(page, 'capacity-project-filter').fill(name)
			await page.getByRole('option').filter({ hasText: name }).click()
		}
		await page.getByTestId('capacity-view-project').click()

		const rows = page.getByTestId('capacity-project-row')
		await expect(rows).toHaveCount(2, { timeout: 30_000 })
		const bigRow = rows.filter({ hasText: `Capacity big ${RUN}` })
		const smallRow = rows.filter({ hasText: `Capacity small ${RUN}` })
		await expect(bigRow.locator('td').nth(0)).toHaveText('2')
		await expect(bigRow.locator('td').nth(1)).toHaveText('3')
		await expect(bigRow.locator('td').nth(2)).toHaveText('1')
		await expect(smallRow.locator('td').nth(0)).toHaveText('1')
		await expect(smallRow.locator('td').nth(1)).toHaveText('1')
		await expect(smallRow.locator('td').nth(2)).toHaveText('0')

		// A bar per project, sized by its open task count: 3 open is wider than 1.
		const bigBar = bigRow.locator('.portfolio__bar')
		const smallBar = smallRow.locator('.portfolio__bar')
		await expect(bigBar).toHaveAttribute('aria-label', 'Open tasks: 3')
		await expect(smallBar).toHaveAttribute('aria-label', 'Open tasks: 1')
		const width = async (bar) => (await bar.boundingBox())?.width ?? 0
		expect(await width(bigBar)).toBeGreaterThan(await width(smallBar))
	} finally {
		await removeObjects(api, made)
		await removeUser(api, SECOND)
		await api.dispose()
	}
})
