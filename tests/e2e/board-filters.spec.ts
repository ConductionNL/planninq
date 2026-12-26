/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the board filter bar and saved filters (boards-filters).
 *
 *   @e2e board-filters::only-urgent-work
 *   @e2e board-filters::my-tasks
 *   @e2e board-filters::everything-not-assigned-to-me
 *   @e2e board-filters::send-the-view-to-a-colleague
 *   @e2e board-filters::a-shared-saved-filter
 *   @e2e board-filters::a-private-saved-filter
 *
 * The first test saves, applies, renames and deletes a filter as its owner;
 * the second signs in as a second project member to see what a shared and a
 * private saved filter look like to someone who did not save them.
 */

import { expect, test } from '@playwright/test'
import { signedInPage } from './fresh-user.ts'
import { inputByTestId, PLANNINQ_ROOT, switchByTestId } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)
const BRAM = `bram-${RUN}`

test.describe('Board filters', () => {
	// @e2e kanban-board::board-filter
	test('filter by priority and assignee, is not, a reload and a copied link keep it, and a saved filter round-trips', async ({ page, context }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			// A task is only given to a member who exists: the server refuses anyone else (422).
			const bram = await api.post('/ocs/v2.php/cloud/users', { data: { userid: BRAM, password: `Planninq-e2e-${RUN}!` }, headers: { 'OCS-APIRequest': 'true' } })
			expect(bram.ok(), `user ${BRAM}: ${bram.status()}`).toBe(true)
			const project = await createObject(api, 'project', { title: `Filters ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, BRAM] })
			made.push(['project', project])
			const column = await createObject(api, 'column', { title: 'To do', project, order: 0, status: 'open' })
			made.push(['column', column])
			const rows: Array<[string, string, string]> = [
				['U1', 'urgent', ADMIN_USER],
				['U2', 'urgent', BRAM],
				['N1', 'normal', ADMIN_USER],
				['N2', 'normal', ADMIN_USER],
				['N3', 'normal', BRAM],
				['N4', 'normal', ''],
				['N5', 'normal', ''],
			]
			for (const [title, priority, assignedTo] of rows) {
				made.push(['task', await createObject(api, 'task', { title: `${title} ${RUN}`, project, column, columnOrder: 0, status: 'open', priority, assignedTo })])
			}

			await page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
			const cards = page.getByTestId('task-card')
			await expect(cards).toHaveCount(7)

			// Only urgent work.
			await page.getByTestId('filter-priority').click()
			await page.getByRole('option').filter({ hasText: 'Urgent' }).click()
			await page.keyboard.press('Escape')
			await expect(cards).toHaveCount(2)
			await expect(page.getByTestId('filter-count')).toContainText('Showing 2 of 7 tasks')
			await page.getByTestId('filter-clear').click()
			await expect(cards).toHaveCount(7)

			// My tasks, then everything not assigned to me (unassigned included).
			await page.getByTestId('filter-assignee').click()
			await page.getByRole('option').filter({ hasText: 'Me' }).click()
			await page.keyboard.press('Escape')
			await expect(cards).toHaveCount(3)
			await page.getByTestId('filter-assignee-not').click()
			await expect(cards).toHaveCount(4)

			// A reload and a copied link open the same view.
			await page.reload()
			await expect(page.getByTestId('task-card')).toHaveCount(4)
			const colleague = await context.newPage()
			await colleague.goto(page.url())
			await expect(colleague.getByTestId('task-card')).toHaveCount(4)
			await colleague.close()

			// Save it, clear, apply it again, then rename and delete it.
			await page.getByTestId('saved-filters').click()
			await page.getByTestId('save-filter').click()
			await inputByTestId(page, 'saved-filter-name').fill(`Not mine ${RUN}`)
			await page.getByTestId('saved-filter-save').click()
			await page.getByTestId('filter-clear').click()
			await expect(cards).toHaveCount(7)
			await page.getByTestId('saved-filters').click()
			await page.getByRole('menuitem', { name: `Not mine ${RUN}`, exact: true }).click()
			await expect(cards).toHaveCount(4)
			await page.getByTestId('saved-filters').click()
			await page.getByRole('menuitem', { name: `Delete "Not mine ${RUN}"` }).click()
			await page.getByTestId('saved-filters').click()
			await expect(page.getByRole('menuitem', { name: `Not mine ${RUN}`, exact: true })).toHaveCount(0)
		} finally {
			await removeObjects(api, made)
			await api.delete(`/ocs/v2.php/cloud/users/${BRAM}`, { headers: { 'OCS-APIRequest': 'true' }, failOnStatusCode: false })
		}
	})

	test('a shared saved filter reaches another member, read-only, and a private one does not', async ({ page, browser }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		const bram = `bram2-${RUN}`
		const password = `Planninq-e2e-${RUN}!`
		try {
			const res = await api.post('/ocs/v2.php/cloud/users', { data: { userid: bram, password }, headers: { 'OCS-APIRequest': 'true' } })
			expect(res.ok(), `user ${bram}: ${res.status()}`).toBe(true)
			const project = await createObject(api, 'project', { title: `Gedeeld ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, bram] })
			made.push(['project', project])
			const column = await createObject(api, 'column', { title: 'To do', project, order: 0, status: 'open' })
			made.push(['column', column])
			for (const [title, priority] of [['Juridisch 1', 'urgent'], ['Juridisch 2', 'urgent'], ['Overig 1', 'normal'], ['Overig 2', 'normal']]) {
				made.push(['task', await createObject(api, 'task', { title: `${title} ${RUN}`, project, column, columnOrder: 0, status: 'open', priority })])
			}

			// Anna (the admin) saves one filter shared with the project and one private.
			await page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
			const cards = page.getByTestId('task-card')
			await expect(cards).toHaveCount(4)
			await page.getByTestId('filter-priority').click()
			await page.getByRole('option').filter({ hasText: 'Urgent' }).click()
			await page.keyboard.press('Escape')
			await expect(cards).toHaveCount(2)
			const shared = `Overdue legal work ${RUN}`
			const mine = `My follow-ups ${RUN}`
			for (const [name, share] of [[shared, true], [mine, false]] as Array<[string, boolean]>) {
				await page.getByTestId('saved-filters').click()
				await page.getByRole('menuitem', { name: 'Save filter' }).click()
				await inputByTestId(page, 'saved-filter-name').fill(name)
				if (share) {
					await switchByTestId(page, 'saved-filter-shared').click()
				}
				await page.getByTestId('saved-filter-save').click()
				await expect(page.getByTestId('saved-filter-save')).toHaveCount(0)
			}
			// Control: the owner sees both and may rename and delete them.
			await page.getByTestId('saved-filters').click()
			await expect(page.getByRole('menuitem', { name: shared, exact: true })).toBeVisible()
			await expect(page.getByRole('menuitem', { name: mine, exact: true })).toBeVisible()
			await expect(page.getByRole('menuitem', { name: `Delete "${shared}"` })).toBeVisible()
			await page.keyboard.press('Escape')

			// Bram, a member of the same project, opens the same board.
			const b = await signedInPage(browser, bram, password)
			await b.page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
			const bCards = b.page.getByTestId('task-card')
			await expect(bCards).toHaveCount(4, { timeout: 30_000 })
			await b.page.getByTestId('saved-filters').click()
			await expect(b.page.getByRole('menuitem', { name: shared, exact: true })).toBeVisible()
			// The private one is not listed, and the shared one offers no rename or delete.
			await expect(b.page.getByRole('menuitem', { name: mine, exact: true })).toHaveCount(0)
			await expect(b.page.getByRole('menuitem', { name: `Rename "${shared}"` })).toHaveCount(0)
			await expect(b.page.getByRole('menuitem', { name: `Delete "${shared}"` })).toHaveCount(0)
			// Applying it filters his board.
			await b.page.getByRole('menuitem', { name: shared, exact: true }).click()
			await expect(bCards).toHaveCount(2)
			await expect(bCards.filter({ hasText: 'Overig' })).toHaveCount(0)
			await b.context.close()
		} finally {
			const list = await api.get('/index.php/apps/openregister/api/objects/planninq/boardFilter', { params: { _limit: 100 } })
			if (list.ok()) {
				for (const f of (await list.json()).results ?? []) {
					if (String(f.name ?? '').endsWith(RUN)) {
						made.push(['boardFilter', f.id ?? f['@self']?.id])
					}
				}
			}
			await removeObjects(api, made)
			await api.delete(`/ocs/v2.php/cloud/users/${bram}`, { headers: { 'OCS-APIRequest': 'true' }, failOnStatusCode: false })
		}
	})
})
