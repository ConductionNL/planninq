<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!-- SPDX-License-Identifier: EUPL-1.2 -->
<template>
	<section class="task-blocked" aria-labelledby="task-blocked-heading" data-testid="task-blocked-section">
		<h3 id="task-blocked-heading" class="task-blocked__title">
			{{ t('planninq', 'Blocked') }}
		</h3>
		<template v-if="readOnly">
			<p class="task-blocked__read-only" data-testid="task-blocked-read-only">
				<template v-if="isBlocked">
					{{ t('planninq', 'This task is blocked') }}
					<span v-if="task.blockedReason" data-testid="task-blocked-read-only-reason">{{ task.blockedReason }}</span>
				</template>
				<template v-else>
					{{ t('planninq', 'This task is not blocked') }}
				</template>
			</p>
		</template>
		<template v-else>
			<NcCheckboxRadioSwitch
				v-model="draftBlocked"
				type="switch"
				data-testid="task-blocked-toggle">
				{{ t('planninq', 'This task is blocked') }}
			</NcCheckboxRadioSwitch>
			<NcTextField
				v-if="draftBlocked"
				v-model="draftReason"
				:label="t('planninq', 'Why is it blocked?')"
				:maxlength="500"
				data-testid="task-blocked-reason" />
			<NcButton
				variant="secondary"
				:disabled="saving || !changed"
				data-testid="task-blocked-save"
				@click="save">
				{{ t('planninq', 'Save') }}
			</NcButton>
		</template>
	</section>
</template>

<script>
import { showError } from '@nextcloud/dialogs'
import { NcButton, NcCheckboxRadioSwitch, NcTextField } from '@nextcloud/vue'
import { useProjectsStore } from '../store/projects.js'
import { blockedDraftChanged, isTaskBlocked } from '../utils/taskHelpers.js'

/**
 * The blocked state of a task on its detail surface: a switch and an optional
 * reason, saved together through the store's optimistic `setTaskBlocked`.
 * A reader sees the state and the reason read-only, without a save control.
 * A failed save keeps the stored values and says so.
 *
 * @spec openspec/changes/archive/2026-12-05-blocked-task-reason-and-filter/specs/kanban-board/spec.md
 */
export default {
	name: 'TaskBlockedSection',

	components: { NcButton, NcCheckboxRadioSwitch, NcTextField },

	props: {
		/** The task shown on the detail surface. */
		task: {
			type: Object,
			required: true,
		},

		/** Whether the person may only read the task. */
		readOnly: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['saved'],

	data() {
		return {
			draftBlocked: isTaskBlocked(this.task),
			draftReason: this.task.blockedReason || '',
			saving: false,
		}
	},

	computed: {
		/**
		 * @spec exclude Display flag: whether the stored task is blocked.
		 */
		isBlocked() {
			return isTaskBlocked(this.task)
		},

		/**
		 * @spec exclude Display flag: whether the draft differs from the stored task.
		 */
		changed() {
			return blockedDraftChanged(this.task, { blocked: this.draftBlocked, reason: this.draftReason })
		},
	},

	watch: {
		/**
		 * @spec exclude Draft reset: another task, or a save elsewhere, refills the form.
		 */
		task() {
			this.draftBlocked = isTaskBlocked(this.task)
			this.draftReason = this.task.blockedReason || ''
		},
	},

	methods: {
		/**
		 * Save the switch and the reason; on a refusal the stored values stay
		 * and the person is told.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-12-05-blocked-task-reason-and-filter/tasks.md#task-4.2
		 */
		async save() {
			this.saving = true
			const result = await useProjectsStore().setTaskBlocked(this.task, { blocked: this.draftBlocked, reason: this.draftReason })
			this.saving = false
			if (!result.ok) {
				showError(this.t('planninq', 'The blocked state could not be saved. Please try again.'))
				return
			}
			this.$emit('saved', result.task)
		},
	},
}
</script>

<style scoped>
.task-blocked {
	display: flex;
	flex-direction: column;
	gap: 8px;
	align-items: flex-start;
}

.task-blocked__title {
	margin: 0;
	font-size: 16px;
	font-weight: 600;
}

.task-blocked__read-only {
	margin: 0;
	display: flex;
	flex-direction: column;
	gap: 4px;
}
</style>
