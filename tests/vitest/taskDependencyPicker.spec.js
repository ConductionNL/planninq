/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Which tasks the dependency picker offers (same project, never the task itself) and the link
 * the picker's choice builds. The derived blocked state is covered by taskHelpers.golden.spec.js.
 *
 * @spec openspec/changes/task-dependencies/specs/task-dependencies/spec.md
 */

import { describe, expect, it } from 'vitest'
import { dependencyPickerCandidates, isBlocked, newLinkFor } from '../../src/utils/taskHelpers.js'

describe('dependencyPickerCandidates', () => {
	const current = { id: 'A', project: 'P1' }
	const tasks = [
		{ id: 'A', project: 'P1' }, // self: excluded
		{ id: 'B', project: 'P1' }, // same project: included
		{ id: 'C', project: 'P2' }, // other project: excluded
		{ '@self': { id: 'D' }, project: 'P1' }, // OR-shaped, same project: included
	]

	it('excludes self and other-project tasks', () => {
		const ids = dependencyPickerCandidates(current, tasks).map((t) => t.id || t['@self']?.id)
		expect(ids).toEqual(['B', 'D'])
	})

	it('returns empty for a null current task', () => {
		expect(dependencyPickerCandidates(null, tasks)).toEqual([])
	})
})

describe('newLinkFor', () => {
	it('builds a blocker for "Blocked by" and puts this task first for a related link', () => {
		expect(newLinkFor('B', 'X', 'blocks')).toEqual({ blocker: 'X', blocked: 'B', type: 'blocks' })
		expect(newLinkFor('B', 'X', 'relates')).toEqual({ blocker: 'B', blocked: 'X', type: 'relates' })
	})

	it('a related link does not block', () => {
		const edges = [
			{ id: 'e2', blocker: 'B', blocked: 'C', type: 'blocks' },
			{ id: 'e3', blocker: 'B', blocked: 'D', type: 'relates' },
		]
		expect(isBlocked('D', edges, { B: 'open', D: 'open' })).toBe(false)
		expect(isBlocked('C', edges, { B: 'open', C: 'open' })).toBe(true)
	})
})
