/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The Portfolio page is a declared dashboard page over one endpoint,
 * GET /api/capacity (planninq#2063), and the hand-written view is gone.
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/specs/people-capacity/spec.md#scenario-the-page-is-declared-not-hand-written
 */

import { existsSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const root = resolve(__dirname, '../..')
const manifest = JSON.parse(readFileSync(resolve(root, 'src/manifest.json'), 'utf8'))
const page = manifest.pages.find((p) => p.id === 'Portfolio')

describe('the Portfolio page', () => {
	it('is a dashboard page on /portfolio with no component', () => {
		expect(page.route).toBe('/portfolio')
		expect(page.type).toBe('dashboard')
		expect(page.component).toBeUndefined()
	})

	it('reads people and projects from the one capacity endpoint, narrowed by portfolio', () => {
		const sources = page.config.widgets.map((w) => [w.id, w.content.endpointSource.url, w.content.endpointSource.responsePath])
		expect(sources).toEqual([
			['capacity-people', '/apps/planninq/api/capacity', 'people'],
			['capacity-projects', '/apps/planninq/api/capacity', 'projects'],
		])
		for (const widget of page.config.widgets) {
			expect(widget.content.endpointSource.params).toEqual({ portfolio: '@workspace.portfolio?' })
		}
		expect(page.config.pageFilters.map((f) => f.key)).toEqual(['portfolio'])
	})

	it('shows every count the old tables showed', () => {
		const keys = (id) => page.config.widgets.find((w) => w.id === id).content.columns.map((c) => c.key)
		expect(keys('capacity-people')).toEqual(['uid', 'open', 'overdue', 'minutes', 'withoutEstimate', 'dueSoon', 'shared'])
		expect(keys('capacity-projects')).toEqual(['title', 'members', 'open', 'overdue'])
	})

	it('has no hand-written view any more', () => {
		expect(existsSync(resolve(root, 'src/views/Portfolio.vue'))).toBe(false)
		expect(readFileSync(resolve(root, 'src/registry.js'), 'utf8')).not.toMatch(/\bPortfolio: page\(/)
	})
})
