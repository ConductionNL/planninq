/*!
 * The ReportPage is declared in the manifest, not hand-written: a detail page
 * over the taskReport record whose widgets read one endpoint.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/declarative-pages-g3-2-report-page/specs/portfolio-flow-reports/spec.md#scenario-the-report-is-declared-not-hand-written
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(readFileSync(new URL('../../src/manifest.json', import.meta.url), 'utf8'))
const page = manifest.pages.find((entry) => entry.id === 'ReportPage')

describe('the ReportPage manifest entry', () => {
	it('is a detail page, not a custom one, and names no component', () => {
		expect(page.type).toBe('detail')
		expect(page.component).toBeUndefined()
		expect(page.route).toBe('/reports/custom/:id')
	})

	it('reads the saved report record, so an unreadable one is the not-found state', () => {
		expect(page.config.register).toBe('planninq')
		expect(page.config.schema).toBe('taskReport')
	})

	it('binds every widget to the run endpoint of the record', () => {
		const sources = page.config.widgets.map((widget) => widget.content.endpointSource)
		expect(sources).toHaveLength(3)
		for (const source of sources) {
			expect(source.url).toBe('/apps/planninq/api/reports/@objectId/run')
		}
		expect(sources.map((source) => source.responsePath)).toEqual(['visibility.hidden', 'buckets', 'buckets'])
	})

	it('keeps the owner Edit button in a registered slot', () => {
		expect(page.slots['below-header']).toBe('ReportOwnerActions')
	})
})
