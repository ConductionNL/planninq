/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E (UI-only) coverage for the empty My tasks page (openspec/specs/my-work/spec.md):
 *
 *   @e2e my-work::nothing-assigned
 *
 * A freshly created user has no tasks assigned or shared, signs in and opens My tasks.
 */

import { expect, test } from '@playwright/test'
import { signedInPage } from './fresh-user.ts'
import { PLANNINQ_ROOT } from './nav.ts'
import { adminApi, createUser, removeUser } from './portfolio-api.ts'

const BRAM = 'my-work-empty-bram'

test.describe('My tasks — nothing assigned', () => {
	test.beforeEach(async () => {
		const api = await adminApi()
		await removeUser(api, BRAM)
		await createUser(api, BRAM)
		await api.dispose()
	})

	test.afterEach(async () => {
		const api = await adminApi()
		await removeUser(api, BRAM)
		await api.dispose()
	})

	// @e2e my-work::nothing-assigned
	test('a user with no tasks sees "No tasks assigned to you" and a Browse projects action that opens the projects', async ({ browser }) => {
		const { context, page } = await signedInPage(browser, BRAM, `Planninq-e2e-${BRAM}!`)
		try {
			await page.goto(new URL('my-tasks', PLANNINQ_ROOT).toString())
			const empty = page.getByTestId('my-work-empty')
			await expect(empty).toBeVisible({ timeout: 30_000 })
			await expect(empty).toContainText('No tasks assigned to you')
			const browse = page.getByTestId('my-work-browse')
			await expect(browse).toHaveText('Browse projects')
			await browse.click()
			await expect(page).toHaveURL(/\/projects\/?$/)
		} finally {
			await context.close()
		}
	})
})
