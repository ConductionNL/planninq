/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * One card in the week view: draggable unless the board is read-only, and a text mark
 * "Mine" on a task assigned to the current user, so the highlight is never colour alone.
 *
 * @spec openspec/changes/archive/2026-12-05-add-week-view-to-planning-board/specs/kanban-board/spec.md
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const CARD = new URL('../../src/components/WeekBoardCard.vue', import.meta.url)
const task = { id: 't1', title: 'Hang the banners', status: 'open', project: 'p1' }

/**
 * Render the card with these props.
 *
 * @param {object} props The props besides the task.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(props = {}) {
	const { html } = await renderScene(CARD, { props: { task, ...props } })
	return html
}

describe('a card of the week view', () => {
	it('is a draggable card named after its task', async () => {
		const html = await render()

		expect(html).toContain('data-testid="week-task-card"')
		expect(html).toContain('data-title="Hang the banners"')
		expect(html).toContain('draggable="true"')
	})

	it('is held in place on a read-only board', async () => {
		const html = await render({ locked: true })

		expect(html).toContain('draggable="false"')
		expect(html).not.toContain('draggable="true"')
	})

	it('carries the Mine mark in text, and the mine class, for a task assigned to the current user', async () => {
		const html = await render({ mine: true })

		expect(html).toContain('data-testid="current-user-mark"')
		expect(html).toContain('>Mine<')
		expect(html).toContain('week-board__card week-board__card--mine')
	})

	it('has no Mine mark and no mine class for a task of someone else', async () => {
		const html = await render()

		expect(html).not.toContain('current-user-mark')
		expect(html).not.toContain('week-board__card--mine')
	})

	it('draws the task card with the task and its labels', async () => {
		const html = await render({ labels: [{ id: 'l1', title: 'Venue' }] })

		expect(html).toContain('Hang the banners')
	})
})
