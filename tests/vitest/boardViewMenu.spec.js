/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The board's View menu: three ways to colour the cards and four ways to split the board
 * into swimlanes, each a radio that shows the current choice.
 *
 * @spec openspec/changes/boards-card-display/tasks.md#task-3.1
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const MENU = new URL('../../src/components/BoardViewMenu.vue', import.meta.url)

/**
 * The radios of one group in the rendered menu, with the value each carries and the
 * value the group currently holds.
 *
 * @param {string} html The rendered menu.
 * @param {string} group The radio group: colour or group.
 * @return {Array<{value: string, label: string, current: string}>} The radios in order.
 */
function radios(html, group) {
	const pattern = new RegExp(`<nc-action-radio :data-testid="board-${group}-[a-z]+" :modelValue="([a-z]+)" :name="planninq-board-${group}" :value="([a-z]+)" data-on="onUpdate:modelValue"><stub-slot name="default">([^<]*)</stub-slot>`, 'g')
	return [...html.matchAll(pattern)].map((match) => ({ value: match[2], label: match[3], current: match[1] }))
}

describe('the board view menu', () => {
	it('offers three ways to colour the cards', async () => {
		const { html } = await renderScene(MENU, { props: {} })

		expect(radios(html, 'colour').map(({ value, label }) => [value, label])).toEqual([
			['none', 'No colour'],
			['label', 'By label'],
			['priority', 'By priority'],
		])
	})

	it('offers four ways to split the board into swimlanes', async () => {
		const { html } = await renderScene(MENU, { props: {} })

		expect(radios(html, 'group').map(({ value, label }) => [value, label])).toEqual([
			['none', 'No swimlanes'],
			['assignee', 'By assignee'],
			['priority', 'By priority'],
			['epic', 'By epic'],
		])
	})

	it('starts both groups on none', async () => {
		const { html } = await renderScene(MENU, { props: {} })

		expect(new Set(radios(html, 'colour').map((radio) => radio.current))).toEqual(new Set(['none']))
		expect(new Set(radios(html, 'group').map((radio) => radio.current))).toEqual(new Set(['none']))
	})

	it('hands the current colour and the current swimlane field to their own group', async () => {
		const { html } = await renderScene(MENU, { props: { colour: 'priority', group: 'epic' } })

		expect(new Set(radios(html, 'colour').map((radio) => radio.current))).toEqual(new Set(['priority']))
		expect(new Set(radios(html, 'group').map((radio) => radio.current))).toEqual(new Set(['epic']))
	})

	it('listens to each radio for a change', async () => {
		const { html } = await renderScene(MENU, { props: {} })

		expect(html.match(/data-on="onUpdate:modelValue"/g)).toHaveLength(7)
	})
})
