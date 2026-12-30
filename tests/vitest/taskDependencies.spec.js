/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The dependencies of a task on its page: what blocks it (with a banner for the blockers that
 * are still open), what it blocks, the related links that never block, a picker that offers
 * same-project tasks not yet blocking it, and the error the store reports.
 *
 * @spec openspec/changes/planning-dependencies-on-task-page/tasks.md#task-3.2
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const DEPENDENCIES = new URL('../../src/components/TaskDependencies.vue', import.meta.url)

const task = { id: 'a', project: 'p1', title: 'Open the doors' }
const projectTasks = [
	task,
	{ id: 'b', project: 'p1', title: 'Hang banners', status: 'open' },
	{ id: 'c', project: 'p1', title: 'Print flyers', status: 'done' },
	{ id: 'd', project: 'p1', title: 'Thank the crew', status: 'open' },
	{ id: 'e', project: 'p1', title: 'Book the stage', status: 'open' },
]

/**
 * Render the task's dependencies with the edges the store holds.
 *
 * @param {Array<object>} edges The dependency edges.
 * @param {object} extra The store's error and the props.
 * @return {Promise<string>} The rendered HTML.
 */
async function render(edges = [], extra = {}) {
	const { error = '', props = {} } = extra
	const modules = {
		'@nextcloud/l10n': {
			translate: (_app, text) => text,
			translatePlural: (_app, one, many, count) => (count === 1 ? one : many),
		},
		'../store/dependencies.js': { useDependenciesStore: () => ({ edges, error }) },
	}
	const { html } = await renderScene(DEPENDENCIES, { modules, props: { task, projectTasks, ...props } })
	return html
}

describe('the task dependencies', () => {
	it('says there is nothing blocking and nothing blocked when the task has no links', async () => {
		const html = await render()

		expect(html).toContain('No blocking tasks.')
		expect(html).toContain('This task blocks no other tasks.')
		expect(html).not.toContain('task-dependencies__banner')
		expect(html).not.toContain('data-testid="task-links-related"')
	})

	it('lists the tasks that block this one by title, each with a remove button, and warns about the open ones', async () => {
		const html = await render([
			{ id: 'e1', blocker: 'b', blocked: 'a' },
			{ id: 'e2', blocker: 'c', blocked: 'a' },
		])

		expect(html).toContain('Hang banners')
		expect(html).toContain('Print flyers')
		expect(html.match(/aria-label="Remove dependency"/g)).toHaveLength(2)
		expect(html).toContain('is-open')
		expect(html).toContain('is-done')
		expect(html).toContain('This task is blocked by {count} unfinished task.')
		expect(html).not.toContain('No blocking tasks.')
	})

	it('uses the plural sentence when several unfinished tasks block it, and no banner when the blockers are done', async () => {
		const several = await render([
			{ id: 'e1', blocker: 'b', blocked: 'a' },
			{ id: 'e2', blocker: 'd', blocked: 'a' },
		])
		const done = await render([{ id: 'e2', blocker: 'c', blocked: 'a' }])

		expect(several).toContain('This task is blocked by {count} unfinished tasks.')
		expect(done).not.toContain('task-dependencies__banner')
	})

	it('lists the tasks this one blocks, and they do not count towards the banner', async () => {
		const html = await render([{ id: 'e3', blocker: 'a', blocked: 'd' }])

		expect(html).toContain('Thank the crew')
		expect(html).not.toContain('This task blocks no other tasks.')
		expect(html).toContain('No blocking tasks.')
		expect(html).not.toContain('task-dependencies__banner')
	})

	it('shows related links with their type in words, from either side, and never as blockers', async () => {
		const html = await render([
			{ id: 'e4', blocker: 'a', blocked: 'b', type: 'relates' },
			{ id: 'e5', blocker: 'd', blocked: 'a', type: 'duplicates' },
		])

		expect(html).toContain('data-testid="task-links-related"')
		expect(html).toContain('Relates to: Hang banners')
		expect(html).toContain('Duplicates: Thank the crew')
		expect(html.match(/aria-label="Remove link"/g)).toHaveLength(2)
		expect(html).toContain('No blocking tasks.')
		expect(html).not.toContain('task-dependencies__banner')
	})

	it('names a task that is not in the project tasks by its id, with an unknown status', async () => {
		const html = await render([{ id: 'e6', blocker: 'zz', blocked: 'a' }])

		expect(html).toContain('>zz<')
		expect(html).toContain('is-unknown')
	})

	it('ignores links between other tasks', async () => {
		const html = await render([{ id: 'e7', blocker: 'b', blocked: 'd' }])

		expect(html).toContain('No blocking tasks.')
		expect(html).toContain('This task blocks no other tasks.')
	})

	it('has a link type picker, a task picker and an Add button that waits for a picked task', async () => {
		const html = await render()

		expect(html).toContain('data-testid="task-link-type"')
		expect(html).toContain('data-testid="task-link-picker"')
		expect(html).toMatch(/data-testid="task-link-add"[^>]*:disabled="true"|:disabled="true"[^>]*data-testid="task-link-add"/)
	})

	it('shows the error the store reports, as an alert, only when there is one', async () => {
		const quiet = await render()
		const loud = await render([], { error: 'That would make a cycle.' })

		expect(quiet).not.toContain('data-testid="task-link-error"')
		expect(loud).toContain('role="alert"')
		expect(loud).toContain('That would make a cycle.')
	})
})
