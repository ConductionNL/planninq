/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Planninq's own user settings: notifications on by default, mail only for someone with an
 * email address (with a hint when there is none), the default project view, and the export
 * to Nextcloud Tasks only where the server can write to it.
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const SETTINGS = new URL('../../src/views/settings/UserSettings.vue', import.meta.url)

/**
 * Render the pane for a person's settings.
 *
 * @param {object} settings The settings the store holds.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(settings = {}) {
	const modules = {
		'../../store/modules/settings.js': {
			useSettingsStore: () => ({ settings, fetchSettings: () => {}, saveUserSettings: () => {} }),
		},
	}
	const { html } = await renderScene(SETTINGS, { modules })
	return html
}

/**
 * The attributes the test renderer printed for the control with this test id.
 *
 * @param {string} html The rendered HTML.
 * @param {string} id The test id.
 * @return {string} The attributes.
 */
function control(html, id) {
	return html.match(new RegExp(`<nc-checkbox-radio-switch[^>]*data-testid="${id}"[^>]*>|<nc-checkbox-radio-switch[^>]*:data-testid="${id}"[^>]*>`))[0]
}

describe('the user settings', () => {
	it('has three sections: notifications, display and Nextcloud Tasks', async () => {
		const html = await render()

		expect(html).toContain('Notifications')
		expect(html).toContain('Display')
		expect(html).toContain('Nextcloud Tasks')
	})

	it('notifies about assignments and due dates unless the person switched them off', async () => {
		const on = await render()
		const off = await render({ notify_assigned: false, notify_due_reminder: 'false' })

		expect(control(on, 'notify-assigned')).toContain(':modelValue="true"')
		expect(control(off, 'notify-assigned')).toContain(':modelValue="false"')
		expect(on.match(/:modelValue="true"/g).length).toBeGreaterThan(off.match(/:modelValue="true"/g)?.length ?? 0)
	})

	it('disables mail and explains why when there is no email address', async () => {
		const html = await render({ notify_by_email: true })

		expect(control(html, 'notify-by-email')).toContain(':disabled="true"')
		expect(control(html, 'notify-by-email')).toContain(':modelValue="false"')
		expect(html).toContain('data-testid="notify-by-email-hint"')
		expect(html).toContain('Add an email address in your Nextcloud personal settings to get mail.')
	})

	it('turns mail on only when asked for and an address exists, and then shows no hint', async () => {
		const asked = await render({ notify_by_email: 'true', hasEmail: true })
		const notAsked = await render({ hasEmail: true })

		expect(control(asked, 'notify-by-email')).toContain(':modelValue="true"')
		expect(control(asked, 'notify-by-email')).toContain(':disabled="false"')
		expect(control(notAsked, 'notify-by-email')).toContain(':modelValue="false"')
		expect(asked).not.toContain('data-testid="notify-by-email-hint"')
	})

	it('offers the board, list and week views, with the chosen one selected and the board as the default', async () => {
		const chosen = await render({ default_view: 'week' })
		const unset = await render({ default_view: 'nonsense' })

		for (const view of ['board', 'list', 'week']) {
			expect(chosen).toContain(`default-view-${view}`)
		}
		expect(chosen.match(/:modelValue="week"/g)).toHaveLength(3)
		expect(unset.match(/:modelValue="board"/g)).toHaveLength(3)
		expect(chosen).toContain('A link that names a view still opens that view.')
	})

	it('offers the export to Nextcloud Tasks only where the server can write to it', async () => {
		const available = await render({ export_tasks_to_caldav: true, caldavAvailable: true })
		const missing = await render({ export_tasks_to_caldav: true })

		expect(control(available, 'export-to-tasks')).toContain(':modelValue="true"')
		expect(control(available, 'export-to-tasks')).toContain(':disabled="false"')
		expect(available).toContain('appear in a &quot;Planninq&quot; list in Nextcloud Tasks and Calendar')
		expect(control(missing, 'export-to-tasks')).toContain(':modelValue="false"')
		expect(control(missing, 'export-to-tasks')).toContain(':disabled="true"')
		expect(missing).toContain('This server cannot write to Nextcloud Tasks, so the export is not available.')
	})
})
