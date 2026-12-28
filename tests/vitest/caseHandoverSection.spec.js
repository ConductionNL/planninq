/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * "Hand over to case" in the project settings: offered only to the owner or an admin of a
 * project linked to a case when the case app is there, with the handovers made so far, newest
 * first, with the files copied and the files that failed, and an alert when a handover failed.
 *
 * @spec openspec/changes/integration-case-bridge/tasks.md#task-3.3
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const SECTION = new URL('../../src/components/CaseHandoverSection.vue', import.meta.url)

const project = { id: 'p1', owner: 'karin', caseReference: 'Z-2026-001' }
const handovers = [
	{ date: '2026-12-01T10:00:00Z', by: 'karin', files: ['a.pdf', 'b.pdf'], failures: [] },
	{ date: '2026-12-02T10:00:00Z', by: 'jeroen', files: ['c.pdf'], failures: [{ name: 'big.zip' }, { name: 'odd.bin' }] },
]

/**
 * Render the section for this current user.
 *
 * @param {object|null} user The current user.
 * @param {object} props The props on top of the project.
 * @param {object} data The data to start from.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(user, props = {}, data = { available: true }) {
	const modules = {
		'@nextcloud/auth': { getCurrentUser: () => user },
		'../api/caseHandover.js': { fetchHandoverStatus: async () => ({}), handOverToCase: async () => ({}) },
	}
	const { html } = await renderScene(SECTION, { modules, props: { project, ...props }, data })
	return html
}

describe('the case handover section', () => {
	it('is offered to the owner of a project linked to a case, with a hint and a button', async () => {
		const html = await render({ uid: 'karin' })

		expect(html).toContain('data-testid="case-handover"')
		expect(html).toContain('Copies every file on the project and its tasks')
		expect(html).toContain('data-testid="case-handover-start"')
		expect(html).toContain('Hand over to case')
	})

	it('is offered to an admin who does not own the project', async () => {
		expect(await render({ uid: 'admin', isAdmin: true })).toContain('data-testid="case-handover"')
	})

	it('is not offered to someone who neither owns the project nor is an admin', async () => {
		expect(await render({ uid: 'jeroen' })).not.toContain('data-testid="case-handover"')
	})

	it('is not offered without a signed-in user, a case app or a linked case', async () => {
		expect(await render(null)).not.toContain('data-testid="case-handover"')
		expect(await render({ uid: 'karin' }, {}, { available: false })).not.toContain('data-testid="case-handover"')
		expect(await render({ uid: 'karin' }, { project: { id: 'p1', owner: 'karin' } })).not.toContain('data-testid="case-handover"')
	})

	it('disables the button while a handover runs', async () => {
		const idle = await render({ uid: 'karin' })
		const busy = await render({ uid: 'karin' }, {}, { available: true, busy: true })

		expect(idle.match(/data-testid="case-handover-start"[^>]*/)[0]).toContain(':disabled="false"')
		expect(busy.match(/data-testid="case-handover-start"[^>]*/)[0]).toContain(':disabled="true"')
	})

	it('lists the handovers newest first, with who made them, the files copied and the files that failed', async () => {
		const html = await render({ uid: 'karin' }, {}, { available: true, records: handovers })

		expect(html).toContain('data-testid="case-handover-list"')
		// The test renderer prints a template text's {placeholders} as they are, so the order is
		// read from the one record that has failed files: it is the newest.
		const items = html.split('<li>').slice(1)
		expect(items).toHaveLength(2)
		expect(items[0]).toContain('Files that failed')
		expect(items[1]).not.toContain('Files that failed')
		expect(html.match(/Files copied: \{count\}/g)).toHaveLength(2)
		expect(html.match(/Files that failed: \{names\}/g)).toHaveLength(1)
	})

	it('shows no list before the first handover', async () => {
		expect(await render({ uid: 'karin' })).not.toContain('data-testid="case-handover-list"')
	})

	it('shows the error as an alert, only when there is one', async () => {
		const failed = await render({ uid: 'karin' }, {}, { available: true, error: 'The handover failed. Please try again.' })
		const fine = await render({ uid: 'karin' })

		expect(failed).toContain('role="alert"')
		expect(failed).toContain('The handover failed. Please try again.')
		expect(fine).not.toContain('role="alert"')
	})
})
