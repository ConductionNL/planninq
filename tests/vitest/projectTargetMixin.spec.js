/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The mixin behind the dialogs that move or copy something to another project: the options
 * the person picks from, the project that choice stands for, and a write that is skipped
 * without a choice and reports a refusal instead of failing silently.
 */
import { describe, expect, it } from 'vitest'
import projectDialog from '../../src/mixins/projectDialog.js'
import projectTarget from '../../src/mixins/projectTarget.js'

const targets = [
	{ id: 'p1', title: 'Festival' },
	{ uuid: 'p2' },
]

/**
 * A stand-in for a component using the mixin: its starting data, with these values on top.
 *
 * @param {object} values The values to set.
 * @return {object} The stand-in, with the mixin's methods and computed values bound to it.
 */
function dialog(values = {}) {
	const self = { ...projectTarget.data(), ...values }
	Object.defineProperty(self, 'targetOptions', { get: () => projectTarget.computed.targetOptions.call(self) })
	Object.defineProperty(self, 'targetProject', { get: () => projectTarget.computed.targetProject.call(self) })
	self.runMove = projectTarget.methods.runMove
	return self
}

describe('the project target mixin', () => {
	it('starts loading, with no targets, no choice and no error', () => {
		expect(projectTarget.data()).toEqual({ loading: true, targets: [], target: null, busy: false, submitError: '' })
	})

	it('offers each project by its title, or by its id when it has none', () => {
		const options = dialog({ targets }).targetOptions

		expect(options).toEqual([{ id: 'p1', label: 'Festival' }, { id: 'p2', label: 'p2' }])
	})

	it('knows the project the person chose, and none before a choice or for an unknown choice', () => {
		expect(dialog({ targets, target: { id: 'p1' } }).targetProject).toBe(targets[0])
		expect(dialog({ targets, target: null }).targetProject).toBeNull()
		expect(dialog({ targets, target: { id: 'gone' } }).targetProject).toBeNull()
	})

	it('does not write when no project is chosen', async () => {
		let written = false
		const self = dialog({ targets })

		const result = await self.runMove(async () => {
			written = true
			return { ok: true }
		}, 'failed')

		expect(result).toBeNull()
		expect(written).toBe(false)
		expect(self.busy).toBe(false)
	})

	it('hands the chosen project to the write, returns its result and clears busy and the error', async () => {
		const self = dialog({ targets, target: { id: 'p1' }, submitError: 'old' })
		let given = null
		const outcome = { ok: true, id: 'moved' }

		const result = await self.runMove(async (project) => {
			given = project
			expect(self.busy).toBe(true)
			expect(self.submitError).toBe('')
			return outcome
		}, 'failed')

		expect(result).toBe(outcome)
		expect(given).toBe(targets[0])
		expect(self.busy).toBe(false)
		expect(self.submitError).toBe('')
	})

	it('shows the failure text and returns nothing when the write is refused', async () => {
		const self = dialog({ targets, target: { id: 'p1' } })

		const result = await self.runMove(async () => ({ ok: false }), 'The move failed.')

		expect(result).toBeNull()
		expect(self.submitError).toBe('The move failed.')
		expect(self.busy).toBe(false)
	})

	it('asks every dialog for the project it works in as a required text', () => {
		expect(projectDialog.props.projectId).toMatchObject({ type: String, required: true })
	})
})
