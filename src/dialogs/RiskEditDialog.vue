<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!-- SPDX-License-Identifier: EUPL-1.2 -->
<template>
	<EditDialog
		:name="isEdit ? t('planninq', 'Edit risk') : t('planninq', 'Add risk')"
		:saving="saving"
		:disabled="title.trim() === ''"
		saveTestid="risk-save"
		@close="$emit('close')"
		@save="save">
		<div class="risk-edit-dialog__body">
			<NcTextField
				v-model="title"
				:label="t('planninq', 'What could go wrong')"
				data-testid="risk-title"
				required />
			<div class="risk-edit-dialog__row">
				<NcSelect
					v-model="likelihood"
					:options="likelihoodOptions"
					:clearable="false"
					:inputLabel="t('planninq', 'Likelihood')"
					label="label"
					data-testid="risk-likelihood" />
				<NcSelect
					v-model="impact"
					:options="impactOptions"
					:clearable="false"
					:inputLabel="t('planninq', 'Impact')"
					label="label"
					data-testid="risk-impact" />
			</div>
			<p class="risk-edit-dialog__score" data-testid="risk-score-preview">
				{{ t('planninq', 'Score {score}', { score: likelihood.id * impact.id }) }}
			</p>
			<div class="risk-edit-dialog__row">
				<NcSelect
					v-model="response"
					:options="responseOptions"
					:clearable="false"
					:inputLabel="t('planninq', 'Response')"
					label="label"
					data-testid="risk-response" />
				<NcSelect
					v-model="status"
					:options="statusOptions"
					:clearable="false"
					:inputLabel="t('planninq', 'Status')"
					label="label"
					data-testid="risk-status" />
			</div>
			<NcSelect
				v-model="owner"
				:options="people"
				:inputLabel="t('planninq', 'Owner')"
				label="label"
				data-testid="risk-owner" />
			<NcTextArea
				v-model="countermeasures"
				:label="t('planninq', 'Countermeasures')"
				resize="vertical"
				data-testid="risk-countermeasures" />
			<NcTextField
				v-model="reviewDate"
				type="date"
				:label="t('planninq', 'Review date')"
				data-testid="risk-review-date" />
			<div v-if="submitError" class="risk-edit-dialog__error" role="alert">
				{{ submitError }}
			</div>
		</div>
	</EditDialog>
</template>

<script>
/**
 * RiskEditDialog.
 *
 * Adds a risk to a project or edits one: likelihood and impact on the admin's
 * scale, response, status, owner, countermeasures and a review date. The
 * server calculates the score.
 *
 * @spec openspec/changes/projects-overview-logs-risks/tasks.md#task-3.2
 */
import { NcSelect, NcTextArea, NcTextField } from '@nextcloud/vue'
import EditDialog from './EditDialog.vue'
import dialogSave from '../mixins/dialogSave.js'
import projectDialog from '../mixins/projectDialog.js'
import { useProjectsStore } from '../store/projects.js'
import { DEFAULT_RISK_SCALE, riskPayload } from '../utils/riskHelpers.js'

/**
 * The treatment options of a risk.
 *
 * @param {(app: string, text: string) => string} t Translation function, called as t(app, text).
 * @return {Array<{id: string, label: string}>} The options.
 */
function responseOptionList(t) {
	return [
		{ id: 'avoid', label: t('planninq', 'Avoid') },
		{ id: 'reduce', label: t('planninq', 'Reduce') },
		{ id: 'transfer', label: t('planninq', 'Transfer') },
		{ id: 'accept', label: t('planninq', 'Accept') },
	]
}

/**
 * The status options of a risk.
 *
 * @param {(app: string, text: string) => string} t Translation function, called as t(app, text).
 * @return {Array<{id: string, label: string}>} The options.
 */
function statusOptionList(t) {
	return [
		{ id: 'open', label: t('planninq', 'Open') },
		{ id: 'mitigating', label: t('planninq', 'Mitigating') },
		{ id: 'closed', label: t('planninq', 'Closed') },
		{ id: 'occurred', label: t('planninq', 'Occurred') },
	]
}

/**
 * Build the select option lists for the dialog.
 *
 * @param {object} scale The risk scale, with likelihood and impact labels.
 * @param {(app: string, text: string) => string} t Translation function, called as t(app, text).
 * @return {object} The four option lists.
 */
function riskOptionLists(scale, t) {
	const levels = (labels) => labels.map((label, i) => ({ id: i + 1, label: `${i + 1}. ${t('planninq', label)}` }))
	return {
		likelihoodOptions: levels(scale.likelihood),
		impactOptions: levels(scale.impact),
		responseOptions: responseOptionList(t),
		statusOptions: statusOptionList(t),
	}
}

/**
 * Pick the option with the wanted id, or the one at the fallback index.
 *
 * @param {Array} options The option list.
 * @param {{id: string|number, fallback: number}} wanted The wanted id and the index used when the id is unknown.
 * @return {object} The option.
 */
function pickOption(options, wanted) {
	return options.find((option) => option.id === wanted.id) || options[wanted.fallback]
}

export default {
	name: 'RiskEditDialog',

	components: {
		EditDialog,
		NcSelect,
		NcTextArea,
		NcTextField,
	},

	mixins: [dialogSave, projectDialog],

	props: {
		/** The risk to edit; null to add one. */
		risk: {
			type: Object,
			default: null,
		},

		/** The risk scale. */
		scale: {
			type: Object,
			default: () => DEFAULT_RISK_SCALE,
		},

		/** The people on the project, as `{ id, label }`. */
		people: {
			type: Array,
			default: () => [],
		},
	},

	emits: ['close', 'saved'],

	data() {
		const options = riskOptionLists(this.scale, (app, text) => this.t(app, text))
		const risk = this.risk
		return {
			...options,
			title: risk?.title || '',
			likelihood: pickOption(options.likelihoodOptions, { id: Number(risk?.likelihood), fallback: 0 }),
			impact: pickOption(options.impactOptions, { id: Number(risk?.impact), fallback: 0 }),
			response: pickOption(options.responseOptions, { id: risk?.response, fallback: 1 }),
			status: pickOption(options.statusOptions, { id: risk?.status, fallback: 0 }),
			owner: this.people.find((person) => person.id === risk?.owner) || null,
			countermeasures: risk?.countermeasures || '',
			reviewDate: risk?.reviewDate || '',
		}
	},

	computed: {
		/** @return {boolean} */
		isEdit() {
			return Boolean(this.risk?.id)
		},
	},

	methods: {
		/**
		 * Save the risk and hand the saved object to the parent.
		 *
		 * @spec openspec/changes/projects-overview-logs-risks/tasks.md#task-3.2
		 */
		async save() {
			await this.submitSave(() => {
				const payload = riskPayload({
					title: this.title,
					likelihood: this.likelihood.id,
					impact: this.impact.id,
					response: this.response.id,
					status: this.status.id,
					owner: this.owner?.id,
					countermeasures: this.countermeasures,
					reviewDate: this.reviewDate,
					description: this.risk?.description,
					category: this.risk?.category,
				}, this.projectId)
				return useProjectsStore().saveRisk(this.isEdit ? { id: this.risk.id, ...payload } : payload)
			}, this.t('planninq', 'Could not save the risk. Please try again.'))
		},
	},
}
</script>

<style scoped>
.risk-edit-dialog__body {
	display: flex;
	flex-direction: column;
	gap: 12px;
	min-width: min(520px, 90vw);
}

.risk-edit-dialog__row {
	display: flex;
	flex-wrap: wrap;
	gap: 12px;
}

.risk-edit-dialog__row > * {
	flex: 1 1 200px;
}

.risk-edit-dialog__score {
	margin: 0;
	font-weight: 600;
}

.risk-edit-dialog__error {
	color: var(--color-error-text);
}
</style>
