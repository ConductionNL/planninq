/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The admin OpenProject section: hidden without integration_openproject, a picker per
 * unlinked portfolio, the linked name as a link to OpenProject with a way to remove it,
 * and the writes going to the server endpoints that own every rule.
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#requirement-an-admin-links-a-planninq-portfolio-to-an-openproject-portfolio
 */
import { describe, expect, it, vi } from 'vitest'
import { linkOf, loadOpenProject, openProjectUrls, openProjectWrites, safeHref, sectionVisible } from '../../src/utils/openProjectLink.js'
import { openProjectLinkOf } from '../../src/utils/portfolioGrouping.js'
import { renderScene } from './support/ssr.js'

const SECTION = new URL('../../src/components/OpenProjectLinkSettings.vue', import.meta.url)
const urls = openProjectUrls('/apps/planninq')
const modules = { '@nextcloud/l10n': { translate: (_app, text) => text } }

/**
 * A fake http client that answers by url.
 *
 * @param {object} answers Url to data.
 * @return {object} axios-like client with spies.
 */
function fakeHttp(answers) {
	return {
		get: vi.fn(async (url) => ({ data: answers[url] })),
		post: vi.fn(async (url) => ({ data: answers[url] })),
		delete: vi.fn(async () => ({ data: { openproject: null } })),
	}
}

describe('no integration_openproject', () => {
	it('hides the section and asks OpenProject for nothing more', async () => {
		const http = fakeHttp({ [urls.status]: { available: false, connected: false, reason: 'not-installed' } })

		const { status, choices } = await loadOpenProject(http, urls)

		expect(sectionVisible(status)).toBe(false)
		expect(choices).toEqual([])
		expect(http.get).toHaveBeenCalledTimes(1)
	})

	it('renders nothing for an instance without the app', async () => {
		const { html } = await renderScene(SECTION, { modules, spy: ['load'], data: { status: { available: false, connected: false } } })

		expect(html).not.toContain('data-testid="openproject-settings"')
	})
})

describe('an admin links "Ruimte"', () => {
	it('offers the OpenProject portfolios the admin sees', async () => {
		const http = fakeHttp({
			[urls.status]: { available: true, connected: true, reason: '' },
			[urls.portfolios]: { portfolios: [{ projectId: 1, name: 'Digital services', type: 'portfolio' }, { name: 'no id' }] },
		})

		const { choices } = await loadOpenProject(http, urls)

		expect(choices).toEqual([{ projectId: 1, label: 'Digital services', type: 'portfolio' }])
	})

	it('posts only the OpenProject id and returns what the server stored', async () => {
		const stored = { projectId: 1, name: 'Digital services', linkedBy: 'admin', state: 'linked' }
		const http = fakeHttp({ [urls.link('ruimte')]: { openproject: stored } })

		const answer = await openProjectWrites(http, urls).link('ruimte', 1)

		expect(http.post).toHaveBeenCalledWith('/apps/planninq/api/portfolios/ruimte/openproject-link', { projectId: 1 })
		expect(answer).toEqual(stored)
	})

	it('shows a linked portfolio by its OpenProject name, linking to OpenProject', async () => {
		const portfolios = [{ id: 'ruimte', title: 'Ruimte', openproject: { projectId: 1, name: 'Digital services', href: 'https://op.example/projects/1', linkedBy: 'admin', state: 'linked' } }]
		const { html } = await renderScene(SECTION, { modules, spy: ['load'], data: { status: { available: true, connected: true }, portfolios } })

		expect(html).toContain('data-testid="openproject-settings"')
		expect(html).toContain('Digital services')
		expect(html).toContain('href="https://op.example/projects/1"')
		expect(html).toContain('data-testid="openproject-unlink-ruimte"')
		expect(html).not.toContain('data-testid="openproject-pick-ruimte"')
	})

	it('offers the picker for an unlinked portfolio once the admin is connected', async () => {
		const portfolios = [{ id: 'ruimte', title: 'Ruimte' }]
		const { html } = await renderScene(SECTION, { modules, spy: ['load'], data: { status: { available: true, connected: true }, portfolios } })

		expect(html).toContain('data-testid="openproject-pick-ruimte"')
		expect(html).toContain('data-testid="openproject-link-ruimte"')
	})

	it('asks an admin who has not connected OpenProject to connect first', async () => {
		const portfolios = [{ id: 'ruimte', title: 'Ruimte' }]
		const { html } = await renderScene(SECTION, { modules, spy: ['load'], data: { status: { available: true, connected: false }, portfolios } })

		expect(html).toContain('data-testid="openproject-not-connected"')
		expect(html).not.toContain('data-testid="openproject-pick-ruimte"')
	})
})

describe('the link of a portfolio', () => {
	it('reads no link when there is none', () => {
		expect(linkOf({ title: 'Ruimte' }).linked).toBe(false)
		expect(linkOf({ openproject: null }).linked).toBe(false)
	})

	it('keeps only an http(s) address', () => {
		expect(linkOf({ openproject: { projectId: 1, name: 'X', href: 'javascript:alert(1)' } }).href).toBe('')
		expect(linkOf({ openproject: { projectId: 1, name: 'X', href: 'https://op.example/1' } }).href).toBe('https://op.example/1')
	})

	it('links only to an http(s) address, in any letter case', () => {
		expect(safeHref('HTTPS://op.example/1')).toBe('HTTPS://op.example/1')
		expect(safeHref('ftp://op.example/1')).toBe('')
		expect(safeHref(undefined)).toBe('')
	})

	it('carries the reconnect state and who linked it', () => {
		const link = linkOf({ openproject: { projectId: 1, name: 'X', state: 'reconnect', linkedBy: 'anne' } })

		expect(link.state).toBe('reconnect')
		expect(link.linkedBy).toBe('anne')
	})

	it('removes a link through the server', async () => {
		const http = fakeHttp({})

		expect(await openProjectWrites(http, urls).unlink('ruimte')).toBeNull()
		expect(http.delete).toHaveBeenCalledWith('/apps/planninq/api/portfolios/ruimte/openproject-link')
	})
})

describe('the link the server stores', () => {
	// The shape OpenProjectLinkService::linkFor() writes (OpenProjectLinkStoreTest pins it).
	const stored = { projectId: 1, name: 'Digital services', href: 'https://op.example/projects/1', linkedBy: 'admin', syncedAt: '2027-01-02T08:00:00+00:00', state: 'linked' }

	it('gives the settings row and the portfolio heading the OpenProject address', () => {
		expect(linkOf({ openproject: stored }).href).toBe('https://op.example/projects/1')
		expect(openProjectLinkOf({ openproject: stored })).toEqual({ name: 'Digital services', href: 'https://op.example/projects/1' })
	})
})
