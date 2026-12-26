/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E (UI-only) coverage for who is on a project and how a new project starts
 * (openspec/specs/projects/spec.md):
 *
 *   @e2e projects::remove-a-member
 *   @e2e projects::leave-a-project
 *   @e2e projects::member-access-control
 *   @e2e projects::create-project-loading-state
 *   @e2e projects::default-column-configuration
 *
 * Each test makes its own users and projects and removes them again. The
 * admin owns the projects; a colleague signs in with a context of its own
 * (fresh-user.ts). The admin setting the column test changes is put back in
 * a `finally`.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { signedInPage } from './fresh-user.ts'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, createUser, OBJECTS, removeObjects, removeUser } from './portfolio-api.ts'

const RUN = `pm${Date.now().toString(36).slice(-6)}`
const BRAM = `bram-${RUN}`
const CAROL = `carol-${RUN}`
const passwordOf = (uid: string): string => `Planninq-e2e-${uid}!`

let api: APIRequestContext
let made: Array<[string, string]> = []

test.beforeEach(async () => {
	api = await adminApi()
	made = []
	await createUser(api, BRAM)
	await createUser(api, CAROL)
})

test.afterEach(async () => {
	await removeObjects(api, made)
	await removeUser(api, BRAM)
	await removeUser(api, CAROL)
	await api.dispose()
})

/** A project of this test, removed afterwards. */
async function project(title: string, members: string[]): Promise<string> {
	const id = await createObject(api, 'project', { title, status: 'active', owner: ADMIN_USER, members })
	made.push(['project', id])
	return id
}

/** A stored object. */
async function read(schema: string, id: string): Promise<Record<string, any>> {
	return (await api.get(`${OBJECTS}/${schema}/${id}`)).json()
}

/** Open a project's settings on the Members tab. */
async function openMembers(page: Page, id: string): Promise<void> {
	await page.goto(new URL(`projects/${id}`, PLANNINQ_ROOT).toString())
	await page.getByRole('button', { name: 'Project settings' }).click()
	await page.getByRole('tab', { name: 'Members' }).click()
	await expect(page.getByTestId('project-members')).toBeVisible()
}

/** The project list narrowed to this run. */
async function listed(page: Page, title: string): Promise<number> {
	await page.goto(new URL('projects', PLANNINQ_ROOT).toString())
	const search = page.getByRole('textbox', { name: 'Search projects' })
	await expect(search).toBeVisible({ timeout: 30_000 })
	await search.fill(RUN)
	await page.waitForTimeout(600)
	return page.locator('.project-list-item__title', { hasText: title }).count()
}

test.describe('Project members', () => {
	test('removing a member with assigned tasks warns first, then removes them and leaves their tasks with them', async ({ page, browser }) => {
		// @e2e projects::remove-a-member
		const title = `Leden weg ${RUN}`
		const id = await project(title, [ADMIN_USER, BRAM])
		const column = await createObject(api, 'column', { title: 'Te doen', order: 0, type: 'active', status: 'open', project: id })
		made.push(['column', column])
		const tasks: string[] = []
		for (const n of [1, 2]) {
			const taskId = await createObject(api, 'task', { title: `Werk van Bram ${n} ${RUN}`, status: 'open', project: id, column, columnOrder: n, assignedTo: BRAM })
			made.push(['task', taskId])
			tasks.push(taskId)
		}

		await openMembers(page, id)
		await page.getByRole('button', { name: `Remove ${BRAM}` }).click()
		const warning = page.locator('.project-settings-sidebar__warning[role="alert"]')
		await expect(warning).toContainText(`${BRAM} has 2 tasks assigned in this project`)
		expect((await read('project', id)).members).toContain(BRAM)
		await warning.getByRole('button', { name: 'Remove anyway' }).click()

		await expect.poll(async () => (await read('project', id)).members).not.toContain(BRAM)
		await expect(page.getByTestId(`project-member-user:${BRAM}`)).toHaveCount(0)
		for (const taskId of tasks) {
			expect((await read('task', taskId)).assignedTo).toBe(BRAM)
		}

		// Bram no longer sees the project in his list.
		const { context, page: bram } = await signedInPage(browser, BRAM, passwordOf(BRAM))
		try {
			expect(await listed(bram, title)).toBe(0)
		} finally {
			await context.close()
		}
	})

	test('a member leaves a project after confirming, and the last member is warned first', async ({ browser }) => {
		// @e2e projects::leave-a-project
		const shared = await project(`Samen ${RUN}`, [ADMIN_USER, BRAM])
		const alone = await project(`Alleen ${RUN}`, [BRAM])
		const { context, page } = await signedInPage(browser, BRAM, passwordOf(BRAM))
		try {
			await openMembers(page, shared)
			await page.getByRole('button', { name: 'Leave project' }).click()
			let dialog = page.getByRole('dialog', { name: 'Leave project' })
			await expect(dialog).toContainText('Are you sure you want to leave this project? You will lose access.')
			await expect(dialog).not.toContainText('You are the last member')
			await dialog.getByRole('button', { name: 'Leave project' }).click()
			await expect.poll(async () => (await read('project', shared)).members).not.toContain(BRAM)

			await openMembers(page, alone)
			await page.getByRole('button', { name: 'Leave project' }).click()
			dialog = page.getByRole('dialog', { name: 'Leave project' })
			await expect(dialog).toContainText('You are the last member. Leaving will make this project inaccessible to all users.')
			await dialog.getByRole('button', { name: 'Cancel' }).click()
			await expect(dialog).toHaveCount(0)
			expect((await read('project', alone)).members).toContain(BRAM)
		} finally {
			await context.close()
		}
	})

	test('someone outside the project is refused its board and does not see it listed', async ({ browser }) => {
		// @e2e projects::member-access-control
		const title = `Besloten ${RUN}`
		const id = await project(title, [ADMIN_USER, BRAM])
		const { context, page } = await signedInPage(browser, CAROL, passwordOf(CAROL))
		try {
			const refused: number[] = []
			page.on('response', (res) => {
				if (res.url().includes(`/planninq/project/${id}`) && res.request().method() === 'GET') {
					refused.push(res.status())
				}
			})
			await page.goto(new URL(`projects/${id}`, PLANNINQ_ROOT).toString())
			await expect(page.getByText('You do not have access to this project')).toBeVisible({ timeout: 30_000 })
			await expect(page.locator('[data-cy="kanban-board"]')).toHaveCount(0)
			expect(refused.length).toBeGreaterThan(0)
			expect(refused.every((status) => status === 403 || status === 404)).toBe(true)
			expect(await listed(page, title)).toBe(0)
		} finally {
			await context.close()
		}
		// Counter-case: Bram, a member, sees it.
		const member = await signedInPage(browser, BRAM, passwordOf(BRAM))
		try {
			expect(await listed(member.page, title)).toBe(1)
		} finally {
			await member.context.close()
		}
	})
})

test.describe('Creating a project', () => {
	test('while the project is being made the button spins and is disabled, and the dialog stays open', async ({ page }) => {
		// @e2e projects::create-project-loading-state
		let release: () => void = () => {}
		const held = new Promise<void>((resolve) => {
			release = resolve
		})
		await page.route('**/apps/planninq/api/projects', async (route) => {
			if (route.request().method() === 'POST') {
				await held
			}
			await route.fallback()
		})
		await page.goto(new URL('projects', PLANNINQ_ROOT).toString())
		await page.getByRole('button', { name: 'New project' }).click()
		const dialog = page.getByRole('dialog', { name: 'New project' })
		await dialog.getByRole('textbox', { name: 'Project title' }).fill(`Even geduld ${RUN}`)
		await dialog.getByRole('button', { name: 'Create project' }).click()

		const busy = dialog.getByRole('button', { name: 'Creating…' })
		await expect(busy).toBeVisible()
		await expect(busy).toBeDisabled()
		await expect(busy.locator('.loading-icon, [class*="loading"]').first()).toBeAttached()
		await expect(dialog.getByRole('button', { name: 'Cancel' })).toBeDisabled()
		await page.keyboard.press('Escape')
		await expect(dialog).toBeVisible()

		release()
		await expect(page).toHaveURL(/\/projects\/[0-9a-f-]{36}/, { timeout: 30_000 })
		const id = /\/projects\/([0-9a-f-]{36})/.exec(page.url())?.[1] as string
		made.push(['project', id])
		const columns = (await (await api.get(`${OBJECTS}/column?project=${id}&_limit=50`)).json())?.results ?? []
		for (const c of columns) {
			made.push(['column', c.id ?? c['@self']?.id])
		}
	})

	test('the columns an administrator configured are the columns a new project gets', async ({ page }) => {
		// @e2e projects::default-column-configuration
		const before = await (await api.get('/index.php/apps/planninq/api/settings')).json()
		const previous = String(before?.default_columns ?? before?.settings?.default_columns ?? '')
		const configured = ['Intake', 'Uitvoering', 'Controle', 'Afgerond']
		const set = await api.post('/index.php/apps/planninq/api/settings', { data: { default_columns: JSON.stringify(configured) } })
		expect(set.ok(), `settings: ${set.status()}`).toBe(true)
		try {
			await page.goto(new URL('projects', PLANNINQ_ROOT).toString())
			await page.getByRole('button', { name: 'New project' }).click()
			const dialog = page.getByRole('dialog', { name: 'New project' })
			await dialog.getByRole('textbox', { name: 'Project title' }).fill(`Eigen kolommen ${RUN}`)
			await dialog.getByRole('button', { name: 'Create project' }).click()
			await expect(page).toHaveURL(/\/projects\/[0-9a-f-]{36}/, { timeout: 30_000 })
			const id = /\/projects\/([0-9a-f-]{36})/.exec(page.url())?.[1] as string
			made.push(['project', id])
			const columns = (await (await api.get(`${OBJECTS}/column?project=${id}&_limit=50`)).json())?.results ?? []
			for (const c of columns) {
				made.push(['column', c.id ?? c['@self']?.id])
			}

			await expect
				.poll(async () => (await page.locator('[data-cy="kanban-board"] section.kanban-column h3.kanban-column__title').allTextContents()).map((t) => t.trim()), { timeout: 30_000 })
				.toEqual(configured)
			expect(columns.map((c: { title: string }) => c.title).sort()).toEqual([...configured].sort())
		} finally {
			if (previous !== '') {
				await api.post('/index.php/apps/planninq/api/settings', { data: { default_columns: previous } })
			}
		}
	})
})
