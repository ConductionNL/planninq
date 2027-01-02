/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The PortfolioFlow page is a declared dashboard page over one endpoint,
 * GET /api/portfolio-flow (planninq#2062), and the hand-written view is gone.
 *
 * @spec openspec/changes/declarative-pages-g3-2-portfolio-flow/specs/flow-metrics/spec.md
 */

import { existsSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const root = resolve(__dirname, '../..')
const manifest = JSON.parse(readFileSync(resolve(root, 'src/manifest.json'), 'utf8'))
const page = manifest.pages.find((p) => p.id === 'PortfolioFlow')
const widget = (id) => page.config.widgets.find((w) => w.id === id)

describe('the PortfolioFlow page', () => {
	it('is a dashboard page on /portfolio/flow with no component', () => {
		expect(page.route).toBe('/portfolio/flow')
		expect(page.type).toBe('dashboard')
		expect(page.component).toBeUndefined()
	})

	it('filters on portfolio, period and project, and the project filter is optional', () => {
		const filters = page.config.pageFilters
		expect(filters.map((f) => f.key)).toEqual(['portfolio', 'period', 'project'])
		expect(filters[1].options.map((o) => o.value)).toEqual([14, 30, 90, 180])
		expect(filters[2].clearable).toBe(true)
	})

	it('reads every widget from the one flow endpoint with the three filters', () => {
		for (const w of page.config.widgets) {
			const sources = w.type === 'stats-block' ? w.content.entries.map((e) => e.endpointSource) : [w.content.endpointSource]
			for (const source of sources) {
				expect(source.url).toBe('/apps/planninq/api/portfolio-flow')
				expect(source.params).toEqual({
					portfolio: '@workspace.portfolio',
					period: '@workspace.period',
					projects: '@workspace.project?',
				})
			}
		}
	})

	it('draws one series per workflow column from the answer, against the dates', () => {
		const source = widget('cumulative-flow').content.endpointSource
		expect(widget('cumulative-flow').content.chartKind).toBe('area')
		expect(source).toMatchObject({ responsePath: 'combined', labelsPath: 'dates', seriesFrom: 'series' })
		expect(source.series).toBeUndefined()
	})

	it('shows the finished count, the cycle times and the lead time', () => {
		expect(widget('flow-summary').content.entries.map((e) => e.valueField)).toEqual(['finished', 'cycle.average', 'cycle.p85', 'lead.average'])
	})

	it('has no hand-written view any more', () => {
		expect(existsSync(resolve(root, 'src/views/PortfolioFlow.vue'))).toBe(false)
		expect(readFileSync(resolve(root, 'src/registry.js'), 'utf8')).not.toMatch(/\bPortfolioFlow\b/)
	})
})
