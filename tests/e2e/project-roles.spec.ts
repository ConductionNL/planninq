/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * E2E coverage for roles in the interface (projects-members-and-roles, section 4).
 *
 *   @e2e project-membership::a-group-member-sees-a-project-shared-with-the-group
 *   @e2e project-membership::a-viewer-reads-the-board-and-cannot-change-it
 *   @e2e project-membership::a-member-cannot-manage-members
 *   @e2e project-membership::leaving-the-group-removes-access
 *   @e2e project-membership::a-non-member-does-not-see-the-project
 *   @e2e project-membership::following-a-link-to-someone-elses-project
 */

import { expect, request, test } from '@playwright/test'
import { BASE_URL } from './base-url.ts'
import { signedInPage } from './fresh-user.ts'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, OBJECTS } from './portfolio-api.ts'

const RUN = Date.now().toString(36)
const PASSWORD = `Planninq-e2e-${RUN}!`

/**
 * An API context signed in as `username`.
 *
 * @param username The user id.
 */
async function userApi(username: string) {
	return request.newContext({
		baseURL: BASE_URL,
		httpCredentials: { username, password: PASSWORD, send: 'always' },
		// Without an empty state the project's admin session cookie signs the request in as the admin.
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: { 'Content-Type': 'application/json', 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
}

test.describe('Project roles', () => {
	test('roles decide what each person sees', async ({ browser }) => {
		const api = await adminApi()
		const group = `ploeg-${RUN}`
		const inGroup = `gm-${RUN}`
		const viewer = `kijker-${RUN}`
		const member = `lid-${RUN}`
		let project = ''
		let task = ''
		try {
			expect((await api.post('/ocs/v2.php/cloud/groups', { data: { groupid: group } })).ok()).toBe(true)
			for (const [userid, groups] of [[inGroup, [group]], [viewer, []], [member, []]] as Array<[string, string[]]>) {
				expect((await api.post('/ocs/v2.php/cloud/users', { data: { userid, password: PASSWORD, groups } })).ok()).toBe(true)
			}
			project = await createObject(api, 'project', {
				title: `Rollen ${RUN}`,
				status: 'active',
				owner: ADMIN_USER,
				members: [ADMIN_USER, member],
				viewers: [viewer],
				memberGroups: [group],
			})

			task = await createObject(api, 'task', { title: `Taak ${RUN}`, project, status: 'open' })

			// A group member sees a project shared with the group.
			const g = await signedInPage(browser, inGroup, PASSWORD)
			await g.page.goto(new URL('projects', PLANNINQ_ROOT).toString())
			await expect(g.page.getByText(`Rollen ${RUN}`)).toBeVisible()

			// Leaving the group removes access.
			expect((await api.delete(`/ocs/v2.php/cloud/users/${inGroup}/groups`, { params: { groupid: group } })).ok()).toBe(true)
			await g.page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
			await expect(g.page.getByText('You do not have access to this project')).toBeVisible()
			await g.context.close()

			// A viewer reads the board and cannot change it.
			const v = await signedInPage(browser, viewer, PASSWORD)
			await v.page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
			await expect(v.page.getByTestId('board-read-only')).toBeVisible()
			await v.context.close()
			const vApi = await userApi(viewer)
			expect((await vApi.put(`${OBJECTS}/task/${task}`, { data: { title: `Taak ${RUN} anders`, project, status: 'open' } })).status()).toBe(403)
			await vApi.dispose()

			// A member cannot manage members.
			const m = await signedInPage(browser, member, PASSWORD)
			await m.page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
			await m.page.getByRole('button', { name: 'Project settings' }).click()
			await m.page.getByRole('tab', { name: 'Members' }).click()
			await expect(m.page.getByTestId('members-read-only')).toBeVisible()
			await expect(m.page.getByTestId('member-search')).toHaveCount(0)
			await m.context.close()
			const mApi = await userApi(member)
			expect((await mApi.patch(`${OBJECTS}/project/${project}`, { data: { members: [ADMIN_USER, member, viewer] } })).status()).toBe(403)
			await mApi.dispose()
		} finally {
			if (task) {
				await api.delete(`${OBJECTS}/task/${task}`)
			}
			if (project) {
				await api.delete(`${OBJECTS}/project/${project}`)
			}
			for (const userid of [inGroup, viewer, member]) {
				await api.delete(`/ocs/v2.php/cloud/users/${userid}`)
			}
			await api.delete(`/ocs/v2.php/cloud/groups/${group}`)
		}
	})

	test('a person on no list of the project neither lists it nor opens its board', async ({ browser }) => {
		const api = await adminApi()
		const outsider = `buiten-${RUN}`
		const member = `binnen-${RUN}`
		let project = ''
		let column = ''
		let task = ''
		try {
			for (const userid of [outsider, member]) {
				expect((await api.post('/ocs/v2.php/cloud/users', { data: { userid, password: PASSWORD } })).ok()).toBe(true)
			}
			project = await createObject(api, 'project', {
				title: `Vergunningen ${RUN}`,
				status: 'active',
				owner: ADMIN_USER,
				members: [ADMIN_USER, member],
			})
			column = await createObject(api, 'column', { title: 'To do', project, order: 0, status: 'open' })
			task = await createObject(api, 'task', { title: `Aanvraag ${RUN}`, project, column, columnOrder: 0, status: 'open' })

			// Control: a member lists the project and sees its card on the board.
			const m = await signedInPage(browser, member, PASSWORD)
			await m.page.goto(new URL('projects', PLANNINQ_ROOT).toString())
			await expect(m.page.getByText(`Vergunningen ${RUN}`)).toBeVisible({ timeout: 30_000 })
			await m.page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
			await expect(m.page.getByTestId('task-card').filter({ hasText: `Aanvraag ${RUN}` })).toBeVisible({ timeout: 30_000 })
			await m.context.close()

			// A non-member does not see the project in the list, and a read of its tasks returns none.
			const o = await signedInPage(browser, outsider, PASSWORD)
			await o.page.goto(new URL('projects', PLANNINQ_ROOT).toString())
			await expect(o.page.locator('[data-testid="cn-nav"]')).toBeVisible({ timeout: 30_000 })
			await expect(o.page.getByText(/project/i).first()).toBeVisible({ timeout: 30_000 })
			await expect(o.page.getByText(`Vergunningen ${RUN}`)).toHaveCount(0)
			const oApi = await userApi(outsider)
			const tasks = await oApi.get(`${OBJECTS}/task`, { params: { project, _limit: 50 } })
			const body = tasks.ok() ? await tasks.json() : { results: [] }
			expect((body.results ?? []).map((t) => t.title ?? t['@self']?.name)).not.toContain(`Aanvraag ${RUN}`)
			await oApi.dispose()

			// Following a link to the board says so, and shows no task card.
			await o.page.goto(new URL(`projects/${project}`, PLANNINQ_ROOT).toString())
			await expect(o.page.getByText('You do not have access to this project')).toBeVisible({ timeout: 30_000 })
			await expect(o.page.getByTestId('task-card')).toHaveCount(0)
			await expect(o.page.getByText(`Aanvraag ${RUN}`)).toHaveCount(0)
			await o.context.close()
		} finally {
			if (task) {
				await api.delete(`${OBJECTS}/task/${task}`)
			}
			if (column) {
				await api.delete(`${OBJECTS}/column/${column}`)
			}
			if (project) {
				await api.delete(`${OBJECTS}/project/${project}`)
			}
			for (const userid of [outsider, member]) {
				await api.delete(`/ocs/v2.php/cloud/users/${userid}`)
			}
		}
	})
})
