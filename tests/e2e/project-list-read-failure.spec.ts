/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for a failed project-list read.
 *
 *   @e2e project-delivery::a-failed-read-is-reported-not-rendered-as-empty
 *
 * The object API answers 500 for the project collection; the list must say
 * it could not load and must not show the "No projects yet" empty state.
 */

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'

test.describe('Project list read failure', () => {
	// @e2e project-delivery::a-failed-read-is-reported-not-rendered-as-empty
	test('a failed read is reported, not rendered as empty', async ({ page }) => {
		await page.route('**/api/objects/planninq/project?**', async (route) => {
			if (route.request().method() !== 'GET') {
				await route.continue()
				return
			}
			await route.fulfill({ status: 500, contentType: 'application/json', body: JSON.stringify({ message: 'boom' }) })
		})
		await page.goto(new URL('projects', PLANNINQ_ROOT).toString())
		await expect(page.getByText('Could not load projects')).toBeVisible()
		await expect(page.getByRole('button', { name: 'Retry' })).toBeVisible()
		await expect(page.getByText('No projects yet')).toHaveCount(0)
	})
})
