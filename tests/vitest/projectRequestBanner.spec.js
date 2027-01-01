/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The banner a requested or rejected project shows instead of its board: waiting or not
 * approved, the reviewer's reason when there is one, and the Review request button only
 * for someone who may approve or reject. The helpers behind it are tested in
 * projectRequests.spec.js.
 *
 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-3.4
 */
import { describe, expect, it } from 'vitest'
import { loadSfcWithImports } from './support/sfc.js'
import { renderScene } from './support/ssr.js'

const BANNER = new URL('../../src/components/ProjectRequestBanner.vue', import.meta.url)

/**
 * Render the banner for a project the viewer may take these review actions on.
 *
 * @param {object} project The project.
 * @param {string[]|null} actions The review actions the viewer may run.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(project, actions) {
	const { html } = await renderScene(BANNER, { props: { project }, data: { actions } })
	return html
}

describe('the project request banner', () => {
	it('says a requested project is waiting for review, as an info note without a reason', async () => {
		const html = await render({ id: 'p1', status: 'requested' }, null)

		expect(html).toContain('This project is waiting for review')
		expect(html).toContain(':type="info"')
		expect(html).not.toContain('data-testid="project-request-reason"')
	})

	it('says a rejected project was not approved, as a warning, with the reviewer\'s reason', async () => {
		const html = await render({ id: 'p1', status: 'rejected', reviewNote: 'Outside the budget' }, null)

		expect(html).toContain('This request was not approved')
		expect(html).toContain(':type="warning"')
		expect(html).toContain('data-testid="project-request-reason"')
		expect(html).toContain('Reason: {note}')
	})

	it('shows no reason for a rejected project without a note', async () => {
		const html = await render({ id: 'p1', status: 'rejected' }, null)

		expect(html).toContain('This request was not approved')
		expect(html).not.toContain('data-testid="project-request-reason"')
	})

	it('shows the Review request button to someone who may approve or reject', async () => {
		const project = { id: 'p1', status: 'requested' }

		expect(await render(project, ['approve'])).toContain('data-testid="project-request-review"')
		expect(await render(project, ['reject'])).toContain('data-testid="project-request-review"')
		expect(await render(project, ['approve', 'reject'])).toContain('data-testid="project-request-review"')
	})

	it('shows no Review request button without a review action, or before the actions are read', async () => {
		const project = { id: 'p1', status: 'requested' }

		expect(await render(project, [])).not.toContain('data-testid="project-request-review"')
		expect(await render(project, ['archive'])).not.toContain('data-testid="project-request-review"')
		expect(await render(project, null)).not.toContain('data-testid="project-request-review"')
	})

	it('closes the review and hands the reviewed project up', async () => {
		const { options } = await loadSfcWithImports(BANNER, { vue: async () => ({}) })
		const vm = { reviewing: true, emitted: [], $emit: (...args) => vm.emitted.push(args) }
		const reviewed = { id: 'p1', status: 'active' }

		options.methods.onReviewed.call(vm, reviewed)

		expect(vm.reviewing).toBe(false)
		expect(vm.emitted).toEqual([['reviewed', reviewed]])
	})
})
