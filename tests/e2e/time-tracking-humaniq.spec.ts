/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for logging, editing and deleting time on a task and for the
 * timesheet (openspec/specs/time-tracking/spec.md), with the hours on
 * humaniq's TimeEntry (openspec/specs/time-hours-owner/spec.md):
 *
 *   @e2e time-tracking::log-a-time-entry
 *   @e2e time-tracking::multiple-time-entries-per-task
 *   @e2e time-tracking::edit-a-time-entry
 *   @e2e time-tracking::delete-a-time-entry
 *   @e2e time-tracking::logged-vs-estimated-progress
 *   @e2e time-tracking::user-cannot-edit-or-delete-another-users-time-entry
 *   @e2e time-tracking::view-my-timesheet
 *   @e2e time-tracking::filter-timesheet-by-date-range
 *   @e2e time-tracking::navigate-to-task-from-timesheet
 *   @e2e time-hours-owner::an-hour-changed-in-humaniq-shows-in-planninq
 *
 * Logged hours live on humaniq, so the suite skips on an instance without it
 * (time-logging-humaniq.spec.ts covers that instance). Every page runs as a
 * regular user the test creates, in a context of its own; the admin only
 * creates and removes users, employees and seeded hours.
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { LoggedHours } from './logged-hours.ts'

import { expect, test } from '@playwright/test'
import { signedInPage } from './fresh-user.ts'
import { HUMANIQ_TIME_ENTRIES, humaniqEnabled, logHours, removeLoggedHours } from './logged-hours.ts'
import { inputByTestId, PLANNINQ_ROOT } from './nav.ts'
import { adminApi, OBJECTS } from './portfolio-api.ts'
import { JSON_HEADERS, removeUserWork, userApi, userWithTasks } from './time-fixtures.ts'

const RUN = Date.now().toString(36).slice(-6)
const PASSWORD = `Planninq-e2e-${RUN}!`

/** Today in the browser's (and this host's) local time, YYYY-MM-DD. */
function today(): string {
	const d = new Date()
	return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

/**
 * The humaniq entries on a task, oldest date first.
 *
 * @param api A signed-in context.
 * @param task The task id.
 */
async function hoursOn(api: APIRequestContext, task: string): Promise<Array<Record<string, any>>> {
	const res = await api.get(`${HUMANIQ_TIME_ENTRIES}?domainObjectRef=${task}&_limit=50`)
	expect(res.ok(), `humaniq TimeEntry: ${res.status()}`).toBe(true)
	const rows = (await res.json()).results ?? []
	return rows.sort((a, b) => String(a.date).localeCompare(String(b.date)))
}

/**
 * Remove every humaniq entry and plannedTimeEntry on the given tasks.
 *
 * @param admin The admin context.
 * @param tasks The task ids.
 */
async function removeHoursOn(admin: APIRequestContext, tasks: string[]): Promise<void> {
	for (const task of tasks) {
		const planned = await admin.get(`${OBJECTS}/plannedTimeEntry?task=${task}&_limit=50`, { failOnStatusCode: false })
		for (const row of planned.ok() ? (await planned.json()).results ?? [] : []) {
			await admin.delete(`${OBJECTS}/plannedTimeEntry/${row.id ?? row['@self']?.id}`, { failOnStatusCode: false })
		}
		const owned = await admin.get(`${HUMANIQ_TIME_ENTRIES}?domainObjectRef=${task}&_limit=50`, { failOnStatusCode: false })
		for (const row of owned.ok() ? (await owned.json()).results ?? [] : []) {
			await admin.delete(`${HUMANIQ_TIME_ENTRIES}/${row.id ?? row['@self']?.id}`, { failOnStatusCode: false })
		}
	}
}

/**
 * Log time on the open task page through the Log time dialog.
 *
 * @param page The task page.
 * @param duration What the user types, e.g. "1h".
 * @param date The day, YYYY-MM-DD.
 * @param description An optional description.
 */
async function logTime(page: Page, duration: string, date: string, description = ''): Promise<void> {
	await page.getByTestId('log-time').click()
	await fillTimeDialog(page, duration, date, description)
}

/**
 * Fill and save the open Log time / Edit time dialog.
 *
 * @param page The task page.
 * @param duration The duration to type.
 * @param date The day, or empty to keep it.
 * @param description The description, or empty to keep it.
 */
async function fillTimeDialog(page: Page, duration: string, date = '', description = ''): Promise<void> {
	const dialog = page.getByRole('dialog').filter({ has: page.getByTestId('time-entry-save') })
	await expect(dialog).toBeVisible()
	await inputByTestId(dialog, 'time-entry-duration').fill(duration)
	if (date) {
		await dialog.locator('#time-entry-date').fill(date)
	}
	if (description) {
		await dialog.getByLabel('Description (optional)').fill(description)
	}
	const workType = dialog.getByRole('combobox', { name: 'Work type' })
	if (await workType.count() && !(await dialog.locator('.vs__selected').count())) {
		await workType.click()
		await page.getByRole('option').first().click()
	}
	await dialog.getByTestId('time-entry-save').click()
	await expect(dialog).toBeHidden()
}

/**
 * The entry rows on the task page.
 *
 * @param page The task page.
 */
function entryRows(page: Page) {
	return page.locator('.task-detail__entry')
}

/**
 * Open the actions of the entry row that reads `text` and press `action`.
 *
 * @param page The task page.
 * @param text Text in the row (its duration and date).
 * @param action Edit or Delete.
 */
async function entryAction(page: Page, text: string, action: 'Edit' | 'Delete'): Promise<void> {
	const row = entryRows(page).filter({ hasText: text })
	await row.getByRole('button', { name: 'Actions' }).click()
	await page.getByRole('menuitem', { name: action }).click()
}

test.describe('Time tracking on humaniq hours', () => {
	test.describe.configure({ timeout: 180_000 })

	let admin: APIRequestContext
	let enabled = false

	test.beforeEach(async () => {
		admin = await adminApi()
		enabled = await humaniqEnabled(admin)
	})

	test.afterEach(async () => {
		await admin.dispose()
	})

	test('log, log again, edit and delete an entry: the total and the estimate bar follow each step', async ({ browser }) => {
		test.skip(!enabled, 'humaniq is not enabled on this instance; time-logging-humaniq.spec.ts covers that case')
		const user = `tijd-${RUN}`
		const made = await userWithTasks(admin, user, PASSWORD, `Uren ${RUN}`, [`Write the permit advice ${RUN}`])
		const task = made.tasks[0]
		try {
			const api = await userApi(user, PASSWORD)
			// GIVEN the task has an estimate of 3 hours.
			const res = await api.put(`${OBJECTS}/task/${task}`, { data: { title: `Write the permit advice ${RUN}`, status: 'open', project: made.project, assignedTo: user, estimatedDuration: 180 }, headers: JSON_HEADERS })
			expect(res.ok(), `estimate: ${res.status()}`).toBe(true)

			const { context, page } = await signedInPage(browser, user, PASSWORD)
			await page.goto(new URL(`projects/${made.project}/tasks/${task}`, PLANNINQ_ROOT).toString())
			const progress = page.getByTestId('time-progress').first()
			await expect(progress).toHaveText('0m / 3h', { timeout: 30_000 })

			// @e2e time-tracking::log-a-time-entry
			// Log 1 hour on Monday with a description: one entry, linked to the task.
			await logTime(page, '1h', '2026-10-05', 'Read the file')
			await expect(entryRows(page)).toHaveCount(1)
			await expect(entryRows(page).first()).toContainText('1h')
			await expect(entryRows(page).first()).toContainText('2026-10-05')
			await expect(entryRows(page).first()).toContainText('Read the file')
			await expect(progress).toHaveText('1h / 3h')
			let stored = await hoursOn(api, task)
			expect(stored).toHaveLength(1)
			expect(Number(stored[0].hours)).toBe(1)
			expect(stored[0].date).toContain('2026-10-05')
			expect(stored[0].userId).toBe(user)

			// @e2e time-tracking::multiple-time-entries-per-task
			// Another 45 minutes on Tuesday: a second entry, total 1h 45m.
			await logTime(page, '45m', '2026-10-06')
			await expect(entryRows(page)).toHaveCount(2)
			await expect(progress).toHaveText('1h 45m / 3h')
			stored = await hoursOn(api, task)
			expect(stored.map((e) => [String(e.date).slice(0, 10), Number(e.hours)])).toEqual([['2026-10-05', 1], ['2026-10-06', 0.75]])

			// @e2e time-tracking::edit-a-time-entry
			// Monday's hour becomes 1h 30m: the total recalculates at once, without a reload.
			await entryAction(page, '2026-10-05', 'Edit')
			await fillTimeDialog(page, '1h 30m')
			await expect(progress).toHaveText('2h 15m / 3h')
			await expect(entryRows(page).filter({ hasText: '2026-10-05' })).toContainText('1h 30m')
			await expect.poll(async () => (await hoursOn(api, task)).map((e) => Number(e.hours))).toEqual([1.5, 0.75])

			// @e2e time-tracking::delete-a-time-entry
			// Tuesday's entry goes: the entry is removed and the total recalculates.
			await entryAction(page, '2026-10-06', 'Delete')
			await expect(entryRows(page)).toHaveCount(1)
			await expect.poll(async () => (await hoursOn(api, task)).length).toBe(1)

			// @e2e time-tracking::logged-vs-estimated-progress
			// 90 of 180 minutes reads "1h 30m / 3h", not red.
			await expect(progress).toHaveText('1h 30m / 3h')
			await expect(progress).not.toHaveClass(/task-detail__progress--over/)
			// Past the estimate the bar turns red and names the overage.
			await logTime(page, '2h', '2026-10-07')
			await expect(progress).toContainText('3h 30m / 3h')
			await expect(progress).toContainText('over by 30m')
			await expect(progress).toHaveClass(/task-detail__progress--over/)
			const red = await progress.evaluate((el) => getComputedStyle(el).color)
			const [r, g, b] = (red.match(/\d+/g) ?? []).map(Number)
			expect(r, `overage colour ${red}`).toBeGreaterThan(g + 60)
			expect(r).toBeGreaterThan(b + 60)

			await context.close()
			await api.dispose()
		} finally {
			await removeHoursOn(admin, made.tasks)
			await removeUserWork(admin, user, made)
		}
	})

	test("another member sees a user's entry without edit or delete, and the API refuses their edit", async ({ browser }) => {
		// @e2e time-tracking::user-cannot-edit-or-delete-another-users-time-entry
		test.skip(!enabled, 'humaniq is not enabled on this instance')
		const owner = `eigen-${RUN}`
		const other = `ander-${RUN}`
		const made = await userWithTasks(admin, owner, PASSWORD, `Gedeeld ${RUN}`, [`Shared task ${RUN}`])
		const second = await userWithTasks(admin, other, PASSWORD, `Eigen ${RUN}`, [])
		const booked: LoggedHours[] = []
		try {
			const task = made.tasks[0]
			// The second user is a member of the owner's project.
			const ownerApi = await userApi(owner, PASSWORD)
			const project = await (await ownerApi.get(`${OBJECTS}/project/${made.project}`)).json()
			const members = Array.from(new Set([...(project.members ?? []), owner, other]))
			const put = await ownerApi.put(`${OBJECTS}/project/${made.project}`, { data: { ...project, members }, headers: JSON_HEADERS })
			expect(put.ok(), `members: ${put.status()}`).toBe(true)
			await ownerApi.dispose()

			// Each member books their own hours, as the Log time dialog does.
			const asOwner = await userApi(owner, PASSWORD)
			booked.push(await logHours(asOwner, { task, project: made.project, user: owner, minutes: 60, date: '2026-10-05' }))
			await asOwner.dispose()
			const asOther = await userApi(other, PASSWORD)
			booked.push(await logHours(asOther, { task, project: made.project, user: other, minutes: 30, date: '2026-10-06' }))
			await asOther.dispose()

			// The owner sees their own entry with its actions (control).
			const asOwnerPage = await signedInPage(browser, owner, PASSWORD)
			await asOwnerPage.page.goto(new URL(`projects/${made.project}/tasks/${task}`, PLANNINQ_ROOT).toString())
			const ownerRow = entryRows(asOwnerPage.page).filter({ hasText: '2026-10-05' })
			await expect(ownerRow).toHaveCount(1, { timeout: 30_000 })
			await expect(ownerRow.getByRole('button', { name: 'Actions' })).toHaveCount(1)
			await asOwnerPage.context.close()

			// The other member gets no edit or delete on it: humaniq does not even hand them
			// another person's hours, so only their own row, with its actions, is on the page.
			const { context, page } = await signedInPage(browser, other, PASSWORD)
			await page.goto(new URL(`projects/${made.project}/tasks/${task}`, PLANNINQ_ROOT).toString())
			const ownRow = entryRows(page).filter({ hasText: '2026-10-06' })
			await expect(ownRow).toHaveCount(1, { timeout: 30_000 })
			await expect(ownRow.getByRole('button', { name: 'Actions' })).toHaveCount(1)
			await expect(entryRows(page).filter({ hasText: '2026-10-05' })).toHaveCount(0)
			await expect(entryRows(page)).toHaveCount(1)
			await context.close()

			// A direct edit of the owner's entry by the other member is refused.
			const otherApi = await userApi(other, PASSWORD)
			const res = await otherApi.patch(`${HUMANIQ_TIME_ENTRIES}/${booked[0].owner}`, { data: { hours: 5 }, headers: JSON_HEADERS, failOnStatusCode: false })
			// Refused: 403, or 404 as humaniq does not let them see the entry at all.
			expect([403, 404]).toContain(res.status())
			const del = await otherApi.delete(`${HUMANIQ_TIME_ENTRIES}/${booked[0].owner}`, { failOnStatusCode: false })
			expect([403, 404]).toContain(del.status())
			await otherApi.dispose()
			const after = await (await admin.get(`${HUMANIQ_TIME_ENTRIES}/${booked[0].owner}`)).json()
			expect(Number(after.hours)).toBe(1)
		} finally {
			await removeLoggedHours(admin, booked)
			await removeUserWork(admin, other, second)
			await removeUserWork(admin, owner, made)
		}
	})

	test('the timesheet groups by day, filters by range, links to the task and keeps the range on Back', async ({ browser }) => {
		test.skip(!enabled, 'humaniq is not enabled on this instance')
		const user = `blad-${RUN}`
		const made = await userWithTasks(admin, user, PASSWORD, `Blad ${RUN}`, [`Call the applicant ${RUN}`, `Draft the decision ${RUN}`])
		const booked: LoggedHours[] = []
		try {
			const [first, second] = made.tasks
			const now = today()
			// The user books their own hours, as the Log time dialog does.
			const own = await userApi(user, PASSWORD)
			booked.push(await logHours(own, { task: first, project: made.project, user, minutes: 30, date: now }))
			booked.push(await logHours(own, { task: second, project: made.project, user, minutes: 60, date: now }))
			booked.push(await logHours(own, { task: first, project: made.project, user, minutes: 45, date: '2026-01-05' }))
			await own.dispose()

			const { context, page } = await signedInPage(browser, user, PASSWORD)

			// @e2e time-tracking::view-my-timesheet
			// This week: today's group holds both rows with their task, project and duration, and a day total.
			await page.goto(new URL('timesheet', PLANNINQ_ROOT).toString())
			const groups = page.locator('.timesheet__group')
			await expect(groups).toHaveCount(1, { timeout: 30_000 })
			await expect(groups.first().locator('.timesheet__group-date')).toHaveText(now)
			await expect(groups.first().locator('.timesheet__group-total')).toHaveText('1h 30m')
			const call = page.getByTestId('timesheet-row').filter({ hasText: `Call the applicant ${RUN}` })
			await expect(call).toHaveCount(1)
			await expect(call).toContainText('30m')
			await expect(call).toContainText(`Blad ${RUN}`)
			await expect(page.getByTestId('timesheet-row').filter({ hasText: `Draft the decision ${RUN}` })).toContainText('1h')
			await expect(page.getByTestId('timesheet-total')).toHaveText('Total: 1h 30m')

			// All time: two days, newest first, each with its own total.
			await page.getByRole('combobox', { name: 'Date range' }).click()
			await page.getByRole('option', { name: 'All time' }).click()
			await expect(groups).toHaveCount(2)
			await expect(groups.locator('.timesheet__group-date')).toHaveText([now, '2026-01-05'])
			await expect(groups.nth(1).locator('.timesheet__group-total')).toHaveText('45m')
			await expect(page.getByTestId('timesheet-total')).toHaveText('Total: 2h 15m')

			// @e2e time-tracking::filter-timesheet-by-date-range
			// A custom range of January shows only January's entry and its total.
			await page.getByRole('combobox', { name: 'Date range' }).click()
			await page.getByRole('option', { name: 'Custom range' }).click()
			await page.getByLabel('From date').fill('2026-01-01')
			await page.getByLabel('From date').dispatchEvent('change')
			await page.getByLabel('To date').fill('2026-01-31')
			await page.getByLabel('To date').dispatchEvent('change')
			await expect(groups).toHaveCount(1)
			await expect(groups.first().locator('.timesheet__group-date')).toHaveText('2026-01-05')
			await expect(page.getByTestId('timesheet-total')).toHaveText('Total: 45m')
			await expect(page).toHaveURL(/from=2026-01-01/)

			// @e2e time-tracking::navigate-to-task-from-timesheet
			// The task title opens the task; Back returns to the same range.
			await page.getByTestId('timesheet-row').getByRole('link', { name: `Call the applicant ${RUN}` }).click()
			await expect(page).toHaveURL(new RegExp(`tasks/${first}`))
			await expect(page.getByTestId('time-progress').first()).toBeVisible({ timeout: 30_000 })
			await page.goBack()
			await expect(page).toHaveURL(/timesheet\?.*from=2026-01-01.*to=2026-01-31|timesheet\?.*to=2026-01-31.*from=2026-01-01/)
			await expect(page.getByLabel('From date')).toHaveValue('2026-01-01')
			await expect(page.getByLabel('To date')).toHaveValue('2026-01-31')
			await expect(groups).toHaveCount(1)
			await expect(page.getByTestId('timesheet-total')).toHaveText('Total: 45m')

			// @e2e time-hours-owner::an-hour-changed-in-humaniq-shows-in-planninq
			// humaniq's entry of today's second task is corrected to 2 hours: the timesheet and the task show 2h.
			const fix = await admin.patch(`${HUMANIQ_TIME_ENTRIES}/${booked[1].owner}`, { data: { hours: 2 }, headers: JSON_HEADERS })
			expect(fix.ok(), `correct hours: ${fix.status()}`).toBe(true)
			await page.goto(new URL('timesheet', PLANNINQ_ROOT).toString())
			await expect(page.getByTestId('timesheet-row').filter({ hasText: `Draft the decision ${RUN}` })).toContainText('2h', { timeout: 30_000 })
			await expect(page.getByTestId('timesheet-total')).toHaveText('Total: 2h 30m')
			await page.goto(new URL(`projects/${made.project}/tasks/${second}`, PLANNINQ_ROOT).toString())
			await expect(page.getByTestId('time-progress').first()).toHaveText('Logged: 2h', { timeout: 30_000 })
			await context.close()
		} finally {
			await removeLoggedHours(admin, booked)
			await removeUserWork(admin, user, made)
		}
	})
})
