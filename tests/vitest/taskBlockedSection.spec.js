/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The blocked state of a task on its detail surface: the draft starts from the stored
 * task, the save goes through the store's setTaskBlocked with the switch and the reason,
 * a saved task is handed to the parent, and a refusal tells the person and emits nothing.
 *
 * @spec openspec/changes/archive/2026-12-05-blocked-task-reason-and-filter/tasks.md#task-4.2
 */
import { describe, expect, it, vi } from 'vitest'
import { loadSfcWithImports } from './support/sfc.js'

const SECTION = new URL('../../src/components/TaskBlockedSection.vue', import.meta.url)

describe('the blocked section of a task', async () => {
	const calls = []
	let outcome = { ok: true, task: { id: 'saved-task' } }
	const store = {
		setTaskBlocked: vi.fn(async (...args) => {
			calls.push(args)
			return outcome
		}),
	}
	const showError = vi.fn()
	const { options } = await loadSfcWithImports(SECTION, {
		vue: async () => ({}),
		modules: {
			'@nextcloud/dialogs': { showError },
			'../store/projects.js': { useProjectsStore: () => store },
		},
	})

	/**
	 * A stand-in for the component with a task, a draft and a record of what it emitted.
	 *
	 * @param {object} task The stored task.
	 * @return {object} The stand-in.
	 */
	function section(task) {
		const vm = {
			task,
			draftBlocked: false,
			draftReason: '',
			saving: false,
			emitted: [],
			$emit: (...args) => vm.emitted.push(args),
			t: (_app, text) => text,
		}
		Object.assign(vm, options.data.call(vm))
		return vm
	}

	it('starts its draft from the stored task', () => {
		const blocked = section({ id: 't1', status: 'blocked', blockedReason: 'Waiting for the venue' })
		const plain = section({ id: 't2' })

		expect(blocked.draftBlocked).toBe(true)
		expect(blocked.draftReason).toBe('Waiting for the venue')
		expect(plain.draftBlocked).toBe(false)
		expect(plain.draftReason).toBe('')
	})

	it('saves the switch and the reason through the store and hands the saved task to the parent', async () => {
		calls.length = 0
		outcome = { ok: true, task: { id: 'saved-task' } }
		const vm = section({ id: 't1' })
		vm.draftBlocked = true
		vm.draftReason = 'No budget yet'

		await options.methods.save.call(vm)

		expect(calls).toEqual([[vm.task, { blocked: true, reason: 'No budget yet' }]])
		expect(vm.emitted).toEqual([['saved', { id: 'saved-task' }]])
		expect(vm.saving).toBe(false)
		expect(showError).not.toHaveBeenCalled()
	})

	it('tells the person and emits nothing when the save is refused', async () => {
		showError.mockClear()
		outcome = { ok: false }
		const vm = section({ id: 't1' })

		await options.methods.save.call(vm)

		expect(showError).toHaveBeenCalledWith('The blocked state could not be saved. Please try again.')
		expect(vm.emitted).toEqual([])
		expect(vm.saving).toBe(false)
	})

	it('refills the draft when another task arrives', () => {
		const vm = section({ id: 't1' })
		vm.draftReason = 'typed but not saved'
		vm.task = { id: 't2', status: 'blocked', blockedReason: 'Stuck on a permit' }

		options.watch.task.call(vm)

		expect(vm.draftBlocked).toBe(true)
		expect(vm.draftReason).toBe('Stuck on a permit')
	})
})
