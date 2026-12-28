/*!
 * The due-date reminder lead time in the admin form: a value outside 1 to 336
 * hours, or one that is not a number, shows the validation error and saves
 * nothing; a valid value is saved as a string.
 *
 * @spec openspec/specs/admin-user-settings/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { describe, expect, it } from 'vitest'
import { loadSfcWithImports } from './support/sfc.js'

const SETTINGS = new URL('../../src/views/settings/Settings.vue', import.meta.url)
const ERROR = 'Lead time must be between 1 and 336 hours'

/**
 * The form's lead-time method bound to a small instance, with the settings store stood in.
 *
 * @param {Array<object>} saved Receives every payload the store is asked to save
 * @param {boolean} saveResult What the store answers to a save
 * @return {Promise<object>} The instance
 */
async function form(saved, saveResult = true) {
	const { options } = await loadSfcWithImports(SETTINGS, {
		modules: {
			'../../store/modules/settings.js': {
				useSettingsStore: () => ({
					saveSettings: async (payload) => {
						saved.push(payload)
						return saveResult
					},
				}),
			},
		},
	})
	const vm = {
		leadHours: 24,
		savingLeadHours: false,
		leadHoursSuccess: '',
		leadHoursError: '',
		t: (app, text) => text,
	}
	vm.saveLeadHours = options.methods.saveLeadHours.bind(vm)
	return vm
}

describe('Settings lead time', () => {
	it.each([0, -3, 337, 'abc', ''])('rejects %s with the validation error and saves nothing', async (value) => {
		const saved = []
		const vm = await form(saved)
		vm.leadHours = value

		await vm.saveLeadHours()

		expect(vm.leadHoursError).toBe(ERROR)
		expect(vm.leadHoursSuccess).toBe('')
		expect(saved).toEqual([])
	})

	it.each([[1, '1'], ['48', '48'], [336, '336']])('saves %s as %s', async (value, stored) => {
		const saved = []
		const vm = await form(saved)
		vm.leadHours = value

		await vm.saveLeadHours()

		expect(saved).toEqual([{ due_reminder_lead_hours: stored }])
		expect(vm.leadHoursError).toBe('')
		expect(vm.leadHoursSuccess).toBe('Reminder lead time saved successfully')
	})

	it('shows an error when the store refuses the save', async () => {
		const vm = await form([], false)

		await vm.saveLeadHours()

		expect(vm.leadHoursError).toBe('Failed to save reminder lead time')
	})
})
