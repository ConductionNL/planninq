/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The badge the task card draws from a task's due date: yellow "Due soon",
 * red "Overdue", none. The helper itself is tested in dueDateStatus.spec.js.
 *
 * @spec openspec/specs/kanban-board/spec.md
 */

import { describe, expect, it } from 'vitest'
import { loadSfcWithImports } from './support/sfc.js'

describe('Scenarios of the requirement "Due Date Badge on Task Card"', async () => {
	const { options } = await loadSfcWithImports(new URL('../../src/components/TaskCard.vue', import.meta.url), { vue: async () => ({}) })

	/**
	 * The card's badge getters for a task due `days` from the real today.
	 *
	 * @param {number|null} days Days from today, or null for no due date.
	 * @return {{status: (string|null), text: string, variant: string}}
	 */
	function badge(days) {
		const day = days === null ? null : new Date()
		if (day) {
			day.setDate(day.getDate() + days)
		}
		const pad = (n) => String(n).padStart(2, '0')
		const vm = {
			task: { dueDate: day ? `${day.getFullYear()}-${pad(day.getMonth() + 1)}-${pad(day.getDate())}` : null },
			t: (app, text) => text,
		}
		for (const name of ['dueDateBadgeStatus', 'dueDateBadgeText', 'dueDateBadgeVariant']) {
			Object.defineProperty(vm, name, { get: options.computed[name].bind(vm) })
		}
		return { status: vm.dueDateBadgeStatus, text: vm.dueDateBadgeText, variant: vm.dueDateBadgeVariant }
	}

	it('Approaching task shows yellow badge: "Due soon" in the warning variant', () => {
		expect(badge(1)).toEqual({ status: 'approaching', text: 'Due soon', variant: 'warning' })
	})

	it('Overdue task shows red badge: "Overdue" in the error variant', () => {
		expect(badge(-3)).toEqual({ status: 'overdue', text: 'Overdue', variant: 'error' })
	})

	it('Normal task shows no badge', () => {
		expect(badge(10).status).toBeNull()
		expect(badge(10).text).toBe('')
	})

	it('Task without due date shows no badge', () => {
		expect(badge(null).status).toBeNull()
		expect(badge(null).text).toBe('')
	})
})
