<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!-- SPDX-License-Identifier: EUPL-1.2 -->
<template>
	<div class="project-board">
		<p class="hidden-visually" aria-live="polite" data-testid="board-announcement">
			{{ rulesAnnouncement }}
		</p>
		<!-- Access denied state (403 or non-member) -->
		<NcEmptyContent
			v-if="accessDenied"
			:name="t('planninq', 'You do not have access to this project')"
			:description="t('planninq', 'You are not a member of this project.')">
			<template #icon>
				<LockOutline :size="20" />
			</template>
			<template #action>
				<NcButton variant="primary" @click="$router.push({ name: 'Projects' })">
					{{ t('planninq', 'Back to projects') }}
				</NcButton>
			</template>
		</NcEmptyContent>

		<!-- Loading state -->
		<div v-else-if="loading" class="project-board__loading">
			<NcLoadingIcon :size="32" />
		</div>

		<!-- Board content -->
		<template v-else-if="project">
			<!-- Page header -->
			<div class="project-board__header">
				<!-- Color accent bar -->
				<span
					v-if="project.color"
					class="project-board__color-accent"
					:style="{ backgroundColor: project.color }"
					aria-hidden="true" />

				<span class="project-board__icon" aria-hidden="true">
					{{ project.icon || '📁' }}
				</span>

				<h2 class="project-board__title">
					{{ project.title }}
				</h2>

				<div class="project-board__header-actions">
					<!-- Search the loaded tasks; Escape clears it (tasks-search-and-bulk D1). -->
					<NcTextField
						v-model="search"
						class="project-board__search"
						type="search"
						:label="t('planninq', 'Search tasks')"
						data-testid="board-search"
						@keydown.esc="search = ''" />
					<BoardViewMenu
						v-if="view === 'board' && !requestBanner"
						:colour="boardView.colour"
						:group="boardView.group"
						@update:colour="setBoardView({ colour: $event })"
						@update:group="setBoardView({ group: $event })" />
					<div
						class="project-board__view-switch"
						role="group"
						:aria-label="t('planninq', 'View')">
						<NcButton
							:variant="view === 'board' ? 'primary' : 'tertiary'"
							:aria-pressed="view === 'board'"
							data-testid="view-board"
							@click="setView('board')">
							{{ t('planninq', 'Board') }}
						</NcButton>
						<NcButton
							:variant="view === 'list' ? 'primary' : 'tertiary'"
							:aria-pressed="view === 'list'"
							data-testid="view-list"
							@click="setView('list')">
							{{ t('planninq', 'List') }}
						</NcButton>
						<NcButton
							:variant="view === 'week' ? 'primary' : 'tertiary'"
							:aria-pressed="view === 'week'"
							data-testid="view-week"
							@click="setView('week')">
							{{ t('planninq', 'Week') }}
						</NcButton>
					</div>
					<NcButton
						v-if="!readOnly && !requestBanner && columns.length"
						variant="primary"
						data-testid="new-task"
						@click="creatingTask = true">
						<template #icon>
							<PlusIcon :size="20" />
						</template>
						{{ t('planninq', 'New task') }}
					</NcButton>
					<NcButton
						:aria-label="t('planninq', 'Project settings')"
						variant="tertiary"
						@click="openSettings">
						<template #icon>
							<CogIcon :size="20" />
						</template>
					</NcButton>
				</div>
			</div>

			<ProjectTabs :projectId="project.id" />

			<!-- A requested or rejected project shows its review, not a board (projects-lifecycle-policy) -->
			<ProjectRequestBanner v-if="requestBanner" :project="project" @reviewed="onRequestReviewed" />
			<template v-else>
				<p v-if="readOnly" class="project-board__read-only" data-testid="board-read-only">
					{{ readOnlyNote }}
				</p>

				<!-- Filter bar: assignee, label, priority and due date, kept in
			     the page address (boards-filters). -->
				<BoardFilterBar
					:filter="boardFilter"
					:labels="labels"
					:people="filterPeople"
					:savedFilters="savedFilters"
					:manageable="manageableFilters"
					:shown="visibleTasks.length"
					:total="tasks.length"
					:notice="filterNotice"
					@update:filter="setFilter"
					@save="savingFilter = { saved: null }"
					@rename="(saved) => savingFilter = { saved }"
					@apply="applySaved"
					@delete="deleteSaved" />

				<!-- Board loading overlay (tasks fetch) -->
				<div v-if="tasksLoading" class="project-board__loading">
					<NcLoadingIcon :size="32" />
				</div>

				<!-- List view: the same cards the board shows, in lane order and
			     then card order (boards-list-toggle). -->
				<table v-else-if="view === 'list'" class="project-board__list" data-testid="board-list">
					<thead>
						<tr>
							<th v-for="heading in listHeadings"
								:key="heading.key"
								scope="col"
								:aria-sort="heading.key === 'labels' ? null : listSortState(heading.key)">
								<template v-if="heading.key === 'labels'">
									{{ heading.label }}
								</template>
								<button v-else
									type="button"
									class="project-board__list-sort"
									:data-testid="'board-list-sort-' + heading.key"
									@click="sortListBy(heading.key)">
									{{ heading.label }}
									<span class="project-board__list-sort-mark" aria-hidden="true">{{ listSortMark(heading.key) }}</span>
								</button>
							</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="row in listRows"
							:key="row.task.id"
							data-testid="board-list-row"
							:data-title="row.task.title">
							<td>
								<NcButton variant="tertiary-no-background" @click="navigateToTask(row.task)">
									{{ row.task.title }}
								</NcButton>
								<!-- The same blocked mark and reason the card shows (blocked-task-reason-and-filter) -->
								<p v-if="blockedMark(row.task)"
									class="project-board__list-blocked"
									data-testid="board-list-blocked"
									:title="blockedMark(row.task).full || null">
									<strong>{{ t('planninq', 'Blocked') }}</strong>
									<span v-if="blockedMark(row.task).text" data-testid="board-list-blocked-reason">{{ blockedMark(row.task).text }}</span>
								</p>
							</td>
							<td data-testid="board-list-assignee">
								{{ row.task.assignedTo ? (personNames[row.task.assignedTo] || row.task.assignedTo) : '' }}
							</td>
							<td>{{ row.task.dueDate || '' }}</td>
							<td data-testid="board-list-status">
								{{ statusLabel(row.task.status) }}
							</td>
							<td>{{ priorityLabel(row.task.priority) }}</td>
							<td data-testid="board-list-labels">
								<span v-for="label in labelsForTask(row.task)"
									:key="label.id || label.title"
									class="project-board__list-label">{{ label.title }}</span>
							</td>
							<td>{{ row.column.title }}</td>
						</tr>
					</tbody>
				</table>

				<!-- Week view: the same filtered cards as seven day columns and an
			     Unscheduled area; a drop on a day writes the due date
			     (add-week-view-to-planning-board). -->
				<WeekBoard
					v-else-if="view === 'week'"
					:tasks="visibleTasks"
					:labels="labels"
					:readOnly="readOnly" />

				<!-- Kanban columns: one lane per column object of the project,
			     in `order`. A task sits in the lane its `column` references;
			     a task without one is in the backlog. -->
				<!-- A project without columns: say so, and offer its owner the
			     first column (kanban-board 'Empty board — no columns yet'). -->
				<NcEmptyContent
					v-else-if="!columns.length"
					:name="t('planninq', 'No columns yet')"
					data-testid="board-no-columns">
					<template #icon>
						<ViewColumnOutline :size="20" />
					</template>
					<template v-if="mayEditColumns && !readOnly" #action>
						<NcButton variant="primary" data-testid="add-first-column" @click="editingColumn = {}">
							<template #icon>
								<PlusIcon :size="20" />
							</template>
							{{ t('planninq', 'Add column') }}
						</NcButton>
					</template>
				</NcEmptyContent>

				<div v-else class="project-board__swimlanes" data-cy="kanban-board">
					<!-- Phone column switcher (platform-mobile-web): under 600
					     pixels the board shows one column, picked here; each
					     button names the column and its card count. Hidden on
					     wider screens by CSS. -->
					<div
						v-if="columns.length"
						class="project-board__phone-switcher"
						role="group"
						:aria-label="t('planninq', 'Column')"
						data-testid="phone-column-switcher">
						<NcButton
							v-for="item in phoneSwitcher"
							:key="item.id"
							:variant="item.id === phoneColumn ? 'primary' : 'secondary'"
							:aria-pressed="item.id === phoneColumn"
							data-testid="phone-column-button"
							@click="phoneChosenColumn = item.id">
							{{ item.title }} ({{ item.count }})
						</NcButton>
					</div>
					<!-- Swimlanes (boards-card-display): one row per value of the
					     grouped field, each holding every lane. Without grouping
					     there is one row and no row header. -->
					<div
						v-for="(row, rowIndex) in swimlanes"
						:key="'row-' + row.key"
						class="project-board__swimlane"
						data-testid="swimlane"
						:data-swimlane="row.key">
						<h3 v-if="grouped" class="project-board__swimlane-header">
							<NcButton
								variant="tertiary"
								:aria-expanded="collapsedSwimlanes[row.key] ? 'false' : 'true'"
								data-testid="swimlane-toggle"
								@click="toggleSwimlane(row.key)">
								<template #icon>
									<ChevronRightIcon v-if="collapsedSwimlanes[row.key]" :size="20" />
									<ChevronDownIcon v-else :size="20" />
								</template>
								{{ swimlaneTitle(row) }}
							</NcButton>
						</h3>
						<div v-if="!collapsedSwimlanes[row.key]" class="project-board__columns">
							<section
								v-for="(column, index) in columns"
								:key="column.id"
								class="kanban-column"
								:data-column="column.title"
								:data-column-id="column.id"
								:aria-label="column.title"
								:class="{
									'kanban-column--drop-target': dropTargetId === row.key + '|' + column.id,
									'kanban-column--off-phone': column.id !== phoneColumn,
								}"
								@dragover.prevent="onDragOver(row.key + '|' + column.id)"
								@dragleave="onDragLeave(row.key + '|' + column.id)"
								@drop="onDrop(column, null, row.key)">
								<header
									class="kanban-column__header"
									:class="{ 'kanban-column__header--over': wipFor(column).over }"
									:title="wipFor(column).over ? t('planninq', 'WIP limit ({limit}) exceeded', { limit: column.wipLimit }) : null"
									:style="column.color ? { borderTopColor: column.color } : null">
									<h3 class="kanban-column__title">
										{{ column.title }}
									</h3>
									<span class="kanban-column__count" data-testid="column-count">
										{{ wipFor(column).text }}
										<template v-if="wipFor(column).over">
											{{ t('planninq', 'over limit') }}
										</template>
									</span>
									<span
										v-if="ruleCount(column)"
										class="kanban-column__rules"
										role="img"
										:aria-label="rulesLabel(column)"
										:title="rulesLabel(column)"
										data-testid="column-rules-icon">
										<LightningBoltIcon :size="16" />
									</span>
									<ColumnActions
										v-if="mayEditColumns"
										:first="index === 0"
										:last="index === columns.length - 1"
										:rules="true"
										:toProject="true"
										@toProject="(copy) => { columnToProject = { column, copy } }"
										@rules="rulesColumn = column"
										@edit="editingColumn = column"
										@move="(direction) => moveColumn(column, direction)"
										@remove="removingColumn = column" />
								</header>

								<div class="kanban-column__body">
									<!-- Task cards -->
									<div
										v-for="task in rowLanes[row.key][column.id]"
										:key="task.id"
										class="kanban-column__card"
										:class="{ 'kanban-column__card--highlight': isHighlighted(task) }"
										data-testid="task-card"
										:data-title="task.title"
										:data-task-id="task.id"
										:draggable="readOnly ? 'false' : 'true'"
										role="button"
										tabindex="0"
										@click="navigateToTask(task)"
										@keydown.enter.self="navigateToTask(task)"
										@keydown.space.self.prevent="navigateToTask(task)"
										@dragstart="onDragStart(task)"
										@dragend="onDragEnd"
										@drop.stop="onDrop(column, task, row.key)">
										<TaskCard
											:task="task"
											:edgeColour="edgeFor(task)"
											:parentTitle="parentTitle(task)"
											:labels="labelsForTask(task)"
											:blocked="blockedIds.has(task.id)"
											:openBlockerCount="openBlockerIds(task.id, dependenciesStore.edges, statusById).length"
											:workflow="workflow" />

										<!-- The keyboard way in: a real button named by the
										     title, so the card holds no control inside a control. -->
										<button
											type="button"
											class="kanban-column__card-open hidden-visually"
											:aria-label="task.title"
											draggable="false"
											@click.stop="navigateToTask(task)" />

										<!-- Keyboard-operable move: the accessible equivalent
							     of drag-and-drop, to another lane or a step up or
							     down in this one. Not itself draggable, and stops
							     click propagation so it never opens the task. -->
										<div
											v-if="!readOnly"
											class="kanban-column__card-actions"
											draggable="false"
											@click.stop
											@keydown.enter.stop
											@keydown.space.stop
											@dragstart.stop>
											<NcActions
												:aria-label="t('planninq', 'Move task to another column')"
												:forceMenu="true">
												<NcActionButton
													:closeAfterClick="true"
													@click="stepCard(task, column, -1)">
													<template #icon>
														<ArrowUpIcon :size="20" />
													</template>
													{{ t('planninq', 'Move up') }}
												</NcActionButton>
												<NcActionButton
													:closeAfterClick="true"
													@click="stepCard(task, column, 1)">
													<template #icon>
														<ArrowDownIcon :size="20" />
													</template>
													{{ t('planninq', 'Move down') }}
												</NcActionButton>
												<NcActionButton
													:closeAfterClick="true"
													data-testid="move-to-backlog"
													@click="moveToBacklog(task)">
													<template #icon>
														<FormatListBulleted :size="20" />
													</template>
													{{ t('planninq', 'Move to backlog') }}
												</NcActionButton>
												<NcActionButton
													v-for="target in otherColumns(column)"
													:key="target.id"
													:closeAfterClick="true"
													@click="moveTask(task, target)">
													<template #icon>
														<ArrowRightIcon :size="20" />
													</template>
													{{ target.title }}
												</NcActionButton>
												<!-- Hand over to another assignee row: the keyboard
										     equivalent of a cross-row drop (boards-card-display). -->
												<template v-if="boardView.group === 'assignee'">
													<NcActionSeparator />
													<NcActionCaption :name="t('planninq', 'Hand over to')" />
													<NcActionButton
														v-for="other in otherSwimlanes(row)"
														:key="'hand-' + other.key"
														:closeAfterClick="true"
														:data-testid="'hand-over-' + (other.key || 'nobody')"
														@click="moveToSwimlane(task, column, other.key)">
														<template #icon>
															<ArrowRightIcon :size="20" />
														</template>
														{{ swimlaneName(other) }}
													</NcActionButton>
												</template>
												<NcActionButton
													:closeAfterClick="true"
													data-testid="card-move-to-project"
													@click="movingTask = task">
													<template #icon>
														<FolderMoveOutline :size="20" />
													</template>
													{{ t('planninq', 'Move to project') }}
												</NcActionButton>
												<NcActionButton
													:closeAfterClick="true"
													data-testid="duplicate-task"
													@click="duplicateTask(task)">
													<template #icon>
														<ContentCopy :size="20" />
													</template>
													{{ t('planninq', 'Duplicate') }}
												</NcActionButton>
												<!-- Priority from the card (tasks-assignment-priority-labels) -->
												<NcActionSeparator />
												<NcActionCaption :name="t('planninq', 'Priority')" />
												<NcActionButton
													v-for="level in priorityLevels"
													:key="level.id"
													:closeAfterClick="true"
													:data-testid="'set-priority-' + level.id"
													:aria-pressed="(task.priority || 'normal') === level.id"
													@click="setPriority(task, level.id)">
													<template #icon>
														<FlagOutline :size="20" />
													</template>
													{{ level.label }}
												</NcActionButton>
											</NcActions>
										</div>
									</div>

									<!-- Empty column placeholder -->
									<p v-if="rowLanes[row.key][column.id].length === 0" class="kanban-column__empty">
										{{ t('planninq', 'No tasks') }}
									</p>
								</div>

								<!-- Quick add: Enter creates the task at the bottom of this lane
						     and keeps focus for the next one (tasks-create-edit-delete). -->
								<form
									v-if="!readOnly"
									class="kanban-column__quick-add"
									@submit.prevent="quickAdd(column, row.key)">
									<NcTextField
										v-model="quickAddTitles[row.key + '|' + column.id]"
										:label="t('planninq', 'Add a task')"
										:disabled="quickAdding === row.key + '|' + column.id"
										data-testid="quick-add" />
								</form>
							</section>

							<p v-if="isOwner && workflow && rowIndex === 0" class="project-board__add-column" data-testid="board-workflow">
								{{ t('planninq', 'The columns follow the {workflow} workflow.', { workflow: workflow.title }) }}
							</p>
							<div v-else-if="mayEditColumns && rowIndex === 0" class="project-board__add-column">
								<NcButton variant="secondary" data-testid="add-column" @click="editingColumn = {}">
									<template #icon>
										<PlusIcon :size="20" />
									</template>
									{{ t('planninq', 'Add column') }}
								</NcButton>
							</div>
						</div>
					</div>
				</div>

				<TaskFormDialog
					v-if="creatingTask"
					:projectId="project.id"
					:column="columns[0] || null"
					:laneTasks="columns.length ? tasksByColumn[columns[0].id] : []"
					:project="project"
					@close="creatingTask = false"
					@saved="onTaskCreated" />
				<ColumnEditDialog
					v-if="editingColumn"
					:column="editingColumn.id ? editingColumn : null"
					:projectId="project.id"
					:nextOrder="nextColumnOrder"
					@close="editingColumn = null"
					@saved="onColumnsChanged" />
				<BoardFilterSaveDialog
					v-if="savingFilter"
					:saved="savingFilter.saved"
					:filter="boardFilter"
					:projectId="project.id"
					@close="savingFilter = null"
					@saved="onFilterSaved" />
				<ColumnRulesDialog
					v-if="rulesColumn"
					:column="rulesColumn"
					:project="project"
					:labels="labels"
					@close="rulesColumn = null"
					@saved="onColumnsChanged" />
				<ColumnRemoveDialog
					v-if="removingColumn"
					:column="removingColumn"
					:columns="columns"
					:cards="tasksOfColumn(removingColumn)"
					@close="removingColumn = null"
					@removed="onColumnsChanged" />
				<ColumnMoveDialog
					v-if="columnToProject"
					:column="columnToProject.column"
					:copy="columnToProject.copy"
					:tasks="tasks"
					@close="columnToProject = null"
					@done="onColumnToProject" />
				<TaskMoveDialog
					v-if="movingTask"
					:task="movingTask"
					:subtasks="subtasksOf(movingTask)"
					:projectTasks="tasks"
					@close="movingTask = null"
					@moved="onCardMoved" />
			</template>
		</template>

		<!-- Settings sidebar (rendered via App.vue outlet, passed via provide) -->
	</div>
</template>

<script>
/**
 * @spec openspec/specs/platform-baseline/spec.md#requirement-every-page-works-with-a-keyboard-and-a-screen-reader-req-plb-001
 */
import { getCurrentUser } from '@nextcloud/auth'
import { showError } from '@nextcloud/dialogs'
/**
 * ProjectBoard view — the Kanban board.
 *
 * Renders the project's tasks as cards grouped into columns by task `status`
 * (the task schema's status enum: open / in_progress / blocked / done /
 * cancelled). Cards are dragged between columns to change a task's status,
 * persisted to OpenRegister via the projects store (`updateTaskStatus`, a
 * RBAC-scoped PATCH — ADR-005/ADR-022). The move is optimistic and reverts on
 * a failed write. Each card is a {@link TaskCard}, which surfaces the due-date
 * warning badge and one chip per label the task carries. A chip row above the
 * columns filters the board down to a single label. Empty columns render a
 * graceful placeholder.
 *
 * @spec openspec/specs/kanban-board/spec.md
 * @spec openspec/specs/admin-user-settings/spec.md
 */
import { NcActionButton, NcActionCaption, NcActions, NcActionSeparator, NcButton, NcEmptyContent, NcLoadingIcon, NcTextField } from '@nextcloud/vue'
import ArrowDownIcon from 'vue-material-design-icons/ArrowDown.vue'
import ArrowRightIcon from 'vue-material-design-icons/ArrowRight.vue'
import ArrowUpIcon from 'vue-material-design-icons/ArrowUp.vue'
import ChevronDownIcon from 'vue-material-design-icons/ChevronDown.vue'
import ChevronRightIcon from 'vue-material-design-icons/ChevronRight.vue'
import CogIcon from 'vue-material-design-icons/Cog.vue'
import ContentCopy from 'vue-material-design-icons/ContentCopy.vue'
import FlagOutline from 'vue-material-design-icons/FlagOutline.vue'
import FolderMoveOutline from 'vue-material-design-icons/FolderMoveOutline.vue'
import FormatListBulleted from 'vue-material-design-icons/FormatListBulleted.vue'
import LightningBoltIcon from 'vue-material-design-icons/LightningBolt.vue'
import LockOutline from 'vue-material-design-icons/LockOutline.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import ViewColumnOutline from 'vue-material-design-icons/ViewColumnOutline.vue'
import BoardFilterBar from '../components/BoardFilterBar.vue'
import BoardViewMenu from '../components/BoardViewMenu.vue'
import ColumnActions from '../components/ColumnActions.vue'
import ProjectRequestBanner from '../components/ProjectRequestBanner.vue'
import ProjectSettingsSidebar from '../components/ProjectSettingsSidebar.vue'
import ProjectTabs from '../components/ProjectTabs.vue'
import TaskCard from '../components/TaskCard.vue'
import WeekBoard from '../components/WeekBoard.vue'
import BoardFilterSaveDialog from '../dialogs/BoardFilterSaveDialog.vue'
import ColumnEditDialog from '../dialogs/ColumnEditDialog.vue'
import ColumnMoveDialog from '../dialogs/ColumnMoveDialog.vue'
import ColumnRemoveDialog from '../dialogs/ColumnRemoveDialog.vue'
import ColumnRulesDialog from '../dialogs/ColumnRulesDialog.vue'
import TaskFormDialog from '../dialogs/TaskFormDialog.vue'
import TaskMoveDialog from '../dialogs/TaskMoveDialog.vue'
import boardLiveUpdates from '../mixins/boardLiveUpdates.js'
import projectWorkflow from '../mixins/projectWorkflow.js'
import { useDependenciesStore } from '../store/dependencies.js'
import { useSettingsStore } from '../store/modules/settings.js'
import { useProjectsStore } from '../store/projects.js'
import { backlogTasks, moveToBacklogPatch } from '../utils/backlogHelpers.js'
import { applySavedFilter, canManageSavedFilter, decodeFilter, matchesFilter, withFilterQuery } from '../utils/boardFilter.js'
import { cardEdge, defaultPageView, epicTitles, groupTasksBySwimlane, newCardFields, normaliseView, pageView, pageViewQuery, swimlanePatch } from '../utils/boardView.js'
import { columnRules, hasRuleEffects, ruleEffects } from '../utils/columnAutomation.js'
import {
	boardListRows,
	buildMovePatch,
	columnOrderAfterMove,
	groupTasksByColumn,
	orderPatchesForStep,
	sortBoardListRows,
	sortColumns,
	wipState,
} from '../utils/columnHelpers.js'
import { labelId, labelsInTaskOrder, resolveTaskLabels } from '../utils/labelHelpers.js'
import { columnSwitcher, phoneColumnId } from '../utils/phoneBoard.js'
import { isReadOnlyFor, readOnlyReason } from '../utils/portfolioGrouping.js'
import { requestBanner } from '../utils/projectRequests.js'
import { boardAccessDenied, boardLoading, currentGroupIds } from '../utils/projectRole.js'
import { newLaneTask, quickAddInput } from '../utils/taskEditing.js'
import { blockedMark, deriveBlockedTaskIds, matchesSearch, openBlockerIds, statusMapFromTasks } from '../utils/taskHelpers.js'
import { memberOptions, PRIORITIES, priorityPatch } from '../utils/taskPeople.js'
import { displayNames } from '../utils/userNames.js'

/**
 * The fields a column rule may set, as the server stored them.
 *
 * @param {object} stored The task the server returned.
 * @return {object}
 */
function ruleFieldsOf(stored) {
	const fields = {}
	for (const field of ['assignedTo', 'sharedWith', 'priority', 'labels']) {
		if (field in stored) {
			fields[field] = stored[field]
		}
	}
	return fields
}

export default {
	name: 'ProjectBoard',

	components: {
		NcActions,
		NcActionButton,
		NcActionCaption,
		NcActionSeparator,
		FlagOutline,
		ContentCopy,
		FolderMoveOutline,
		ViewColumnOutline,
		NcButton,
		NcEmptyContent,
		NcLoadingIcon,
		ArrowDownIcon,
		ArrowRightIcon,
		ArrowUpIcon,
		BoardViewMenu,
		ChevronDownIcon,
		ChevronRightIcon,
		CogIcon,
		ColumnActions,
		FormatListBulleted,
		BoardFilterBar,
		BoardFilterSaveDialog,
		ColumnEditDialog,
		ColumnRulesDialog,
		LightningBoltIcon,
		ColumnMoveDialog,
		ColumnRemoveDialog,
		LockOutline,
		NcTextField,
		PlusIcon,
		ProjectRequestBanner,
		ProjectTabs,
		TaskCard,
		TaskFormDialog,
		TaskMoveDialog,
		WeekBoard,
	},

	mixins: [projectWorkflow, boardLiveUpdates],

	inject: {
		setSidebar: { default: null },
		closeSidebar: { default: null },
	},

	data() {
		return {
			/**
			 * UUID of the task to highlight/scroll to from the ?task= deep-link query param.
			 */
			highlightTaskId: null,
			/** @type {Array} Tasks of the active project. */
			tasks: [],
			/** @type {boolean} Whether the task collection is being fetched. */
			tasksLoading: false,
			/** @type {object|null} The task currently being dragged. */
			draggingTask: null,
			/** @type {string|null} Id of the lane currently hovered during a drag. */
			dropTargetId: null,
			/** @type {Array} The project's column objects. */
			boardColumns: [],
			/** @type {object|null} The column being edited; `{}` while adding one. */
			editingColumn: null,
			/** @type {object|null} The column being removed. */
			removingColumn: null,
			columnToProject: null,
			movingTask: null,
			/** @type {object|null} The column whose rules are being edited. */
			rulesColumn: null,
			/** @type {string} What the last move's column rules changed, for screen readers. */
			rulesAnnouncement: '',
			/** @type {Array} Every app-wide label, for the card chips and the filter. */
			labels: [],
			/** @type {string} The search term the board narrows its cards to. */
			search: '',
			/** @type {string|null} Id of the label the board is filtered by, null for all. */
			/** @type {Array} The saved filters of this project the user may read. */
			savedFilters: [],
			/** @type {object|null} `{ saved }` while the save or rename dialog is open. */
			savingFilter: null,
			/** @type {string} A line the filter bar announces, such as a saved filter that changed. */
			filterNotice: '',
			/** @type {boolean} Whether the New task dialog is open. */
			creatingTask: false,
			/** @type {object} Column id to the title typed in that lane's quick add. */
			quickAddTitles: {},
			/** @type {string} Id of the lane whose quick add is saving. */
			quickAdding: '',
			/** @type {{colour: string, group: string}} This person's view of this board. */
			boardView: normaliseView(null),
			/** @type {boolean} Whether the person chose a view before their stored one had loaded. */
			boardViewChosen: false,
			/** @type {object} Swimlane key to true while that row is folded. */
			collapsedSwimlanes: {},
			/** @type {object} User id to display name, for assignee rows. */
			personNames: {},
			/** @type {{key: string, dir: string}} The list view's sort column and direction; no key keeps board order. */
			listSort: { key: '', dir: 'asc' },
			/** @type {string|null} The column a phone shows, as picked in the switcher. */
			phoneChosenColumn: null,
		}
	},

	computed: {
		/**
		 * The banner of a requested or rejected project, which replaces the board.
		 *
		 * @return {{kind: string, note: string}|null}
		 *
		 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-3.4
		 */
		requestBanner() {
			return requestBanner(this.project)
		},

		/**
		 * The priority levels for the card menu, most urgent first.
		 *
		 * @return {Array<{id: string, label: string}>}
		 *
		 * @spec openspec/changes/tasks-assignment-priority-labels/tasks.md#task-3.1
		 */
		priorityLevels() {
			return PRIORITIES.map((id) => ({ id, label: this.priorityLabel(id) }))
		},

		/**
		 * @spec exclude Store passthrough — the dependencies store the badges read.
		 */
		dependenciesStore() {
			return useDependenciesStore()
		},

		/**
		 * Task id to status, for the blocked derivation.
		 *
		 * @return {object}
		 *
		 * @spec openspec/changes/planning-dependencies-on-task-page/tasks.md#task-2.1
		 */
		statusById() {
			return statusMapFromTasks(this.tasks)
		},

		/**
		 * The tasks an unfinished task blocks, derived once per render.
		 *
		 * @return {Set<string>}
		 *
		 * @spec openspec/changes/planning-dependencies-on-task-page/tasks.md#task-2.1
		 */
		blockedIds() {
			return new Set(deriveBlockedTaskIds(this.dependenciesStore.edges, this.statusById))
		},

		/**
		 * @spec exclude Store passthrough — returns the projects Pinia store.
		 */
		projectsStore() {
			return useProjectsStore()
		},

		/**
		 * @spec exclude Store passthrough — proxies projectsStore.activeProject.
		 */
		project() {
			return this.projectsStore.activeProject
		},

		/**
		 * Whether the board's own project is still loading.
		 *
		 * @return {boolean}
		 *
		 * @spec openspec/changes/tasks-move-between-projects/tasks.md#task-3.1
		 */
		loading() {
			return boardLoading(this.projectsStore, this.$route.params.id)
		},

		/**
		 * The board's lanes: the project's column objects in `order`.
		 *
		 * @return {Array<object>}
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.1
		 */
		columns() {
			return sortColumns(this.boardColumns)
		},

		/**
		 * Tasks grouped by the column they reference, in `columnOrder`. Every
		 * lane is a key; a column-less task is in the backlog, not here.
		 *
		 * @return {{[columnId: string]: Array}}
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.1
		 */
		tasksByColumn() {
			return groupTasksByColumn(this.visibleTasks, this.columns)
		},

		/**
		 * The phone switcher's buttons: every column with its card count.
		 *
		 * @return {Array<{id: string, title: string, count: number}>}
		 *
		 * @spec openspec/changes/archive/2026-09-30-platform-mobile-web/tasks.md#task-1.1
		 */
		phoneSwitcher() {
			return columnSwitcher(this.columns, this.tasksByColumn)
		},

		/**
		 * The column a phone shows: the picked one, else the first.
		 *
		 * @return {string|null}
		 *
		 * @spec openspec/changes/archive/2026-09-30-platform-mobile-web/tasks.md#task-1.1
		 */
		phoneColumn() {
			return phoneColumnId(this.columns, this.phoneChosenColumn)
		},

		/**
		 * Whether the board is split into swimlanes.
		 *
		 * @return {boolean}
		 *
		 * @spec openspec/changes/boards-card-display/tasks.md#task-2.2
		 */
		grouped() {
			return this.boardView.group !== 'none'
		},

		/**
		 * The board's rows: one per value of the grouped field, the row
		 * without a value last; one row holding every card without grouping.
		 *
		 * @return {Array<{key: string, name: string, tasks: Array<object>}>}
		 *
		 * @spec openspec/changes/boards-card-display/tasks.md#task-2.2
		 */
		swimlanes() {
			const names = this.boardView.group === 'epic' ? epicTitles(this.tasks) : this.personNames
			return groupTasksBySwimlane(this.visibleTasks, this.boardView.group, names)
		},

		/**
		 * Per row, its cards grouped by lane.
		 *
		 * @return {object} Row key to {columnId: tasks}.
		 *
		 * @spec openspec/changes/boards-card-display/tasks.md#task-2.2
		 */
		rowLanes() {
			const lanes = {}
			for (const row of this.swimlanes) {
				lanes[row.key] = groupTasksByColumn(row.tasks, this.columns)
			}
			return lanes
		},

		/**
		 * The labels by id, for the card edge.
		 *
		 * @return {Map<string, object>}
		 *
		 * @spec openspec/changes/boards-card-display/tasks.md#task-1.1
		 */
		labelsById() {
			return new Map(this.labels.map((label) => [labelId(label), label]))
		},

		/**
		 * The page's view from the query string: `list`, `week`, or the board.
		 *
		 * @return {string}
		 *
		 * @spec openspec/changes/boards-list-toggle/tasks.md#task-1.2
		 * @spec openspec/changes/archive/2026-12-05-add-week-view-to-planning-board/tasks.md#task-2.1
		 */
		view() {
			return pageView(this.$route.query, this.defaultView)
		},

		/**
		 * The view this person opens a project in when the link names none.
		 *
		 * @return {string}
		 *
		 * @spec openspec/specs/admin-user-settings/spec.md#requirement-user-settings-dialog-mvp
		 */
		defaultView() {
			return defaultPageView(useSettingsStore().settings?.default_view)
		},

		/**
		 * The list view's rows: the board's cards in lane then card order.
		 *
		 * @return {Array<{task: object, column: object}>}
		 *
		 * @spec openspec/changes/boards-list-toggle/tasks.md#task-1.2
		 */
		listRows() {
			return sortBoardListRows(boardListRows(this.visibleTasks, this.columns), { ...this.listSort, names: this.personNames })
		},

		/**
		 * The list view's columns, in the order the kanban-board spec names them.
		 *
		 * @return {Array<{key: string, label: string}>}
		 *
		 * @spec openspec/specs/kanban-board/spec.md
		 */
		listHeadings() {
			return [
				{ key: 'title', label: this.t('planninq', 'Title') },
				{ key: 'assignee', label: this.t('planninq', 'Assignee') },
				{ key: 'dueDate', label: this.t('planninq', 'Due date') },
				{ key: 'status', label: this.t('planninq', 'Status') },
				{ key: 'priority', label: this.t('planninq', 'Priority') },
				{ key: 'labels', label: this.t('planninq', 'Labels') },
				{ key: 'column', label: this.t('planninq', 'Column') },
			]
		},

		/**
		 * Whether the current user may manage the columns: the project owner or
		 * an admin. The server enforces the same rule (ColumnOwnerGuardListener).
		 *
		 * @return {boolean}
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-4.1
		 */
		isOwner() {
			const user = getCurrentUser()
			return !!user && (user.isAdmin === true || this.project?.owner === user.uid)
		},

		/**
		 * Whether the owner may edit the columns here: not on a project that
		 * follows a workflow, whose columns the workflow sets.
		 *
		 * @return {boolean}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/tasks.md#task-2.5
		 */
		mayEditColumns() {
			return this.isOwner && !this.project?.workflow
		},

		/**
		 * Whether the board is read-only for the current user: a viewer, in person
		 * or through a group, or a manager of the project's portfolio who is not
		 * on the project. The server refuses their writes the same way.
		 *
		 * @return {boolean}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.3
		 */
		readOnly() {
			return isReadOnlyFor(this.project, getCurrentUser(), currentGroupIds())
		},

		/**
		 * The read-only note in the words of the reader's role (live pass P5).
		 *
		 * @return {string}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.2
		 */
		readOnlyNote() {
			return readOnlyReason(this.project, getCurrentUser(), currentGroupIds()) === 'portfolio'
				? this.t('planninq', 'You read this project as a manager of its portfolio. Only its members change it.')
				: this.t('planninq', 'You can read this project. Only its members change it.')
		},

		/**
		 * @spec exclude Display helper: the `order` a new column gets.
		 */
		nextColumnOrder() {
			return this.columns.reduce((max, column) => Math.max(max, Number(column.order) || 0), -1) + 1
		},

		/**
		 * The tasks the board currently shows: every task when no label filter
		 * is active, otherwise only the tasks carrying the selected label.
		 *
		 * Filtering is client-side on the collection already fetched, so it costs
		 * no request and the column counts follow it — the point of the filter is
		 * to narrow what is on screen, and a count that ignored it would say the
		 * opposite of what the board shows.
		 *
		 * @return {Array}
		 *
		 * @spec openspec/specs/kanban-board/spec.md
		 * @spec openspec/changes/tasks-search-and-bulk/tasks.md#task-1.2
		 */
		visibleTasks() {
			const uid = getCurrentUser()?.uid || ''
			const filter = this.boardFilter
			const term = this.search
			return this.tasks.filter((task) => matchesFilter(task, filter, uid) && matchesSearch(task, term))
		},

		/**
		 * The active filter, read from the page address so a reload or a
		 * shared link opens the same view.
		 *
		 * @return {object}
		 *
		 * @spec openspec/changes/archive/2026-09-30-boards-filters/tasks.md#task-2.1
		 */
		boardFilter() {
			return decodeFilter(this.$route.query)
		},

		/**
		 * @return {Array<{id: string, label: string}>} The project's people for the assignee filter.
		 * @spec openspec/changes/archive/2026-09-30-boards-filters/tasks.md#task-2.1
		 */
		filterPeople() {
			return memberOptions(this.project, this.personNames)
		},

		/**
		 * @return {Array<object>} The saved filters the user may rename or delete.
		 * @spec openspec/changes/archive/2026-09-30-boards-filters/tasks.md#task-3.2
		 */
		manageableFilters() {
			return this.savedFilters.filter((saved) => canManageSavedFilter(saved, getCurrentUser()))
		},

		/**
		 * Whether the current user is denied access to the project: true on a
		 * stored 403 (`forbidden`), a 404 for a project OpenRegister hides (`not-found`),
		 * or when the user holds no role on the loaded
		 * project, in person or through a group.
		 *
		 * @return {boolean}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.2
		 */
		accessDenied() {
			return boardAccessDenied(this.projectsStore, getCurrentUser()?.uid, currentGroupIds(), getCurrentUser()?.isAdmin === true)
		},
	},

	/**
	 * @spec exclude Lifecycle glue — fetches the route's project + tasks on mount.
	 */
	async mounted() {
		const id = this.$route.params.id
		await this.projectsStore.fetchProject(id)

		// Deep-link support: when the route contains ?task=<uuid>, highlight the
		// matching card once the board has rendered.
		const taskId = this.$route.query.task
		if (taskId) {
			this.highlightTaskId = taskId
		}

		await this.loadColumns(id)
		await this.loadTasks(id)
		// A colleague's change to a task of this project shows without a reload (board-live-updates).
		await this.syncLiveSubscription(id)
		await this.loadLabels()
		await this.loadSavedFilters(id)
		await this.loadBoardView(id)
	},

	beforeUnmount() {
		this.releaseLiveSubscription()
		this.closeSidebar?.()
	},

	methods: {
		blockedMark,

		openBlockerIds,

		/**
		 * After a review, reload the project, and the board of an approved one.
		 *
		 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-3.4
		 */
		async onRequestReviewed() {
			const id = this.project.id
			await this.projectsStore.fetchProject(id)
			if (!this.requestBanner) {
				await this.loadColumns(id)
				await this.loadTasks(id)
			}
		},

		/**
		 * Quick add: create a task with the typed title at the bottom of this
		 * lane, clear the field and keep focus in it for the next one.
		 *
		 * @param {object} column   The lane.
		 * @param {string} [rowKey] The swimlane it is typed in.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/tasks-create-edit-delete/tasks.md#task-3.1
		 * @spec openspec/changes/boards-card-display/tasks.md#task-2.3
		 */
		async quickAdd(column, rowKey = '') {
			const field = `${rowKey}|${column.id}`
			const title = String(this.quickAddTitles[field] ?? '').trim()
			if (title === '' || this.quickAdding) {
				return
			}
			this.quickAdding = field
			const lane = groupTasksByColumn(this.tasks, this.columns)[column.id] || []
			const fields = { title, ...newCardFields(this.boardView.group, rowKey) }
			const created = await this.projectsStore.createTask(newLaneTask(fields, this.project.id, column, lane))
			this.quickAdding = ''
			if (!created) {
				showError(this.t('planninq', 'Could not create the task. Please try again.'))
				return
			}
			this.quickAddTitles = { ...this.quickAddTitles, [field]: '' }
			this.tasks = [...this.tasks, created]
			this.$nextTick(() => {
				quickAddInput(this.$el.querySelector(`[data-swimlane="${rowKey}"] section[data-column-id="${column.id}"]`))?.focus()
			})
		},

		/**
		 * Read this person's view of this board from their settings.
		 *
		 * @param {string} projectId The project.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/boards-card-display/tasks.md#task-3.1
		 */
		async loadBoardView(projectId) {
			const store = useSettingsStore()
			const settings = store.settings?.board_views ? store.settings : await store.fetchSettings()
			// The cards render before the stored view arrives; a choice made in
			// that moment is newer than what is stored, so it stays.
			if (!this.boardViewChosen) {
				this.boardView = normaliseView(settings?.board_views?.[projectId])
			}
			await this.loadPersonNames()
		},

		/**
		 * Change the colour or grouping, show it at once and remember it for
		 * this person and this project.
		 *
		 * @param {object} change `{colour}` or `{group}`.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/boards-card-display/tasks.md#task-3.1
		 */
		async setBoardView(change) {
			this.boardViewChosen = true
			this.boardView = normaliseView({ ...this.boardView, ...change })
			await this.loadPersonNames()
			const saved = await useSettingsStore().saveUserSettings({ board_view: { project: this.project.id, ...this.boardView } })
			if (!saved) {
				showError(this.t('planninq', 'Could not save your board view. It applies until you reload.'))
			}
		},

		/**
		 * Look up the display names of the assignees, for assignee rows.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/boards-card-display/tasks.md#task-2.2
		 */
		async loadPersonNames() {
			if (this.boardView.group !== 'assignee' && this.view !== 'list') {
				return
			}
			const uids = [...new Set(this.tasks.map((task) => task.assignedTo).filter(Boolean))]
			this.personNames = uids.length ? await displayNames(uids) : {}
		},

		/**
		 * Fold or unfold a swimlane.
		 *
		 * @param {string} key The row key.
		 *
		 * @spec openspec/changes/boards-card-display/tasks.md#task-2.2
		 */
		toggleSwimlane(key) {
			this.collapsedSwimlanes = { ...this.collapsedSwimlanes, [key]: !this.collapsedSwimlanes[key] }
		},

		/**
		 * The name of a row: the person, priority or epic, or the no-value name.
		 *
		 * @param {{key: string, name: string}} row The row.
		 * @return {string}
		 *
		 * @spec openspec/changes/boards-card-display/tasks.md#task-2.2
		 */
		swimlaneName(row) {
			if (this.boardView.group === 'priority') {
				return this.priorityLabel(row.key)
			}
			if (row.key === '') {
				return this.boardView.group === 'epic' ? this.t('planninq', 'No epic') : this.t('planninq', 'No assignee')
			}
			return row.name || row.key
		},

		/**
		 * @param {{key: string, name: string, tasks: Array}} row The row.
		 * @return {string} Its header, name and card count.
		 * @spec openspec/changes/boards-card-display/tasks.md#task-2.2
		 */
		swimlaneTitle(row) {
			return this.t('planninq', '{name} ({count})', { name: this.swimlaneName(row), count: row.tasks.length })
		},

		/**
		 * @param {{key: string}} row The card's row.
		 * @return {Array<object>} The other rows, the hand-over targets.
		 * @spec openspec/changes/boards-card-display/tasks.md#task-2.3
		 */
		otherSwimlanes(row) {
			return this.swimlanes.filter((other) => other.key !== row.key)
		},

		/**
		 * The colour of a card's edge in the current colour mode.
		 *
		 * @param {object} task The card.
		 * @return {string}
		 *
		 * @spec openspec/changes/boards-card-display/tasks.md#task-1.1
		 */
		edgeFor(task) {
			return cardEdge(task, labelsInTaskOrder(task, this.labelsById), this.boardView.colour) || ''
		},

		/**
		 * Keyboard hand-over: the same move as dropping the card in that row's lane.
		 *
		 * @param {object} task   The card.
		 * @param {object} column Its lane.
		 * @param {string} rowKey The target row.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/boards-card-display/tasks.md#task-2.3
		 */
		async moveToSwimlane(task, column, rowKey) {
			await this.applyMove(task, column, null, rowKey)
		},

		/**
		 * Put a task made in the New task dialog on the board.
		 *
		 * @param {object} created The task as the server returned it.
		 *
		 * @spec openspec/changes/tasks-create-edit-delete/tasks.md#task-3.1
		 */
		onTaskCreated(created) {
			this.creatingTask = false
			this.tasks = [...this.tasks, created]
		},

		/**
		 * Load the project's tasks into the board.
		 *
		 * @param {string} projectId Parent project UUID
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/kanban-board/spec.md
		 */
		async loadTasks(projectId) {
			if (!projectId || this.accessDenied) {
				return
			}
			this.tasksLoading = true
			try {
				const [tasks] = await Promise.all([
					this.projectsStore.fetchTasks(projectId),
					this.dependenciesStore.fetchEdges(),
				])
				this.tasks = tasks
			} finally {
				this.tasksLoading = false
			}
		},

		/**
		 * Load the project's columns, the board's lanes.
		 *
		 * @param {string} projectId Parent project UUID
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.1
		 */
		async loadColumns(projectId) {
			if (!projectId || this.accessDenied) {
				return
			}
			this.boardColumns = await this.projectsStore.fetchColumns(projectId)
		},

		/**
		 * Load every app-wide label, so cards can render their chips and the
		 * filter can offer them.
		 *
		 * A board with no labels simply renders no filter row: the labels are a
		 * decoration on the tasks, so a failed or empty read must never keep the
		 * board itself from rendering.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/kanban-board/spec.md
		 */
		async loadLabels() {
			if (this.accessDenied) {
				return
			}
			this.labels = await this.projectsStore.fetchLabels()
		},

		/**
		 * The label objects a task carries, resolved from its `labels` UUIDs.
		 *
		 * @param {object} task The task whose labels are resolved.
		 * @return {Array} The label objects, in title order.
		 *
		 * @spec openspec/specs/kanban-board/spec.md
		 */
		labelsForTask(task) {
			return resolveTaskLabels(task, this.labels)
		},

		/**
		 * Put a filter in the page address; the board follows it.
		 *
		 * @param {object} filter The new filter.
		 *
		 * @spec openspec/changes/archive/2026-09-30-boards-filters/tasks.md#task-2.1
		 */
		setFilter(filter) {
			this.filterNotice = ''
			this.$router.replace({ query: withFilterQuery(this.$route.query, filter) })
		},

		/**
		 * Read the project's saved filters.
		 *
		 * @param {string} projectId The project UUID.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-09-30-boards-filters/tasks.md#task-3.2
		 */
		async loadSavedFilters(projectId) {
			if (this.accessDenied) {
				return
			}
			this.savedFilters = await this.projectsStore.fetchBoardFilters(projectId)
		},

		/**
		 * Apply a saved filter, leaving out labels that no longer exist.
		 *
		 * @param {object} saved The saved filter.
		 *
		 * @spec openspec/changes/archive/2026-09-30-boards-filters/tasks.md#task-3.2
		 */
		applySaved(saved) {
			const { filter, changed } = applySavedFilter(saved, this.labels.map((label) => labelId(label)))
			this.setFilter(filter)
			if (changed) {
				this.filterNotice = this.t('planninq', 'Some labels in "{name}" no longer exist and were left out.', { name: saved.name })
			}
		},

		/**
		 * Delete a saved filter the user owns.
		 *
		 * @param {object} saved The saved filter.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-09-30-boards-filters/tasks.md#task-3.2
		 */
		async deleteSaved(saved) {
			if (!(await this.projectsStore.deleteBoardFilter(saved.id))) {
				showError(this.t('planninq', 'Could not delete the filter. Please try again.'))
				return
			}
			await this.loadSavedFilters(this.project.id)
		},

		/**
		 * Close the save dialog and reread the list.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-09-30-boards-filters/tasks.md#task-3.2
		 */
		async onFilterSaved() {
			this.savingFilter = null
			await this.loadSavedFilters(this.project.id)
		},

		/**
		 * @param {object} task The task to test.
		 * @return {boolean}
		 * @spec exclude Display predicate — whether a task is the deep-link highlighted card.
		 */
		isHighlighted(task) {
			return !!this.highlightTaskId && task.id === this.highlightTaskId
		},

		/**
		 * @param {object} task The task being dragged.
		 * @spec exclude Drag glue — records the task being dragged.
		 */
		onDragStart(task) {
			this.draggingTask = this.readOnly ? null : task
		},

		/**
		 * @spec exclude Drag glue — clears drag state when the drag ends.
		 */
		onDragEnd() {
			this.draggingTask = null
			this.dropTargetId = null
			// A cancelled drag: show what a colleague changed meanwhile.
			this.flushHeldLiveUpdate()
		},

		/**
		 * @param {string} columnId The hovered lane's column id.
		 * @spec exclude Drag glue — marks the hovered lane as the drop target.
		 */
		onDragOver(columnId) {
			this.dropTargetId = columnId
		},

		/**
		 * @param {string} columnId The lane being left.
		 * @spec exclude Drag glue — clears the drop-target highlight on leave.
		 */
		onDragLeave(columnId) {
			if (this.dropTargetId === columnId) {
				this.dropTargetId = null
			}
		},

		/**
		 * Drop the dragged card into a lane: at the bottom, or in front of the
		 * card it was dropped on. The drop is never refused, over a WIP limit
		 * too.
		 *
		 * @param {object}      column       The target column.
		 * @param {object|null} [beforeTask] The card it was dropped on.
		 * @param {string|null} [rowKey]     The swimlane it was dropped in.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.2
		 * @spec openspec/changes/boards-card-display/tasks.md#task-2.3
		 * @spec openspec/changes/board-live-updates/tasks.md#task-1.2
		 */
		async onDrop(column, beforeTask = null, rowKey = null) {
			const task = this.draggingTask
			this.dropTargetId = null
			this.draggingTask = null
			if (!task || (beforeTask && beforeTask.id === task.id)) {
				await this.flushHeldLiveUpdate()
				return
			}
			// Live reads wait for the move to be stored, then show what waited (board-live-updates).
			await this.whileLiveDropping(() => this.applyMove(task, column, beforeTask, rowKey))
		},

		/**
		 * Navigate to a task's detail page. The click/keyboard-activated
		 * equivalent of the (URL-only) TaskDetail route — mirrors
		 * `ProjectList.navigateToProject`.
		 *
		 * @param {object} task The task to open
		 *
		 * @spec openspec/specs/kanban-board/spec.md
		 */
		navigateToTask(task) {
			if (!task) {
				return
			}
			this.$router.push({
				name: 'TaskDetail',
				params: { id: this.project?.id ?? this.$route.params.id, taskId: task.id },
			})
		},

		/**
		 * The lanes other than `column`: the keyboard "Move to" targets.
		 *
		 * @param {object} column The card's current column.
		 * @return {Array<object>}
		 *
		 * @spec exclude Display helper — filters the lane list for the move menu.
		 */
		otherColumns(column) {
			return this.columns.filter((other) => other.id !== column.id)
		},

		/**
		 * @param {object} column A lane.
		 * @return {Array<object>} Its cards, in order.
		 * @spec exclude Display helper — the cards of one lane.
		 */
		tasksOfColumn(column) {
			return this.tasksByColumn[column.id] || []
		},

		/**
		 * @param {object} column A lane.
		 * @return {{text: string, over: boolean}}
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.3
		 */
		wipFor(column) {
			return wipState(this.tasksOfColumn(column).length, column.wipLimit)
		},

		/**
		 * Keyboard move to another lane: the same path as a drop.
		 *
		 * @param {object} task   The task to move.
		 * @param {object} column The target column.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.2
		 */
		async moveTask(task, column) {
			await this.applyMove(task, column, null)
			await this.focusCard(task)
		},

		/**
		 * After a keyboard move, put focus back on the moved card (platform-baseline
		 * 'A keyboard user moves a card'): its lane re-rendered it, so the menu
		 * that was open has no trigger left to return focus to.
		 *
		 * @param {object} task The moved task.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/platform-baseline/spec.md
		 */
		async focusCard(task) {
			await this.$nextTick()
			const open = this.$el?.querySelector?.(`[data-task-id="${String(task.id).replace(/["\\]/g, '\\$&')}"] .kanban-column__card-open`)
			open?.focus()
		},

		/**
		 * Optimistically put a task in a lane and PATCH its `column`,
		 * `columnOrder` and the lane's mapped status; revert and toast when the
		 * write fails. The server stamps `completedAt` when the status becomes
		 * done (TaskCompletionListener).
		 *
		 * @param {object}      task       The task to move.
		 * @param {object}      column     The target column.
		 * @param {object|null} beforeTask The card to land in front of.
		 * @param {string|null} [rowKey]   The target swimlane; a drop there also changes the grouped field.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.2
		 * @spec openspec/changes/boards-card-display/tasks.md#task-2.3
		 */
		async applyMove(task, column, beforeTask, rowKey = null) {
			let rowFields = {}
			if (rowKey !== null) {
				const result = swimlanePatch(task, this.boardView.group, rowKey)
				if (!result.ok) {
					showError(this.t('planninq', 'Cards stay in their epic row. Change the epic on the task page.'))
					return
				}
				rowFields = result.patch
			}
			const lane = this.tasksOfColumn(column).filter((card) => card.id !== task.id)
			const patch = buildMovePatch(column, lane, beforeTask)
			await this.patchTasks([{ id: task.id, ...patch, ...rowFields }])
		},

		/**
		 * Switch between the board, the list and the week, keeping the rest of
		 * the query (the filters among it).
		 *
		 * @param {string} view `board`, `list` or `week`.
		 *
		 * @spec openspec/changes/boards-list-toggle/tasks.md#task-1.2
		 * @spec openspec/changes/archive/2026-12-05-add-week-view-to-planning-board/tasks.md#task-2.3
		 */
		setView(view) {
			this.$router.replace({ query: pageViewQuery(this.$route.query, { view, fallback: this.defaultView }) })
			if (view === 'list') {
				this.loadPersonNames()
			}
		},

		/**
		 * Sort the list view on a column: ascending first, a second click
		 * descending, a third back to board order.
		 *
		 * @param {string} key The column key.
		 *
		 * @spec openspec/specs/kanban-board/spec.md
		 */
		sortListBy(key) {
			if (this.listSort.key !== key) {
				this.listSort = { key, dir: 'asc' }
			} else if (this.listSort.dir === 'asc') {
				this.listSort = { key, dir: 'desc' }
			} else {
				this.listSort = { key: '', dir: 'asc' }
			}
		},

		/**
		 * @param {string} key A list column key.
		 * @return {string} Its aria-sort value.
		 * @spec exclude Display helper — the aria-sort of a list column.
		 */
		listSortState(key) {
			if (this.listSort.key !== key) {
				return 'none'
			}
			return this.listSort.dir === 'desc' ? 'descending' : 'ascending'
		},

		/**
		 * @param {string} key A list column key.
		 * @return {string} The arrow shown next to the sorted column.
		 * @spec exclude Display helper — the sort arrow of a list column.
		 */
		listSortMark(key) {
			if (this.listSort.key !== key) {
				return ''
			}
			return this.listSort.dir === 'desc' ? '\u2193' : '\u2191'
		},

		/**
		 * @param {string} status A task status.
		 * @return {string} Its label.
		 * @spec exclude Display helper — the label of a task status.
		 */
		statusLabel(status) {
			const labels = {
				open: this.t('planninq', 'Open'),
				in_progress: this.t('planninq', 'In progress'),
				blocked: this.t('planninq', 'Blocked'),
				done: this.t('planninq', 'Done'),
				cancelled: this.t('planninq', 'Cancelled'),
			}
			return labels[status || 'open'] || ''
		},

		/**
		 * @param {string} priority A task priority.
		 * @return {string} Its label.
		 * @spec exclude Display helper — the label of a priority value.
		 */
		priorityLabel(priority) {
			const labels = {
				low: this.t('planninq', 'Low'),
				normal: this.t('planninq', 'Normal'),
				high: this.t('planninq', 'High'),
				urgent: this.t('planninq', 'Urgent'),
			}
			return labels[priority || 'normal'] || ''
		},

		/**
		 * @param {object} task A card.
		 * @return {string} The title of its parent task, or empty.
		 * @spec openspec/changes/tasks-subtasks-checklist/tasks.md#task-2.2
		 */
		parentTitle(task) {
			return task.parent ? (this.tasks.find((other) => other.id === task.parent)?.title || '') : ''
		},

		/**
		 * Copy a card with its checklist and subtasks; the copies appear on the board.
		 *
		 * @param {object} task The card.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/tasks-subtasks-checklist/tasks.md#task-5.1
		 */
		async duplicateTask(task) {
			const copy = await this.projectsStore.duplicateTask(task)
			if (!copy) {
				showError(this.t('planninq', 'Could not copy the task. Please try again.'))
				return
			}
			await this.loadTasks(this.project.id)
		},

		/**
		 * Set a card's priority from its action menu; the chip changes at once
		 * and reverts when the save fails.
		 *
		 * @param {object} task     The card.
		 * @param {string} priority The level.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/tasks-assignment-priority-labels/tasks.md#task-3.1
		 */
		async setPriority(task, priority) {
			const patch = priorityPatch(task, priority)
			if (!Object.keys(patch).length) {
				return
			}
			const previous = this.tasks
			this.tasks = this.tasks.map((other) => other.id === task.id ? { ...other, ...patch } : other)
			if (!await this.projectsStore.updateTask(task.id, patch)) {
				this.tasks = previous
				showError(this.t('planninq', 'Could not change the priority. Please try again.'))
			}
		},

		/**
		 * Take a card off the board: no column, last in the backlog.
		 *
		 * @param {object} task The card.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/backlog-list/tasks.md#task-3.1
		 */
		async moveToBacklog(task) {
			await this.patchTasks([{ id: task.id, ...moveToBacklogPatch(backlogTasks(this.tasks)) }])
		},

		/**
		 * Move a card one step up (-1) or down (+1) in its lane.
		 *
		 * @param {object} task      The card.
		 * @param {object} column    Its lane.
		 * @param {number} direction -1 or +1.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.4
		 */
		async stepCard(task, column, direction) {
			await this.patchTasks(orderPatchesForStep(this.tasksOfColumn(column), task, direction))
			await this.focusCard(task)
		},

		/**
		 * Apply task patches optimistically and persist them; revert all on a failure.
		 *
		 * @param {Array<object>} patches Each `{ id, ...fields }`.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.2
		 */
		async patchTasks(patches) {
			if (!patches.length) {
				return
			}
			const previous = this.tasks
			const byId = new Map(patches.map((patch) => [patch.id, patch]))
			this.tasks = this.tasks.map((task) => byId.has(task.id) ? { ...task, ...byId.get(task.id) } : task)
			const saved = await this.projectsStore.saveTaskOrder(this.project.id, patches)
			if (!saved) {
				this.tasks = previous
				showError(this.t('planninq', 'Could not move the task. Please try again.'))
				return
			}
			for (const updated of saved) {
				await this.showRuleEffects(updated.id, updated)
			}
		},

		/**
		 * Replace a moved card's rule-driven fields with what the server
		 * stored, and announce what the column's rules changed.
		 *
		 * @param {string} id     The task id.
		 * @param {object} stored The task the server returned.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-09-30-boards-column-automation/tasks.md#task-2.2
		 */
		async showRuleEffects(id, stored) {
			const sent = this.tasks.find((task) => task.id === id)
			const effects = ruleEffects(sent, stored)
			if (!sent || !hasRuleEffects(effects)) {
				return
			}
			const fields = ruleFieldsOf(stored)
			this.tasks = this.tasks.map((task) => task.id === id ? { ...task, ...fields } : task)
			const changes = await this.ruleChanges(effects)
			this.rulesAnnouncement = this.t('planninq', 'Rules applied: {changes}', { changes: changes.join(', ') })
		},

		/**
		 * The announced changes of a rule run: assignee, priority, then each added label.
		 *
		 * @param {object} effects What the rules changed (see ruleEffects).
		 * @return {Promise<Array<string>>}
		 *
		 * @spec openspec/changes/archive/2026-09-30-boards-column-automation/tasks.md#task-2.2
		 */
		async ruleChanges(effects) {
			const changes = []
			if ('assignedTo' in effects) {
				changes.push(await this.assigneeChange(effects.assignedTo))
			}
			if ('priority' in effects) {
				changes.push(this.t('planninq', 'priority {priority}', { priority: this.priorityLabel(effects.priority) }))
			}
			for (const added of effects.labelsAdded) {
				changes.push(this.t('planninq', 'label {label}', { label: this.labelsById.get(added)?.title || added }))
			}
			return changes
		},

		/**
		 * The announcement of a new assignee, by display name, or of its removal.
		 *
		 * @param {string} uid The new assignee, '' when removed.
		 * @return {Promise<string>}
		 *
		 * @spec openspec/changes/archive/2026-09-30-boards-column-automation/tasks.md#task-2.2
		 */
		async assigneeChange(uid) {
			const name = uid ? ((await displayNames([uid]))[uid] || uid) : ''
			return name ? this.t('planninq', 'assigned to {name}', { name }) : this.t('planninq', 'assignee removed')
		},

		/**
		 * @param {object} column A board column.
		 * @return {number} How many rules it runs.
		 * @spec openspec/changes/archive/2026-09-30-boards-column-automation/tasks.md#task-2.2
		 */
		ruleCount(column) {
			return columnRules(column).length
		},

		/**
		 * @param {object} column A board column.
		 * @return {string} The accessible label of its rules icon.
		 * @spec openspec/changes/archive/2026-09-30-boards-column-automation/tasks.md#task-2.2
		 */
		rulesLabel(column) {
			const count = this.ruleCount(column)
			return count === 1
				? this.t('planninq', '1 rule runs when a card enters this column')
				: this.t('planninq', '{count} rules run when a card enters this column', { count })
		},

		/**
		 * Move a column one place left or right.
		 *
		 * @param {object} column    The column.
		 * @param {number} direction -1 or +1.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-4.1
		 */
		async moveColumn(column, direction) {
			const order = columnOrderAfterMove(this.columns, column, direction)
			if (order.length && !(await this.projectsStore.saveColumnOrder(this.project.id, order))) {
				showError(this.t('planninq', 'Could not save the column. Please try again.'))
			}
			await this.loadColumns(this.project.id)
		},

		/**
		 * The subtasks of a task on this board; they move with it.
		 *
		 * @param {object} task The task.
		 * @return {Array<object>}
		 *
		 * @spec openspec/changes/tasks-move-between-projects/tasks.md#task-2.2
		 */
		subtasksOf(task) {
			return this.tasks.filter((other) => other.parent && String(other.parent) === String(task.id))
		},

		/**
		 * A card moved to another project: it and its subtasks leave this board.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/tasks-move-between-projects/tasks.md#task-2.2
		 */
		async onCardMoved() {
			this.movingTask = null
			await this.loadTasks(this.project.id)
		},

		/**
		 * A column moved or was copied to another project: reload this board.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/tasks-move-between-projects/tasks.md#task-3.1
		 */
		async onColumnToProject() {
			this.columnToProject = null
			await this.onColumnsChanged()
		},

		/**
		 * Reload lanes and cards after a column was added, edited or removed.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-4.1
		 */
		async onColumnsChanged() {
			this.editingColumn = null
			this.removingColumn = null
			this.rulesColumn = null
			await this.loadColumns(this.project.id)
			await this.loadTasks(this.project.id)
		},

		/**
		 * Open the project settings sidebar via the App.vue outlet.
		 *
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-7
		 */
		openSettings() {
			if (!this.setSidebar) {
				return
			}
			this.setSidebar({
				...ProjectSettingsSidebar,
				propsData: { project: this.project },
				on: {
					close: () => this.closeSidebar?.(),
					archived: () => this.$router.push({ name: 'Projects' }),
					columnsChanged: () => this.onColumnsChanged(),
					deleted: () => this.$router.push({ name: 'Projects' }),
				},
			})
		},
	},
}
</script>

<style scoped>
.project-board {
	padding: 8px 4px 24px;
	max-width: 1400px;
}

.project-board__header {
	display: flex;
	align-items: center;
	gap: 12px;
	margin-bottom: 24px;
	padding-bottom: 16px;
	border-bottom: 1px solid var(--color-border);
}

.project-board__color-accent {
	flex-shrink: 0;
	width: 6px;
	height: 32px;
	border-radius: 3px;
}

.project-board__icon {
	font-size: 24px;
	line-height: 1;
}

.project-board__title {
	flex: 1;
	margin: 0;
	font-size: 20px;
	font-weight: 600;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}

.project-board__header-actions {
	display: flex;
	align-items: flex-end;
	gap: 4px;
}

.project-board__search {
	max-width: 220px;
}

.project-board__loading {
	display: flex;
	justify-content: center;
	padding: 60px;
}

.project-board__swimlanes {
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.project-board__swimlane + .project-board__swimlane {
	border-top: 1px solid var(--color-border);
	padding-top: 8px;
}

.project-board__swimlane-header {
	margin: 0 0 8px;
	font-size: inherit;
}

.project-board__columns {
	display: flex;
	gap: 16px;
	align-items: flex-start;
	overflow-x: auto;
	padding-bottom: 8px;
}

.kanban-column {
	flex: 1 0 240px;
	min-width: 240px;
	max-width: 320px;
	display: flex;
	flex-direction: column;
	background: var(--color-background-dark);
	border: 1px solid var(--color-border);
	border-radius: 8px;
	padding: 8px;
}

.kanban-column--drop-target {
	border-color: var(--color-primary-element);
	box-shadow: 0 0 0 2px var(--color-primary-element-light);
}

.kanban-column__header {
	display: flex;
	align-items: center;
	gap: 8px;
	padding: 4px 8px 8px;
	border-top: 3px solid transparent;
}

.kanban-column__title {
	flex: 1;
}

.kanban-column__title {
	margin: 0;
	font-size: 14px;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
}

.kanban-column__count {
	font-size: 12px;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	background: var(--color-background-hover);
	border-radius: 12px;
	padding: 1px 8px;
}

.kanban-column__rules {
	display: inline-flex;
	align-items: center;
	color: var(--color-text-maxcontrast);
}

/* Over the WIP limit: warning colour AND the words "over limit", so colour
   is not the only signal (WCAG 1.4.1). The drop is never refused. */
.kanban-column__header--over .kanban-column__count {
	color: var(--color-warning-text);
	background: var(--color-warning-hover, var(--color-background-hover));
	border: 1px solid var(--color-warning);
}

.project-board__view-switch {
	display: flex;
	gap: 4px;
}

.project-board__list {
	width: 100%;
	border-collapse: collapse;
}

.project-board__list th,
.project-board__list td {
	padding: 4px 8px;
	text-align: start;
	border-bottom: 1px solid var(--color-border);
}

.project-board__list th {
	font-weight: 600;
	color: var(--color-text-maxcontrast);
}

.project-board__list-sort {
	display: inline-flex;
	gap: 4px;
	align-items: center;
	padding: 0;
	margin: 0;
	min-height: 0;
	border: none;
	background: none;
	font: inherit;
	color: inherit;
	cursor: pointer;
}

.project-board__list-sort:focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 2px;
}

.project-board__list-label {
	display: inline-block;
	margin-inline-end: 4px;
	padding: 0 6px;
	border-radius: var(--border-radius-pill, 12px);
	background: var(--color-background-dark);
	font-size: 12px;
}

.project-board__list-blocked {
	display: flex;
	gap: 6px;
	margin: 0;
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}

.project-board__list-blocked strong {
	color: var(--color-error-text, var(--color-error));
}

.project-board__add-column {
	flex: 0 0 auto;
	padding-top: 4px;
}

.kanban-column__body {
	display: flex;
	flex-direction: column;
	gap: 8px;
	min-height: 40px;
}

.kanban-column__card {
	position: relative;
	cursor: grab;
	border-radius: 8px;
}

.kanban-column__card:active {
	cursor: grabbing;
}

/* Perceivable keyboard focus (WCAG 2.4.7): the card's open button is visually hidden. */
.kanban-column__card:has(.kanban-column__card-open:focus-visible) {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 2px;
}

/* Keyboard "Move to…" affordance, top-right of the card. Revealed on
   hover/focus-within so it does not clutter the card at rest, but is always
   reachable by keyboard. */
.kanban-column__card-actions {
	position: absolute;
	top: 6px;
	inset-inline-end: 6px;
	opacity: 0;
	transition: opacity 0.1s ease-in-out;
}

.kanban-column__card:hover .kanban-column__card-actions,
.kanban-column__card:focus-within .kanban-column__card-actions {
	opacity: 1;
}

/* Honour a reduced-motion preference: the fade is decorative, so drop the
   transition rather than the visibility change — the actions must still
   appear on hover and focus. */
@media (prefers-reduced-motion: reduce) {
	.kanban-column__card-actions {
		transition: none;
	}
}

.kanban-column__card--highlight {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 2px;
	border-radius: 8px;
}

.kanban-column__empty {
	margin: 0;
	padding: 12px 8px;
	font-size: 12px;
	color: var(--color-text-maxcontrast);
	text-align: center;
}

.kanban-column__quick-add {
	padding: 8px;
	border-top: 1px solid var(--color-border);
}

.project-board__read-only {
	margin: 0 0 12px;
	color: var(--color-text-maxcontrast);
}

/* The column switcher is the phone's way between columns only. */
.project-board__phone-switcher {
	display: none;
}

/* Phone (platform-mobile-web, design Decision 3): one column at a time, the
   header and its buttons wrap, and the card's move menu shows without hover. */
@media (max-width: 600px) {
	.project-board {
		padding: 8px 0 24px;
	}

	.project-board__header,
	.project-board__header-actions {
		flex-wrap: wrap;
	}

	.project-board__title {
		flex: 1 1 100%;
		white-space: normal;
	}

	.project-board__phone-switcher {
		display: flex;
		flex-wrap: wrap;
		gap: 8px;
	}

	.project-board__columns {
		flex-wrap: wrap;
		overflow-x: visible;
	}

	.kanban-column {
		flex: 1 1 100%;
		min-width: 0;
		max-width: none;
	}

	.kanban-column--off-phone {
		display: none;
	}

	.kanban-column__card-actions {
		opacity: 1;
	}
}

/* No action needs hover: on a touch screen the move menu is always shown. */
@media (hover: none) {
	.kanban-column__card-actions {
		opacity: 1;
	}
}
</style>
