/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The owner's menu for one board column: Edit and Remove are always there, Rules and the
 * move or copy to another project only where the page asks for them, and a column at an
 * end of the board cannot be moved past it.
 *
 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-4.1
 * @spec openspec/changes/tasks-move-between-projects/tasks.md#task-3.1
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const MENU = new URL('../../src/components/ColumnActions.vue', import.meta.url)

/**
 * The actions the menu offers for these props, in order.
 *
 * @param {object} props The props.
 * @return {Promise<string[]>} The action labels.
 */
async function actions(props = {}) {
	const { html } = await renderScene(MENU, { props })
	return [...html.matchAll(/<stub-slot name="default">([^<]*)<\/stub-slot>/g)].map((match) => match[1].trim()).filter(Boolean)
}

describe('the column actions menu', () => {
	it('offers Edit, both moves and Remove for a column in the middle, and no more', async () => {
		expect(await actions()).toEqual(['Edit column', 'Move left', 'Move right', 'Remove column'])
	})

	it('offers no move to the left for the first column', async () => {
		expect(await actions({ first: true })).toEqual(['Edit column', 'Move right', 'Remove column'])
	})

	it('offers no move to the right for the last column', async () => {
		expect(await actions({ last: true })).toEqual(['Edit column', 'Move left', 'Remove column'])
	})

	it('offers no move at all for a board with one column', async () => {
		expect(await actions({ first: true, last: true })).toEqual(['Edit column', 'Remove column'])
	})

	it('offers the rules only where the page asks for them', async () => {
		expect(await actions({ rules: true })).toEqual(['Edit column', 'Rules', 'Move left', 'Move right', 'Remove column'])
	})

	it('offers moving and copying the column to a project only where the page asks for it', async () => {
		expect(await actions({ toProject: true })).toEqual([
			'Edit column',
			'Move left',
			'Move right',
			'Move column to project',
			'Copy column to project',
			'Remove column',
		])
	})
})
