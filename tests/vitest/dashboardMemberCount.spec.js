/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Vitest unit test for the dashboard's "Projects I am in" figure: it counts the
 * projects the viewer is a member of, never every project the viewer may read,
 * so an admin who is in two of ten projects sees 2.
 *
 * @spec openspec/specs/my-work/spec.md#scenario-an-admins-count
 * @e2e my-work::an-admins-count
 */
import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(readFileSync(new URL('../../src/manifest.json', import.meta.url), 'utf8'))

/**
 * Every widget in the manifest, however deeply nested.
 *
 * @param {unknown} node The part of the manifest to search.
 * @param {Array<object>} found The widgets collected so far.
 * @return {Array<object>} The widgets with an `id`.
 */
function widgets(node, found = []) {
	if (Array.isArray(node)) {
		node.forEach((item) => widgets(item, found))
	} else if (node && typeof node === 'object') {
		if (typeof node.id === 'string' && node.content) {
			found.push(node)
		}
		Object.values(node).forEach((item) => widgets(item, found))
	}
	return found
}

describe('dashboard figure "Projects I am in"', () => {
	const figure = widgets(manifest).find((widget) => widget.id === 'kpi-member-projects')

	it('is on the dashboard', () => {
		expect(figure).toBeDefined()
		expect(figure.content.label).toBe('Projects I am in')
	})

	it('counts only the projects the viewer is a member of', () => {
		expect(figure.content.source.metric).toBe('count')
		expect(figure.content.source.filter.members).toBe('@me')
	})

	it('does not widen to every readable project for an admin', () => {
		const filter = figure.content.source.filter
		expect(filter).not.toHaveProperty('status')
		expect(Object.keys(filter).sort()).toEqual(['isTemplate', 'members'])
		expect(filter.isTemplate).toBe(false)
	})
})
