// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Pure helpers for reports a user builds (portfolio-flow-reports section 3).
 * A report stores a query, never results: the page turns it into the same
 * `dataSource.aggregate` the manifest dashboards use, and OpenRegister runs
 * it with the viewer's own rights. Only equality filters are built, because
 * OpenRegister's aggregation silently ignores any other operator.
 *
 * @spec openspec/changes/archive/2026-10-01-portfolio-flow-reports/tasks.md#task-3.2
 */

/** Task fields a report may filter on, by equality only. */
export const REPORT_FILTER_FIELDS = ['status', 'priority', 'assignedTo', 'labels', 'column', 'issueType']

/** Fields a report may group by. */
export const REPORT_GROUP_BY = ['status', 'priority', 'assignedTo', 'labels', 'project', 'column']

/** Fields a report may sum. */
export const REPORT_SUM_FIELDS = ['storyPoints', 'estimatedDuration']

/** How a report is shown. */
export const REPORT_DISPLAYS = ['table', 'bar', 'donut']

/**
 * The equality filters of a report: known fields with a scalar value only.
 *
 * @param {object} filters Field to value
 * @return {object}
 * @spec openspec/changes/archive/2026-10-01-portfolio-flow-reports/tasks.md#task-3.2
 */
export function equalityFilters(filters) {
	const out = {}
	for (const [field, value] of Object.entries(filters || {})) {
		if (!REPORT_FILTER_FIELDS.includes(field)) {
			continue
		}
		if (typeof value === 'string' && value !== '') {
			out[field] = value
		} else if (typeof value === 'number' || typeof value === 'boolean') {
			out[field] = value
		}
	}
	return out
}

/**
 * The widget dataSource for one project of a report.
 *
 * @param {object} report The report: filters, groupBy, metric, sumField
 * @param {string} projectId One project the viewer can read
 * @return {object}
 * @spec openspec/changes/archive/2026-10-01-portfolio-flow-reports/tasks.md#task-3.2
 */
export function reportDataSource(report, projectId) {
	const aggregate = { groupBy: REPORT_GROUP_BY.includes(report.groupBy) ? report.groupBy : 'status', metric: report.metric === 'sum' ? 'sum' : 'count' }
	if (aggregate.metric === 'sum') {
		aggregate.sumField = REPORT_SUM_FIELDS.includes(report.sumField) ? report.sumField : 'storyPoints'
	}
	return {
		register: 'planninq',
		schema: 'task',
		filter: { ...equalityFilters(report.filters), project: projectId },
		aggregate,
	}
}

/**
 * How many of a report's projects the viewer cannot read.
 *
 * @param {string[]} reportProjects The report's projects
 * @param {string[]} readable The projects the viewer can read
 * @return {{hidden: number, total: number, visible: string[]}}
 * @spec openspec/changes/archive/2026-10-01-portfolio-flow-reports/tasks.md#task-3.3
 */
export function visibleProjects(reportProjects, readable) {
	const can = new Set(readable || [])
	const visible = (reportProjects || []).filter((id) => can.has(id))
	return { hidden: (reportProjects || []).length - visible.length, total: (reportProjects || []).length, visible }
}

/**
 * Reports split into the viewer's own and the ones others shared.
 *
 * @param {Array<object>} reports Reports the viewer can read
 * @param {string|undefined} uid The viewer
 * @return {{mine: Array<object>, shared: Array<object>}}
 * @spec openspec/changes/archive/2026-10-01-portfolio-flow-reports/tasks.md#task-3.3
 */
export function splitReports(reports, uid) {
	const list = (reports || []).map((report) => ({ ...report, id: report.id ?? report['@self']?.id }))
	const byTitle = (a, b) => String(a.title || '').localeCompare(String(b.title || ''))
	return {
		mine: list.filter((report) => report.owner === uid).sort(byTitle),
		shared: list.filter((report) => report.owner !== uid && report.shared === 'readers').sort(byTitle),
	}
}
