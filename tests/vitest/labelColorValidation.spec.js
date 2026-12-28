/*!
 * The label dialog refuses a colour that is not a 6-digit hex code: it shows
 * the validation error and save() sends nothing to the labels store.
 *
 * @spec openspec/specs/admin-user-settings/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { describe, expect, it } from 'vitest'
import { isValidHexColor } from '../../src/utils/labelHelpers.js'
import { loadSfcWithImports } from './support/sfc.js'

const DIALOG = new URL('../../src/dialogs/LabelEditDialog.vue', import.meta.url)
const ERROR = 'Color must be a 6-digit hex code (e.g. #4376FC)'

/**
 * The dialog as an instance with the labels store stood in.
 *
 * @param {object} fields The title and colour typed into the dialog
 * @param {Array<Array>} calls Receives every store call
 * @return {Promise<object>} The instance
 */
async function dialog(fields, calls) {
	const store = {
		createLabel: async (payload) => calls.push(['create', payload]),
		updateLabel: async (id, payload) => calls.push(['update', id, payload]),
	}
	const { options } = await loadSfcWithImports(DIALOG, {
		modules: { '../store/labels.js': { useLabelsStore: () => store } },
	})
	const vm = { ...options.data.call({ label: null }), ...fields, label: null, t: (app, text) => text, $emit: () => {} }
	for (const [name, getter] of Object.entries(options.computed)) {
		Object.defineProperty(vm, name, { get: getter.bind(vm) })
	}
	vm.save = options.methods.save.bind(vm)
	return vm
}

describe('Label colour validation', () => {
	it.each(['red', '#12345', '#1234567', '4376FC', '#GGGGGG', ''])('refuses %j and does not save', async (color) => {
		const calls = []
		const vm = await dialog({ title: 'Tech debt', color }, calls)

		expect(isValidHexColor(color)).toBe(false)
		expect(vm.colorError).toBe(ERROR)
		expect(vm.isValid).toBe(false)

		await vm.save()

		expect(calls).toEqual([])
	})

	it('accepts a 6-digit hex colour and creates the label', async () => {
		const calls = []
		const vm = await dialog({ title: 'Tech debt', color: '#4376FC' }, calls)

		expect(vm.colorError).toBe('')

		await vm.save()

		expect(calls).toHaveLength(1)
		expect(calls[0][0]).toBe('create')
		expect(calls[0][1].title).toBe('Tech debt')
		expect(calls[0][1].color.toUpperCase()).toBe('#4376FC')
	})
})
