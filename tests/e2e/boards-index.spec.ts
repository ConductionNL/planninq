/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the Boards index (openspec/specs/portfolio-dashboard-pmo).
 *
 *   @e2e portfolio-dashboard-pmo::open-a-board-from-the-index
 *   @e2e portfolio-dashboard-pmo::only-member-projects-are-listed
 */

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, createUser, removeObjects, removeUser } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)
const OTHER = `brd-${RUN}`

test('the Boards index lists the projects the user is a member of, not the others, and a card opens that project\'s board', async ({ page }) => {
	const api = await adminApi()
	const made: Array<[string, string]> = []
	try {
		await createUser(api, OTHER)
		const project = async (title: string, members: string[]) => {
			const id = await createObject(api, 'project', { title: `${title} ${RUN}`, status: 'active', owner: members[0], members, startDate: '2020-01-01', endDate: '2099-12-31' })
			made.push(['project', id])
			return id
		}
		const mine = await project('Boards mine', [ADMIN_USER, OTHER])
		await project('Boards theirs', [OTHER])

		await page.goto(new URL('boards', PLANNINQ_ROOT).toString())
		const cards = page.locator('.boards__card')
		const card = cards.filter({ hasText: `Boards mine ${RUN}` })
		await expect(card).toHaveCount(1, { timeout: 30_000 })
		// Member of one, not of the other: only the first is listed.
		await expect(cards.filter({ hasText: `Boards theirs ${RUN}` })).toHaveCount(0)

		// Activating the card opens that project's board.
		await card.click()
		await expect(page).toHaveURL(new RegExp(`/projects/${mine}(?:[/?#]|$)`))
	} finally {
		await removeObjects(api, made)
		await removeUser(api, OTHER)
		await api.dispose()
	}
})
