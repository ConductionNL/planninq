<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!-- SPDX-License-Identifier: EUPL-1.2 -->
<template>
	<section class="project-iterations" aria-labelledby="roadmap-iterations-heading" data-testid="project-iterations">
		<div class="project-iterations__header">
			<h3 id="roadmap-iterations-heading" class="project-iterations__title">
				{{ t('planninq', 'Iterations') }}
			</h3>
			<NcButton variant="secondary"
				data-testid="iteration-new"
				@click="editing = { iteration: null }">
				<template #icon>
					<PlusIcon :size="20" />
				</template>
				{{ t('planninq', 'New iteration') }}
			</NcButton>
		</div>
		<p v-if="!sortedIterations.length" class="project-iterations__empty">
			{{ t('planninq', 'No iterations yet') }}
		</p>
		<ul v-else class="project-iterations__list" data-testid="iteration-list">
			<li v-for="iteration in sortedIterations"
				:key="iteration.id"
				class="project-iterations__row"
				:data-testid="'iteration-row-' + iteration.id">
				<span class="project-iterations__row-name">{{ iteration.name }}</span>
				<span>{{ spanText(iteration) }}</span>
				<span>{{ statusLabel(iteration.status) }}</span>
				<span data-testid="iteration-progress">{{ progressText(iteration) }}</span>
				<span v-if="iteration.goal" class="project-iterations__goal">{{ iteration.goal }}</span>
				<span class="project-iterations__row-actions">
					<NcButton variant="tertiary"
						:aria-label="t('planninq', 'Edit {name}', { name: iteration.name })"
						@click="editing = { iteration }">
						{{ t('planninq', 'Edit') }}
					</NcButton>
					<NcButton v-if="(iteration.status || 'planned') === 'planned'"
						variant="tertiary"
						:disabled="busy"
						:aria-label="t('planninq', 'Start {name}', { name: iteration.name })"
						data-testid="iteration-start"
						@click="setStatus(iteration, 'active')">
						{{ t('planninq', 'Start') }}
					</NcButton>
					<NcButton v-if="iteration.status === 'closed'"
						variant="tertiary"
						:disabled="busy"
						:aria-label="t('planninq', 'Reopen {name}', { name: iteration.name })"
						data-testid="iteration-reopen"
						@click="setStatus(iteration, 'active')">
						{{ t('planninq', 'Reopen') }}
					</NcButton>
					<NcButton v-else
						variant="secondary"
						:disabled="busy"
						:aria-label="t('planninq', 'Close {name}', { name: iteration.name })"
						data-testid="iteration-close"
						@click="close(iteration)">
						{{ t('planninq', 'Close') }}
					</NcButton>
				</span>
			</li>
		</ul>

		<IterationEditDialog v-if="editing"
			:projectId="projectId"
			:iteration="editing.iteration"
			@saved="onSaved"
			@close="editing = null" />
	</section>
</template>

<script>
/**
 * ProjectIterations.
 *
 * The project's iterations (sprints) on the roadmap: name, dates, state and
 * progress, with new, edit, start, close and reopen. Closing is the server's
 * close action, which snapshots the progress; a closed iteration shows its
 * last snapshot.
 *
 * @spec openspec/changes/iterations/tasks.md#task-3.3
 */
import { showError } from '@nextcloud/dialogs'
import { NcButton } from '@nextcloud/vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import IterationEditDialog from '../dialogs/IterationEditDialog.vue'
import reloadOn from '../mixins/reloadOn.js'
import { useProjectsStore } from '../store/projects.js'
import { iterationProgress, sortIterations } from '../utils/iterationHelpers.js'

export default {
	name: 'ProjectIterations',

	components: {
		IterationEditDialog,
		NcButton,
		PlusIcon,
	},

	mixins: [reloadOn('projectId')],

	props: {
		/** The project. */
		projectId: {
			type: String,
			required: true,
		},

		/** The project's tasks, for the live progress of open iterations. */
		tasks: {
			type: Array,
			default: () => [],
		},
	},

	data() {
		return {
			iterations: [],
			editing: null,
			busy: false,
		}
	},

	computed: {
		/**
		 * @spec openspec/changes/iterations/tasks.md#task-3.3
		 */
		sortedIterations() {
			return sortIterations(this.iterations)
		},
	},

	methods: {
		/**
		 * Read the project's iterations.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/iterations/tasks.md#task-3.3
		 */
		async load() {
			this.iterations = await useProjectsStore().fetchIterations(this.projectId)
		},

		/**
		 * @spec openspec/changes/iterations/tasks.md#task-3.3
		 */
		onSaved() {
			this.editing = null
			this.load()
		},

		/**
		 * Start or reopen an iteration: a PATCH of its status only.
		 *
		 * @param {object} iteration The iteration.
		 * @param {string} status The new status.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/iterations/tasks.md#task-3.3
		 */
		async setStatus(iteration, status) {
			this.busy = true
			const saved = await useProjectsStore().saveIteration({ id: iteration.id, status })
			this.busy = false
			if (!saved) {
				showError(this.t('planninq', 'Could not save the iteration. Please try again.'))
				return
			}
			this.load()
		},

		/**
		 * Close an iteration through the server, which snapshots its progress.
		 *
		 * @param {object} iteration The iteration.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/iterations/tasks.md#task-3.3
		 */
		async close(iteration) {
			this.busy = true
			const { ok } = await useProjectsStore().closeIteration(iteration)
			this.busy = false
			if (!ok) {
				showError(this.t('planninq', 'Could not close the iteration. Please try again.'))
				return
			}
			this.load()
		},

		/**
		 * @param {object} iteration The iteration.
		 * @return {string} "3 of 5 tasks done".
		 * @spec openspec/changes/iterations/tasks.md#task-3.3
		 */
		progressText(iteration) {
			const { done, total } = iterationProgress(iteration, this.tasks)
			return this.n('planninq', '{done} of {total} task done', '{done} of {total} tasks done', total, { done, total })
		},

		/**
		 * @param {object} iteration The iteration.
		 * @return {string}
		 * @spec exclude Presentational date span.
		 */
		spanText(iteration) {
			if (!iteration.startDate && !iteration.endDate) {
				return this.t('planninq', 'No date')
			}
			return this.t('planninq', '{start} to {end}', { start: this.formatDate(iteration.startDate), end: this.formatDate(iteration.endDate) })
		},

		/**
		 * @param {string} status The iteration status.
		 * @return {string}
		 * @spec exclude Display map of the iteration status.
		 */
		statusLabel(status) {
			const labels = { planned: this.t('planninq', 'Planned'), active: this.t('planninq', 'Active'), closed: this.t('planninq', 'Closed') }
			return labels[status || 'planned'] || status
		},

		/**
		 * @param {string} iso An ISO date.
		 * @return {string}
		 * @spec exclude Presentational date format.
		 */
		formatDate(iso) {
			if (!iso) {
				return '?'
			}
			return new Date(`${String(iso).slice(0, 10)}T00:00:00Z`).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' })
		},
	},
}
</script>

<style scoped>
.project-iterations__header {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
}

.project-iterations__title {
	margin: 0;
	font-size: 1.1em;
	font-weight: 600;
}

.project-iterations__empty {
	color: var(--color-text-maxcontrast);
}

.project-iterations__list {
	margin: 0;
	padding: 0;
	list-style: none;
}

.project-iterations__row {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px 16px;
	padding: 8px 0;
	border-bottom: 1px solid var(--color-border);
}

.project-iterations__row-name {
	flex: 1 1 200px;
	font-weight: 600;
	color: var(--color-main-text);
}

.project-iterations__goal {
	flex: 1 1 100%;
	color: var(--color-text-maxcontrast);
}

.project-iterations__row-actions {
	display: flex;
	gap: 4px;
}
</style>
