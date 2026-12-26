/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for live updates on the board (board-live-updates 1.3): a card
 * a colleague moves in another browser moves on an open board without a
 * reload. Without notify_push the board falls back to polling the task
 * collection every 30 seconds, so the wait allows one full poll.
 *
 *   @e2e realtime-updates::a-colleague-moves-a-card
 *   @e2e realtime-updates::a-card-being-dragged-stays-under-the-pointer
 */

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)

test.describe('Board live updates', () => {
	test.describe.configure({ timeout: 180_000 })

	test('a colleague\'s move shows on the board without a reload', async ({ browser, page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const project = await createObject(api, 'project', { title: `Live ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
			made.push(['project', project])
			const todo = await createObject(api, 'column', { title: 'To do', project, order: 0, status: 'open' })
			made.push(['column', todo])
			const doing = await createObject(api, 'column', { title: 'Doing', project, order: 1, status: 'in_progress' })
			made.push(['column', doing])
			const title = `Live card ${RUN}`
			made.push(['task', await createObject(api, 'task', { title, project, column: todo, columnOrder: 0, status: 'open' })])

			const boardUrl = new URL(`projects/${project}`, PLANNINQ_ROOT).toString()
			const inColumn = (target, column: string) => target.locator(`section.kanban-column[data-column="${column}"]`).locator(`[data-testid="task-card"][data-title="${title}"]`)
			await page.goto(boardUrl)
			await expect(inColumn(page, 'To do')).toHaveCount(1, { timeout: 30_000 })
			let navigations = 0
			page.on('framenavigated', (frame) => {
				if (frame === page.mainFrame()) {
					navigations++
				}
			})

			const colleague = await browser.newContext({ storageState: 'tests/e2e/.auth/admin.json' })
			const other = await colleague.newPage()
			await other.goto(boardUrl)
			await expect(inColumn(other, 'To do')).toHaveCount(1, { timeout: 30_000 })
			await inColumn(other, 'To do').getByRole('button', { name: 'Move task to another column' }).click()
			await other.getByRole('menuitem', { name: 'Doing' }).click()
			await expect(inColumn(other, 'Doing')).toHaveCount(1)
			await colleague.close()

			await expect(inColumn(page, 'Doing')).toHaveCount(1, { timeout: 75_000 })
			await expect(inColumn(page, 'To do')).toHaveCount(0)
			expect(navigations).toBe(0)
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})

	// @e2e realtime-updates::a-card-being-dragged-stays-under-the-pointer
	test('a held card keeps its title until it is let go, while the others follow the read', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const project = await createObject(api, 'project', { title: `Drag ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
			made.push(['project', project])
			const todo = await createObject(api, 'column', { title: 'To do', project, order: 0, status: 'open' })
			made.push(['column', todo])
			const held = `Bouwtekening controleren ${RUN}`
			const other = `Vergunning lezen ${RUN}`
			const heldId = await createObject(api, 'task', { title: held, project, column: todo, columnOrder: 0, status: 'open' })
			made.push(['task', heldId])
			const otherId = await createObject(api, 'task', { title: other, project, column: todo, columnOrder: 1, status: 'open' })
			made.push(['task', otherId])

			const card = (title: string) => page.locator(`section.kanban-column[data-column="To do"] [data-testid="task-card"][data-title="${title}"]`)
			await page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
			await expect(card(held)).toHaveCount(1, { timeout: 30_000 })
			await expect(card(other)).toHaveCount(1)

			// Anna picks the card up; Bram renames both tasks meanwhile.
			await card(held).dispatchEvent('dragstart')
			for (const [id, title] of [[heldId, `${held} (v2)`], [otherId, `${other} (v2)`]]) {
				const res = await api.patch(`${OBJECTS}/task/${id}`, { data: { title } })
				expect(res.ok(), `rename task: ${res.status()}`).toBe(true)
			}

			// The live read arrives (the other card shows its new title) while the
			// held card stays as Anna holds it.
			await expect(card(`${other} (v2)`)).toHaveCount(1, { timeout: 75_000 })
			await expect(card(held)).toHaveCount(1)
			await expect(card(`${held} (v2)`)).toHaveCount(0)

			// Letting go shows the title Bram gave it.
			await card(held).dispatchEvent('dragend')
			await expect(card(`${held} (v2)`)).toHaveCount(1, { timeout: 30_000 })
			await expect(card(held)).toHaveCount(0)
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})
})
