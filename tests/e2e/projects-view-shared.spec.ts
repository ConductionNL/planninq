/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for a cross-project view shared with a second person
 * (boards-cross-project-board).
 *
 *   @e2e cross-project-view::a-view-appears-for-the-person-it-is-shared-with
 *
 * The admin owns the view and adds Ben, a regular user the spec creates, to
 * its members; Ben signs in on a context of his own with an empty storage
 * state. A member's OpenRegister read needs a database that evaluates the
 * `members $contains $userId` rule (Postgres or MySQL, as CI runs).
 */

import { expect, test } from '@playwright/test'
import { signedInPage } from './fresh-user.ts'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, createUser, removeObjects, removeUser } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)

test.describe('A cross-project view shared with a second person', () => {
	test('Ben sees the view under Cross-project views and cannot edit or delete it', async ({ browser }) => {
		test.setTimeout(120_000)
		const api = await adminApi()
		const ben = `ben-${RUN}`
		const made: Array<[string, string]> = []
		try {
			await createUser(api, ben)
			const servers = await createObject(api, 'project', { title: `Servers ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, ben] })
			const workplace = await createObject(api, 'project', { title: `Workplace ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, ben] })
			made.push(['project', servers], ['project', workplace])

			// GIVEN the owner of "IT operations" who adds Ben to it.
			const view = await createObject(api, 'boardView', { title: `IT operations ${RUN}`, projects: [servers, workplace], owner: ADMIN_USER, members: [ben] })
			made.unshift(['boardView', view])

			// WHEN Ben opens the Borden page.
			const { context, page } = await signedInPage(browser, ben, `Planninq-e2e-${ben}!`)
			await page.goto(new URL('boards', PLANNINQ_ROOT).toString())

			// THEN "IT operations" is listed under "Cross-project views" for Ben.
			const card = page.getByTestId('cross-project-views').getByTestId('view-card').filter({ hasText: `IT operations ${RUN}` })
			await expect(card).toBeVisible({ timeout: 30_000 })

			// AND Ben's view page offers no "Edit" or "Delete".
			await page.goto(new URL(`boards/views/${view}`, PLANNINQ_ROOT).toString())
			await expect(page.getByTestId('view-title')).toHaveText(`IT operations ${RUN}`, { timeout: 30_000 })
			await expect(page.getByTestId('view-edit')).toHaveCount(0)
			await expect(page.getByTestId('view-delete')).toHaveCount(0)
			await context.close()
		} finally {
			await removeObjects(api, made)
			await removeUser(api, ben)
			await api.dispose()
		}
	})
})
