<!-- SPDX-License-Identifier: EUPL-1.2 -->
<template>
	<div
		class="week-board__card"
		:class="{ 'week-board__card--mine': mine }"
		data-testid="week-task-card"
		:data-title="task.title"
		:draggable="locked ? 'false' : 'true'"
		@dragstart="$emit('dragStart', task)"
		@dragend="$emit('dragEnd')">
		<span
			v-if="mine"
			class="week-board__mine-mark"
			data-testid="current-user-mark">
			{{ t('planninq', 'Mine') }}
		</span>
		<TaskCard :task="task" :labels="labels" />
	</div>
</template>

<script>
import TaskCard from './TaskCard.vue'

/**
 * One draggable card in the week view: the task card plus, for a task assigned
 * to the current user, a text mark ("Mine") so the highlight is never colour
 * alone (WCAG 1.4.1). Used by both the day columns and the "Unscheduled" area
 * of WeekBoard, so the two render the same card.
 *
 * @spec openspec/changes/archive/2026-12-05-add-week-view-to-planning-board/specs/kanban-board/spec.md
 */
export default {
	name: 'WeekBoardCard',

	components: { TaskCard },

	props: {
		/** The task to render. */
		task: {
			type: Object,
			required: true,
		},

		/** The label objects the task carries, already resolved. */
		labels: {
			type: Array,
			default: () => [],
		},

		/** Whether the task is assigned to the current user. */
		mine: {
			type: Boolean,
			default: false,
		},

		/** Whether the card is held in place (a read-only board). */
		locked: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['dragStart', 'dragEnd'],
}
</script>

<style scoped>
.week-board__card {
	position: relative;
	cursor: grab;
}

/* The current user's own tasks. The border is the colour cue; the "Mine"
   text mark inside the card is the non-colour cue (WCAG 1.4.1). */
.week-board__card--mine {
	border-radius: 8px;
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.week-board__card--mine::before {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: 8px;
	border-inline-start: 3px solid var(--color-primary-element);
	pointer-events: none;
}

.week-board__mine-mark {
	display: inline-block;
	margin: 4px 0 0 4px;
	padding: 0 6px;
	font-size: 11px;
	font-weight: 600;
	color: var(--color-primary-element-text, var(--color-main-text));
	background: var(--color-primary-element-light);
	border-radius: 4px;
}
</style>
