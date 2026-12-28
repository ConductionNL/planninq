/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * A saved task report mapped onto an OpenRegister report template.
 *
 * @spec openspec/changes/task-reports-on-engine/specs/custom-reports/spec.md#requirement-a-saved-report-is-a-report-template-on-openregisters-engine
 */
import { describe, expect, it } from 'vitest'
import { REPORT_GROUP_BY } from '../../src/utils/reportBuilder.js'
import { taskReportToTemplate, TEMPLATE_FORMATS } from '../../src/utils/reportTemplate.js'

const saved = {
	id: 'a1b2',
	title: 'Open points per status',
	description: 'For the Monday stand-up',
	owner: 'jan',
	shared: 'readers',
	readers: ['jan', 'piet'],
	readerGroups: ['team-wegen'],
	projects: ['p-omgevingsvisie', 'p-wegbeheer'],
	filters: { status: 'open' },
	groupBy: 'status',
	metric: 'sum',
	sumField: 'storyPoints',
	display: 'bar',
}

describe('taskReportToTemplate', () => {
	it('maps one saved report onto one template with one grouped section', () => {
		const template = taskReportToTemplate(saved)
		expect(template).toMatchObject({
			name: 'Open points per status',
			description: 'For the Monday stand-up',
			slug: 'task-report-a1b2',
			app: 'planninq',
			dataSource: { register: 'planninq', schema: 'task', filters: { status: 'open', project: ['p-omgevingsvisie', 'p-wegbeheer'] } },
			dateField: '_created',
			owner: 'jan',
			shared: 'readers',
			readers: ['jan', 'piet'],
			readerGroups: ['team-wegen'],
		})
		expect(template.sections).toEqual([
			{ key: 'tasks', title: 'Open points per status', type: 'grouped', groupBy: 'status', metric: 'sum', field: 'storyPoints', 'x-planninq-display': 'bar' },
		])
		expect(template.formats).toEqual(TEMPLATE_FORMATS)
	})

	it('counts without a field', () => {
		const section = taskReportToTemplate({ ...saved, metric: 'count' }).sections[0]
		expect(section.metric).toBe('count')
		expect(section).not.toHaveProperty('field')
	})

	it.each(REPORT_GROUP_BY)('keeps the grouping %s', (groupBy) => {
		expect(taskReportToTemplate({ ...saved, groupBy }).sections[0].groupBy).toBe(groupBy)
	})

	it('falls back as the builder does for unknown values', () => {
		const template = taskReportToTemplate({ ...saved, groupBy: 'secretField', metric: 'median', filters: { password: 'x', status: ['open', 'done'] }, display: 'pie' })
		expect(template.sections[0]).toMatchObject({ groupBy: 'status', metric: 'count', 'x-planninq-display': 'table' })
		expect(template.dataSource.filters).toEqual({ project: ['p-omgevingsvisie', 'p-wegbeheer'] })
	})

	it('sums story points when the sum field is unknown', () => {
		expect(taskReportToTemplate({ ...saved, sumField: 'hourlyRate' }).sections[0].field).toBe('storyPoints')
	})

	it('copies no readers for a private report and no project filter without projects', () => {
		const template = taskReportToTemplate({ ...saved, shared: 'private', projects: [] })
		expect(template).toMatchObject({ shared: 'private', readers: [], readerGroups: [] })
		expect(template.dataSource.filters).not.toHaveProperty('project')
	})

	it('reads the id from @self and leaves the slug out without one', () => {
		const { id, ...withoutId } = saved
		expect(taskReportToTemplate({ ...withoutId, '@self': { id: 'c3d4' } }).slug).toBe('task-report-c3d4')
		expect(taskReportToTemplate(withoutId)).not.toHaveProperty('slug')
		expect(taskReportToTemplate(null)).toMatchObject({ name: '', app: 'planninq', sections: [{ groupBy: 'status', metric: 'count' }] })
	})
})
