/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The Columns tab of the project settings sidebar: the columns as a plain ordered list, the
 * done column marked in words, and the column actions and the Add column button only for
 * someone who may manage the columns.
 *
 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-4.2
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const LIST = new URL('../../src/components/ColumnSettingsList.vue', import.meta.url)

const columns = [
	{ id: 'c1', title: 'To do', type: 'open' },
	{ id: 'c2', title: 'Doing', type: 'open' },
	{ id: 'c3', title: 'Finished', type: 'done' },
]

/**
 * Render the list.
 *
 * @param {object} props The props besides the project.
 * @param {object} data The data to start from, the loaded columns by default.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(props = {}, data = { columns, loading: false }) {
	const { html } = await renderScene(LIST, { props: { projectId: 'p1', ...props }, data })
	return html
}

describe('the column settings list', () => {
	it('lists the columns in order as an ordered list', async () => {
		const html = await render()

		expect(html).toContain('data-testid="column-settings-list"')
		expect(html.indexOf('To do')).toBeGreaterThan(-1)
		expect(html.indexOf('To do')).toBeLessThan(html.indexOf('Doing'))
		expect(html.indexOf('Doing')).toBeLessThan(html.indexOf('Finished'))
		expect(html.match(/<li/g)).toHaveLength(3)
	})

	it('says in words which column is the done column, and only that one', async () => {
		const html = await render()

		expect(html.match(/Done column/g)).toHaveLength(1)
	})

	it('shows no column actions and no Add column button to someone who cannot manage', async () => {
		const html = await render({ canManage: false })

		expect(html).not.toContain('Edit column')
		expect(html).not.toContain('Add column')
	})

	it('gives each column its actions, without a move that goes nowhere, and an Add column button, to a manager', async () => {
		const html = await render({ canManage: true })

		const rows = html.split('<li ').slice(1)
		expect(rows).toHaveLength(3)
		rows.forEach((row) => expect(row).toContain('Edit column'))
		rows.forEach((row) => expect(row).toContain('Remove column'))
		expect(rows[0]).not.toContain('Move left')
		expect(rows[0]).toContain('Move right')
		expect(rows[1]).toContain('Move left')
		expect(rows[1]).toContain('Move right')
		expect(rows[2]).toContain('Move left')
		expect(rows[2]).not.toContain('Move right')
		expect(html).toContain('Add column')
	})

	it('shows a spinner instead of the list, and no Add column button, while loading', async () => {
		const html = await render({ canManage: true }, { columns, loading: true })

		expect(html).not.toContain('data-testid="column-settings-list"')
		expect(html).not.toContain('Add column')
	})
})
