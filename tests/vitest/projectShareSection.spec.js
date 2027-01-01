/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The Share tab of the project settings: a form to create a read-only board link with an end
 * date and an optional password (the end date field refuses a date that is too late or too
 * soon), and the live links with who made them, their uses
 * and a Switch off button, or a sentence saying there are none.
 * (The link that was just made is not covered: opening the tab clears it, so it needs a click test.)
 *
 * @spec openspec/changes/archive/2026-11-25-projects-public-share/tasks.md#task-3.1
 */
import { describe, expect, it, vi } from 'vitest'
import { renderScene } from './support/ssr.js'

// The link helpers import the component library and the router, which node cannot load here.
vi.mock('@conduction/nextcloud-vue', () => ({ buildHeaders: () => ({}) }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

const SECTION = new URL('../../src/components/ProjectShareSection.vue', import.meta.url)

// The component reads its texts and error messages through packages node cannot load.
const modules = {
	'@nextcloud/l10n': {
		translate: (_app, text, vars = {}) => text.replace(/\{(\w+)\}/g, (_match, key) => vars[key]),
	},
	'@nextcloud/dialogs': { showError: () => {} },
}

const links = [
	{ id: 'l1', expiresAt: '2027-01-31T00:00:00Z', hasPassword: true, createdBy: 'karin', useCount: 3 },
	{ id: 'l2', expiresAt: '2027-02-28T00:00:00Z', hasPassword: false, createdBy: 'jeroen' },
]

/**
 * Render the tab.
 *
 * @param {object} data The data to start from.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(data = {}) {
	const { html } = await renderScene(SECTION, { modules, spy: ['load'], props: { project: { id: 'p1' } }, data: { loading: false, ...data } })
	return html
}

describe('the project share section', () => {
	it('explains what a link shows, and what it never shows', async () => {
		const html = await render()

		expect(html).toContain('Anyone with a link sees the board')
		expect(html).toContain('People and descriptions are never shown.')
	})

	it('has a form with an end date limited to tomorrow and a year ahead, a password and a Create link button', async () => {
		const html = await render()

		expect(html).toContain('data-testid="project-share-create"')
		expect(html).toContain('End date')
		expect(html).toContain('type="date"')
		expect(html).toMatch(/:min="\d{4}-\d{2}-\d{2}"/)
		expect(html).toMatch(/:max="\d{4}-\d{2}-\d{2}"/)
		expect(html).toContain('autocomplete="new-password"')
		expect(html).toContain('Create link')
	})

	it('accepts the default end date and lets the person create the link', async () => {
		const html = await render()

		expect(html).not.toContain('The end date must be after today and within one year.')
		expect(html.match(/data-testid="project-share-create-button"[^>]*/)[0]).toContain(':disabled="false"')
	})

	it('refuses an end date in the past, with a message, and keeps Create link off', async () => {
		const html = await render({ endDate: '2020-01-01' })

		expect(html).toContain('The end date must be after today and within one year.')
		expect(html.match(/data-testid="project-share-create-button"[^>]*/)[0]).toContain(':disabled="true"')
	})

	it('refuses an end date more than a year ahead', async () => {
		const html = await render({ endDate: '2099-01-01' })

		expect(html).toContain('The end date must be after today and within one year.')
	})

	it('keeps Create link off while a link is being made', async () => {
		const html = await render({ creating: true })

		expect(html.match(/data-testid="project-share-create-button"[^>]*/)[0]).toContain(':disabled="true"')
	})

	it('says the board has no live links when there are none', async () => {
		const html = await render({ links: [] })

		expect(html).toContain('This board has no live links.')
		expect(html).not.toContain('data-testid="project-share-links"')
	})

	it('lists each live link with its end, password, maker and uses, and a Switch off button of its own', async () => {
		const html = await render({ links })

		expect(html).toContain('data-testid="project-share-links"')
		expect(html).toContain('data-testid="project-share-link-l1"')
		expect(html).toContain('data-testid="project-share-switch-off-l2"')
		// The test renderer prints a template text's {placeholders} as they are.
		expect(html.match(/Until \{date\}/g)).toHaveLength(2)
		expect(html.match(/Made by \{name\}/g)).toHaveLength(2)
		expect(html.match(/Uses: \{count\}/g)).toHaveLength(2)
		expect(html.match(/With password/g)).toHaveLength(1)
		expect(html).not.toContain('This board has no live links.')
	})

	it('disables Switch off only on the link that is being switched off', async () => {
		const html = await render({ links, switching: 'l1' })

		expect(html.match(/switch-off-l1"[^>]*/)[0]).toContain(':disabled="true"')
		expect(html.match(/switch-off-l2"[^>]*/)[0]).toContain(':disabled="false"')
	})

	it('shows a spinner instead of the list while the links load', async () => {
		const html = await render({ loading: true, links })

		expect(html).not.toContain('data-testid="project-share-links"')
		expect(html).not.toContain('This board has no live links.')
	})
})
