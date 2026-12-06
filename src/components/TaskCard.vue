<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!-- SPDX-License-Identifier: EUPL-1.2 -->
<template>
	<div
		class="task-card"
		:class="{ 'task-card--edged': !!edgeColour }"
		:style="edgeColour ? { borderInlineStartColor: edgeColour } : null"
		:data-edge="edgeColour || null">
		<!-- Task title -->
		<h3 class="task-card__title">
			<!-- Readable key such as VERG-42 (tasks-readable-keys) -->
			<span v-if="task.key" class="task-card__key" data-testid="task-card-key">{{ task.key }}</span>
			{{ task.title }}
		</h3>

		<!-- Plain-text excerpt of the Markdown description (tasks-create-edit-delete) -->
		<p v-if="excerpt" class="task-card__description" data-testid="task-card-excerpt">
			{{ excerpt }}
		</p>

		<!-- Task metadata -->
		<div class="task-card__meta">
			<!-- The task's project on a cross-project view (boards-cross-project-board):
			     the name in text beside the project's colour, so colour is never the only signal. -->
			<NcChip
				v-if="project"
				:text="project.title"
				:aria-label="t('planninq', 'Project: {title}', { title: project.title })"
				:noClose="true"
				class="task-card__project-badge"
				data-testid="task-card-project">
				<template #icon>
					<span
						class="task-card__label-swatch"
						:style="{ backgroundColor: project.color || 'var(--color-primary-element)' }"
						aria-hidden="true" />
				</template>
			</NcChip>

			<!-- Subtask of (tasks-subtasks-checklist) -->
			<NcChip
				v-if="parentTitle"
				:text="t('planninq', 'Part of {title}', { title: parentTitle })"
				variant="tertiary"
				:noClose="true"
				data-testid="task-card-parent" />

			<!-- Checklist done count such as 3/5 -->
			<NcChip
				v-if="checklistText"
				:text="checklistText"
				:aria-label="t('planninq', 'Checklist: {count} done', { count: checklistText })"
				variant="tertiary"
				:noClose="true"
				data-testid="task-card-checklist" />

			<!-- Blocked by an unfinished task (planning-dependencies-on-task-page) -->
			<BlockedBadge :blocked="blocked" :openBlockerCount="openBlockerCount" />

			<!-- Due date badge -->
			<NcChip
				v-if="dueDateBadgeStatus"
				:text="dueDateBadgeText"
				:variant="dueDateBadgeVariant"
				:noClose="true"
				class="task-card__due-date-badge" />

			<!-- Status. Blocked reads as a solid chip with a no-entry icon, as on
			     the PlBoard board; every other status is a plain chip. -->
			<span
				v-if="task.status === 'blocked'"
				class="task-card__blocked-chip"
				data-testid="task-card-blocked-chip">
				<Cancel :size="12" />
				{{ statusLabel }}
			</span>
			<NcChip
				v-else
				:text="statusLabel"
				:variant="statusVariant"
				:noClose="true"
				class="task-card__status-badge" />

			<!-- Priority -->
			<NcChip
				v-if="task.priority"
				:text="priorityLabel"
				:variant="priorityVariant"
				:noClose="true"
				class="task-card__priority-badge" />

			<!-- Estimate (time-tracking) -->
			<NcChip
				v-if="estimateLabel"
				:text="estimateLabel"
				:noClose="true"
				class="task-card__estimate-badge" />

			<!-- Label chips. The swatch carries the label's own colour, the
			     text carries its name, so colour is never the sole signal
			     (WCAG 1.4.1) and a recolor needs no task write. -->
			<NcChip
				v-for="label in labels"
				:key="labelKey(label)"
				:text="label.title"
				:noClose="true"
				class="task-card__label-badge"
				data-testid="task-label-chip">
				<template #icon>
					<span
						class="task-card__label-swatch"
						:style="{ backgroundColor: label.color }"
						aria-hidden="true" />
				</template>
			</NcChip>
		</div>

		<!-- Blocked reason. Shown only while the task's own status is
		     `blocked` and a reason was entered, so the card says what is
		     holding the task up without the task being opened. A reason
		     longer than the line is clipped visually but carried in full on
		     the element's title, so the clipping never hides information. -->
		<p
			v-if="blockedReasonLine"
			class="task-card__blocked-reason"
			data-testid="task-blocked-reason"
			:title="blockedReasonLine.full">
			{{ blockedReasonLine.text }}
		</p>

		<!-- People: the responsible person first, then who it is shared with (tasks-assignment-priority-labels) -->
		<ul v-if="people.length" class="task-card__people" data-testid="task-card-people">
			<li v-for="uid in people" :key="uid" class="task-card__person">
				<NcAvatar
					:user="uid"
					:size="20"
					:displayName="names[uid] || uid"
					:hideStatus="true"
					:disableMenu="true"
					:disableTooltip="true" />
				<span>{{ names[uid] || uid }}</span>
			</li>
		</ul>
	</div>
</template>

<script>
/**
 * @spec openspec/specs/platform-baseline/spec.md#requirement-every-page-works-with-a-keyboard-and-a-screen-reader-req-plb-001
 */
// @nextcloud/vue@9 removed the `dist/Components/*.js` layout; the package now
// publishes only an `exports` map (root barrel + `./components/<Name>`).
import { NcAvatar, NcChip } from '@nextcloud/vue'
import Cancel from 'vue-material-design-icons/Cancel.vue'
import BlockedBadge from './BlockedBadge.vue'
import { formatDuration } from '../utils/durationParser.js'
import { labelId } from '../utils/labelHelpers.js'
import { checklistCount } from '../utils/taskBreakdown.js'
import { descriptionExcerpt } from '../utils/taskEditing.js'
import { dueDateStatus, isTaskBlocked, truncateBlockedReason } from '../utils/taskHelpers.js'
import { peopleOf } from '../utils/taskPeople.js'
import { displayNames } from '../utils/userNames.js'
import { storedScale, workflowEstimate } from '../utils/workflows.js'

/**
 * Kanban board task card.
 *
 * Renders a single task as a draggable card inside a board column: title,
 * optional description, a due-date warning badge (yellow "Due soon" /
 * red "Overdue"), the status + priority chips, one chip per label the task
 * carries, the blocked reason line, and the people. The badge is driven by
 * the pure `dueDateStatus` helper (date-only comparison) so colour is never the
 * sole signal — a text label is always present (WCAG 1.4.1), and the label chip
 * follows the same rule: the swatch shows the label's colour, the chip text
 * shows its name. The blocked reason line follows it too: the status chip says
 * "Blocked", the line says why.
 *
 * @spec openspec/specs/kanban-board/spec.md
 * @spec openspec/specs/admin-user-settings/spec.md
 * @spec openspec/changes/archive/2026-12-05-blocked-task-reason-and-filter/specs/kanban-board/spec.md
 */
export default {
	name: 'TaskCard',
	components: { BlockedBadge, Cancel, NcAvatar, NcChip },

	props: {
		/** The title of the task this one is a subtask of, if any. */
		parentTitle: {
			type: String,
			default: '',
		},

		task: {
			type: Object,
			required: true,
		},

		/** Whether an unfinished task blocks this one. */
		blocked: {
			type: Boolean,
			default: false,
		},

		/** How many unfinished tasks block this one. */
		openBlockerCount: {
			type: Number,
			default: 0,
		},

		/**
		 * The label OBJECTS this task carries, already resolved from the task's
		 * `labels` UUID array by the board.
		 *
		 * Resolution belongs to the board, not the card: labels are app-wide, so
		 * one fetch serves every card, and a card that resolved its own would
		 * issue one request per task.
		 */
		labels: {
			type: Array,
			default: () => [],
		},

		/** The project's shared workflow; its estimate scale sets the estimate badge. */
		workflow: { type: Object, default: null },

		/**
		 * The colour of the card's inline-start edge (boards-card-display), or
		 * empty for none. Decoration only: the label or priority chip on the
		 * card carries the same information in text.
		 */
		edgeColour: {
			type: String,
			default: '',
		},

		/**
		 * The task's project, shown as a chip on a cross-project view; null on
		 * a project's own board, where every card is of that project.
		 */
		project: {
			type: Object,
			default: null,
		},
	},

	data() {
		return {
			/** @type {object} User id to display name for the people on the card. */
			names: {},
		}
	},

	computed: {
		/**
		 * The people on the task, the responsible person first.
		 *
		 * @spec openspec/changes/tasks-assignment-priority-labels/tasks.md#task-2.2
		 */
		people() {
			return peopleOf(this.task)
		},

		/**
		 * The checklist's done count such as "3/5", or empty.
		 *
		 * @spec openspec/changes/tasks-subtasks-checklist/tasks.md#task-3.1
		 */
		checklistText() {
			return checklistCount(this.task.checklist)
		},

		/**
		 * The description as a short plain-text excerpt, Markdown stripped.
		 *
		 * @spec openspec/changes/tasks-create-edit-delete/tasks.md#task-3.2
		 */
		excerpt() {
			return descriptionExcerpt(this.task.description)
		},

		/**
		 * @spec openspec/specs/kanban-board/spec.md
		 */
		dueDateBadgeStatus() {
			return dueDateStatus(this.task)
		},

		/**
		 * @spec openspec/specs/time-tracking/spec.md
		 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/tasks.md#task-2.4
		 */
		estimateLabel() {
			if (storedScale(this.workflow)) {
				return workflowEstimate(this.task, this.workflow)
			}
			const minutes = Number(this.task.estimatedDuration) || 0
			return minutes > 0 ? formatDuration(minutes) : ''
		},

		/**
		 * The blocked reason line, or null when the card should not show one.
		 *
		 * Null in three cases, all of which must render nothing: the task's
		 * status is not `blocked` (a leftover reason on an unblocked task is
		 * stale data, not a signal), no reason was entered (the reason is
		 * optional), and the reason is blank after trimming.
		 *
		 * @return {null|{text: string, full: string, truncated: boolean}}
		 *
		 * @spec openspec/changes/archive/2026-12-05-blocked-task-reason-and-filter/specs/kanban-board/spec.md
		 */
		blockedReasonLine() {
			if (!isTaskBlocked(this.task)) {
				return null
			}
			const line = truncateBlockedReason(this.task.blockedReason)
			return line.text === '' ? null : line
		},

		/**
		 * @spec exclude Display getter — maps the due-date status to its translated chip label.
		 */
		dueDateBadgeText() {
			const map = {
				approaching: this.t('planninq', 'Due soon'),
				overdue: this.t('planninq', 'Overdue'),
			}
			return map[this.dueDateBadgeStatus] || ''
		},

		/**
		 * @spec exclude Display getter — maps the due-date status to a chip colour variant.
		 *
		 * `secondary` is NcChip's own default variant. The pre-migration code
		 * returned 'default', which was never a valid NcChip value in either
		 * major — it only tripped the prop validator and fell through to the
		 * base styling.
		 */
		dueDateBadgeVariant() {
			const map = {
				approaching: 'warning',
				overdue: 'error',
			}
			return map[this.dueDateBadgeStatus] || 'secondary'
		},

		/**
		 * @spec exclude Display getter — translated label for the task status chip.
		 */
		statusLabel() {
			const map = {
				open: this.t('planninq', 'Open'),
				in_progress: this.t('planninq', 'In Progress'),
				blocked: this.t('planninq', 'Blocked'),
				done: this.t('planninq', 'Done'),
				cancelled: this.t('planninq', 'Cancelled'),
			}
			return map[this.task.status] || this.task.status || this.t('planninq', 'Open')
		},

		/**
		 * @spec exclude Display getter — maps the task status to a chip colour variant.
		 */
		statusVariant() {
			const map = {
				open: 'secondary',
				in_progress: 'primary',
				blocked: 'error',
				done: 'success',
				cancelled: 'secondary',
			}
			return map[this.task.status] || 'secondary'
		},

		/**
		 * @spec exclude Display getter — translated label for the priority chip.
		 */
		priorityLabel() {
			const map = {
				low: this.t('planninq', 'Low'),
				normal: this.t('planninq', 'Normal'),
				high: this.t('planninq', 'High'),
				urgent: this.t('planninq', 'Urgent'),
			}
			return map[this.task.priority] || this.task.priority || ''
		},

		/**
		 * @spec exclude Display getter — maps the priority to a chip colour variant.
		 */
		priorityVariant() {
			const map = {
				low: 'secondary',
				normal: 'secondary',
				high: 'warning',
				urgent: 'error',
			}
			return map[this.task.priority] || 'secondary'
		},
	},

	watch: {
		people: {
			immediate: true,
			/**
			 * Look up the display names of the people on the card (cached per user).
			 *
			 * @param {Array<string>} uids The people.
			 * @spec openspec/changes/tasks-assignment-priority-labels/tasks.md#task-2.2
			 */
			async handler(uids) {
				this.names = uids.length ? await displayNames(uids) : {}
			},
		},
	},

	methods: {
		/**
		 * @param {object} label The label to key.
		 * @return {string} The label's canonical id, used as the v-for key.
		 * @spec exclude Render helper — resolves the label id OpenRegister returned.
		 */
		labelKey(label) {
			return labelId(label)
		},
	},
}
</script>

<style scoped>
.task-card {
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding: 12px;
	background: var(--color-surface);
	border: 1px solid var(--color-border);
	border-radius: 8px;
}

.task-card--edged {
	border-inline-start-width: 4px;
}

.task-card__title {
	margin: 0;
	font-size: 14px;
	font-weight: 600;
	line-height: 1.4;
	color: var(--color-text);
}

.task-card__key {
	margin-inline-end: 4px;
	font-weight: 400;
	color: var(--color-text-maxcontrast);
}

.task-card__description {
	margin: 0;
	font-size: 12px;
	line-height: 1.4;
	color: var(--color-text-maxcontrast);
	overflow-wrap: break-word;
}

.task-card__meta {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
}

.task-card__due-date-badge {
	flex-shrink: 0;
}

.task-card__status-badge {
	flex-shrink: 0;
}

.task-card__priority-badge {
	flex-shrink: 0;
}

.task-card__label-badge {
	flex-shrink: 0;
}

/* The label's own colour is DATA, held on the label object, so it arrives as
   an inline background on this swatch — the same way the board paints a
   project's accent bar. Everything around it stays on the theme tokens, and
   the border keeps a pale swatch visible against a light card. */
.task-card__label-swatch {
	display: block;
	width: 12px;
	height: 12px;
	margin-inline-start: 4px;
	border-radius: 50%;
	border: 1px solid var(--color-border);
	background: var(--color-background-dark);
}

.task-card__blocked-chip {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	padding: 1px 8px;
	border-radius: var(--border-radius-pill);
	/* Nextcloud 34 made --color-error a light tint; the solid red is --color-element-error. */
	background: var(--color-element-error, var(--color-error-text));
	color: var(--color-main-background);
	font-size: 12px;
	font-weight: 700;
	line-height: 16px;
}

/* The reason line is text, not a chip: it is the one thing on the card that
   can be arbitrarily long, so it wraps to at most two lines and clips the
   rest. The full reason stays on the element's title attribute. */
.task-card__blocked-reason {
	margin: 0;
	font-size: 12px;
	line-height: 1.4;
	color: var(--color-text-maxcontrast);
	overflow-wrap: break-word;
	display: -webkit-box;
	-webkit-line-clamp: 2;
	-webkit-box-orient: vertical;
	overflow: hidden;
}

.task-card__people {
	display: flex;
	flex-wrap: wrap;
	gap: 4px 12px;
	margin: 0;
	padding: 0;
	list-style: none;
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}

.task-card__person {
	display: flex;
	align-items: center;
	gap: 4px;
}
</style>
