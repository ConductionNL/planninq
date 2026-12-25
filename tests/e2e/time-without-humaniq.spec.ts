/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for an instance without humaniq (openspec/specs/time-hours-owner):
 * the hours live on humaniq's TimeEntry, so without humaniq the time report
 * leaves its four hour widgets out and logging time says why instead of saving.
 *
 *   @e2e time-hours-owner::no-humaniq-no-empty-widget
 *   @e2e time-hours-owner::no-humaniq-logging-time-says-why
 *
 * Skips itself on an instance where humaniq is enabled: there the scenarios'
 * GIVEN does not hold.
 */

import { expect, test } from '@playwright/test'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36).slice(-6)

test.describe('Time without humaniq', () => {
	test.beforeEach(async () => {
		const api = await adminApi()
		const apps = await (await api.get('/ocs/v2.php/cloud/apps?filter=enabled&format=json')).json()
		await api.dispose()
		test.skip((apps?.ocs?.data?.apps ?? []).includes('humaniq'), 'humaniq is enabled on this instance')
	})

	test('the time report draws no hour widget, not even an empty one', async ({ page }) => {
		await page.goto(new URL('reports/time', PLANNINQ_ROOT).toString())
		// The page itself renders: its planninq-only widget is there.
		await expect(page.getByText('By work type').first()).toBeVisible({ timeout: 30_000 })
		// The four widgets that read humaniq's hours are not drawn at all.
		for (const title of ['Entries', 'Hours', 'Per person', 'Per project', 'Most recent']) {
			await expect(page.getByText(title, { exact: true }), title).toHaveCount(0)
		}
		await expect(page.getByText('Open the timesheet')).toHaveCount(0)
	})

	test('Log time says that time logging needs humaniq and writes nothing', async ({ page }) => {
		const api = await adminApi()
		const made: Array<[string, string]> = []
		try {
			const project = await createObject(api, 'project', { title: `Uren ${RUN}`, status: 'active', owner: ADMIN_USER, members: [ADMIN_USER] })
			made.push(['project', project])
			const task = await createObject(api, 'task', { title: `Uren schrijven ${RUN}`, status: 'open', project })
			made.push(['task', task])
			const planned = async () => (await (await api.get(`${OBJECTS}/plannedTimeEntry?_limit=200`)).json()).total ?? 0
			const before = await planned()

			const writes: string[] = []
			page.on('request', (r) => {
				if (r.method() !== 'GET' && /plannedTimeEntry|TimeEntry|timeEntry/.test(r.url())) {
					writes.push(`${r.method()} ${r.url()}`)
				}
			})

			await page.goto(new URL(`projects/${project}/tasks/${task}`, PLANNINQ_ROOT).toString())
			await page.getByTestId('log-time').click()
			const dialog = page.getByRole('dialog', { name: 'Log time' })
			await expect(dialog).toBeVisible()
			await expect(dialog.getByText('Time logging needs the humaniq app')).toBeVisible()

			// A filled-in duration still cannot be saved.
			const duration = dialog.getByRole('textbox').first()
			await duration.fill('1h 30m')
			await expect(dialog.getByRole('button', { name: 'Log time' })).toBeDisabled()
			await dialog.getByRole('button', { name: 'Log time' }).click({ force: true })

			await page.waitForTimeout(1_000)
			expect(writes).toEqual([])
			expect(await planned()).toBe(before)
		} finally {
			await removeObjects(api, made)
			await api.dispose()
		}
	})
})
