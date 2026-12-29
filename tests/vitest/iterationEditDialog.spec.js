/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The iteration form: titled New or Edit iteration, its Save disabled while the name is
 * empty or the end date is before the start date, a new iteration sent whole with its
 * project and an edit sending only its four fields, and the failure text shown when the
 * save returns nothing. The helpers behind it are tested in iterations.spec.js.
 *
 * @spec openspec/changes/iterations/tasks.md#task-3.3
 */
import { describe, expect, it, vi } from 'vitest'
import dialogSave from '../../src/mixins/dialogSave.js'
import { loadComponent, renderScene } from './support/ssr.js'

const DIALOG = new URL('../../src/dialogs/IterationEditDialog.vue', import.meta.url)

/**
 * Render the form with this iteration and these entered values.
 *
 * @param {object|null} iteration The iteration to edit, or null for a new one.
 * @param {object} data The values typed so far.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(iteration, data = {}) {
	const { html } = await renderScene(DIALOG, { modules: { '../store/projects.js': { useProjectsStore: () => ({ saveIteration: async () => ({ id: 'i1' }) }) } }, props: { projectId: 'p1', iteration }, data })
	return html
}

/**
 * Run the dialog's save with a store that answers this way.
 *
 * @param {object|null} iteration The iteration being edited, or null for a new one.
 * @param {object} form The entered values.
 * @param {object|null} answer What the store's saveIteration returns.
 * @return {Promise<{vm: object, saveIteration: Function}>} The dialog instance and the store call.
 */
async function save(iteration, form, answer) {
	const saveIteration = vi.fn(async () => answer)
	const options = await loadComponent(DIALOG, { '../store/projects.js': { useProjectsStore: () => ({ saveIteration }) } })
	const vm = { ...dialogSave.data(), ...form, iteration, projectId: 'p1', $emit: vi.fn(), t: (_app, text) => text }
	vm.submitSave = dialogSave.methods.submitSave.bind(vm)
	await options.methods.save.call(vm)
	return { vm, saveIteration }
}

describe('the iteration edit dialog', () => {
	it('is titled New iteration for a new one and Edit iteration for an existing one', async () => {
		expect(await render(null)).toContain('New iteration')
		expect(await render({ id: 'i1', name: 'Sprint 1' })).toContain('Edit iteration')
	})

	it('cannot be saved while the name is empty', async () => {
		const html = await render(null)

		expect(html).toContain(':data-testid="iteration-save" :disabled="true"')
	})

	it('can be saved once it has a name', async () => {
		const html = await render({ id: 'i1', name: 'Sprint 1' })

		expect(html).toContain(':data-testid="iteration-save" :disabled="false"')
	})

	it('cannot be saved when the end date is before the start date, and says so', async () => {
		const html = await render({ id: 'i1', name: 'Sprint 1', startDate: '2026-02-10', endDate: '2026-02-01' })

		expect(html).toContain(':data-testid="iteration-save" :disabled="true"')
		expect(html).toContain('The end date is before the start date')
	})

	it('sends a new iteration whole, with its project and trimmed name', async () => {
		const { saveIteration, vm } = await save(null, { name: ' Sprint 2 ', goal: '', startDate: '2026-03-01', endDate: '' }, { id: 'i2' })

		expect(saveIteration).toHaveBeenCalledWith({ name: 'Sprint 2', project: 'p1', goal: null, startDate: '2026-03-01', endDate: null })
		expect(vm.$emit).toHaveBeenCalledWith('saved', { id: 'i2' })
	})

	it('sends an edit with its id and the four fields only', async () => {
		const { saveIteration } = await save({ id: 'i1', status: 'active' }, { name: 'Sprint 1', goal: 'Ship', startDate: '', endDate: '' }, { id: 'i1' })

		expect(saveIteration).toHaveBeenCalledWith({ id: 'i1', name: 'Sprint 1', goal: 'Ship', startDate: null, endDate: null })
	})

	it('shows the failure text and emits nothing when the save returns nothing', async () => {
		const { vm } = await save(null, { name: 'Sprint 2', goal: '', startDate: '', endDate: '' }, null)

		expect(vm.submitError).toBe('Could not save the iteration. Please try again.')
		expect(vm.$emit).not.toHaveBeenCalled()
	})
})
