/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the timeline drawing stored dependency links
 * (gantt-timeline-view, "The timeline renders the existing dependency links").
 *
 *   @e2e gantt-timeline-view::dependency-arrows-come-from-stored-links
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)

/**
 * Number of dependency objects that touch a task.
 *
 * @param api The admin context.
 * @param taskId The blocker task id.
 */
async function dependencyCount(api: APIRequestContext, taskId: string): Promise<number> {
	const res = await api.get(`${OBJECTS}/dependency`, { params: { blocker: taskId, _limit: 50 } })
	return ((await res.json()).results ?? []).length
}

test.describe('Dependency arrows on the timeline', () => {
	test('an arrow joins the two bars of a stored link and viewing creates nothing', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const project = await createObject(api, 'project', { title: `Edges ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER], startDate: '2026-09-01', endDate: '2026-12-31' })
			made.push(['project', project])
			const first = await createObject(api, 'task', { title: `First ${RUN}`, status: 'open', project, startDate: '2026-10-05', dueDate: '2026-10-09' })
			made.push(['task', first])
			const second = await createObject(api, 'task', { title: `Second ${RUN}`, status: 'open', project, startDate: '2026-10-19', dueDate: '2026-10-23' })
			made.push(['task', second])
			const lonely = await createObject(api, 'task', { title: `Lonely ${RUN}`, status: 'open', project, startDate: '2026-10-05', dueDate: '2026-10-07' })
			made.push(['task', lonely])
			const res = await api.post('/index.php/apps/planninq/api/dependencies', { data: { blocker: first, blocked: second } })
			expect(res.ok(), `link: ${res.status()}`).toBe(true)
			const before = await dependencyCount(api, first)
			expect(before).toBe(1)

			await page.goto(new URL(`projects/${project}/timeline`, PLANNINQ_ROOT).toString())
			const bar = (id: string) => page.locator(`[data-testid="timeline-bar"][data-task-id="${id}"]`)
			await expect(bar(first)).toBeVisible({ timeout: 30_000 })

			// One solid arrow, from the end of the blocker's bar to the start of the blocked bar.
			const edges = page.getByTestId('timeline-edge')
			await expect(edges).toHaveCount(1)
			await expect(edges.first()).toHaveAttribute('marker-end', /arrow/)
			const x1 = Number(await edges.first().getAttribute('x1'))
			const x2 = Number(await edges.first().getAttribute('x2'))
			const a = await bar(first).boundingBox()
			const b = await bar(second).boundingBox()
			const svg = await page.locator('.project-timeline__edges').boundingBox()
			expect(a && b && svg).toBeTruthy()
			expect(Math.abs(svg!.x + x1 - (a!.x + a!.width))).toBeLessThan(8)
			expect(Math.abs(svg!.x + x2 - b!.x)).toBeLessThan(8)

			// Viewing wrote nothing.
			expect(await dependencyCount(api, first)).toBe(before)
			expect(await dependencyCount(api, lonely)).toBe(0)
		} finally {
			await removeObjects(api, made)
		}
	})
})
