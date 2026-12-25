/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E (UI-only) coverage for moving a task to another project and deleting a
 * task that has subtasks (openspec/specs/tasks/spec.md):
 *
 *   @e2e tasks::move-task-to-another-project
 *   @e2e tasks::delete-a-task-with-sub-tasks-v1-guard
 *
 * Each test builds its own projects and tasks and removes them again; what
 * the server stores is read back through the OpenRegister API.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = `tm${Date.now().toString(36).slice(-6)}`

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

/** Open a task page and press Delete task. */
async function startDelete(page: Page, projectId: string, taskId: string): Promise<void> {
	await page.goto(new URL(`projects/${projectId}/tasks/${taskId}`, PLANNINQ_ROOT).toString())
	await page.getByTestId('task-delete').first().click()
	await expect(page.getByRole('dialog', { name: 'Delete task' })).toBeVisible()
}

test.describe('Tasks: moving and subtasks', () => {
	test('a task moved to another project leaves its column and the old board, and lands in the new backlog', async ({ page }) => {
		// @e2e tasks::move-task-to-another-project
		const source = await make('project', { title: `Van ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
		const target = await make('project', { title: `Naar ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
		const column = await make('column', { title: 'Te doen', order: 0, status: 'open', type: 'active', project: source })
		const title = `Verhuizer ${RUN}`
		const task = await make('task', { title, status: 'open', project: source, column, columnOrder: 0 })

		await page.goto(new URL(`projects/${source}/tasks/${task}`, PLANNINQ_ROOT).toString())
		await page.getByTestId('task-move').first().click()
		await page.getByTestId('task-move-target').click()
		await page.getByRole('option').filter({ hasText: `Naar ${RUN}` }).click()
		await page.getByTestId('task-move-confirm').click()

		await expect.poll(async () => (await read('task', task))?.project, { timeout: 15_000 }).toBe(target)
		expect((await read('task', task))?.column ?? null).toBeNull()

		await page.goto(new URL(`projects/${source}`, PLANNINQ_ROOT).toString())
		await expect(page.locator('[data-cy="kanban-board"]')).toBeVisible({ timeout: 30_000 })
		await expect(page.locator(`[data-testid="task-card"][data-title="${title}"]`)).toHaveCount(0)
		await page.goto(new URL(`projects/${source}/backlog`, PLANNINQ_ROOT).toString())
		await expect(page.locator('nav.project-backlog__breadcrumb')).toBeVisible({ timeout: 30_000 })
		await expect(page.locator(`[data-testid="backlog-row"][data-title="${title}"]`)).toHaveCount(0)

		await page.goto(new URL(`projects/${target}/backlog`, PLANNINQ_ROOT).toString())
		await expect(page.locator(`[data-testid="backlog-row"][data-title="${title}"]`)).toHaveCount(1, { timeout: 30_000 })
	})

	test('deleting a task with a subtask asks what happens to it: keep it, or delete it too', async ({ page }) => {
		// @e2e tasks::delete-a-task-with-sub-tasks-v1-guard
		const project = await make('project', { title: `Ouders ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })

		// Keep the subtask: the parent goes, the subtask stays as a task of its own.
		const parentA = await make('task', { title: `Ouder A ${RUN}`, status: 'open', project })
		const childA = await make('task', { title: `Kind A ${RUN}`, status: 'open', project, parent: parentA })
		await startDelete(page, project, parentA)
		let dialog = page.getByRole('dialog', { name: 'Delete task' })
		await expect(dialog.getByTestId('task-delete-has-subtasks')).toHaveText('This task has subtasks: 1.')
		await expect(dialog.getByTestId('task-delete-confirm')).toHaveCount(0)
		await dialog.getByTestId('task-delete-keep-subtasks').click()
		await expect.poll(async () => await read('task', parentA), { timeout: 15_000 }).toBeNull()
		const kept = await read('task', childA)
		expect(kept).not.toBeNull()
		expect(kept?.parent ?? null).toBeNull()

		// Delete the subtask too: both go.
		const parentB = await make('task', { title: `Ouder B ${RUN}`, status: 'open', project })
		const childB = await make('task', { title: `Kind B ${RUN}`, status: 'open', project, parent: parentB })
		await startDelete(page, project, parentB)
		dialog = page.getByRole('dialog', { name: 'Delete task' })
		await expect(dialog.getByTestId('task-delete-has-subtasks')).toHaveText('This task has subtasks: 1.')
		await dialog.getByTestId('task-delete-with-subtasks').click()
		await expect.poll(async () => await read('task', parentB), { timeout: 15_000 }).toBeNull()
		await expect.poll(async () => await read('task', childB), { timeout: 15_000 }).toBeNull()
	})
})
