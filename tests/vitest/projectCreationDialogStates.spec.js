/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * What the project creation dialog shows before it can be sent and while it saves:
 * the missing-title error, the disabled Create button, and the dialog that refuses
 * to close during a save.
 *
 * Renders the dialog on the server with its package components stubbed (planninq's
 * vitest runs in node without a DOM, so this is its mount).
 *
 * @spec openspec/specs/projects/spec.md
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const DIALOG = new URL('../../src/dialogs/ProjectCreationDialog.vue', import.meta.url)

/**
 * Render the dialog with this form and a projects store that is or is not saving.
 *
 * @param {{title: string, touched?: boolean, saving?: boolean}} given The title typed, whether the title field was left, and whether a save is running.
 * @return {Promise<string>} The rendered HTML.
 */
async function render({ title, touched = false, saving = false }) {
	const store = { loading: saving, projects: [], createProject: async () => ({}) }
	const { html } = await renderScene(DIALOG, {
		props: {},
		data: { titleTouched: touched, form: { title, key: 'PLAN', description: '', color: '', icon: '' } },
		computed: { projectsStore: store },
	})
	return html
}

/**
 * The printed tags of the dialog's buttons, the Create button first.
 *
 * @param {string} html The rendered dialog.
 * @return {Array<string>} One tag per button.
 */
function buttons(html) {
	return html.match(/<nc-button [^>]*>/g) ?? []
}

describe('the project creation dialog before it can be sent', () => {
	// @spec openspec/specs/projects/spec.md#scenario-create-project--field-validation
	it('shows "Title is required" and keeps Create disabled when the title was left empty', async () => {
		const html = await render({ title: '', touched: true })

		expect(html).toContain('<span class="project-creation-dialog__error" role="alert">Title is required</span>')
		expect(buttons(html)[0]).toContain(':disabled="true"')
	})

	it('keeps Create disabled without an error before the title field was left', async () => {
		const html = await render({ title: '', touched: false })

		expect(html).not.toContain('Title is required')
		expect(buttons(html)[0]).toContain(':disabled="true"')
	})

	it('enables Create, with no error, once a title is given', async () => {
		const html = await render({ title: 'Vergunningen', touched: true })

		expect(html).not.toContain('Title is required')
		expect(buttons(html)[0]).toContain(':disabled="false"')
	})
})

describe('the project creation dialog while it saves', () => {
	// @spec openspec/specs/projects/spec.md#scenario-create-project--loading-state
	it('shows a spinner, disables Create and Cancel, and refuses to close', async () => {
		const html = await render({ title: 'Vergunningen', saving: true })

		expect(html).toContain('<cn-dialog :name="New project" :noClose="true"')
		expect(html).toContain('<nc-loading-icon')
		expect(html).toContain('Creating…')
		expect(buttons(html).map((tag) => tag.includes(':disabled="true"'))).toEqual([true, true])
	})

	it('shows no spinner and lets the dialog close when nothing is saving', async () => {
		const html = await render({ title: 'Vergunningen', saving: false })

		expect(html).toContain(':noClose="false"')
		expect(html).not.toContain('<nc-loading-icon')
		expect(html).not.toContain('Creating…')
		expect(buttons(html).map((tag) => tag.includes(':disabled="true"'))).toEqual([false, false])
	})
})
