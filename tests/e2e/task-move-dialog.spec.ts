/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E (UI-only) coverage for the "Move to project" dialog of a task
 * (openspec/specs/task-project-move/spec.md):
 *
 *   @e2e task-project-move::links-are-named-and-removed
 *
 * Each test builds its own projects and tasks and removes them again; what the
 * server stores is read back through the OpenRegister API.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = `md${Date.now().toString(36).slice(-6)}`
const DEPENDENCIES = '/index.php/apps/planninq/api/dependencies'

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

/** A project the admin works on. */
function mine(title: string): Promise<string> {
	return make('project', { title, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
}

test.describe('Task move dialog', () => {
	test('the dialog names the dependency link it removes and the move deletes it', async ({ page }) => {
		// @e2e task-project-move::links-are-named-and-removed
		const source = await mine(`Links ${RUN}`)
		const target = await mine(`Heen ${RUN}`)
		const blocker = await make('task', { title: `Blokker ${RUN}`, status: 'open', project: source })
		const blocked = await make('task', { title: `Geblokkeerd ${RUN}`, status: 'open', project: source })
		const edge = await api.post(DEPENDENCIES, { data: { blocker, blocked } })
		expect(edge.ok()).toBe(true)

		await page.goto(new URL(`projects/${source}/tasks/${blocker}`, PLANNINQ_ROOT).toString())
		await page.getByTestId('task-move').first().click()
		await expect(page.getByTestId('task-move-links')).toContainText(`Blocks "Geblokkeerd ${RUN}"`)
		await page.getByTestId('task-move-target').click()
		await page.getByRole('option').filter({ hasText: `Heen ${RUN}` }).click()
		await page.getByTestId('task-move-confirm').click()
		await expect.poll(async () => (await read('task', blocker))?.project, { timeout: 15_000 }).toBe(target)

		const after = await api.get(`${DEPENDENCIES}?task=${blocker}`, { failOnStatusCode: false })
		const body = after.ok() ? await after.json() : []
		const edges: any[] = Array.isArray(body) ? body : (body.results ?? body.edges ?? [])
		expect(edges.filter((e) => e.blocker === blocker || e.blocked === blocker)).toHaveLength(0)
	})
})
