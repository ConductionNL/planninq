/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * One row of the project list: keyboard reachable, indented by its depth, with its
 * member count, its status in words, a budget only when one was agreed and a Billable badge.
 * The subprojects toggle and the Restore button are not covered: the scene renderer clicks
 * every button it renders with a plain string, which the `.stop` modifier of their handlers
 * rejects.
 *
 * @spec openspec/specs/project-delivery/spec.md#requirement-a-project-carries-its-delivery-and-billing-terms-v1
 */
import { describe, expect, it } from 'vitest'
import { formatEuro } from '../../src/utils/finance.js'
import { renderScene } from './support/ssr.js'

const ROW = new URL('../../src/components/ProjectListItem.vue', import.meta.url)
const project = { id: 'p1', title: 'Summer camp', description: 'The yearly camp', status: 'active', members: [{ id: 'a' }, { id: 'b' }] }

/**
 * Render the row for this project and these props.
 *
 * @param {object} changes Fields laid over the project.
 * @param {object} [props] Props besides the project.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(changes = {}, props = {}) {
	const { html } = await renderScene(ROW, { props: { project: { ...project, ...changes }, ...props } })
	return html
}

describe('a row of the project list', () => {
	it('shows the title, the description and the member count, and can be reached with the keyboard', async () => {
		const html = await render()

		expect(html).toContain('Summer camp')
		expect(html).toContain('The yearly camp')
		expect(html).toContain('2 members')
		expect(html).toContain('role="option"')
		expect(html).toContain('tabindex="0"')
	})

	it('counts no members for a project without a member list, and shows no description when there is none', async () => {
		const html = await render({ members: undefined, description: '' })

		expect(html).toContain('0 members')
		expect(html).not.toContain('project-list-item__description')
	})

	it('names the status in words, and treats a project without a status as active', async () => {
		expect(await render({ status: 'archived' })).toContain(':text="Archived"')
		expect(await render({ status: 'rejected' })).toContain(':text="Not approved"')
		expect(await render({ status: undefined })).toContain(':text="Active"')
	})

	it('indents a subproject by 28 pixels per level and not a top row', async () => {
		expect(await render({}, { depth: 2 })).toContain('padding-inline-start:56px')
		expect(await render({}, { depth: 0 })).not.toContain('padding-inline-start')
	})

	it('shows the budget only when one was agreed, and the Billable badge only for a billable project', async () => {
		const budgeted = await render({ budgetAmount: 2500, billable: true })
		const none = await render({ budgetAmount: 0 })

		expect(budgeted).toContain(formatEuro(2500))
		expect(budgeted).toContain('Billable')
		expect(none).not.toContain('Billable')
		expect(none).not.toContain(formatEuro(0))
	})
})
