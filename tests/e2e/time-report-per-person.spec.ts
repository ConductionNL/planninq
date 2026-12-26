/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for the Hours stat and the Per person chart of the Time spent
 * report.
 *
 *   @e2e built-in-reports::minutes-per-person
 *
 * The hours live once, on humaniq's TimeEntry (plannedtimeentry-reads-humaniqs-hours),
 * so the report sums humaniq's `hours` per `userId` and hides without humaniq;
 * the suite skips there. 90 minutes therefore read 1.5, 30 minutes 0.5.
 *
 * Anna and Bram are regular users the spec creates and who book their own
 * hours; the report is opened by the admin, because a member reads only their
 * own TimeEntry rows and so would see only their own bar.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { signedInPage } from './fresh-user.ts'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi } from './portfolio-api.ts'
import { humaniqEnabled, idOf, JSON_HEADERS, removeUserWork, TIME_ENTRIES, userApi, userWithTasks } from './time-fixtures.ts'

const RUN = Date.now().toString(36)
const PASSWORD = `Planninq-e2e-${RUN}!`
const ADMIN_PASSWORD = process.env.NC_ADMIN_PASS ?? process.env.ADMIN_PASSWORD ?? 'admin'

/**
 * Book hours on a task in humaniq, as planninq's Log time does.
 *
 * @param api The user's context.
 * @param booking The booking.
 * @param booking.user The user id.
 * @param booking.project The project id.
 * @param booking.task The task id.
 * @param booking.hours The hours.
 * @return the TimeEntry id
 */
async function bookHours(api: APIRequestContext, booking: { user: string, project: string, task: string, hours: number }): Promise<string> {
	const res = await api.post(TIME_ENTRIES, {
		data: { date: '2026-10-07', hours: booking.hours, userId: booking.user, projectId: booking.project, domainObjectType: 'planninq:task', domainObjectRef: booking.task },
		headers: JSON_HEADERS,
	})
	expect(res.ok(), `TimeEntry: ${res.status()}`).toBe(true)
	return idOf(res)
}

/**
 * The hours on planninq tasks this context can read, summed as the Hours stat sums them.
 *
 * @param api The viewer's context.
 * @return the summed hours
 */
async function readableHours(api: APIRequestContext): Promise<number> {
	const res = await api.get(`${TIME_ENTRIES}?domainObjectType=planninq:task&_limit=1000`)
	expect(res.ok(), `TimeEntry list: ${res.status()}`).toBe(true)
	const body = await res.json()
	const rows: Array<Record<string, unknown>> = body.results ?? body
	return rows.reduce((sum, row) => sum + Number(row.hours ?? 0), 0)
}

test.describe('Time spent report', () => {
	test('the Hours stat sums the logged hours and the Per person chart splits them per person', async ({ browser }) => {
		test.setTimeout(150_000)
		const admin = await adminApi()
		const anna = `anna-${RUN}`
		const bram = `bram-${RUN}`
		const annaWork: { project?: string, tasks?: string[], employee?: string } = {}
		const bramWork: { project?: string, tasks?: string[], employee?: string } = {}
		const entries: string[] = []
		try {
			test.skip(!(await humaniqEnabled(admin)), 'the Time spent report reads humaniq, which is not enabled here')
			Object.assign(annaWork, await userWithTasks(admin, anna, PASSWORD, `Herinrichting Marktplein ${RUN}`, [`Bestek ${RUN}`]))
			Object.assign(bramWork, await userWithTasks(admin, bram, PASSWORD, `Digitale balie ${RUN}`, [`Formulieren ${RUN}`]))

			// GIVEN Anna logged 90 minutes and Bram logged 30 minutes.
			for (const [user, work, hours] of [[anna, annaWork, 1.5], [bram, bramWork, 0.5]] as const) {
				const api = await userApi(user, PASSWORD)
				try {
					entries.push(await bookHours(api, { user, project: work.project as string, task: (work.tasks as string[])[0], hours }))
				} finally {
					await api.dispose()
				}
			}

			// The viewer reads every person's hours: a member reads only their own TimeEntry rows.
			const total = await readableHours(admin)
			expect(total).toBeGreaterThanOrEqual(2)

			// WHEN a user opens the report.
			const { context, page } = await signedInPage(browser, ADMIN_USER, ADMIN_PASSWORD)
			await page.goto(new URL('reports/time', PLANNINQ_ROOT).toString())

			// THEN Hours shows the summed hours.
			const hours = page.locator('.cn-widget-wrapper').filter({ hasText: 'Hours' }).first()
			await expect(hours).toContainText(total.toFixed(2))

			// AND the Per person chart has a bar of 1.5 for Anna and 0.5 for Bram.
			const chart = page.locator('.cn-widget-wrapper').filter({ hasText: 'Per person' })
			await expect(chart).toHaveCount(1)
			await expect(chart).toContainText(anna)
			await expect(chart).toContainText(bram)
			await expect(chart.locator('.apexcharts-bar-area[val="1.5"]')).toHaveCount(1)
			await expect(chart.locator('.apexcharts-bar-area[val="0.5"]')).toHaveCount(1)
			await context.close()
		} finally {
			for (const id of entries) {
				await admin.delete(`${TIME_ENTRIES}/${id}`, { failOnStatusCode: false })
			}
			await removeUserWork(admin, anna, annaWork)
			await removeUserWork(admin, bram, bramWork)
			await admin.dispose()
		}
	})
})
