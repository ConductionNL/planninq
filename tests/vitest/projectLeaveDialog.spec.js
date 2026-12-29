/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The leave-project dialog: it asks for confirmation, warns the last member that leaving
 * makes the project inaccessible and then blocks the button, and on confirming leaves the
 * project, announcing it or showing the failure.
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-10
 */
import { describe, expect, it, vi } from 'vitest'
import { loadComponent, renderScene } from './support/ssr.js'

const DIALOG = new URL('../../src/dialogs/ProjectLeaveDialog.vue', import.meta.url)

/**
 * The stand-in modules for a store that answers this way.
 *
 * @param {object} store The projects store.
 * @param {Function} showError The error toast.
 * @return {object} The modules.
 */
function modules(store, showError = vi.fn()) {
	return {
		'@nextcloud/auth': { getCurrentUser: () => ({ uid: 'anna' }) },
		'@nextcloud/dialogs': { showError },
		'../store/projects.js': { useProjectsStore: () => store },
	}
}

/**
 * Render the dialog with this state.
 *
 * @param {object} data The state.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(data) {
	const { html } = await renderScene(DIALOG, { modules: modules({ fetchProject: async () => null }), props: { projectId: 'p1' }, data })
	return html
}

/**
 * A dialog instance with the options' own methods, for the steps a render does not run.
 *
 * @param {object} store The projects store.
 * @param {Function} showError The error toast.
 * @return {Promise<{options: object, vm: object}>} The options and the instance.
 */
async function instance(store, showError = vi.fn()) {
	const options = await loadComponent(DIALOG, modules(store, showError))
	const vm = { ...options.data(), projectId: 'p1', $emit: vi.fn(), t: (_app, text) => text }
	return { options, vm }
}

describe('the leave-project dialog', () => {
	it('asks the member to confirm, with Leave project enabled', async () => {
		const html = await render({ isLastMember: false })

		expect(html).toContain('Are you sure you want to leave this project?')
		expect(html).not.toContain('You are the last member')
		expect(html).toContain(':disabled="false" :variant="error"')
	})

	it('warns the last member and disables Leave project', async () => {
		const html = await render({ isLastMember: true })

		expect(html).toContain('You are the last member')
		expect(html).toContain(':disabled="true" :variant="error"')
	})

	it('knows the member is the last one when nobody else is in the project', async () => {
		const { options, vm } = await instance({ fetchProject: async () => ({ members: ['anna'] }) })
		await options.mounted.call(vm)

		expect(vm.isLastMember).toBe(true)
	})

	it('does not warn when another member stays', async () => {
		const { options, vm } = await instance({ fetchProject: async () => ({ members: ['anna', 'ben'] }) })
		await options.mounted.call(vm)

		expect(vm.isLastMember).toBe(false)
	})

	it('leaves the project and announces it', async () => {
		const leaveProject = vi.fn(async () => {})
		const { options, vm } = await instance({ leaveProject })
		await options.methods.confirm.call(vm)

		expect(leaveProject).toHaveBeenCalledWith('p1')
		expect(vm.$emit).toHaveBeenCalledWith('left')
		expect(vm.loading).toBe(false)
	})

	it('shows an error and does not announce leaving when it fails', async () => {
		const showError = vi.fn()
		const leaveProject = vi.fn().mockRejectedValue(new Error('no'))
		const { options, vm } = await instance({ leaveProject }, showError)
		await options.methods.confirm.call(vm)

		expect(showError).toHaveBeenCalledWith('Could not leave project')
		expect(vm.$emit).not.toHaveBeenCalledWith('left')
		expect(vm.loading).toBe(false)
	})
})
