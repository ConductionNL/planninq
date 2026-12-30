/*!
 * The project wiki is one manifest page with an optional page id, so a wiki page
 * link and the wiki root open the same page.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/custom-page-cleanup/specs/manifest-pages/spec.md
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(readFileSync(new URL('../../src/manifest.json', import.meta.url), 'utf8'))

describe('project wiki route', () => {
	it('is declared once, with the page id optional', () => {
		const wikiPages = manifest.pages.filter((page) => page.route.startsWith('/projects/:id/wiki'))
		expect(wikiPages).toHaveLength(1)
		expect(wikiPages[0].id).toBe('ProjectWiki')
		expect(wikiPages[0].route).toBe('/projects/:id/wiki/:pageId?')
	})

	it('has no separate ProjectWikiPage entry', () => {
		expect(manifest.pages.some((page) => page.id === 'ProjectWikiPage')).toBe(false)
	})
})
