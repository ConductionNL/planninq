/*!
 * The admin's list of work types, as the settings carry it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-24-time-timer-and-work-type/tasks.md#task-2.1
 */

/**
 * The work type names from the stored setting: a JSON list, or a list already.
 * Anything else, blank names and repeats read as nothing.
 *
 * @param {string|Array|undefined} raw The `work_types` setting.
 * @return {Array<string>}
 *
 * @spec openspec/changes/archive/2026-11-24-time-timer-and-work-type/tasks.md#task-2.3
 */
export function workTypeNames(raw) {
	const list = storedList(raw)
	const names = []
	for (const name of list) {
		if (isNewName(name, names)) {
			names.push(name.trim())
		}
	}
	return names
}

/**
 * The stored setting as a list: parsed when it is JSON text, empty when it is no list.
 *
 * @param {string|Array|undefined} raw The `work_types` setting.
 * @return {Array}
 */
function storedList(raw) {
	let list = raw
	if (typeof raw === 'string') {
		try {
			list = JSON.parse(raw)
		} catch {
			return []
		}
	}
	return Array.isArray(list) ? list : []
}

/**
 * Whether a name is a non-blank string not yet in the list, ignoring case.
 *
 * @param {unknown} name The candidate.
 * @param {Array<string>} names The names kept so far.
 * @return {boolean}
 */
function isNewName(name, names) {
	if (typeof name !== 'string' || name.trim() === '') {
		return false
	}
	const lower = name.trim().toLowerCase()
	return !names.some((n) => n.toLowerCase() === lower)
}

/**
 * The list after renaming one type; the new name keeps the old one's place.
 *
 * @param {Array<string>} names The current names.
 * @param {string} from The name to rename.
 * @param {string} to The new name.
 * @return {Array<string>|null} The new list, or null when the new name is blank or already taken.
 *
 * @spec openspec/changes/archive/2026-11-24-time-timer-and-work-type/tasks.md#task-2.1
 */
export function renameWorkType(names, from, to) {
	const target = (to || '').trim()
	if (target === '' || names.some((n) => n !== from && n.toLowerCase() === target.toLowerCase())) {
		return null
	}
	return names.map((n) => (n === from ? target : n))
}

/**
 * The list with one more type at the end.
 *
 * @param {Array<string>} names The current names.
 * @param {string} name The name to add.
 * @return {Array<string>|null} The new list, or null when the name is blank or already there.
 *
 * @spec openspec/changes/archive/2026-11-24-time-timer-and-work-type/tasks.md#task-2.1
 */
export function addWorkType(names, name) {
	const target = (name || '').trim()
	if (target === '' || names.some((n) => n.toLowerCase() === target.toLowerCase())) {
		return null
	}
	return [...names, target]
}
