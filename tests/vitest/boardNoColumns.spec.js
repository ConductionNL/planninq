/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * A project board without columns says so and offers its owner the first column.
 *
 * `ProjectBoard` cannot be rendered in planninq's node-only vitest (its mixins come from
 * imports the scene helper does not resolve), so this reads the component's own
 * `mayEditColumns` rule and checks the template wiring of the empty state.
 *
 * @spec openspec/specs/kanban-board/spec.md
 */
import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { loadSfcWithImports } from './support/sfc.js'

const url = new URL('../../src/views/ProjectBoard.vue', import.meta.url)
const { options } = await loadSfcWithImports(url, { vue: async () => ({}) })
const source = readFileSync(url, 'utf8')

/**
 * The rule that lets the owner edit the columns, for a project and an owner flag.
 *
 * @param {{isOwner: boolean, project: object|null}} given Whether the viewer owns the project, and the project.
 * @return {boolean}
 */
function mayEditColumns(given) {
	return options.computed.mayEditColumns.call(given)
}

describe('the board of a project without columns', () => {
	// @spec openspec/specs/kanban-board/spec.md#scenario-empty-board--no-columns-yet
	it('says "No columns yet" in place of the lanes, when the project has no column', () => {
		expect(source).toMatch(/<NcEmptyContent\s+v-else-if="!columns\.length"\s+:name="t\('planninq', 'No columns yet'\)"\s+data-testid="board-no-columns">/)
	})

	// @spec openspec/specs/kanban-board/spec.md#scenario-empty-board--no-columns-yet
	it('offers "Add column" only to someone who may edit the columns and can write', () => {
		expect(source).toMatch(/<template v-if="mayEditColumns && !readOnly" #action>\s*<NcButton variant="primary" data-testid="add-first-column" @click="editingColumn = \{\}">/)
	})

	it('lets the project owner edit the columns, but not a member, and not a project that follows a workflow', () => {
		expect(mayEditColumns({ isOwner: true, project: { title: 'Vergunningen' } })).toBe(true)
		expect(mayEditColumns({ isOwner: true, project: null })).toBe(true)
		expect(mayEditColumns({ isOwner: false, project: { title: 'Vergunningen' } })).toBe(false)
		expect(mayEditColumns({ isOwner: true, project: { workflow: 'wf-1' } })).toBe(false)
	})
})
