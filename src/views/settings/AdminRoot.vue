<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!-- SPDX-License-Identifier: EUPL-1.2 -->
<template>
	<!-- The shared admin settings shell (adopt-cnapproot-manifest-shell, task
	     3.1) in the board look, with the tab strip board PlBeheer draws
	     (admin-settings-tabs): the version card heads the first tab, each
	     tab's sections render in its own slot, only the open tab is
	     mounted, and the open tab is the URL fragment (`#labels`). -->
	<CnAdminSettingsShell
		appId="planninq"
		appName="Planninq"
		look="board"
		:tabs="tabs"
		tabsVariant="underline"
		tabInFragment
		lazyTabs>
		<template v-for="panel in panels" :key="panel.tab" #[panel.slot]>
			<Settings v-if="storesReady" :tab="panel.tab" />
		</template>
	</CnAdminSettingsShell>
</template>

<script>
import { CnAdminSettingsShell } from '@conduction/nextcloud-vue'
import { loadState } from '@nextcloud/initial-state'
/**
 * AdminRoot view.
 *
 * Admin settings root mounted by settings.js; renders planninq's Settings
 * form inside the shared CnAdminSettingsShell, one tab per panel.
 *
 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-3
 * @spec openspec/changes/admin-settings-tabs/tasks.md#task-1.1
 */
import Settings from './Settings.vue'
import { useLabelsStore } from '../../store/labels.js'
import { initializeStores } from '../../store/store.js'

/** The tab ids, in board PlBeheer's order. Ids are the address; keep them once shipped. */
const ADMIN_TAB_IDS = ['general', 'labels', 'reminders', 'working-days', 'code-forges']

export default {
	name: 'AdminRoot',
	components: {
		CnAdminSettingsShell,
		Settings,
	},

	data() {
		return {
			storesReady: false,
		}
	},

	computed: {
		/**
		 * The strip of board PlBeheer: Algemeen, Labels (with its count),
		 * Herinneringen, Werkdagen, Codeforges.
		 *
		 * @return {Array<{id: string, label: string, count?: number}>}
		 * @spec openspec/changes/admin-settings-tabs/tasks.md#task-1.1
		 */
		tabs() {
			const labels = useLabelsStore().labels
			const labelCount = Array.isArray(labels) && labels.length > 0 ? labels.length : undefined
			return [
				{ id: 'general', label: this.t('planninq', 'General') },
				{ id: 'labels', label: this.t('planninq', 'Labels'), count: labelCount },
				{ id: 'reminders', label: this.t('planninq', 'Reminders') },
				{ id: 'working-days', label: this.t('planninq', 'Working days') },
				{ id: 'code-forges', label: this.t('planninq', 'Code forges') },
			]
		},

		/**
		 * One shell slot per tab, `tab-<id>`, each holding that tab's form.
		 *
		 * @return {Array<{tab: string, slot: string}>}
		 * @spec openspec/changes/admin-settings-tabs/tasks.md#task-2.1
		 */
		panels() {
			return ADMIN_TAB_IDS.map((tab) => ({ tab, slot: `tab-${tab}` }))
		},
	},

	/**
	 * Boots the stores from the settings the page carries in its initial
	 * state (read only when it carries none), then flips storesReady and loads
	 * the labels the Labels tab counts.
	 *
	 * @spec openspec/changes/admin-settings-tabs/tasks.md#task-3.3
	 */
	async created() {
		await initializeStores({ settings: loadState('planninq', 'settings', null) })
		this.storesReady = true
		useLabelsStore().fetchLabels()
	},
}
</script>

<style scoped>
.cn-admin-settings-shell {
	max-width: 900px;
}
</style>
