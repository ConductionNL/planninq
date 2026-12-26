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
 * The one grouped section of a saved report.
 *
 * @param {object} source A taskReport
 * @return {object} The section
 * @spec openspec/changes/task-reports-on-engine/specs/custom-reports/spec.md#requirement-a-saved-report-is-a-report-template-on-openregisters-engine
 */
export function templateSection(source) {
	const aggregate = reportDataSource(source, null).aggregate
	const section = { key: 'tasks', title: source.title || '', type: 'grouped', groupBy: aggregate.groupBy, metric: aggregate.metric }
	if (aggregate.metric === 'sum') {
		section.field = aggregate.sumField
	}
	section['x-planninq-display'] = REPORT_DISPLAYS.includes(source.display) ? source.display : 'table'
	return section
}

/**
 * The data source filters: the equality filters plus the report's projects.
 *
 * @param {object} source A taskReport
 * @return {object} Field to value; `project` is a list
 * @spec openspec/changes/task-reports-on-engine/specs/custom-reports/spec.md#requirement-a-saved-report-is-a-report-template-on-openregisters-engine
 */
export function templateFilters(source) {
	const filters = equalityFilters(source.filters)
	const projects = (Array.isArray(source.projects) ? source.projects : []).filter((project) => typeof project === 'string' && project !== '')
	if (projects.length > 0) {
		filters.project = projects
	}
	return filters
}

/**
 * Who owns and reads the template: the report's own rule (design D3).
 *
 * @param {object} source A taskReport
 * @return {{owner: string|undefined, shared: string, readers: string[], readerGroups: string[]}}
 * @spec openspec/changes/task-reports-on-engine/specs/custom-reports/spec.md#requirement-a-saved-report-is-a-report-template-on-openregisters-engine
 */
export function templateSharing(source) {
	const shared = source.shared === 'readers'
	const list = (value) => (shared && Array.isArray(value) ? [...value] : [])
	return { owner: source.owner, shared: shared ? 'readers' : 'private', readers: list(source.readers), readerGroups: list(source.readerGroups) }
}

/**
 * A report's id, from the object itself or its `@self` block.
 *
 * @param {object} source A taskReport
 * @return {string|undefined}
 * @spec openspec/changes/task-reports-on-engine/specs/custom-reports/spec.md#requirement-a-saved-report-is-a-report-template-on-openregisters-engine
 */
export function reportId(source) {
	return source.id ?? source['@self']?.id ?? source.uuid
}

/**
 * The template's name, description and slug; the slug carries the report's id
 * so a second run of the move finds the template it made.
 *
 * @param {object} source A taskReport
 * @return {{name: string, description: string, slug?: string}}
 * @spec openspec/changes/task-reports-on-engine/specs/custom-reports/spec.md#requirement-a-saved-report-is-a-report-template-on-openregisters-engine
 */
export function templateHeader(source) {
	const header = { name: source.title || '', description: source.description || '' }
	const id = reportId(source)
	if (id) {
		header.slug = `${TEMPLATE_SLUG_PREFIX}${id}`
	}
	return header
}

/**
 * The report template for a saved report.
 *
 * @param {object} report A taskReport: title, description, owner, shared, readers, readerGroups, projects, filters, groupBy, metric, sumField, display
 * @return {object} A report-templates object
 * @spec openspec/changes/task-reports-on-engine/specs/custom-reports/spec.md#requirement-a-saved-report-is-a-report-template-on-openregisters-engine
 */
export function taskReportToTemplate(report) {
	const source = report || {}
	return {
		...templateHeader(source),
		app: 'planninq',
		dataSource: { register: 'planninq', schema: 'task', filters: templateFilters(source) },
		dateField: '_created',
		sections: [templateSection(source)],
		formats: [...TEMPLATE_FORMATS],
		...templateSharing(source),
	}
}
