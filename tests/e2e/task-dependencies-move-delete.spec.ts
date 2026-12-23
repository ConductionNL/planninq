/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for what a dependency does to moving and deleting a task
 * (openspec/specs/task-dependencies).
 *
 *   @e2e task-dependencies::blocked-task-can-still-be-moved
 *   @e2e task-dependencies::task-delete-removes-its-edges
 *
 * The move goes through the card's "Move task to another column" menu, the
 * keyboard-reachable twin of the drag; both write the same column.
 */

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36)
const DEPENDENCIES = '/index.php/apps/planninq/api/dependencies'

/**
 * A project with two lanes, a blocker in the first and the task it blocks.
 *
 * @param api The admin context.
 * @param made The objects to remove afterwards.
 */
async function blockedPair(api, made: Array<[string, string]>) {
	const project = await createObject(api, 'project', { title: `Blokkade ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
	made.push(['project', project])
	const todo = await createObject(api, 'column', { title: 'To do', project, order: 0, status: 'open', type: 'active' })
	const doing = await createObject(api, 'column', { title: 'Doing', project, order: 1, status: 'open', type: 'active' })
	made.push(['column', todo], ['column', doing])
	const blocker = await createObject(api, 'task', { title: `Fix login ${RUN}`, status: 'open', project, column: todo, columnOrder: 0 })
	const deploy = await createObject(api, 'task', { title: `Deploy ${RUN}`, status: 'open', project, column: todo, columnOrder: 1 })
	made.push(['task', blocker], ['task', deploy])
	const res = await api.post(DEPENDENCIES, { data: { blocker, blocked: deploy } })
	expect(res.ok()).toBe(true)
	return { project, blocker, deploy, doing }
}

test.describe('Task dependencies: move and delete', () => {
	test.describe.configure({ timeout: 120_000 })

	test('a blocked task moves to another column and keeps its Blocked indicator', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const { project, deploy, doing } = await blockedPair(api, made)
			await page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
			const card = page.getByTestId('task-card').filter({ hasText: `Deploy ${RUN}` })
			await expect(card.getByTestId('task-blocked-badge')).toBeVisible({ timeout: 30_000 })

			await card.getByRole('button', { name: 'Move task to another column' }).click()
			await page.getByRole('menuitem', { name: 'Doing' }).click()

			// The move succeeded, in the lane and in the store, and the badge stayed.
			const moved = page.locator('section.kanban-column[data-column="Doing"]').getByTestId('task-card').filter({ hasText: `Deploy ${RUN}` })
			await expect(moved).toHaveCount(1, { timeout: 15_000 })
			await expect(moved.getByTestId('task-blocked-badge')).toBeVisible()
			await expect.poll(async () => {
				const stored = await (await api.get(`${OBJECTS}/task/${deploy}`)).json()
				return stored.column?.id ?? stored.column
			}, { timeout: 15_000 }).toBe(doing)
			await page.reload()
			await expect(page.locator('section.kanban-column[data-column="Doing"]').getByTestId('task-card').filter({ hasText: `Deploy ${RUN}` }).getByTestId('task-blocked-badge')).toBeVisible({ timeout: 30_000 })
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})

	test('deleting the blocker removes the edge, so the blocked task is no longer blocked and lists no dependency', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const { project, blocker, deploy } = await blockedPair(api, made)
			await page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
			await expect(page.getByTestId('task-card').filter({ hasText: `Deploy ${RUN}` }).getByTestId('task-blocked-badge')).toBeVisible({ timeout: 30_000 })

			await page.goto(new URL(`projects/${project}/tasks/${blocker}`, PLANNINQ_ROOT).toString())
			await page.getByTestId('task-delete').first().click()
			await page.getByRole('dialog', { name: 'Delete task' }).getByTestId('task-delete-confirm').click()
			await expect(page).toHaveURL(new RegExp(`projects/${project}$`))

			// The edge itself is gone from the store, not just hidden.
			await expect.poll(async () => {
				const res = await api.get(`${OBJECTS}/dependency`, { params: { blocked: deploy, _limit: 20 } })
				return (await res.json()).results?.length ?? -1
			}, { timeout: 15_000 }).toBe(0)

			await expect(page.getByTestId('task-card').filter({ hasText: `Deploy ${RUN}` })).toHaveCount(1, { timeout: 30_000 })
			await expect(page.getByTestId('task-card').filter({ hasText: `Deploy ${RUN}` }).getByTestId('task-blocked-badge')).toHaveCount(0)

			await page.goto(new URL(`projects/${project}/tasks/${deploy}`, PLANNINQ_ROOT).toString())
			const blockedBy = page.locator('.task-dependencies__group', { hasText: 'Blocked by' })
			await expect(blockedBy).toContainText('No blocking tasks.', { timeout: 30_000 })
			await expect(blockedBy).not.toContainText(`Fix login ${RUN}`)
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})
})
