/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The row of tabs every project page shares: one link per page, in a fixed order, each
 * named in words and carrying a test id, inside a labelled navigation landmark.
 *
 * @spec openspec/changes/projects-overview-logs-risks/tasks.md#task-1.1
 */
import { describe, expect, it } from 'vitest'
import { PROJECT_TABS } from '../../src/utils/projectOverview.js'
import { renderScene } from './support/ssr.js'

const TABS = new URL('../../src/components/ProjectTabs.vue', import.meta.url)

/**
 * Render the tabs of a project.
 *
 * @param {string} projectId The project the tabs open.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(projectId = 'p1') {
	const { html } = await renderScene(TABS, { props: { projectId } })
	return html
}

describe('the project tabs', () => {
	it('is a navigation landmark with a name', async () => {
		const html = await render()

		expect(html).toContain('<nav')
		expect(html).toContain('aria-label="Project pages"')
	})

	it('has one tab per project page, each with its own test id', async () => {
		const html = await render()

		for (const tab of PROJECT_TABS) {
			expect(html).toContain(`data-testid="project-tab-${tab.id}"`)
		}
		expect(html.match(/data-testid="project-tab-/g)).toHaveLength(PROJECT_TABS.length)
	})

	it('names every tab in words and keeps the order of the pages', async () => {
		const html = await render()
		const names = ['Overview', 'Board', 'Backlog', 'Timeline', 'Calendar', 'Flow', 'Phases', 'Risks', 'Status', 'Finance', 'Log', 'Wiki']

		const positions = names.map((name) => html.indexOf(`>${name}<`))
		expect(positions.every((position) => position > -1)).toBe(true)
		expect([...positions].sort((a, b) => a - b)).toEqual(positions)
	})

	it('gives every tab its own route name, so no two tabs open the same page', () => {
		const routes = PROJECT_TABS.map((tab) => tab.route)

		expect(routes.every((route) => typeof route === 'string' && route.length > 0)).toBe(true)
		expect(new Set(routes).size).toBe(routes.length)
	})
})
