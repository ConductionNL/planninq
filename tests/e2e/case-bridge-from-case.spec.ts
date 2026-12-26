/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for starting a project from a case page in Dossiq
 * (integration-case-bridge).
 *
 *   @e2e case-bridge::start-a-project-from-a-case
 *
 * Needs Dossiq next to planninq; the suite skips where it is not enabled.
 * Runs as the admin, who may create projects and read the case.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { adminApi, OBJECTS, removeObjects } from './portfolio-api.ts'

const RUN = Date.now().toString(36)
const DOSSIQ = '/index.php/apps/openregister/api/objects/dossiq'
const HEADERS = { 'Content-Type': 'application/json', 'OCS-APIRequest': 'true' }

/**
 * Whether Dossiq is enabled on this instance.
 *
 * @param api The admin context.
 * @return true when Dossiq is enabled
 */
async function dossiqEnabled(api: APIRequestContext): Promise<boolean> {
	const res = await api.get('/ocs/v2.php/cloud/apps?filter=enabled&format=json', { headers: { 'OCS-APIRequest': 'true' }, failOnStatusCode: false })
	const apps = res.ok() ? ((await res.json())?.ocs?.data?.apps ?? []) : []
	return Array.isArray(apps) && apps.includes('dossiq')
}

/**
 * Create a Dossiq object as the admin.
 *
 * @param api The admin context.
 * @param schema The Dossiq schema.
 * @param data The object.
 * @return the object id
 */
async function createDossiq(api: APIRequestContext, schema: string, data: object): Promise<string> {
	const res = await api.post(`${DOSSIQ}/${schema}`, { data, headers: HEADERS })
	expect(res.ok(), `${schema}: ${res.status()}`).toBe(true)
	return String((await res.json()).id)
}

test.describe('Start a project from a case', () => {
	test('New project on the case page links the project and the panel lists it', async ({ page }) => {
		test.setTimeout(150_000)
		const api = await adminApi()
		const made: Array<[string, string]> = []
		const dossiqMade: Array<[string, string]> = []
		try {
			test.skip(!(await dossiqEnabled(api)), 'starting a project from a case needs Dossiq, which is not enabled here')
			const caseTitle = `Omgevingsvergunning Markt 12 ${RUN}`
			const caseType = await createDossiq(api, 'caseType', { title: `Omgevingsvergunning ${RUN}` })
			dossiqMade.push(['caseType', caseType])
			const caseId = await createDossiq(api, 'case', { title: caseTitle, caseType })
			dossiqMade.unshift(['case', caseId])

			// Dossiq's own setup wizard and walkthrough would mask the case page, as planninq's do
			// before global-setup seeds them (cn-setup-wizard-dismissed:<app>:<setup.version>).
			await page.addInitScript(() => {
				for (let v = 0; v <= 50; v++) {
					window.localStorage.setItem(`cn-setup-wizard-dismissed:dossiq:${v}`, '1')
					window.localStorage.setItem(`cn-walkthrough-seen:dossiq:${v}`, '999.0.0')
				}
				window.localStorage.setItem('cn-walkthrough-seen:dossiq', '999.0.0')
			})

			// GIVEN the case handler is on the case page.
			await page.goto(`/index.php/apps/dossiq/cases/${caseId}`)
			await expect(page.getByText(caseTitle).first()).toBeVisible({ timeout: 30_000 })

			// WHEN they choose New project in the Projects panel and create the project.
			await page.getByRole('button', { name: 'New project' }).or(page.getByRole('link', { name: 'New project' })).first().click()
			await expect(page.getByTestId('project-creation-linked-case')).toBeVisible({ timeout: 30_000 })
			await expect(page.getByLabel('Project title')).toHaveValue(caseTitle)
			await page.getByRole('button', { name: 'Create project' }).click()

			// THEN a project exists with caseReference set to that case.
			const linked = async () => {
				const listed = await api.get(`${OBJECTS}/project?caseReference=${caseId}&_limit=50`)
				return (await listed.json()).results ?? []
			}
			await expect.poll(async () => (await linked()).length, { timeout: 20_000 }).toBe(1)
			const [project] = await linked()
			made.push(['project', project.id ?? project['@self']?.id])
			expect(project.caseReference).toBe(caseId)
			expect(project.title).toBe(caseTitle)

			// AND the Projects panel on the case page lists it.
			await page.goto(`/index.php/apps/dossiq/cases/${caseId}`)
			await expect(page.getByText(caseTitle).first()).toBeVisible({ timeout: 30_000 })
			await expect(page.locator(`a[href*="/apps/planninq/projects/${made[0][1]}"]`).first()).toBeVisible({ timeout: 30_000 })
		} finally {
			await removeObjects(api, made)
			for (const [schema, id] of dossiqMade) {
				await api.delete(`${DOSSIQ}/${schema}/${id}`, { headers: HEADERS, failOnStatusCode: false })
			}
			await api.dispose()
		}
	})
})
