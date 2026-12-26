/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the project list's empty and error states and the columns a
 * new project gets when no administrator configured them
 * (openspec/specs/projects).
 *
 *   @e2e projects::empty-project-list
 *   @e2e projects::error-state-on-list-fetch
 *   @e2e projects::default-column-fallback
 */

import { expect, test } from '@playwright/test'
import { signedInPage } from './fresh-user.ts'
import { PLANNINQ_ROOT } from './nav.ts'
import { adminApi, createUser, OBJECTS, removeObjects, removeUser } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)
const PROJECTS = new URL('projects', PLANNINQ_ROOT).toString()
const FALLBACK = ['To do', 'In progress', 'Review', 'Done']

/**
 * A read of the project collection: through OpenRegister's batched reads
 * endpoint, or the plain collection URL it falls back to.
 *
 * @param url The request URL.
 * @param body The request body.
 */
function readsProjects(url: string, body: string): boolean {
	return (/\/objects\/reads/.test(url) && body.includes('"schema":"project"'))
		|| /\/api\/(v1\/)?objects\/planninq\/project(\?|$)/.test(url)
}

test.describe('Projects: empty, error and default columns', () => {
	test.describe.configure({ timeout: 180_000 })

	test('a user in no project sees No projects yet with Create your first project, which opens the creation dialog', async ({ browser }) => {
		const api = await adminApi()
		const uid = `noproj-list-${RUN}`
		await createUser(api, uid)
		const { context, page } = await signedInPage(browser, uid, `Planninq-e2e-${uid}!`)
		try {
			await page.goto(PROJECTS)
			const empty = page.locator('.empty-content').filter({ hasText: 'No projects yet' })
			await expect(empty).toBeVisible({ timeout: 30_000 })
			await expect(page.getByText('Could not load projects')).toHaveCount(0)
			await empty.getByRole('button', { name: 'Create your first project' }).click()
			await expect(page.getByRole('dialog', { name: 'New project' })).toBeVisible({ timeout: 15_000 })
		} finally {
			await context.close()
			await removeUser(api, uid)
			await api.dispose()
		}
	})

	test('a failed project read shows Could not load projects with Retry, logs it, and Retry loads the list', async ({ page }) => {
		const logged: string[] = []
		page.on('console', (message) => {
			if (message.type() === 'error') {
				logged.push(message.text())
			}
		})
		let failing = true
		await page.route(/\/apps\/openregister\/api\//, async (route) => {
			if (failing && readsProjects(route.request().url(), route.request().postData() ?? '')) {
				await route.fulfill({ status: 500, contentType: 'application/json', body: JSON.stringify({ message: 'Database is on fire' }) })
				return
			}
			await route.fallback()
		})

		await page.goto(PROJECTS)
		const error = page.locator('.empty-content').filter({ hasText: 'Could not load projects' })
		await expect(error).toBeVisible({ timeout: 30_000 })
		// Not swallowed: neither the empty state nor a silent blank list.
		await expect(page.getByText('No projects yet')).toHaveCount(0)
		await expect.poll(() => logged.some((text) => text.includes('fetchProjects error')), { timeout: 15_000 }).toBe(true)

		failing = false
		await error.getByRole('button', { name: 'Retry' }).click()
		await expect(error).toHaveCount(0, { timeout: 30_000 })
		await expect(page.getByRole('button', { name: 'New project' })).toBeVisible()
	})

	test('with the shipped column setting, a new project gets To do, In progress, Review and Done, the last one the done column', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const settings = await (await api.get('/index.php/apps/planninq/api/settings')).json()
			const stored = String(settings?.default_columns ?? settings?.settings?.default_columns ?? '')
			test.skip(stored !== '' && JSON.stringify(JSON.parse(stored)) !== JSON.stringify(FALLBACK), `an administrator configured ${stored} on this instance`)

			await page.goto(PROJECTS)
			await page.getByRole('button', { name: 'New project' }).click()
			const dialog = page.getByRole('dialog', { name: 'New project' })
			await dialog.getByRole('textbox', { name: 'Project title' }).fill(`Standaard kolommen ${RUN}`)
			await dialog.getByRole('button', { name: 'Create project' }).click()
			await expect(page).toHaveURL(/\/projects\/[0-9a-f-]{36}/, { timeout: 30_000 })
			const id = /\/projects\/([0-9a-f-]{36})/.exec(page.url())?.[1] as string
			made.push(['project', id])

			await expect
				.poll(async () => (await page.locator('[data-cy="kanban-board"] section.kanban-column h3.kanban-column__title').allTextContents()).map((t) => t.trim()), { timeout: 30_000 })
				.toEqual(FALLBACK)

			const columns: Array<{ id?: string, '@self'?: { id: string }, title: string, order: number, type: string }> = (await (await api.get(`${OBJECTS}/column?project=${id}&_limit=50`)).json())?.results ?? []
			for (const c of columns) {
				made.push(['column', c.id ?? c['@self']?.id as string])
			}
			const ordered = [...columns].sort((a, b) => Number(a.order) - Number(b.order))
			expect(ordered.map((c) => c.title)).toEqual(FALLBACK)
			expect(ordered.map((c) => Number(c.order))).toEqual([0, 1, 2, 3])
			expect(ordered.map((c) => c.type)).toEqual(['active', 'active', 'active', 'done'])
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})
})
