/*!
 * The dashboard's "Projects I am in" figure counts the signed-in user's own
 * projects, for an admin as for anyone else: its source filters on
 * `members: "@me"`, which the app root resolves to the signed-in user, never
 * on a role, and it leaves out project templates. The count itself is
 * OpenRegister's; this pins the declaration that makes an admin's figure the
 * number of projects they are a member of rather than every project.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/my-work/spec.md#requirement-projects-i-am-in-counts-only-my-projects
 *
 *   @e2e my-work::an-admins-count
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(readFileSync(new URL('../../src/manifest.json', import.meta.url), 'utf8'))

/**
 * Every object in the manifest tree that has the given id.
 *
 * @param {*} node Any manifest value
 * @param {string} id The widget id to find
 * @param {Array} found The matches so far
 * @return {Array}
 */
function widgetsWithId(node, id, found = []) {
	if (Array.isArray(node)) {
		node.forEach((child) => widgetsWithId(child, id, found))
	} else if (node && typeof node === 'object') {
		if (node.id === id) {
			found.push(node)
		}
		Object.values(node).forEach((child) => widgetsWithId(child, id, found))
	}
	return found
}

describe('the "Projects I am in" dashboard figure', () => {
	const matches = widgetsWithId(manifest, 'kpi-member-projects')
	const widget = matches[0]

	it('is declared once, as a count of projects in the planninq register', () => {
		expect(matches).toHaveLength(1)
		expect(widget.content.label).toBe('Projects I am in')
		expect(widget.content.source).toMatchObject({
			register: 'planninq',
			schema: 'project',
			metric: 'count',
		})
	})

	it('counts the projects whose members include the signed-in user, admin or not', () => {
		const filter = widget.content.source.filter
		expect(filter.members).toBe('@me')
		// A role-based clause would make an admin's figure every project.
		expect(Object.keys(filter).sort()).toEqual(['isTemplate', 'members'])
	})

	it('leaves out project templates', () => {
		expect(widget.content.source.filter.isTemplate).toBe(false)
	})
})
