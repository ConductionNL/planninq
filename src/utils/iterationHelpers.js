/*!
 * Pure helpers for iterations (sprints): named time boxes of one project that
 * its tasks are planned into (iterations).
 *
 * A task points at no iteration or one. Closing an iteration is a server
 * action that appends a versioned snapshot; a closed iteration's progress is
 * its last snapshot, so later edits to its tasks do not rewrite it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/iterations/tasks.md#task-3.1
 */

import { refId } from './roadmapHelpers.js'

/** The states of an iteration, in their order. */
export const ITERATION_STATES = ['planned', 'active', 'closed']

/** Task statuses that count as finished in an iteration. */
const FINISHED = ['done', 'cancelled']

/**
 * The tasks planned in an iteration.
 *
 * @param {object} iteration The iteration.
 * @param {Array<object>} tasks The project's tasks.
 * @return {Array<object>}
 *
 * @spec openspec/changes/iterations/tasks.md#task-3.1
 */
export function iterationTasks(iteration, tasks) {
	const id = refId(iteration)
	return (tasks || []).filter((task) => id !== '' && refId(task.iteration) === id)
}

/**
 * The last snapshot of an iteration, or null when it was never closed.
 *
 * @param {object} iteration The iteration.
 * @return {object|null}
 *
 * @spec openspec/changes/iterations/tasks.md#task-3.1
 */
export function lastSnapshot(iteration) {
	const snapshots = Array.isArray(iteration?.snapshots) ? iteration.snapshots.filter((entry) => entry && typeof entry === 'object') : []
	if (snapshots.length === 0) {
		return null
	}
	return [...snapshots].sort((a, b) => Number(a.version || 0) - Number(b.version || 0))[snapshots.length - 1]
}

/**
 * Progress of an iteration: for a closed one its last snapshot, else done or
 * cancelled tasks out of all tasks planned in it.
 *
 * @param {object} iteration The iteration.
 * @param {Array<object>} tasks The project's tasks.
 * @return {{done: number, total: number, snapshot: boolean}}
 *
 * @spec openspec/changes/iterations/tasks.md#task-3.1
 */
export function iterationProgress(iteration, tasks) {
	const snapshot = iteration?.status === 'closed' ? lastSnapshot(iteration) : null
	if (snapshot) {
		return { done: Number(snapshot.done) || 0, total: Number(snapshot.total) || 0, snapshot: true }
	}
	const planned = iterationTasks(iteration, tasks)
	return { done: planned.filter((task) => FINISHED.includes(task.status)).length, total: planned.length, snapshot: false }
}

/**
 * Iterations in start-date order, undated ones last, then by name.
 *
 * @param {Array<object>} iterations The iterations.
 * @return {Array<object>} A sorted copy.
 *
 * @spec openspec/changes/iterations/tasks.md#task-3.1
 */
export function sortIterations(iterations) {
	return [...(iterations || [])].sort((a, b) => {
		const x = a.startDate || '￿'
		const y = b.startDate || '￿'
		return x < y ? -1 : (x > y ? 1 : String(a.name || '').localeCompare(String(b.name || '')))
	})
}

/**
 * The iterations a task may be planned in: open (planned or active)
 * iterations of its own project, plus its current one.
 *
 * @param {object} task The task.
 * @param {Array<object>} iterations The project's iterations.
 * @return {Array<object>}
 *
 * @spec openspec/changes/iterations/tasks.md#task-3.1
 */
export function iterationChoices(task, iterations) {
	const project = refId(task?.project)
	const current = refId(task?.iteration)
	return sortIterations((iterations || []).filter((iteration) => refId(iteration.project) === project
		&& ((iteration.status || 'planned') !== 'closed' || refId(iteration) === current)))
}

/**
 * The fields a save of an iteration form sends. Status and snapshots are left
 * out: a new iteration starts planned, and closing is the server's action.
 *
 * @param {{name: string, goal?: string, startDate?: string, endDate?: string}} form The form values.
 * @param {string} projectId The project UUID.
 * @return {object}
 *
 * @spec openspec/changes/iterations/tasks.md#task-3.1
 */
export function iterationPayload(form, projectId) {
	return {
		name: String(form?.name || '').trim(),
		project: projectId,
		goal: String(form?.goal || '').trim() || null,
		startDate: form?.startDate || null,
		endDate: form?.endDate || null,
	}
}

/**
 * Why an iteration form cannot be saved, or '' when it can.
 *
 * @param {{name: string, startDate?: string, endDate?: string}} form The form values.
 * @return {string} 'name', 'dates' or ''.
 *
 * @spec openspec/changes/iterations/tasks.md#task-3.1
 */
export function iterationFormProblem(form) {
	if (String(form?.name || '').trim() === '') {
		return 'name'
	}
	if (form?.startDate && form?.endDate && String(form.endDate) < String(form.startDate)) {
		return 'dates'
	}
	return ''
}
