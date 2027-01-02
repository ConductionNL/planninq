<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!-- SPDX-License-Identifier: EUPL-1.2 -->
<template>
	<div v-if="isOwner" class="report-owner-actions">
		<NcButton data-testid="report-edit" @click="editing = true">
			{{ t('planninq', 'Edit report') }}
		</NcButton>
		<ReportBuilderDialog
			v-if="editing"
			:report="report"
			:projects="projects"
			@close="editing = false"
			@saved="onSaved" />
	</div>
</template>

<script>
import { getCurrentUser } from '@nextcloud/auth'
import { NcButton } from '@nextcloud/vue'
import ReportBuilderDialog from '../dialogs/ReportBuilderDialog.vue'
import { fetchReport } from '../api/reports.js'
import { useProjectsStore } from '../store/projects.js'

/**
 * The owner's Edit button on a declared report page: reads the report and the
 * viewer's projects, opens the builder, and reloads the page once the report is
 * saved, so every widget reads the new query.
 *
 * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-3
 */
export default {
	name: 'ReportOwnerActions',
	components: { NcButton, ReportBuilderDialog },

	data() {
		return { report: {}, projects: [], editing: false }
	},

	computed: {
		/**
		 * @return {boolean} Whether the viewer owns the report.
		 * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-3
		 */
		isOwner() {
			return !!this.report.owner && this.report.owner === getCurrentUser()?.uid
		},
	},

	async mounted() {
		await this.load()
	},

	methods: {
		/**
		 * Read the report and the viewer's projects; a failure leaves the button out.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-3
		 */
		async load() {
			try {
				const store = useProjectsStore()
				const [report] = await Promise.all([fetchReport(this.$route.params.id), store.fetchProjects()])
				this.report = report
				this.projects = (store.projects || []).map((project) => ({ id: project.id ?? project['@self']?.id, title: project.title }))
			} catch {
				this.report = {}
			}
		},

		/**
		 * @param {object} saved The saved report
		 * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-3
		 */
		onSaved(saved) {
			this.editing = false
			this.report = { ...this.report, ...saved }
			window.location.reload()
		},
	},
}
</script>

<style scoped>
.report-owner-actions {
	padding: 0 24px 8px;
}
</style>
