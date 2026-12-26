/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Task editing helpers: the pure parts of creating, editing and deleting a
 * task from the board and the task page (tasks-create-edit-delete).
 *
 * The server stamps `reporter` (TaskReporterGuardListener), so no payload
 * built here carries it.
 *
 * @spec openspec/changes/tasks-create-edit-delete/tasks.md#task-1.1
 */
import { buildMovePatch } from './columnHelpers.js'
import { localDate } from './taskHelpers.js'
import { responsiblePatch, sharedWithPatch } from './taskPeople.js'

/** The fields the task dialog edits, in the order it shows them. */
export const EDITABLE_FIELDS = ['title', 'description', 'status', 'priority']

/** The date-only fields the task dialog and the task page set (tasks-dates). */
export const DATE_FIELDS = ['startDate', 'dueDate']

/** Longest excerpt a board card shows. */
export const EXCERPT_LENGTH = 140

/**
 * A task payload with the create defaults: status `open`, priority `normal`.
 *
 * @param {object} data The fields given.
 * @return {object}
 *
 * @spec openspec/changes/tasks-create-edit-delete/tasks.md#task-1.1
 */
export function withTaskDefaults(data = {}) {
	return { status: 'open', priority: 'normal', ...data }
}

/**
 * A new task at the bottom of a board lane, or in the backlog when there is no lane.
 *
 * @param {{title: string, description?: string, priority?: string, assignedTo?: string, sharedWith?: Array<string>}} fields What was typed.
 * @param {string}        projectId The project UUID.
 * @param {object|null}   column    The lane, or null.
 * @param {Array<object>} laneTasks The lane's cards.
 * @return {object}
 *
 * @spec openspec/changes/tasks-create-edit-delete/tasks.md#task-3.1
 * @spec openspec/changes/tasks-assignment-priority-labels/tasks.md#task-2.1
 */
export function newLaneTask(fields, projectId, column, laneTasks = []) {
	const task = withTaskDefaults({ title: String(fields?.title ?? '').trim(), project: projectId })
	if (fields?.description) {
		task.description = String(fields.description)
	}
	if (fields?.priority) {
		task.priority = fields.priority
	}
	if (fields?.assignedTo) {
		task.assignedTo = String(fields.assignedTo)
	}
	for (const field of DATE_FIELDS) {
		if (fields?.[field]) {
			task[field] = String(fields[field])
		}
	}
	if (fields?.sharedWith?.length) {
		const shared = sharedWithPatch(task, fields.sharedWith).sharedWith
		if (shared?.length) {
			task.sharedWith = shared
		}
	}
	if (!column) {
		return { ...task, column: null }
	}
	return { ...task, ...buildMovePatch(column, laneTasks) }
}

/**
 * The PATCH body for an edit: only the fields that changed. The people
 * fields count only when the dialog showed them (`assignedTo` in the draft).
 *
 * @param {object} task  The stored task.
 * @param {object} draft The dialog's values.
 * @return {object}
 *
 * @spec openspec/changes/tasks-create-edit-delete/tasks.md#task-2.1
 * @spec openspec/changes/tasks-assignment-priority-labels/tasks.md#task-2.1
 */
export function editPatch(task, draft) {
	const patch = changedFields(task, draft)
	if (draft && 'dueDate' in draft) {
		Object.assign(patch, datesPatch(task, draft))
	}
	return Object.assign(patch, peoplePatch(draft, { task, patch }))
}

/**
 * One editable field of the dialog's values, the title trimmed.
 *
 * @param {object} draft The dialog's values.
 * @param {string} field The field name.
 * @return {string|number|boolean} The value, empty when the dialog has none.
 */
function draftValue(draft, field) {
	return field === 'title' ? String(draft?.[field] ?? '').trim() : (draft?.[field] ?? '')
}

/**
 * The editable fields whose draft value differs from the stored task.
 *
 * @param {object} task  The stored task.
 * @param {object} draft The dialog's values.
 * @return {object}
 */
function changedFields(task, draft) {
	const patch = {}
	for (const field of EDITABLE_FIELDS) {
		const value = draftValue(draft, field)
		if (value !== (task?.[field] ?? '')) {
			patch[field] = value
		}
	}
	return patch
}

/**
 * The responsible and shared-with changes, only when the dialog showed people.
 *
 * @param {object} draft The dialog's values.
 * @param {{task: object, patch: object}} edit The stored task and the changes collected so far.
 * @return {object}
 */
function peoplePatch(draft, edit) {
	const { task, patch } = edit
	if (!draft || !('assignedTo' in draft)) {
		return {}
	}
	const responsible = responsiblePatch(task, draft.assignedTo)
	const shared = sharedWithPatch({ ...task, ...patch, ...responsible }, draft.sharedWith || [])
	return { ...responsible, ...shared }
}

/**
 * A plain-text excerpt of a Markdown description for a board card.
 *
 * Strips headings, list markers, emphasis, code marks and link syntax. The
 * card interpolates the result as text, so markup in it is never rendered.
 *
 * @param {string|null} markdown The description.
 * @param {number}      [max]    The longest excerpt.
 * @return {string}
 *
 * @spec openspec/changes/tasks-create-edit-delete/tasks.md#task-3.2
 */
export function descriptionExcerpt(markdown, max = EXCERPT_LENGTH) {
	const text = String(markdown ?? '')
		.replace(/!?\[([^\]]*)\]\([^)]*\)/g, '$1')
		.replace(/^\s{0,3}(#{1,6}|>|[-*+]|\d+\.)\s+/gm, '')
		.replace(/\[[ xX]\]\s+/g, '')
		.replace(/(\*\*|__|\*|_|~~|`)(\S(?:.*?\S)?)\1/g, '$2')
		.replace(/\s+/g, ' ')
		.trim()
	if (text.length <= max) {
		return text
	}
	return text.slice(0, max - 1).trimEnd() + '…'
}

/**
 * Whether the user sees "Delete task": the reporter, the project owner or an admin.
 *
 * @param {object}      task    The task.
 * @param {object|null} project The task's project.
 * @param {{uid: string, isAdmin?: boolean}|null} user The current user.
 * @return {boolean}
 *
 * @spec openspec/changes/tasks-create-edit-delete/tasks.md#task-4.1
 */
export function canDeleteTask(task, project, user) {
	if (!user?.uid) {
		return false
	}
	return user.isAdmin === true || (!!task?.reporter && task.reporter === user.uid) || (!!project?.owner && project.owner === user.uid)
}

/**
 * Why the server refused a delete: `has-time`, `not-allowed` or `failed`.
 *
 * @param {object} body The error body OpenRegister returned.
 * @return {string}
 *
 * @spec openspec/changes/tasks-create-edit-delete/tasks.md#task-1.2
 */
export function deleteRefusal(body) {
	const code = body?.code ?? body?.errors?.code ?? ''
	if (code === 'planninq-task-has-logged-time') {
		return 'has-time'
	}
	if (code === 'planninq-task-delete-not-allowed') {
		return 'not-allowed'
	}
	return 'failed'
}

/**
 * The PATCH body for the dates that changed: the new `YYYY-MM-DD`, or null for
 * a date that was cleared, so no empty string reaches a `format: date` field.
 *
 * @param {object|null} task The stored task.
 * @param {object} draft The edited dates, `''` for none.
 * @return {object}
 *
 * @spec openspec/changes/tasks-dates/specs/task-dates/spec.md#requirement-a-project-member-can-set-a-due-date-without-a-time
 */
export function datesPatch(task, draft) {
	const stored = draftDates(task)
	const edited = draftDates(draft)
	const patch = {}
	for (const field of DATE_FIELDS.filter((name) => name in (draft ?? {}))) {
		if (edited[field] !== stored[field]) {
			patch[field] = edited[field] || null
		}
	}
	return patch
}

/**
 * The dates of a task or draft as the dialog edits them: `YYYY-MM-DD`, or `''` for none.
 *
 * @param {object|null|undefined} task The task or draft.
 * @return {{startDate: string, dueDate: string}}
 *
 * @spec openspec/changes/tasks-dates/specs/task-dates/spec.md#requirement-a-project-member-can-set-a-due-date-without-a-time
 */
export function draftDates(task) {
	return Object.fromEntries(DATE_FIELDS.map((field) => [field, task?.[field] || '']))
}

/**
 * A stored date as the Date a date picker shows, or null.
 *
 * @param {string|null|undefined} value The stored `YYYY-MM-DD`.
 * @return {Date|null}
 *
 * @spec openspec/changes/tasks-dates/specs/task-dates/spec.md#requirement-a-date-only-due-date-keeps-its-day-in-every-time-zone
 */
export function pickerDate(value) {
	return typeof value === 'string' && value !== '' ? localDate(value) : null
}

/**
 * The date a picker chose as the `YYYY-MM-DD` stored on the task, or '' for none.
 *
 * Built from the local calendar parts, never `toISOString()`, which east of UTC
 * would store the day before.
 *
 * @param {Date|null|undefined} date The chosen date.
 * @return {string}
 *
 * @spec openspec/changes/tasks-dates/specs/task-dates/spec.md#requirement-a-date-only-due-date-keeps-its-day-in-every-time-zone
 */
export function storedDate(date) {
	if (!(date instanceof Date) || Number.isNaN(date.getTime())) {
		return ''
	}
	const month = String(date.getMonth() + 1).padStart(2, '0')
	const day = String(date.getDate()).padStart(2, '0')
	return `${date.getFullYear()}-${month}-${day}`
}

/**
 * The quick-add input of one lane. NcTextField puts the test id on the
 * `<input>` itself, so a selector that looks for an input INSIDE the test id
 * finds nothing and focus is lost after every quick add.
 *
 * @param {ParentNode|null|undefined} lane The lane's element.
 * @return {HTMLInputElement|null}
 *
 * @spec openspec/changes/tasks-create-edit-delete/tasks.md#task-3.1
 */
export function quickAddInput(lane) {
	return lane?.querySelector('input[data-testid="quick-add"], [data-testid="quick-add"] input') ?? null
}
