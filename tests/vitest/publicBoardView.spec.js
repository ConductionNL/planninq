/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The read-only board an access link opens: a heading from the link's label, a password
 * form that says when the password is wrong, a notice when the link is gone, and the
 * columns with their cards, with loose cards in a last "Other cards" column.
 *
 * @spec openspec/changes/archive/2026-11-25-projects-public-share/tasks.md#task-2.1
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const BOARD = new URL('../../src/views/PublicBoard.vue', import.meta.url)

// The page reads its texts through the l10n package, which node cannot load: give it the
// source text back.
const modules = { '@nextcloud/l10n': { translate: (_app, text) => text } }

const board = {
	capped: false,
	columns: [
		{ id: 'c1', title: 'To do', cards: [{ id: 'k1', title: 'Hang banners', dueDate: '2026-12-30', status: 'open', labels: ['stage', 'urgent'] }] },
		{ id: 'c2', title: 'Doing', cards: [] },
	],
	loose: [],
}

/**
 * Render the page in one state.
 *
 * @param {object} data The data to start from.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(data = {}) {
	const { html } = await renderScene(BOARD, { modules, data: { state: 'ready', board, ...data } })
	return html
}

describe('the public board', () => {
	it('is named after the link, or "Shared board" when the link has no label', async () => {
		expect(await render({ label: 'Festival crew' })).toContain('>Festival crew</h1>')
		expect(await render()).toContain('>Shared board</h1>')
	})

	it('only says it is loading while it loads, with no board and no form', async () => {
		const html = await render({ state: 'loading' })

		expect(html).toContain('Loading the board')
		expect(html).not.toContain('<form')
		expect(html).not.toContain('planninq-public-board__column')
	})

	it('asks for the password with a labelled field, without saying it is wrong', async () => {
		const html = await render({ state: 'password' })

		expect(html).toContain('This board is closed with a password.')
		expect(html).toContain('<label for="planninq-public-board-password">Password</label>')
		expect(html).toContain('type="password"')
		expect(html).toContain('Open board')
		expect(html).not.toContain('That password is not right.')
	})

	it('tells a visitor who typed a wrong password, as an alert, and asks again', async () => {
		const html = await render({ state: 'wrongPassword' })

		expect(html).toContain('<p role="alert">That password is not right.</p>')
		expect(html).toContain('type="password"')
	})

	it('says a link that no longer works is gone, and shows no board', async () => {
		const html = await render({ state: 'gone' })

		expect(html).toContain('This link does not work any more.')
		expect(html).not.toContain('planninq-public-board__column')
		expect(html).not.toContain('<form')
	})

	it('shows each column as a named section with its cards, their due date, status and labels', async () => {
		const html = await render()

		expect(html).toContain('<section class="planninq-public-board__column" aria-label="To do">')
		expect(html).toContain('<section class="planninq-public-board__column" aria-label="Doing">')
		expect(html).toContain('Hang banners')
		expect(html).toContain('2026-12-30')
		expect(html).toContain('>open<')
		expect(html).toContain('>stage<')
		expect(html).toContain('>urgent<')
		expect(html).not.toContain('Other cards')
	})

	it('puts cards that name no column in a last "Other cards" column', async () => {
		const html = await render({ board: { ...board, loose: [{ id: 'k9', title: 'Loose card', labels: [] }] } })

		expect(html.lastIndexOf('Other cards')).toBeGreaterThan(html.indexOf('Doing'))
		expect(html).toContain('Loose card')
	})

	it('tells the visitor when only the first cards and columns are shown', async () => {
		expect(await render({ board: { ...board, capped: true } })).toContain('<p role="status">Only the first 200 cards and columns are shown.</p>')
		expect(await render()).not.toContain('Only the first 200')
	})
})
