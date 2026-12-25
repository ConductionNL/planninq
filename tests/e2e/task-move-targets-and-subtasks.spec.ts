/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for moving a task between projects (openspec/specs/task-project-move):
 * the subtasks go with their parent, and the Move to project picker only lists
 * projects the person works on.
 *
 *   @e2e task-project-move::subtasks-follow-their-parent
 *   @e2e task-project-move::only-projects-the-user-belongs-to-are-offered
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = `ms${Date.now().toString(36).slice(-6)}`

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

/** Make an object of this test and remember it for clean-up. */
async function make(schema: string, data: Record<string, unknown>): Promise<string> {
	const id = await createObject(api, schema, data)
	made.push([schema, id])
	return id
}

/** A stored object, or null when it is gone. */
async function read(schema: string, id: string): Promise<Record<string, any> | null> {
	const res = await api.get(`${OBJECTS}/${schema}/${id}`, { failOnStatusCode: false })
	return res.ok() ? res.json() : null
}

test.describe('Task move: subtasks and offered projects', () => {
	test('both subtasks of a moved task belong to the target project too', async ({ page }) => {
		// @e2e task-project-move::subtasks-follow-their-parent
		const source = await make('project', { title: `Bron ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
		const target = await make('project', { title: `Doel ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
		const parent = await make('task', { title: `Ouder ${RUN}`, status: 'open', project: source })
		const childA = await make('task', { title: `Kind een ${RUN}`, status: 'open', project: source, parent })
		const childB = await make('task', { title: `Kind twee ${RUN}`, status: 'open', project: source, parent })

		await page.goto(new URL(`projects/${source}/tasks/${parent}`, PLANNINQ_ROOT).toString())
		await page.getByTestId('task-move').first().click()
		await page.getByTestId('task-move-target').click()
		await page.getByRole('option').filter({ hasText: `Doel ${RUN}` }).click()
		await page.getByTestId('task-move-confirm').click()

		await expect.poll(async () => (await read('task', parent))?.project, { timeout: 15_000 }).toBe(target)
		await expect.poll(async () => (await read('task', childA))?.project, { timeout: 15_000 }).toBe(target)
		await expect.poll(async () => (await read('task', childB))?.project, { timeout: 15_000 }).toBe(target)
		expect((await read('task', childA))?.parent).toBe(parent)
		expect((await read('task', childB))?.parent).toBe(parent)
	})

	test('a project the person is not a member of is not in the Move to project list', async ({ page }) => {
		// @e2e task-project-move::only-projects-the-user-belongs-to-are-offered
		const source = await make('project', { title: `Eigen ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
		await make('project', { title: `Open ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
		await make('project', { title: `Financien ${RUN}`, status: 'active', owner: `ander-${RUN}`, members: [`ander-${RUN}`] })
		// Readable by the admin as a viewer, but not worked on: still not offered.
		await make('project', { title: `Lezer ${RUN}`, status: 'active', owner: `ander-${RUN}`, members: [`ander-${RUN}`], viewers: [ADMIN_USER] })
		const task = await make('task', { title: `Kiezer ${RUN}`, status: 'open', project: source })

		await page.goto(new URL(`projects/${source}/tasks/${task}`, PLANNINQ_ROOT).toString())
		await page.getByTestId('task-move').first().click()
		await page.getByTestId('task-move-target').click()
		await expect(page.getByRole('option').filter({ hasText: `Open ${RUN}` })).toHaveCount(1)
		await expect(page.getByRole('option').filter({ hasText: `Financien ${RUN}` })).toHaveCount(0)
		await expect(page.getByRole('option').filter({ hasText: `Lezer ${RUN}` })).toHaveCount(0)
	})
})
