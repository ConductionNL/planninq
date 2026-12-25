/*!
 * A person's role on a project, from the project's user and group lists
 * (projects-members-and-roles, Decision 2 and 3).
 *
 * The browser uses it to decide what to show; the server's schema rules
 * decide what is allowed. When a person is in more than one list, the
 * highest role wins.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

import { loadState } from '@nextcloud/initial-state'

/** Roles from lowest to highest. */
export const ROLES = ['none', 'viewer', 'member', 'manager', 'owner']

/** The roles a manager hands out on the Members tab. */
export const ASSIGNABLE_ROLES = ['manager', 'member', 'viewer']

/** The user list and the group list that hold each assignable role. */
export const ROLE_LISTS = {
	manager: { users: 'managers', groups: 'managerGroups' },
	member: { users: 'members', groups: 'memberGroups' },
	viewer: { users: 'viewers', groups: 'viewerGroups' },
}

/**
 * The list a project holds under `field`, or an empty list.
 *
 * @param {object} project The project.
 * @param {string} field The property.
 * @return {Array<string>}
 */
function listOf(project, field) {
	return Array.isArray(project?.[field]) ? project[field] : []
}

/**
 * Whether a list shares an entry with the caller's group ids.
 *
 * @param {Array<string>} list Group ids on the project.
 * @param {Array<string>} groupIds The caller's group ids.
 * @return {boolean}
 */
function anyGroup(list, groupIds) {
	return list.some((gid) => groupIds.includes(gid))
}

/**
 * The caller's Nextcloud group ids, provided through IInitialState.
 *
 * @return {Array<string>}
 *
 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.1
 */
export function currentGroupIds() {
	try {
		const groups = loadState('planninq', 'groups', [])
		return Array.isArray(groups) ? groups.filter((gid) => typeof gid === 'string') : []
	} catch {
		return []
	}
}

/**
 * The highest role a person holds on a project.
 *
 * @param {object|null} project The project.
 * @param {string} uid The user id.
 * @param {Array<string>} groupIds The person's group ids.
 * @return {'owner'|'manager'|'member'|'viewer'|'none'}
 *
 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.1
 */
export function projectRole(project, uid, groupIds = []) {
	if (!project || !uid) {
		return 'none'
	}
	const holds = roleCheck(project, { uid, groups: Array.isArray(groupIds) ? groupIds : [] })
	if (holds({ users: 'owner', groups: 'ownerGroups' })) {
		return 'owner'
	}
	const assigned = ASSIGNABLE_ROLES.find((role) => holds(ROLE_LISTS[role]))
	if (assigned !== undefined) {
		return assigned
	}
	return listOf(project, 'portfolioReaders').includes(uid) ? 'viewer' : 'none'
}

/**
 * Whether a person holds a role on a project: they are on the role's user
 * list, or in one of its groups. The owner is one user, not a list.
 *
 * @param {object} project The project.
 * @param {{uid: string, groups: Array<string>}} member The person and their group ids.
 * @return {function({users: string, groups: string}): boolean} The check, given the fields holding a role's users and groups.
 */
function roleCheck(project, member) {
	return (lists) => {
		const users = lists.users === 'owner' ? [project.owner] : listOf(project, lists.users)
		return users.includes(member.uid) || anyGroup(listOf(project, lists.groups), member.groups)
	}
}

/**
 * Whether a role may change tasks, columns and phases.
 *
 * @param {string} role A role from projectRole.
 * @return {boolean}
 *
 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.3
 */
export function canWrite(role) {
	return ['owner', 'manager', 'member'].includes(role)
}

/**
 * Whether a role may manage the project's members.
 *
 * @param {string} role A role from projectRole.
 * @return {boolean}
 *
 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.3
 */
export function canManageMembers(role) {
	return role === 'owner' || role === 'manager'
}

/**
 * Whether a role may set or clear the owning group: the owner, which includes
 * everyone in the owning group, as the schema's `ownerGroups` update rule does.
 *
 * @param {string} role A role from projectRole.
 * @return {boolean}
 *
 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.1
 */
export function canSetOwnerGroup(role) {
	return role === 'owner'
}

/**
 * The group that owns the project, or null.
 *
 * @param {object} project The project.
 * @return {string|null}
 *
 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.1
 */
export function ownerGroupOf(project) {
	const gid = listOf(project, 'ownerGroups')[0]
	return typeof gid === 'string' && gid !== '' ? gid : null
}

/**
 * The PATCH body that gives one person or group a role: it names only the
 * lists that change, so nothing else on the project is rewritten.
 *
 * @param {object} project The project.
 * @param {string} id The user or group id.
 * @param {'user'|'group'} type Whether the id is a user or a group.
 * @param {'manager'|'member'|'viewer'|null} role The new role, or null to remove.
 * @return {object}
 *
 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.4
 */
export function rolePatch(project, id, type, role) {
	if (role !== null && !ASSIGNABLE_ROLES.includes(role)) {
		throw new Error(`Unknown role: ${role}`)
	}
	const key = type === 'group' ? 'groups' : 'users'
	const patch = {}
	for (const candidate of ASSIGNABLE_ROLES) {
		const field = ROLE_LISTS[candidate][key]
		const before = listOf(project, field)
		const after = candidate === role
			? (before.includes(id) ? before : [...before, id])
			: before.filter((entry) => entry !== id)
		if (after.length !== before.length) {
			patch[field] = after
		}
	}
	return patch
}

/**
 * Whether the board shows the no-access message.
 *
 * OpenRegister answers 404, not 403, for a project its read rules hide (a
 * project you left, or were never on), so a `not-found` from the project
 * fetch means the same thing to the reader. A loaded project the person holds
 * no role on is denied too. A not-found from another fetch while the project
 * is shown is not.
 *
 * @param {{error: (string|null), loading: boolean, activeProject: (object|null)}} store The projects store.
 * An administrator reviews project requests (the lifecycle's approve and
 * reject are theirs), so a `requested` or `rejected` project is open to them
 * although they hold no role on it; OpenRegister already hands it to them.
 *
 * @param {string|undefined} uid The current user id.
 * @param {Array<string>} groupIds The current user's group ids.
 * @param {boolean} isAdmin Whether the current user is an administrator.
 * @return {boolean}
 *
 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.2
 */
export function boardAccessDenied(store, uid, groupIds = [], isAdmin = false) {
	if (!store || store.loading) {
		return false
	}
	if (store.error === 'forbidden') {
		return true
	}
	if (!store.activeProject) {
		return store.error === 'not-found'
	}
	if (isAdmin === true && ['requested', 'rejected'].includes(store.activeProject.status)) {
		return false
	}
	return !!uid && projectRole(store.activeProject, uid, groupIds) === 'none'
}

/**
 * Whether the board shows its loading state instead of the board.
 *
 * Only while the board's own project is not loaded yet. Another read through
 * the store, such as the project list a move or copy dialog on the board
 * fetches, also sets `loading`; hiding the board then unmounted that dialog,
 * which fetched again on its next mount, so the board never came back.
 *
 * @param {{loading: boolean, activeProject: (object|null)}} store The projects store.
 * @param {string} projectId The project the board shows.
 * @return {boolean}
 *
 * @spec openspec/changes/tasks-move-between-projects/tasks.md#task-3.1
 */
export function boardLoading(store, projectId) {
	if (!store || !store.loading) {
		return false
	}
	return String(store.activeProject?.id ?? '') !== String(projectId ?? '')
}
