/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the status-filter chips above the project list.
 *
 *   @e2e project-display::filter-chip-definitions
 *
 * The chips are read in order from the page, and each of the first four is
 * pressed to prove its filter value: Active shows only active projects,
 * Archived only archived ones, Completed only completed ones, All shows every one.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = `fc${Date.now().toString(36).slice(-6)}`
const T = {
	active: `Actief ${RUN}`,
	archived: `Gearchiveerd ${RUN}`,
	completed: `Afgerond ${RUN}`,
}

let api: APIRequestContext
const made: Array<[string, string]> = []

test.beforeAll(async () => {
	api = await adminApi()
	for (const [status, title] of [['active', T.active], ['archived', T.archived], ['completed', T.completed]] as const) {
		// A new project starts active (the register's lifecycle); the others move there.
		const id = await createObject(api, 'project', { title, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
		made.push(['project', id])
		if (status !== 'active') {
			const res = await api.patch(`${OBJECTS}/project/${id}`, { data: { status } })
			expect(res.ok(), `project to ${status}: ${res.status()}`).toBe(true)
		}
	}
})

test.afterAll(async () => {
	await removeObjects(api, made)
	await api.dispose()
})

function chips(page: Page): Locator {
	return page.locator('.project-list__actions [role="button"][aria-pressed]')
}

function project(page: Page, title: string): Locator {
	return page.locator('li.project-list-item', { has: page.locator('.project-list-item__title', { hasText: title }) })
}

test('the status chips are All, Active, Archived and Completed, in that order, each filtering by its own status', async ({ page }) => {
	// @e2e project-display::filter-chip-definitions
	await page.goto(new URL('projects', PLANNINQ_ROOT).toString())
	await page.getByRole('textbox', { name: 'Search projects' }).fill(RUN)
	await expect(project(page, T.active)).toBeVisible({ timeout: 30_000 })

	// The first four chips, in order, with the translated labels; All starts pressed.
	await expect(chips(page)).toHaveCount(6)
	const labels = (await chips(page).allInnerTexts()).map((text) => text.trim())
	expect(labels.slice(0, 4)).toEqual(['All', 'Active', 'Archived', 'Completed'])
	await expect(chips(page).nth(0)).toHaveAttribute('aria-pressed', 'true')
	for (const title of Object.values(T)) {
		await expect(project(page, title)).toBeVisible()
	}

	const expectOnly = async (chip: number, shown: string) => {
		await chips(page).nth(chip).click()
		await expect(chips(page).nth(chip)).toHaveAttribute('aria-pressed', 'true')
		await expect(project(page, shown)).toBeVisible()
		for (const title of Object.values(T).filter((other) => other !== shown)) {
			await expect(project(page, title)).toHaveCount(0)
		}
	}
	await expectOnly(1, T.active)
	await expectOnly(2, T.archived)
	await expectOnly(3, T.completed)

	// All clears the filter again.
	await chips(page).nth(0).click()
	for (const title of Object.values(T)) {
		await expect(project(page, title)).toBeVisible()
	}
})
