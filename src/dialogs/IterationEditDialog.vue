<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!-- SPDX-License-Identifier: EUPL-1.2 -->
<template>
	<EditDialog
		:name="iteration ? t('planninq', 'Edit iteration') : t('planninq', 'New iteration')"
		:saving="saving"
		:disabled="problem !== ''"
		saveTestid="iteration-save"
		@close="$emit('close')"
		@save="save">
		<div class="iteration-edit-dialog__body">
			<NcTextField
				v-model="name"
				:label="t('planninq', 'Name')"
				data-testid="iteration-name"
				required />
			<div class="iteration-edit-dialog__row">
				<NcTextField v-model="startDate"
					type="date"
					:label="t('planninq', 'Start date')"
					data-testid="iteration-start" />
				<NcTextField v-model="endDate"
					type="date"
					:label="t('planninq', 'End date')"
					:error="problem === 'dates'"
					:helperText="problem === 'dates' ? t('planninq', 'The end date is before the start date') : ''"
					data-testid="iteration-end" />
			</div>
			<NcTextArea
				v-model="goal"
				:label="t('planninq', 'Goal')"
				resize="vertical"
				data-testid="iteration-goal" />
			<div v-if="submitError" class="iteration-edit-dialog__error" role="alert">
				{{ submitError }}
			</div>
		</div>
	</EditDialog>
</template>

<script>
/**
 * IterationEditDialog.
 *
 * Creates an iteration in a project, status planned, or edits the name, dates
 * and goal of one. An edit sends only those four fields as a PATCH.
 *
 * @spec openspec/changes/iterations/tasks.md#task-3.3
 */
import { NcTextArea, NcTextField } from '@nextcloud/vue'
import EditDialog from './EditDialog.vue'
import dialogSave from '../mixins/dialogSave.js'
import projectDialog from '../mixins/projectDialog.js'
import { useProjectsStore } from '../store/projects.js'
import { iterationFormProblem, iterationPayload } from '../utils/iterationHelpers.js'

export default {
	name: 'IterationEditDialog',

	components: {
		EditDialog,
		NcTextArea,
		NcTextField,
	},

	mixins: [dialogSave, projectDialog],

	props: {
		/** The iteration to edit, or null for a new one. */
		iteration: {
			type: Object,
			default: null,
		},
	},

	emits: ['close', 'saved'],

	data() {
		return {
			name: this.iteration?.name || '',
			goal: this.iteration?.goal || '',
			startDate: this.iteration?.startDate || '',
			endDate: this.iteration?.endDate || '',
		}
	},

	computed: {
		/**
		 * @spec openspec/changes/iterations/tasks.md#task-3.3
		 */
		problem() {
			return iterationFormProblem({ name: this.name, startDate: this.startDate, endDate: this.endDate })
		},
	},

	methods: {
		/**
		 * Save the iteration and hand it to the page.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/iterations/tasks.md#task-3.3
		 */
		async save() {
			await this.submitSave(() => {
				const payload = iterationPayload({ name: this.name, goal: this.goal, startDate: this.startDate, endDate: this.endDate }, this.projectId)
				const body = this.iteration
					? { id: this.iteration.id, name: payload.name, goal: payload.goal, startDate: payload.startDate, endDate: payload.endDate }
					: payload
				return useProjectsStore().saveIteration(body)
			}, this.t('planninq', 'Could not save the iteration. Please try again.'))
		},
	},
}
</script>

<style scoped>
.iteration-edit-dialog__body {
	display: flex;
	flex-direction: column;
	gap: 12px;
	min-width: min(480px, 90vw);
}

.iteration-edit-dialog__row {
	display: flex;
	flex-wrap: wrap;
	gap: 12px;
}

.iteration-edit-dialog__error {
	color: var(--color-error-text, var(--color-error));
}
</style>
