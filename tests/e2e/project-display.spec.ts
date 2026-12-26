/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @e2e openspec/specs/project-display/spec.md
 *
 * How the project list shows a project's status and members: the status
 * label, the chip variant and the member count on each row.
 *
 * Three projects are real register objects (active, archived, completed, with
 * three, one and no members). The register refuses a status outside its enum
 * and a missing status, so the two rows that prove the fallbacks (an unknown
 * `on-hold` status without a members array, and an empty status) are added to
 * the list response the page reads; everything the page does with them is
 * the app's own code.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import {
	ADMIN_USER,
	adminApi,
	createObject,
	createUser,
	OBJECTS,
	removeObjects,
	removeUser,
} from './portfolio-api.ts'

const RUN = `pd${Date.now().toString(36).slice(-6)}`
const T = {
	active: `Actief ${RUN}`,
	archived: `Gearchiveerd ${RUN}`,
	completed: `Afgerond ${RUN}`,
	unknown: `Onbekend ${RUN}`,
	empty: `Leeg ${RUN}`,
}

let api: APIRequestContext
const made: Array<[string, string]> = []

test.beforeAll(async () => {
	api = await adminApi()
	// A project member must be an existing account (the register answers 422).
	await createUser(api, `bram-${RUN}`)
	await createUser(api, `carol-${RUN}`)
	const add = async (title: string, status: string, members: string[]) => {
		// A new project starts active (the register's lifecycle); the others move there.
		const id = await createObject(api, 'project', {
			title,
			status: 'active',
			owner: ADMIN_USER,
			members,
		})
		made.push(['project', id])
		if (status !== 'active') {
			const res = await api.patch(`${OBJECTS}/project/${id}`, {
				data: { status },
			})
			expect(
				res.ok(),
				`project to ${status}: ${res.status()} ${await res.text()}`,
			).toBe(true)
		}
	}
	await add(T.active, 'active', [ADMIN_USER, `bram-${RUN}`, `carol-${RUN}`])
	await add(T.archived, 'archived', [ADMIN_USER])
	await add(T.completed, 'completed', [])
})

test.afterAll(async () => {
	await removeObjects(api, made)
	await removeUser(api, `bram-${RUN}`)
	await removeUser(api, `carol-${RUN}`)
	await api.dispose()
})

/**
 * Add the two fallback rows to the project list the page reads. The store
 * reads through OpenRegister's batched endpoint, one entry per schema.
 */
async function withFallbackRows(page: Page): Promise<void> {
	await page.route('**/apps/openregister/api/v1/objects/reads', async (route) => {
		const asked = JSON.parse(route.request().postData() ?? '{}')?.reads ?? []
		const response = await route.fetch()
		const body = await response.json()
		asked.forEach((read: { schema?: string, query?: string }, i: number) => {
			const data = body?.results?.[i]?.data
			if (read.schema !== 'project' || !Array.isArray(data?.results) || !/_page=1(&|$)/.test(read.query ?? '_page=1')) {
				return
			}
			data.results.push(
				{ id: '00000000-0000-4000-8000-0000000000a1', title: T.unknown, status: 'on-hold', owner: ADMIN_USER },
				{ id: '00000000-0000-4000-8000-0000000000a2', title: T.empty, status: '', owner: ADMIN_USER, members: [ADMIN_USER, 'x', 'y', 'z'] },
			)
		})
		await route.fulfill({ response, json: body })
	})
}

async function openList(page: Page): Promise<void> {
	await withFallbackRows(page)
	await page.goto(new URL('projects', PLANNINQ_ROOT).toString())
	await page.getByRole('textbox', { name: 'Search projects' }).fill(RUN)
	await expect(row(page, T.active)).toBeVisible({ timeout: 30_000 })
}

function row(page: Page, title: string): Locator {
	return page.locator('li.project-list-item', {
		has: page.locator('.project-list-item__title', { hasText: title }),
	})
}

/** The label and the NcChip variant class of a row's status chip. */
async function chip(
	page: Page,
	title: string,
): Promise<{ text: string, classes: string }> {
	const c = row(page, title).locator('.project-list-item__status')
	await expect(c).toBeVisible()
	return {
		text: (await c.innerText()).trim(),
		classes: (await c.getAttribute('class')) ?? '',
	}
}

test.describe('project status on the list', () => {
	test('an active project reads Active on a success chip', async ({
		page,
	}) => {
		// @e2e project-display::active-status
		// @e2e project-display::active-status-is-a-success-chip
		await openList(page)
		const c = await chip(page, T.active)
		expect(c.text).toBe('Active')
		expect(c.classes).toContain('nc-chip--success')
	})

	test('an archived project reads Archived on a warning chip', async ({
		page,
	}) => {
		// @e2e project-display::archived-status
		// @e2e project-display::archived-status-is-a-warning-chip
		await openList(page)
		const c = await chip(page, T.archived)
		expect(c.text).toBe('Archived')
		expect(c.classes).toContain('nc-chip--warning')
	})

	test('a completed project reads Completed on the default chip', async ({
		page,
	}) => {
		// @e2e project-display::completed-status
		// @e2e project-display::completed-status-is-a-default-chip
		await openList(page)
		const c = await chip(page, T.completed)
		expect(c.text).toBe('Completed')
		// NcChip's default variant is `secondary`; neither success nor warning.
		expect(c.classes).toContain('nc-chip--secondary')
		expect(c.classes).not.toMatch(/nc-chip--(success|warning|error)/)
	})

	test('an unknown status shows its raw value on the default chip', async ({
		page,
	}) => {
		// @e2e project-display::unknown-status-falls-back-to-raw-value
		// @e2e project-display::unknown-status-is-a-default-chip
		await openList(page)
		const c = await chip(page, T.unknown)
		expect(c.text).toBe('on-hold')
		expect(c.classes).toContain('nc-chip--secondary')
		expect(c.classes).not.toMatch(/nc-chip--(success|warning|error)/)
	})

	test('an empty status reads Active', async ({ page }) => {
		// @e2e project-display::empty-status-falls-back-to-active
		await openList(page)
		expect((await chip(page, T.empty)).text).toBe('Active')
	})
})

test.describe('project members on the list', () => {
	test('a project with three members shows 3 members', async ({ page }) => {
		// @e2e project-display::project-with-members
		await openList(page)
		const badge = row(page, T.active)
			.locator('.project-list-item__badge')
			.first()
		await expect(badge).toHaveText(/^\s*3 members\s*$/)
		await expect(badge).toHaveAttribute('aria-label', '3 members')
	})

	test('a project without a members array shows 0 members', async ({
		page,
	}) => {
		// @e2e project-display::project-with-no-members-array
		await openList(page)
		const badge = row(page, T.unknown)
			.locator('.project-list-item__badge')
			.first()
		await expect(badge).toHaveText(/^\s*0 members\s*$/)
		// Control: an empty array counts the same, and one member counts one.
		await expect(row(page, T.completed).locator('.project-list-item__badge').first()).toHaveText(/^\s*0 members\s*$/)
		await expect(row(page, T.archived).locator('.project-list-item__badge').first()).toHaveAttribute('aria-label', '1 member')
	})
})
