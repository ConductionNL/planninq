/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for working on a task with other people
 * (openspec/specs/task-collaboration): whose comments a person may change,
 * attachments on the Attachments tab, and the task and project events that
 * reach the other members' Nextcloud Activity stream.
 *
 *   @e2e task-collaboration::edit-and-delete-own-comment-only
 *   @e2e task-collaboration::attach-a-file-to-a-task
 *   @e2e task-collaboration::remove-an-attachment
 *   @e2e task-collaboration::status-change-appears-in-a-members-activity-stream
 *   @e2e task-collaboration::planninq-filter-in-the-activity-app
 *   @e2e task-collaboration::archiving-a-project-reaches-its-members
 *   @e2e task-collaboration::a-new-member-reads-that-they-were-added
 *
 * The admin plays `alice`; `bob` and `carla` are accounts the spec creates and
 * removes again, signed in in contexts of their own. Needs Nextcloud's
 * Activity app (shipped with the server).
 */

import type { APIRequestContext, Browser, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { BASE_URL } from './base-url.ts'
import { signedInPage } from './fresh-user.ts'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)
const PASSWORD = `Planninq-e2e-${RUN}!`
const ACTIVITY = '/index.php/apps/activity/'

/**
 * An API context signed in as `username`, with no admin cookie.
 *
 * @param username The user id.
 */
async function userApi(username: string): Promise<APIRequestContext> {
	return request.newContext({
		baseURL: BASE_URL,
		httpCredentials: { username, password: PASSWORD, send: 'always' },
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json', 'Content-Type': 'application/json' },
	})
}

/**
 * Create a user with this spec's password and a display name.
 *
 * @param api The admin context.
 * @param uid The user id.
 * @param displayName The name others see.
 */
async function addUser(api: APIRequestContext, uid: string, displayName: string): Promise<void> {
	const res = await api.post('/ocs/v2.php/cloud/users', { data: { userid: uid, password: PASSWORD, displayName } })
	expect(res.ok(), `user ${uid}: ${res.status()}`).toBe(true)
}

/**
 * The text of a person's Activity stream, under one filter or all of it.
 *
 * @param page A page signed in as that person.
 * @param filter '' for All activities, or a filter id such as 'planninq'.
 */
async function activityStream(page: Page, filter = ''): Promise<Locator> {
	await page.goto(`${ACTIVITY}${filter}`)
	const stream = page.locator('#app-content, main').first()
	await expect(stream).toBeVisible({ timeout: 30_000 })
	return stream
}

/**
 * A person's Activity stream, reloaded until it holds `text`.
 *
 * @param page A page signed in as that person.
 * @param text The text to wait for.
 * @param filter '' or a filter id.
 */
async function expectInStream(page: Page, text: string | RegExp, filter = ''): Promise<Locator> {
	let stream = await activityStream(page, filter)
	await expect(async () => {
		stream = await activityStream(page, filter)
		await expect(stream.getByText(text).first()).toBeVisible({ timeout: 5_000 })
	}).toPass({ timeout: 45_000 })
	return stream
}

/**
 * Open a task's page on its sidebar.
 *
 * @param page The page.
 * @param project The project id.
 * @param task The task id.
 */
async function openTask(page: Page, project: string, task: string): Promise<Locator> {
	await page.goto(new URL(`projects/${project}/tasks/${task}`, PLANNINQ_ROOT).toString())
	const sidebar = page.getByTestId('cn-object-sidebar')
	await expect(sidebar).toBeVisible({ timeout: 30_000 })
	return sidebar
}

/**
 * A second signed-in browser for `uid`.
 *
 * @param browser The browser.
 * @param uid The user id.
 */
async function as(browser: Browser, uid: string) {
	return signedInPage(browser, uid, PASSWORD)
}

test.describe('Working on tasks with other people', () => {
	test.describe.configure({ timeout: 240_000 })

	test('only my own comment offers edit and delete; a colleague\'s does not', async ({ page }) => {
		const api = await adminApi()
		const bob = `bob-${RUN}`
		const made: Array<[string, string]> = []
		try {
			await addUser(api, bob, `Bob Bakker ${RUN}`)
			const project = await createObject(api, 'project', { title: `Opmerkingen ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, bob] })
			made.push(['project', project])
			const task = await createObject(api, 'task', { title: `Samen schrijven ${RUN}`, status: 'open', project })
			made.push(['task', task])

			// GIVEN a task with a comment by alice (the admin) and one by bob.
			const mine = `Mijn opmerking ${RUN}`
			const theirs = `Opmerking van Bob ${RUN}`
			expect((await api.post(`${OBJECTS}/task/${task}/notes`, { data: { message: mine } })).status()).toBe(201)
			const bobApi = await userApi(bob)
			const posted = await bobApi.post(`${OBJECTS}/task/${task}/notes`, { data: { message: theirs } })
			expect(posted.status(), `bob's note: ${posted.status()}`).toBe(201)
			await bobApi.dispose()

			// WHEN alice views the Comments tab.
			const sidebar = await openTask(page, project, task)
			await sidebar.getByRole('tab', { name: 'Comments' }).click()
			const notes = page.getByTestId('cn-object-sidebar-tab-notes')
			const note = (text: string) => notes.locator('li.list-item__wrapper').filter({ hasText: text })
			await expect(note(mine)).toHaveCount(1, { timeout: 30_000 })
			await expect(note(theirs)).toHaveCount(1)
			await expect(note(theirs)).toContainText(`Bob Bakker ${RUN}`)

			// THEN edit and delete are on her own comment…
			await note(mine).getByRole('button', { name: 'Actions' }).click()
			const menu = page.getByRole('menu')
			await expect(menu.getByRole('menuitem', { name: /^\s*Edit\s*$/ })).toBeVisible()
			await expect(menu.getByRole('menuitem', { name: /^\s*Delete\s*$/ })).toBeVisible()
			await page.keyboard.press('Escape')
			await expect(menu).toBeHidden()

			// …AND not on bob's.
			const theirActions = note(theirs).getByRole('button', { name: 'Actions' })
			if (await theirActions.count() > 0) {
				await theirActions.click()
				await expect(page.getByRole('menu').getByRole('menuitem', { name: /^\s*(Edit|Delete)\s*$/ })).toHaveCount(0)
				await page.keyboard.press('Escape')
			}
			await expect(note(theirs).getByRole('menuitem', { name: /^\s*(Edit|Delete)\s*$/ })).toHaveCount(0)
		} finally {
			await removeObjects(api, made)
			await api.delete(`/ocs/v2.php/cloud/users/${bob}`, { failOnStatusCode: false })
			await api.dispose()
		}
	})

	test('a file uploaded on the Attachments tab is listed with its size and date, and removing it takes it off the task', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		const name = `design-notes-${RUN}.pdf`
		try {
			const project = await createObject(api, 'project', { title: `Bijlagen ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
			made.push(['project', project])
			const task = await createObject(api, 'task', { title: `Ontwerp bespreken ${RUN}`, status: 'open', project })
			made.push(['task', task])

			// GIVEN the task's Attachments tab, empty.
			// A brand-new object's folder can be a beat behind its first listing, and
			// the tab then falls back to its plain list: open the page again until
			// the folder view (the one with New) is drawn.
			const sidebar = page.getByTestId('cn-object-sidebar')
			const panel = sidebar.getByRole('tabpanel', { name: 'Attachments' })
			await expect(async () => {
				await openTask(page, project, task)
				await sidebar.getByRole('tab', { name: 'Attachments' }).click()
				await expect(panel.getByText('This folder is empty')).toBeVisible({ timeout: 10_000 })
			}).toPass({ timeout: 90_000 })

			// WHEN the member uploads design-notes.pdf (2,048 bytes) through New > Upload files.
			const pdf = Buffer.concat([Buffer.from('%PDF-1.4\n'), Buffer.alloc(2048 - 9, 0x20)])
			await panel.getByRole('button', { name: 'New' }).click()
			const chooser = page.waitForEvent('filechooser')
			await page.getByRole('menuitem', { name: 'Upload files' }).click()
			await (await chooser).setFiles({ name, mimeType: 'application/pdf', buffer: pdf })

			// THEN it is listed with its name, size and modification date…
			const row = (scope: Locator) => scope.locator(`[data-testid="cn-files-browser-row"][data-name="${name}"]`)
			await expect(row(panel)).toHaveCount(1, { timeout: 30_000 })
			await expect(row(panel).getByTestId('cn-files-browser-cell-name')).toContainText(name)
			await expect(row(panel).getByTestId('cn-files-browser-cell-size')).toHaveText(/^\s*2 KB\s*$/)
			const modified = row(panel).getByTestId('cn-files-browser-cell-modified').locator('.nc-datetime')
			await expect(modified).toHaveAttribute('title', /\d{1,2}\/\d{1,2}\/\d{2}, \d{1,2}:\d{2}/)
			const stamp = Date.parse(String(await modified.getAttribute('data-timestamp')))
			expect(Math.abs(Date.now() - stamp), 'modified just now').toBeLessThan(10 * 60_000)
			await expect(panel.getByText('This folder is empty')).toHaveCount(0)

			// …AND it is attached through OpenRegister's object-files API, as a real file of 2,048 bytes.
			const files = async () => (await (await api.get(`${OBJECTS}/task/${task}/files`)).json()).results ?? []
			await expect.poll(async () => (await files()).map((f: any) => `${f.title}:${f.size}`)).toEqual([`${name}:2048`])

			// It is still there after a reload: stored, not held in the page.
			await page.reload()
			const again = page.getByTestId('cn-object-sidebar')
			await again.getByRole('tab', { name: 'Attachments' }).click()
			const panelAgain = again.getByRole('tabpanel', { name: 'Attachments' })
			await expect(row(panelAgain)).toHaveCount(1, { timeout: 30_000 })

			// WHEN the member removes it from the Attachments tab and confirms.
			await row(panelAgain).getByRole('button', { name: `Actions for ${name}` }).click()
			await page.getByRole('menuitem', { name: 'Delete' }).click()
			const confirm = page.getByRole('dialog').getByRole('button', { name: /^(Delete|Remove|Yes|Confirm)/ }).first()
			await expect(confirm).toBeVisible()
			// Asked first: nothing is gone before the confirmation.
			expect((await files()).length).toBe(1)
			await confirm.click()

			// THEN the attachment is no longer listed on the task.
			await expect(row(panelAgain)).toHaveCount(0, { timeout: 30_000 })
			await expect.poll(async () => (await files()).length).toBe(0)
			await page.reload()
			await page.getByTestId('cn-object-sidebar').getByRole('tab', { name: 'Attachments' }).click()
			await expect(page.getByTestId('cn-object-sidebar').getByRole('tabpanel', { name: 'Attachments' }).getByText('This folder is empty')).toBeVisible({ timeout: 30_000 })
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})

	test('a status change reaches a fellow member\'s Activity stream under the Planninq filter, not the actor\'s', async ({ page, browser }) => {
		const api = await adminApi()
		const bob = `bobact-${RUN}`
		const made: Array<[string, string]> = []
		try {
			await addUser(api, bob, `Bob Visser ${RUN}`)
			const project = await createObject(api, 'project', { title: `Activiteit ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, bob] })
			made.push(['project', project])
			const columns: Record<string, string> = {}
			for (const [order, [title, status, type]] of ([['To do', 'open', 'active'], ['Done', 'done', 'done']] as const).entries()) {
				columns[title] = await createObject(api, 'column', { title, order, status, type, project })
				made.push(['column', columns[title]])
			}
			const title = `Verlenging afhandelen ${RUN}`
			const task = await createObject(api, 'task', { title, status: 'open', project, column: columns['To do'], columnOrder: 0 })
			made.push(['task', task])

			// WHEN alice moves the task to the Done column.
			await page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
			const board = page.locator('[data-cy="kanban-board"]')
			const card = board.locator(`[data-testid="task-card"][data-title="${title}"]`)
			await expect(card).toHaveCount(1, { timeout: 30_000 })
			await card.getByRole('button', { name: 'Move task to another column' }).click()
			await page.getByRole('menuitem', { name: 'Done', exact: true }).click()
			await expect.poll(async () => (await (await api.get(`${OBJECTS}/task/${task}`)).json()).status, { timeout: 15_000 }).toBe('done')

			// THEN bob's Activity app offers a "Planninq" filter…
			const { context, page: bobPage } = await as(browser, bob)
			await activityStream(bobPage)
			const filter = bobPage.getByRole('link', { name: 'Planninq', exact: true })
			await expect(filter).toBeVisible()
			await filter.click()
			await expect(bobPage).toHaveURL(/\/apps\/activity\/planninq/)

			// …under which his stream says alice changed the task's status.
			const statusLine = new RegExp(`changed the status of ${title} to done`)
			const planninq = await expectInStream(bobPage, statusLine, 'planninq')
			const entry = planninq.locator('li').filter({ hasText: statusLine }).first()
			await expect(entry).toContainText(ADMIN_USER)

			// AND selecting it shows only planninq task entries: the files Nextcloud
			// made for bob's new account (all over "All activities") stay out.
			await expect(planninq.getByText(/You created/)).toHaveCount(0)
			const all = await activityStream(bobPage)
			await expect(all.getByText(/You created/).first()).toBeVisible({ timeout: 15_000 })
			await context.close()

			// AND alice has no entry for her own change.
			const own = await activityStream(page, 'planninq')
			await expect(own.getByText(/^(Today|No more activities|No activity)/).first()).toBeVisible({ timeout: 15_000 })
			await expect(own.getByText(title)).toHaveCount(0)
		} finally {
			await removeObjects(api, made)
			await api.delete(`/ocs/v2.php/cloud/users/${bob}`, { failOnStatusCode: false })
			await api.dispose()
		}
	})

	test('archiving a project reaches its members, and a person added on the Members tab reads that they were added', async ({ page, browser }) => {
		const api = await adminApi()
		const bob = `bobarc-${RUN}`
		const carla = `carla-${RUN}`
		const made: Array<[string, string]> = []
		const name = `Vergunningen ${RUN}`
		try {
			await addUser(api, bob, `Bob de Vries ${RUN}`)
			await addUser(api, carla, `Carla Smit ${RUN}`)
			const project = await createObject(api, 'project', { title: name, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER, bob] })
			made.push(['project', project])

			// WHEN the owner adds carla on the Members tab.
			await page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
			await page.getByRole('button', { name: 'Project settings' }).click()
			await page.getByRole('tab', { name: 'Members' }).click()
			await page.getByRole('combobox', { name: 'Add member' }).fill('Carla')
			await page.getByTestId(`member-option-user:${carla}`).click()
			await expect(page.getByTestId(`project-member-user:${carla}`)).toContainText(`Carla Smit ${RUN}`)
			await expect.poll(async () => (await (await api.get(`${OBJECTS}/project/${project}`)).json()).members, { timeout: 15_000 }).toContain(carla)

			// AND archives the project.
			await page.getByRole('tab', { name: 'Danger zone' }).click()
			await page.getByRole('button', { name: 'Archive project' }).click()
			await page.getByRole('button', { name: 'Yes, archive' }).click()
			await expect.poll(async () => (await (await api.get(`${OBJECTS}/project/${project}`)).json()).status, { timeout: 15_000 }).toBe('archived')

			// THEN carla's stream shows that she was added to the project.
			const c = await as(browser, carla)
			await expectInStream(c.page, new RegExp(`added .*to project ${name}`), 'planninq')
			await c.context.close()

			// AND bob's stream shows that alice archived it.
			const b = await as(browser, bob)
			const bobStream = await expectInStream(b.page, new RegExp(`archived project ${name}`), 'planninq')
			await expect(bobStream.locator('li').filter({ hasText: new RegExp(`archived project ${name}`) }).first()).toContainText(ADMIN_USER)
			await b.context.close()

			// AND alice sees no entry for her own change.
			const own = await activityStream(page, 'planninq')
			await expect(own.getByText(new RegExp(`archived project ${name}`))).toHaveCount(0)
			await expect(own.getByText(new RegExp(`added .*to project ${name}`))).toHaveCount(0)
		} finally {
			await removeObjects(api, made)
			await api.delete(`/ocs/v2.php/cloud/users/${bob}`, { failOnStatusCode: false })
			await api.delete(`/ocs/v2.php/cloud/users/${carla}`, { failOnStatusCode: false })
			await api.dispose()
		}
	})
})
