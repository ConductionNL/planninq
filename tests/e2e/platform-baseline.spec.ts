/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for platform-baseline (openspec/specs/platform-baseline/spec.md):
 *
 *   @e2e platform-baseline::a-screen-reader-user-hears-the-column-count
 *   @e2e platform-baseline::two-factor-sign-in-is-enforced
 *   @e2e platform-baseline::an-administrator-reviews-the-installation
 *
 * The board tests build their own project. The two-factor test enforces a
 * second factor for a group of its own only, signs in as a member of that
 * group with the password alone, and switches the enforcement back off in a
 * `finally` (the admin is never in the group). The enforcement endpoint asks
 * for the admin's password, so it is called with the admin's credentials.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { Buffer } from 'node:buffer'

import { expect, request, test } from '@playwright/test'
import { BASE_URL } from './base-url.ts'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, createUser, OBJECTS, removeObjects, removeUser } from './portfolio-api.ts'

const RUN = `pb${Date.now().toString(36).slice(-6)}`

let api: APIRequestContext
let made: Array<[string, string]> = []

test.beforeEach(async () => {
	api = await adminApi()
	made = []
})

test.afterEach(async () => {
	await removeObjects(api, made)
	await api.dispose()
})

/** A board with To do, In progress (three cards) and Done; returns the ids. */
async function board(): Promise<{ id: string, columns: Record<string, string>, first: string }> {
	const id = await createObject(api, 'project', { title: `Toegankelijk ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
	made.push(['project', id])
	const columns: Record<string, string> = {}
	for (const [order, [title, status, type]] of [['To do', 'open', 'active'], ['In progress', 'in_progress', 'active'], ['Done', 'done', 'done']].entries()) {
		const column = await createObject(api, 'column', { title, order, status, type, project: id })
		made.push(['column', column])
		columns[title] = column
	}
	let first = ''
	for (const n of [1, 2, 3]) {
		const task = await createObject(api, 'task', { title: `Bezig ${n} ${RUN}`, status: 'in_progress', project: id, column: columns['In progress'], columnOrder: n })
		made.push(['task', task])
	}
	first = await createObject(api, 'task', { title: `Toetsenbord ${RUN}`, status: 'open', project: id, column: columns['To do'], columnOrder: 0 })
	made.push(['task', first])
	return { id, columns, first }
}

/** Open a board once its cards are drawn. */
async function openBoard(page: Page, id: string, cards: number): Promise<Locator> {
	await page.goto(new URL(`projects/${id}`, PLANNINQ_ROOT).toString())
	const kanban = page.locator('[data-cy="kanban-board"]')
	await expect(kanban.getByTestId('task-card')).toHaveCount(cards)
	return kanban
}

test.describe('Keyboard and screen reader on the board', () => {
	test('the In progress column is a region named by its title that carries its count 3', async ({ page }) => {
		// @e2e platform-baseline::a-screen-reader-user-hears-the-column-count
		const b = await board()
		await openBoard(page, b.id, 4)
		const region = page.getByRole('region', { name: 'In progress', exact: true })
		await expect(region).toHaveCount(1)
		await expect(region.getByTestId('column-count')).toHaveText(/^\s*3\s*$/)
		const tree = await region.ariaSnapshot()
		expect(tree).toMatch(/region "In progress"/)
		expect(tree).toMatch(/\b3\b/)
	})
})

test.describe('The Nextcloud session guards planninq', () => {
	test('with a second factor enforced, a password-only sign-in reaches no planninq page or API route', async ({ browser }) => {
		// @e2e platform-baseline::two-factor-sign-in-is-enforced
		test.setTimeout(120_000)
		const user = `zweitfaktor-${RUN}`
		const group = `planninq-2fa-${RUN}`
		const admin = await request.newContext({
			baseURL: BASE_URL,
			// Sent with every request: Nextcloud answers 403, not a 401 challenge, without it.
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Authorization: `Basic ${Buffer.from(`${process.env.NC_ADMIN_USER ?? ADMIN_USER}:${process.env.NC_ADMIN_PASS ?? 'admin'}`).toString('base64')}`,
			},
		})
		await createUser(api, user)
		expect((await admin.post('/ocs/v2.php/cloud/groups', { form: { groupid: group } })).ok()).toBe(true)
		expect((await admin.post(`/ocs/v2.php/cloud/users/${user}/groups`, { form: { groupid: group } })).ok()).toBe(true)
		const before = await (await admin.get('/settings/api/admin/twofactorauth')).json()
		const context = await browser.newContext({ baseURL: BASE_URL, storageState: { cookies: [], origins: [] } })
		try {
			const enforce = await admin.put('/settings/api/admin/twofactorauth', { data: { enforced: true, enforcedGroups: [group], excludedGroups: [] } })
			expect(enforce.ok(), `enforce: ${enforce.status()}`).toBe(true)

			const page = await context.newPage()
			await page.goto('/index.php/login')
			await page.locator('input[name="user"]').fill(user)
			await page.locator('input[name="password"]').fill(`Planninq-e2e-${user}!`)
			await page.locator('button[type="submit"]').first().click()
			await expect(page).toHaveURL(/\/login\/(selectchallenge|setupchallenge|challenge)/, { timeout: 30_000 })

			// A planninq page sends the person back to the second factor.
			await page.goto(new URL('projects', PLANNINQ_ROOT).toString())
			await expect(page).toHaveURL(/\/login\/(selectchallenge|setupchallenge|challenge)/)
			await expect(page.locator('#content.app-planninq, #app-content-vue')).toHaveCount(0)

			// An API route serves nothing either.
			const res = await page.request.get('/index.php/apps/planninq/api/settings', { failOnStatusCode: false, maxRedirects: 0 })
			expect(res.status()).not.toBe(200)
		} finally {
			await context.close()
			await admin.put('/settings/api/admin/twofactorauth', { data: { enforced: Boolean(before.enforced), enforcedGroups: before.enforcedGroups ?? [], excludedGroups: before.excludedGroups ?? [] } })
			await admin.delete(`/ocs/v2.php/cloud/groups/${group}`)
			await removeUser(api, user)
			await admin.dispose()
		}
	})

	test('the overview lists the setup warnings with their fixes, and planninq settings are in the same Administration area', async ({ page }) => {
		// @e2e platform-baseline::an-administrator-reviews-the-installation
		await page.goto('/index.php/settings/admin/overview')
		const heading = page.getByRole('heading', { name: /security (&|and) setup (warnings|checks)/i }).first()
		await expect(heading).toBeVisible({ timeout: 30_000 })
		// This sandbox (php -S, no HTTPS, no cron) always raises warnings.
		const warnings = page.locator('li.settings-setup-checks-item')
		await expect(warnings.first()).toBeVisible({ timeout: 30_000 })
		// Each warning names the check and says what to do about it.
		const first = warnings.first()
		await expect(first.locator('.settings-setup-checks-item__name')).toHaveText(/\S/)
		const lines = (await first.innerText()).split('\n').map((l) => l.trim()).filter(Boolean)
		expect(lines.length).toBeGreaterThanOrEqual(2)
		// The heading links the documentation of the checks.
		await expect(heading.getByRole('link')).toHaveAttribute('href', /admin-warnings/)

		const nav = page.locator('#app-navigation, #app-navigation-vue').first()
		const planninq = nav.getByRole('link', { name: /planninq/i }).first()
		await expect(planninq).toBeVisible()
		await planninq.click()
		await expect(page).toHaveURL(/\/settings\/admin\/planninq/)
		await expect(page.locator('#content').getByText(/planninq/i).first()).toBeVisible()
	})
})
