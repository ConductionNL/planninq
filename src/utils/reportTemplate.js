// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * A saved task report as an OpenRegister report template: one data source over
 * Planninq's tasks and one grouped section. The save path and the one-off move
 * of existing reports share this definition (design D1 of task-reports-on-engine).
 *
 * @spec openspec/changes/task-reports-on-engine/specs/custom-reports/spec.md#requirement-a-saved-report-is-a-report-template-on-openregisters-engine
 */
import { equalityFilters, REPORT_DISPLAYS, reportDataSource } from './reportBuilder.js'

/** The engine formats a task report offers. */
export const TEMPLATE_FORMATS = ['csv', 'xlsx', 'ods', 'html', 'pdf']

/** The prefix of a template slug; the report's uuid follows it. */
export const TEMPLATE_SLUG_PREFIX = 'task-report-'

/**
 * The report template for a saved report.
 *
 * @param {object} report A taskReport: title, description, owner, shared, readers, readerGroups, projects, filters, groupBy, metric, sumField, display
 * @return {object} A report-templates object
 * @spec openspec/changes/task-reports-on-engine/specs/custom-reports/spec.md#requirement-a-saved-report-is-a-report-template-on-openregisters-engine
 */
export function taskReportToTemplate(report) {
	const source = report || {}
	const aggregate = reportDataSource(source, null).aggregate
	const id = source.id ?? source['@self']?.id ?? source.uuid
	const section = { key: 'tasks', title: source.title || '', type: 'grouped', groupBy: aggregate.groupBy, metric: aggregate.metric }
	if (aggregate.metric === 'sum') {
		section.field = aggregate.sumField
	}
	section['x-planninq-display'] = REPORT_DISPLAYS.includes(source.display) ? source.display : 'table'

	const filters = equalityFilters(source.filters)
	const projects = (Array.isArray(source.projects) ? source.projects : []).filter((project) => typeof project === 'string' && project !== '')
	if (projects.length > 0) {
		filters.project = projects
	}

	const template = {
		name: source.title || '',
		description: source.description || '',
		app: 'planninq',
		dataSource: { register: 'planninq', schema: 'task', filters },
		dateField: '_created',
		sections: [section],
		formats: [...TEMPLATE_FORMATS],
		owner: source.owner,
		shared: source.shared === 'readers' ? 'readers' : 'private',
		readers: source.shared === 'readers' && Array.isArray(source.readers) ? [...source.readers] : [],
		readerGroups: source.shared === 'readers' && Array.isArray(source.readerGroups) ? [...source.readerGroups] : [],
	}
	if (id) {
		template.slug = `${TEMPLATE_SLUG_PREFIX}${id}`
	}
	return template
}
