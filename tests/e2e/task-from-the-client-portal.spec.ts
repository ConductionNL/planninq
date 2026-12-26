/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A fault report from the client portal lands as a task of the project
 * (task-from-the-client-portal): Wilma Brands, the example client of the
 * zuidwaard example set, signs in to Mijn Zuidwaard, sends the form "Storing
 * melden" at /storing-melden for her solar panels with a photo of the display,
 * and planninq files a task in the project Storingen en service (SRV) that
 * names the installation, keeps the photo as a file of the task and carries
 * the project's members.
 *
 *   @e2e task-from-the-client-portal::wilma-reports-a-fault-on-her-solar-panels
 *
 * What is real: portaliq's intake (the form as the portal renders it for
 * Wilma, with her own installations as choices, and its submit), buildiq's
 * registrationForm, planninq's task create granted to the app portaliq, and
 * OpenRegister's file write. The stack needs portaliq, buildiq, pipelinq and
 * shillinq next to planninq, `occ openregister:example-set:install zuidwaard`
 * (after `occ portaliq:example-site:install mijn-zuidwaard`), portaliq's dev
 * sign-in (`occ config:app:set portaliq dev_login_enabled --value=yes`) and a
 * malware scanner for the photo (files_antivirus; see ci-seed.sh). Without the
 * form the test is skipped and says why.
 *
 * @spec openspec/specs/task-from-the-client-portal/spec.md
 */

import { expect, test } from '@playwright/test'
import { adminApi, OBJECTS } from './portfolio-api.ts'

const PORTAL = 'mijn-zuidwaard'
const ROUTE = '/storing-melden'
const PORTAL_API = '/index.php/apps/portaliq/portal/api'

/** A 1x1 PNG: the photo of the display. */
const PHOTO
	= 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg=='

test.describe('A fault report from the client portal', () => {
	test('Wilma reports a fault on her solar panels', async ({ request }) => {
		// @e2e task-from-the-client-portal::wilma-reports-a-fault-on-her-solar-panels
		// Wilma signs in as the portal account the example set gives her.
		const login = await request.post(`${PORTAL_API}/session/dev-login`, {
			data: {
				subjectRef: 'wilma.brands',
				audience: 'customer',
				organisation: 'zuidwaard',
			},
		})
		test.skip(
			!login.ok(),
			`portaliq's dev sign-in answered ${login.status()}: install the zuidwaard example set and enable dev_login_enabled`,
		)
		const { token } = await login.json()
		const headers = {
			Authorization: `Bearer ${token}`,
			Accept: 'application/json',
		}

		// GIVEN the form "Storing melden", bound to planninq's task in Storingen en service.
		const form = await request.get(
			`${PORTAL_API}/intake/form?route=${encodeURIComponent(ROUTE)}&portal=${PORTAL}`,
			{ headers },
		)
		test.skip(
			!form.ok(),
			`the form ${ROUTE} answered ${form.status()}: buildiq and the zuidwaard example set are needed`,
		)
		const rendered = await form.json()
		expect(rendered.formName).toBe('Storing melden')

		// WHEN Wilma chooses her solar panels: her own installations are the choices.
		const choice = rendered.fields.find((field) => field.name === 'installation')
		const solar = choice.options.find((option) => /Zonnepanelen/.test(option.label))
		expect(solar, 'her solar panels are one of the choices').toBeTruthy()

		// AND adds a photo of the display.
		const submitted = await request.post(`${PORTAL_API}/intake/submit`, {
			headers: { ...headers, 'Content-Type': 'application/json' },
			data: {
				route: ROUTE,
				portal: PORTAL,
				answers: {
					installation: solar.value,
					probleem: 'foutmelding',
					foutcode: 'E12',
					sinds: 'vandaag',
					toelichting: 'Het display toont E12.',
					telefoon: '0612345678',
					wanneer: 'ochtenden',
					photos: [
						{
							name: 'display.png',
							type: 'image/png',
							size: 70,
							data: `data:image/png;base64,${PHOTO}`,
						},
					],
				},
			},
		})
		expect(submitted.status(), await submitted.text()).toBe(200)
		const { id } = await submitted.json()
		expect(id).toBeTruthy()

		const api = await adminApi()
		try {
			// THEN a task in that project names her solar panels as its installation.
			const task = await (await api.get(`${OBJECTS}/task/${id}`)).json()
			expect(task.installation).toBe(solar.value)
			const project = await (
				await api.get(`${OBJECTS}/project/${task.project}`)
			).json()
			expect(project.key).toBe('SRV')
			expect(project.title).toBe('Storingen en service')

			// AND the photo is a file of the task.
			expect(task.photos).toHaveLength(1)
			expect(task.photos[0].type).toBe('image/png')
			const files = await (
				await api.get(`${OBJECTS}/task/${id}/files`)
			).json()
			expect(files.results.map((file) => String(file.id))).toContain(String(task.photos[0].id))

			// AND the planners and technicians of the project see it: its members are stamped on the task.
			expect([...task.members].sort()).toEqual([...project.members].sort())
		} finally {
			await api.dispose()
		}
	})
})
