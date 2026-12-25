/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E (UI-only) coverage for the project list, the creation dialog, the
 * project settings sidebar and the backlog route (openspec/specs/projects/spec.md):
 *
 *   @e2e projects::render-project-list
 *   @e2e projects::search-projects
 *   @e2e projects::filter-by-status
 *   @e2e projects::open-creation-dialog
 *   @e2e projects::create-project-field-validation
 *   @e2e projects::create-a-project
 *   @e2e projects::create-project-default-columns-created
 *   @e2e projects::error-state-on-project-create
 *   @e2e projects::loading-state-on-list-fetch
 *   @e2e projects::open-settings-sidebar
 *   @e2e projects::edit-project-metadata
 *   @e2e projects::edit-project-metadata-immediate-reflection
 *   @e2e projects::sidebar-danger-zone
 *   @e2e projects::archive-a-project
 *   @e2e projects::delete-a-project
 *   @e2e projects::delete-confirmation-with-task-count
 *   @e2e projects::navigate-to-backlog-route
 *   @e2e projects::hydrate-project-context-on-direct-deep-link
 *   @e2e projects::the-backlog-lists-the-projects-tasks
 *
 * Every project is the test's own, named with this run's tag, and is removed
 * in afterEach (the admin reads every project, so the list is narrowed with
 * the search field). A failing server is simulated in the browser by
 * answering the one request with HTTP 500.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, createUser, OBJECTS, removeObjects, removeUser } from './portfolio-api.ts'

const COLLEAGUE = 'projects-list-colleague'
const RUN = `pl${Date.now().toString(36).slice(-6)}`

let api: APIRequestContext
let made: Array<[string, string]> = []

test.beforeEach(async () => {
	api = await adminApi()
	made = []
	await createUser(api, COLLEAGUE)
})

test.afterEach(async () => {
	await removeObjects(api, made)
	await removeUser(api, COLLEAGUE)
	await api.dispose()
})

/** A project of this test, removed afterwards. */
async function project(title: string, extra: Record<string, unknown> = {}): Promise<string> {
	const id = await createObject(api, 'project', { title, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER], ...extra })
	made.push(['project', id])
	return id
}

/** A stored object, or null when it is gone. */
async function read(schema: string, id: string): Promise<Record<string, any> | null> {
	const res = await api.get(`${OBJECTS}/${schema}/${id}`, { failOnStatusCode: false })
	return res.ok() ? res.json() : null
}

/** Remember every column the server made for a project, so afterEach removes them. */
async function adoptColumns(projectId: string): Promise<Array<Record<string, any>>> {
	const res = await api.get(`${OBJECTS}/column?project=${projectId}&_limit=50`)
	const columns = (await res.json())?.results ?? []
	for (const column of columns) {
		made.push(['column', column.id ?? column['@self']?.id])
	}
	return columns
}

/** Open the project list and narrow it to this run with the search field. */
async function openList(page: Page, term = RUN): Promise<void> {
	await page.goto(new URL('projects', PLANNINQ_ROOT).toString())
	const search = page.getByRole('textbox', { name: 'Search projects' })
	await expect(search).toBeVisible({ timeout: 30_000 })
	await search.fill(term)
}

/** Whether a batched read asks for the project list (the list's own fetch). */
const isProjectRead = (body: string | null): boolean => /"schema"\s*:\s*"project"/.test(body ?? '')

const item = (page: Page, title: string) => page.locator('.project-list-item').filter({ has: page.locator('.project-list-item__title', { hasText: title }) })

test.describe('Project list', () => {
	test('each item shows its swatch, icon, title, member count and status', async ({ page }) => {
		// @e2e projects::render-project-list
		const title = `Herinrichting balie ${RUN}`
		await project(title, { color: '#0082C9', icon: '🏛️', description: 'Nieuwe balie', members: [ADMIN_USER, COLLEAGUE] })
		await openList(page)
		const row = item(page, title)
		await expect(row).toHaveCount(1)
		await expect(row.locator('.project-list-item__swatch')).toHaveAttribute('aria-label', /#0082C9/i)
		await expect(row.locator('.project-list-item__icon')).toContainText('🏛️')
		await expect(row).toContainText('2 members')
		await expect(row.locator('.project-list-item__status')).toContainText('Active')
	})

	test('the search narrows the list by title and by description', async ({ page }) => {
		// @e2e projects::search-projects
		await project(`Kademuur ${RUN}`, { description: 'Herstel van de kademuur' })
		await project(`Speeltuin ${RUN}`, { description: `Nieuwe toestellen ${RUN}-wip` })
		await openList(page)
		await expect(item(page, `Kademuur ${RUN}`)).toHaveCount(1)
		await expect(item(page, `Speeltuin ${RUN}`)).toHaveCount(1)
		await page.getByRole('textbox', { name: 'Search projects' }).fill(`Kademuur ${RUN}`)
		await expect(item(page, `Kademuur ${RUN}`)).toHaveCount(1)
		await expect(item(page, `Speeltuin ${RUN}`)).toHaveCount(0)
		// By description: the word only the second project's description holds.
		await page.getByRole('textbox', { name: 'Search projects' }).fill(`${RUN}-wip`)
		await expect(item(page, `Speeltuin ${RUN}`)).toHaveCount(1)
		await expect(item(page, `Kademuur ${RUN}`)).toHaveCount(0)
	})

	test('a status chip shows only the projects with that status', async ({ page }) => {
		// @e2e projects::filter-by-status
		await project(`Lopend ${RUN}`)
		// A project starts active; the other states are reached by an update.
		for (const [title, status] of [[`Afgerond ${RUN}`, 'completed'], [`Gearchiveerd ${RUN}`, 'archived']]) {
			const id = await project(title)
			const res = await api.patch(`${OBJECTS}/project/${id}`, { data: { status } })
			expect(res.ok(), `${status}: ${res.status()}`).toBe(true)
		}
		await openList(page)
		const chip = (name: string) => page.locator('.project-list__actions [role="button"]').filter({ hasText: new RegExp(`^\\s*${name}\\s*$`) }).first()

		await chip('Completed').click()
		await expect(chip('Completed')).toHaveAttribute('aria-pressed', 'true')
		await expect(item(page, `Afgerond ${RUN}`)).toHaveCount(1)
		await expect(item(page, `Lopend ${RUN}`)).toHaveCount(0)
		await expect(item(page, `Gearchiveerd ${RUN}`)).toHaveCount(0)

		await chip('Archived').click()
		await expect(item(page, `Gearchiveerd ${RUN}`)).toHaveCount(1)
		await expect(item(page, `Lopend ${RUN}`)).toHaveCount(0)

		await chip('Active').click()
		await expect(item(page, `Lopend ${RUN}`)).toHaveCount(1)
		await expect(item(page, `Afgerond ${RUN}`)).toHaveCount(0)
		await expect(item(page, `Gearchiveerd ${RUN}`)).toHaveCount(0)
	})

	test('while the list loads a spinner shows and New project stays enabled', async ({ page }) => {
		// @e2e projects::loading-state-on-list-fetch
		let release: () => void = () => {}
		const held = new Promise<void>((resolve) => {
			release = resolve
		})
		await page.route('**/api/v1/objects/reads', async (route) => {
			if (isProjectRead(route.request().postData())) {
				await held
			}
			await route.fallback()
		})
		await page.goto(new URL('projects', PLANNINQ_ROOT).toString())
		await expect(page.locator('.project-list__loading')).toBeVisible({ timeout: 30_000 })
		await expect(page.getByRole('button', { name: 'New project' })).toBeEnabled()
		release()
		await expect(page.locator('.project-list__loading')).toHaveCount(0, { timeout: 30_000 })
	})
})

test.describe('Creating a project', () => {
	test('New project opens the dialog over the list, and Create waits for a title', async ({ page }) => {
		// @e2e projects::open-creation-dialog
		// @e2e projects::create-project-field-validation
		await openList(page)
		await page.getByRole('button', { name: 'New project' }).click()
		const dialog = page.getByRole('dialog', { name: 'New project' })
		await expect(dialog).toBeVisible()
		await expect(page).toHaveURL(/\/projects\/?(\?.*)?$/)
		await expect(page.locator('.project-list')).toBeAttached()

		const create = dialog.getByRole('button', { name: 'Create project' })
		await expect(create).toBeDisabled()
		const title = dialog.getByRole('textbox', { name: 'Project title' })
		await title.focus()
		await title.blur()
		await expect(dialog.getByRole('alert')).toHaveText('Title is required')
		await title.fill(`Iets ${RUN}`)
		await expect(create).toBeEnabled()
		await expect(dialog.getByRole('alert')).toHaveCount(0)
		await dialog.getByRole('button', { name: 'Cancel' }).click()
		await expect(dialog).toHaveCount(0)
	})

	test('creating a project stores it active with me as member, makes the configured columns and opens its board', async ({ page }) => {
		// @e2e projects::create-a-project
		// @e2e projects::create-project-default-columns-created
		const settings = await api.get('/index.php/apps/planninq/api/settings')
		const configured: string[] = JSON.parse(String((await settings.json())?.default_columns ?? (await settings.json())?.settings?.default_columns ?? '[]'))
		expect(configured.length).toBeGreaterThan(0)

		await openList(page)
		await page.getByRole('button', { name: 'New project' }).click()
		const dialog = page.getByRole('dialog', { name: 'New project' })
		const title = `Nieuw project ${RUN}`
		await dialog.getByRole('textbox', { name: 'Project title' }).fill(title)
		await dialog.getByRole('button', { name: 'Create project' }).click()

		await expect(page).toHaveURL(/\/projects\/[0-9a-f-]{36}/, { timeout: 30_000 })
		const id = /\/projects\/([0-9a-f-]{36})/.exec(page.url())?.[1] as string
		made.push(['project', id])
		const columns = await adoptColumns(id)

		const stored = await read('project', id)
		expect(stored?.title).toBe(title)
		expect(stored?.status).toBe('active')
		expect(stored?.members).toContain(ADMIN_USER)

		const board = page.locator('[data-cy="kanban-board"]')
		const titles = (await board.locator('section.kanban-column h3.kanban-column__title').allTextContents()).map((t) => t.trim())
		expect(titles).toEqual(configured)
		expect(columns.map((c) => c.title).sort()).toEqual([...configured].sort())
	})

	test('a refused create shows an error and keeps the dialog open with the input', async ({ page }) => {
		// @e2e projects::error-state-on-project-create
		await openList(page)
		await page.route('**/apps/planninq/api/projects', async (route) => {
			if (route.request().method() === 'POST') {
				await route.fulfill({ status: 500, contentType: 'application/json', body: '{"message":"refused by the test"}' })
				return
			}
			await route.fallback()
		})
		await page.getByRole('button', { name: 'New project' }).click()
		const dialog = page.getByRole('dialog', { name: 'New project' })
		const title = `Mislukt ${RUN}`
		await dialog.getByRole('textbox', { name: 'Project title' }).fill(title)
		await dialog.getByRole('button', { name: 'Create project' }).click()
		await expect(page.getByText('Could not create project. Please try again.').first()).toBeVisible()
		await expect(dialog).toBeVisible()
		await expect(dialog.getByRole('textbox', { name: 'Project title' })).toHaveValue(title)
		await expect(page).not.toHaveURL(/\/projects\/[0-9a-f-]{36}/)
	})
})

test.describe('Project settings sidebar', () => {
	/** Open a project's board and its settings sidebar. */
	async function openSettings(page: Page, id: string) {
		await page.goto(new URL(`projects/${id}`, PLANNINQ_ROOT).toString())
		await page.getByRole('button', { name: 'Project settings' }).click()
		const sidebar = page.locator('#app-sidebar-vue')
		await expect(sidebar).toBeVisible()
		return sidebar
	}

	test('the gear opens the settings sidebar, and a new title shows at once and keeps the members', async ({ page }) => {
		// @e2e projects::open-settings-sidebar
		// @e2e projects::edit-project-metadata
		// @e2e projects::edit-project-metadata-immediate-reflection
		const id = await project(`Oude naam ${RUN}`, { members: [ADMIN_USER, COLLEAGUE] })
		await page.setViewportSize({ width: 1680, height: 1000 })
		const sidebar = await openSettings(page, id)
		const field = sidebar.getByRole('textbox', { name: /title/i }).first()
		await expect(field).toHaveValue(`Oude naam ${RUN}`)
		const renamed = `Nieuwe naam ${RUN}`
		await field.fill(renamed)
		await sidebar.getByRole('button', { name: 'Save' }).first().click()

		// The page header follows without a reload.
		await expect(page.locator('h2.project-board__title')).toHaveText(renamed)
		await expect(page.locator('h2.project-board__title')).toBeVisible()
		await expect.poll(async () => (await read('project', id))?.title).toBe(renamed)
		expect((await read('project', id))?.members).toEqual(expect.arrayContaining([ADMIN_USER, COLLEAGUE]))

		// The list shows the new title too.
		await page.goto(new URL('projects', PLANNINQ_ROOT).toString())
		await page.getByRole('textbox', { name: 'Search projects' }).fill(RUN)
		await expect(item(page, renamed)).toHaveCount(1)
		await expect(item(page, `Oude naam ${RUN}`)).toHaveCount(0)
	})

	test('the danger zone offers archive and delete; archiving asks first and hides the project from the active list', async ({ page }) => {
		// @e2e projects::sidebar-danger-zone
		// @e2e projects::archive-a-project
		const title = `Archiveren ${RUN}`
		const id = await project(title)
		const column = await createObject(api, 'column', { title: 'Te doen', order: 0, type: 'active', status: 'open', project: id })
		made.push(['column', column])
		const taskTitle = `Blijft bereikbaar ${RUN}`
		made.push(['task', await createObject(api, 'task', { title: taskTitle, status: 'open', project: id, column, columnOrder: 0 })])

		const sidebar = await openSettings(page, id)
		await sidebar.getByRole('tab', { name: 'Danger zone' }).click()
		await expect(sidebar.getByRole('button', { name: 'Archive project' })).toBeVisible()
		await expect(sidebar.getByRole('button', { name: 'Delete project' })).toBeVisible()

		await sidebar.getByRole('button', { name: 'Archive project' }).click()
		await expect(sidebar.getByText('Are you sure?')).toBeVisible()
		expect((await read('project', id))?.status).toBe('active')
		await sidebar.getByRole('button', { name: 'Yes, archive' }).click()
		await expect.poll(async () => (await read('project', id))?.status).toBe('archived')

		await openList(page)
		const chip = (name: string) => page.locator('.project-list__actions [role="button"]').filter({ hasText: new RegExp(`^\\s*${name}\\s*$`) }).first()
		await chip('Active').click()
		await expect(item(page, title)).toHaveCount(0)
		await chip('Archived').click()
		await expect(item(page, title)).toHaveCount(1)

		// Its tasks stay reachable on the archived project's board.
		await page.goto(new URL(`projects/${id}`, PLANNINQ_ROOT).toString())
		await expect(page.locator(`[data-testid="task-card"][data-title="${taskTitle}"]`)).toHaveCount(1)
	})

	test('deleting names the number of tasks, and confirming removes the project and its tasks', async ({ page }) => {
		// @e2e projects::delete-confirmation-with-task-count
		// @e2e projects::delete-a-project
		const title = `Weggooien ${RUN}`
		const id = await project(title)
		const column = await createObject(api, 'column', { title: 'Te doen', order: 0, type: 'active', status: 'open', project: id })
		made.push(['column', column])
		const tasks: string[] = []
		for (const n of [1, 2, 3]) {
			const taskId = await createObject(api, 'task', { title: `Taak ${n} ${RUN}`, status: 'open', project: id, column, columnOrder: n })
			made.push(['task', taskId])
			tasks.push(taskId)
		}

		const sidebar = await openSettings(page, id)
		await sidebar.getByRole('tab', { name: 'Danger zone' }).click()
		await sidebar.getByRole('button', { name: 'Delete project' }).click()
		const dialog = page.getByRole('dialog', { name: 'Delete project' })
		await expect(dialog).toContainText('This will permanently delete 3 tasks and all their time entries. This cannot be undone.')
		expect(await read('project', id)).not.toBeNull()
		await dialog.getByRole('button', { name: 'Delete project' }).click()

		await expect.poll(async () => await read('project', id), { timeout: 30_000 }).toBeNull()
		for (const taskId of tasks) {
			await expect.poll(async () => await read('task', taskId)).toBeNull()
		}
		await openList(page)
		await expect(item(page, title)).toHaveCount(0)
	})
})

test.describe('Project backlog route', () => {
	test('a direct link to the backlog shows the project title in the breadcrumb and lists its tasks without a column', async ({ page }) => {
		// @e2e projects::navigate-to-backlog-route
		// @e2e projects::hydrate-project-context-on-direct-deep-link
		// @e2e projects::the-backlog-lists-the-projects-tasks
		const title = `Achterstand ${RUN}`
		const id = await project(title)
		const loose = `Nog in te plannen ${RUN}`
		made.push(['task', await createObject(api, 'task', { title: loose, status: 'open', project: id })])

		// First navigation of the page: nothing of the project is in the store yet.
		await page.goto(new URL(`projects/${id}/backlog`, PLANNINQ_ROOT).toString())
		const crumbs = page.locator('nav.project-backlog__breadcrumb')
		await expect(crumbs).toBeVisible({ timeout: 30_000 })
		await expect(crumbs.getByRole('button', { name: title })).toBeVisible()
		await expect(crumbs).not.toContainText(id)
		await expect(crumbs).toContainText('Backlog')
		await expect(page.locator(`[data-testid="backlog-row"][data-title="${loose}"]`)).toHaveCount(1)
		await expect(page.getByText('Backlog view coming soon')).toHaveCount(0)

		// The crumbs go back: the project title to its board, Projects to the list.
		await crumbs.getByRole('button', { name: title }).click()
		await expect(page).toHaveURL(new RegExp(`/projects/${id}(?:[?#]|$)`))
		await page.goBack()
		await page.locator('nav.project-backlog__breadcrumb').getByRole('button', { name: 'Projects' }).click()
		await expect(page).toHaveURL(/\/projects\/?(?:[?#]|$)/)
	})
})
