/*!
 * Every project listbox on the projects page has an accessible name: the
 * portfolio's name when the list is grouped by portfolio, "No portfolio" for
 * the group without one, and "Projects" when the list is not grouped. Without
 * it axe reports aria-input-field-name on the page (the demo sweep of
 * ConductionNL/nextcloud-vue#3662).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const PAGE = new URL('../../src/views/ProjectList.vue', import.meta.url)

const website = { id: 'p1', title: 'Website relaunch', status: 'active' }
const office = { id: 'p2', title: 'Office move', status: 'active' }

/**
 * Render the projects page with these groups.
 *
 * @param {Array<object>} groups The portfolio groups the page shows.
 * @param {Array<object>} portfolios The portfolios that exist.
 * @return {Promise<string>} the rendered HTML
 */
async function render(groups, portfolios) {
	const { html } = await renderScene(PAGE, {
		// The list view composable is not under test here.
		setup: () => ({ listView: { searchTerm: '' } }),
		data: { portfolios },
		spy: ['mayRestore'],
		computed: {
			loading: false,
			error: null,
			projects: [website, office],
			filteredProjects: [website, office],
			groupedProjects: groups,
			canCreateProject: false,
			canRequestProject: false,
		},
	})
	return html
}

/**
 * The opening tags of every listbox in the HTML.
 *
 * @param {string} html The rendered page.
 * @return {Array<string>}
 */
function listboxes(html) {
	return html.match(/<ul [^>]*role="listbox"[^>]*>/g) ?? []
}

describe('ProjectList listbox name', () => {
	it('names each grouped listbox after its portfolio', async () => {
		const html = await render([
			{ id: 'pf1', title: 'Customer work', projects: [website] },
			{ id: 'none', title: '', projects: [office] },
		], [{ id: 'pf1', title: 'Customer work' }])

		const boxes = listboxes(html)
		expect(boxes).toHaveLength(2)
		expect(boxes[0]).toContain('aria-label="Customer work"')
		expect(boxes[1]).toContain('aria-label="No portfolio"')
	})

	it('names the ungrouped listbox Projects', async () => {
		const html = await render([{ id: 'none', title: '', projects: [website, office] }], [])

		const boxes = listboxes(html)
		expect(boxes).toHaveLength(1)
		expect(boxes[0]).toContain('aria-label="Projects"')
	})
})
