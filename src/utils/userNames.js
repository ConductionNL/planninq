/*!
 * Display names of Nextcloud users, for pages that list people by name.
 *
 * Reads Nextcloud's own autocomplete endpoint, which every signed-in user may
 * call, and falls back to the user id when a name does not resolve. The
 * caller's own name comes from the session: autocomplete never returns it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

import { getCurrentUser } from '@nextcloud/auth'
import { generateOcsUrl } from '@nextcloud/router'

const cache = new Map()

/**
 * The display name of one user.
 *
 * @param {string} uid The user id.
 * @return {Promise<string>}
 *
 * @spec openspec/changes/projects-overview-logs-risks/tasks.md#task-1.2
 */
export async function displayName(uid) {
	if (!uid) {
		return ''
	}
	// Nextcloud's autocomplete never returns the caller, so the caller's own
	// name comes from the session (live pass P6).
	const me = getCurrentUser()
	if (me?.uid === uid && me.displayName) {
		return me.displayName
	}
	if (!cache.has(uid)) {
		cache.set(uid, (async () => {
			try {
				const url = generateOcsUrl('/core/autocomplete/get') + '?' + new URLSearchParams({ search: uid, itemType: '', itemId: '', 'shareTypes[]': '0', limit: '10', format: 'json' })
				const response = await fetch(url, { headers: { 'OCS-APIRequest': 'true', Accept: 'application/json' } })
				const body = response.ok ? await response.json() : null
				const match = (body?.ocs?.data || []).find((user) => user?.id === uid)
				return match?.label || uid
			} catch {
				return uid
			}
		})())
	}
	return cache.get(uid)
}

/**
 * Display names for a list of users, keyed by user id.
 *
 * @param {Array<string>} uids The user ids.
 * @return {Promise<object>}
 *
 * @spec openspec/changes/projects-overview-logs-risks/tasks.md#task-1.2
 */
export async function displayNames(uids = []) {
	const names = await Promise.all((uids || []).map((uid) => displayName(uid)))
	return Object.fromEntries((uids || []).map((uid, i) => [uid, names[i]]))
}

const groupCache = new Map()

/**
 * The name of one Nextcloud group, through the same autocomplete endpoint
 * (share type 1), falling back to the group id.
 *
 * @param {string} gid The group id.
 * @return {Promise<string>}
 *
 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-3.2
 */
export async function groupName(gid) {
	if (!gid) {
		return ''
	}
	if (!groupCache.has(gid)) {
		groupCache.set(gid, (async () => {
			try {
				const url = generateOcsUrl('/core/autocomplete/get') + '?' + new URLSearchParams({ search: gid, itemType: '', itemId: '', 'shareTypes[]': '1', limit: '10', format: 'json' })
				const response = await fetch(url, { headers: { 'OCS-APIRequest': 'true', Accept: 'application/json' } })
				const body = response.ok ? await response.json() : null
				const match = (body?.ocs?.data || []).find((group) => group?.id === gid && group?.source === 'groups')
				return match?.label || gid
			} catch {
				return gid
			}
		})())
	}
	return groupCache.get(gid)
}

/**
 * Names for a list of groups, keyed by group id.
 *
 * @param {Array<string>} gids The group ids.
 * @return {Promise<object>}
 *
 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-3.2
 */
export async function groupNames(gids = []) {
	const names = await Promise.all((gids || []).map((gid) => groupName(gid)))
	return Object.fromEntries((gids || []).map((gid, i) => [gid, names[i]]))
}
