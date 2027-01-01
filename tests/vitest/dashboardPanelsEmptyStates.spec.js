/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * What the dashboard's side panels show for a user in no project, and for a user in
 * projects with nothing due this week.
 *
 * Renders DashboardPanels on the server with its package components stubbed (planninq's
 * vitest runs in node without a DOM, so this is its mount). The KPI tiles are not part
 * of this component: they are `stat` widgets of the manifest.
 *
 * @spec openspec/specs/dashboard-my-work/spec.md
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const PANELS = new URL('../../src/components/DashboardPanels.vue', import.meta.url)

/**
 * Render the panels for a user with these projects and tasks, once everything has loaded.
 *
 * @param {Array<object>} projects The projects the user can read.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(projects) {
	const store = { loading: false, projects }
	// `dueSoon` is stated outright: it reads the signed-in user, which this render has none of,
	// and how a task counts as due is unit-tested in myWork.spec.js.
	const { html } = await renderScene(PANELS, {
		props: {},
		data: { tasks: [], tasksLoading: false, order: [] },
		computed: { projectsStore: store, dueSoon: [] },
	})
	return html
}

describe('the dashboard panels for a new user', () => {
	// @spec openspec/specs/dashboard-my-work/spec.md#scenario-dashboard-new-user-with-no-projects
	it('shows "No projects yet" with a Create project button in place of the project and due panels', async () => {
		const html = await render([])

		expect(html).toContain('data-testid="dashboard-no-projects"')
		expect(html).toContain(':name="No projects yet"')
		expect(html).toContain('data-testid="dashboard-create-project"')
		expect(html).toContain('Create project')
		expect(html).not.toContain('My projects')
		expect(html).not.toContain('Due this week')
		expect(html).not.toContain('data-testid="dashboard-no-due-tasks"')
	})
})

describe('the dashboard panels for a member with nothing due', () => {
	// @spec openspec/specs/dashboard-my-work/spec.md#scenario-dashboard-member-of-projects-but-no-assigned-tasks
	it('shows "No tasks due this week" and still lists the recent projects', async () => {
		const html = await render([{ id: 'p1', title: 'Vergunningen', status: 'active' }])

		expect(html).toContain('data-testid="dashboard-no-due-tasks"')
		expect(html).toContain(':name="No tasks due this week"')
		expect(html).toContain('data-testid="dashboard-my-projects"')
		expect(html).toContain('Vergunningen')
		expect(html).not.toContain('data-testid="dashboard-no-projects"')
	})
})
