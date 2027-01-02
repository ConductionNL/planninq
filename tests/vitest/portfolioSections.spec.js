/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Project lists grouped by portfolio: one section per portfolio whose heading is a real
 * button that says whether the section is open, with the number of projects and a name for
 * projects that belong to no portfolio; without a portfolio the list renders flat.
 *
 * @spec openspec/changes/projects-grouping-hierarchy-fields/tasks.md#task-1.2
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const SECTIONS = new URL('../../src/components/PortfolioSections.vue', import.meta.url)

const groups = [
	{ id: 'pf1', title: 'Festival', color: '#ff8800', projects: [{ id: 'a' }, { id: 'b' }] },
	{ id: 'none', title: '', color: '', projects: [{ id: 'c' }] },
]

/**
 * Render the sections.
 *
 * @param {object} props The props besides the groups.
 * @param {object} data Data to override, such as the folded sections.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(props = {}, data = {}) {
	const { html } = await renderScene(SECTIONS, { props: { groups, ...props }, data })
	return html
}

describe('the portfolio sections', () => {
	it('gives each portfolio a section with a button heading that says it is open', async () => {
		const html = await render({ showHeadings: true })

		expect(html.match(/data-testid="portfolio-section"/g)).toHaveLength(2)
		expect(html).toContain('data-portfolio="pf1"')
		expect(html).toContain('aria-expanded="true"')
		expect(html).toContain('aria-controls="portfolio-section-pf1"')
		expect(html).toContain('id="portfolio-section-pf1"')
	})

	it('shows each portfolio name with its project count, and a name for projects without one', async () => {
		const html = await render({ showHeadings: true })

		expect(html).toContain('Festival')
		expect(html).toContain('(2)')
		expect(html).toContain('No portfolio')
		expect(html).toContain('(1)')
	})

	it('marks the colour of a portfolio as decoration, only when it has one', async () => {
		const html = await render({ showHeadings: true })

		expect(html.match(/portfolio-sections__swatch/g)).toHaveLength(1)
		expect(html).toContain('background-color:#ff8800')
		expect(html).toContain('aria-hidden="true"')
	})

	it('says a folded section is closed and hides its content', async () => {
		const html = await render({ showHeadings: true }, { folded: { pf1: true } })

		expect(html).toContain('aria-expanded="false"')
		expect(html).toMatch(/id="portfolio-section-pf1"[^>]*style="display:none;?"/)
		expect(html).not.toMatch(/id="portfolio-section-none"[^>]*display:none/)
	})

	it('renders no headings and no sections when there is no portfolio', async () => {
		const html = await render({ showHeadings: false })

		expect(html).not.toContain('portfolio-section-toggle')
		expect(html).not.toContain('data-testid="portfolio-section"')
	})

	it('links a portfolio heading to its live OpenProject portfolio, by that portfolio\'s own name', async () => {
		const linked = [{ ...groups[0], openProject: { name: 'Festival (OpenProject)', href: 'https://op.example/projects/7' } }, groups[1]]
		const html = await render({ showHeadings: true, groups: linked })

		expect(html.match(/data-testid="portfolio-openproject-link"/g)).toHaveLength(1)
		expect(html).toContain('href="https://op.example/projects/7"')
		expect(html).toContain('Festival (OpenProject)')
		expect(html).toContain('rel="noopener noreferrer"')
	})
})
