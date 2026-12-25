/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { generateUrl } from '@nextcloud/router'
import { useObjectStore } from './modules/object.js'
import { useSettingsStore } from './modules/settings.js'
import { useObjectStore as useConductionObjectStore } from './objectStore.js'

/**
 * Boot routine that configures both OpenRegister object stores against the
 * OpenRegister endpoints and primes settings before the UI renders.
 *
 * @param {object} [options] Options
 * @param {object|null} [options.settings] A settings payload the page already
 *   carries (the admin page's initial state); the settings are read only without one.
 * @return {Promise<{settingsStore: object, objectStore: object}>}
 *
 * @spec openspec/changes/retrofit-2026-05-25-app-shell-and-data-store/tasks.md#task-3
 * @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/tasks.md#task-3.3
 */
export async function initializeStores({ settings = null } = {}) {
	const settingsStore = useSettingsStore()
	const objectStore = useObjectStore()

	objectStore.configure({
		baseUrl: generateUrl('/apps/openregister/api/objects'),
		schemaBaseUrl: generateUrl('/apps/openregister/api/schemas'),
	})

	// Configure the @conduction/nextcloud-vue objectStore used by the projects store.
	const conductionObjectStore = useConductionObjectStore()
	conductionObjectStore.configure({
		baseUrl: generateUrl('/apps/openregister/api/objects'),
	})

	if (settings !== null && typeof settings === 'object') {
		settingsStore.useSettings(settings)
	} else {
		await settingsStore.fetchSettings()
	}

	return { settingsStore, objectStore }
}

export { useSettingsStore }
