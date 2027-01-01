/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The Cancel and Save buttons of an edit dialog: Cancel and Save each say what they do,
 * both are disabled and Save shows a spinner while saving, Save is also disabled while the
 * form cannot be saved, and Save can carry another text.
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const ACTIONS = new URL('../../src/components/DialogSaveActions.vue', import.meta.url)

/**
 * Render the two buttons with these props and click each.
 *
 * @param {object} props The props.
 * @return {Promise<{html: string, clicks: string[]}>} The HTML and what each click did.
 */
async function render(props = {}) {
	return renderScene(ACTIONS, { props })
}

describe('the dialog save actions', () => {
	it('shows a Cancel button and a primary Save button, and each click says what it asks for', async () => {
		const { html, clicks } = await render()

		expect(html).toContain('Cancel')
		expect(html).toContain('Save')
		expect(html).toContain(':variant="primary"')
		expect(clicks).toEqual(['button 0: emit cancel([])', 'button 1: emit save(["click-event"])'])
	})

	it('shows another text on the Save button when one is given', async () => {
		const { html } = await render({ label: 'Create project' })

		expect(html).toContain('Create project')
		expect(html).not.toContain('>Save<')
	})

	it('disables the Save button, and only that one, while the form cannot be saved', async () => {
		const { html } = await render({ disabled: true })

		expect(html.match(/:disabled="(true|false)"/g)).toEqual([':disabled="false"', ':disabled="true"'])
	})

	it('disables both buttons and shows a spinner on Save while saving', async () => {
		const { html } = await render({ saving: true })

		expect(html.match(/:disabled="(true|false)"/g)).toEqual([':disabled="true"', ':disabled="true"'])
		expect(html).toContain('nc-loading-icon')
	})

	it('shows no spinner when it is not saving', async () => {
		const { html } = await render()

		expect(html).not.toContain('nc-loading-icon')
	})
})
