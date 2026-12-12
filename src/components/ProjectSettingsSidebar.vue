<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!-- SPDX-License-Identifier: EUPL-1.2 -->
<template>
	<NcAppSidebar
		v-model:open="internalOpen"
		v-model:active="activeTab"
		:name="project ? currentProject.title : t('planninq', 'Project settings')"
		@close="$emit('close')">
		<!-- Details tab -->
		<NcAppSidebarTab
			id="details"
			:name="t('planninq', 'Details')"
			:order="1">
			<template #icon>
				<PencilIcon :size="20" />
			</template>

			<div v-if="project" class="project-settings-sidebar__section">
				<!-- Title -->
				<NcTextField
					v-model="form.title"
					:label="t('planninq', 'Title')" />

				<!-- Project key (tasks-readable-keys): editable until a task carries it -->
				<NcTextField
					v-if="canEditKey"
					v-model="form.key"
					:label="t('planninq', 'Project key')"
					:helperText="t('planninq', 'Every task number starts with it, such as VERG-42.')"
					maxlength="10"
					data-testid="project-key" />
				<div v-else class="project-settings-sidebar__field">
					<span class="project-settings-sidebar__label">{{ t('planninq', 'Project key') }}</span>
					<span class="project-settings-sidebar__readonly" data-testid="project-key">{{ project.key }}</span>
				</div>

				<!-- The project's task address (tasks-create-by-email task 1.3) -->
				<div v-if="taskAddress" class="project-settings-sidebar__address" data-testid="project-mail-address">
					<span class="project-settings-sidebar__readonly">{{ t('planninq', 'Mail tasks to {address}', { address: taskAddress }) }}</span>
					<NcButton
						variant="tertiary"
						:aria-label="t('planninq', 'Copy the address')"
						data-testid="project-mail-address-copy"
						@click="copyTaskAddress">
						<template #icon>
							<ContentCopy :size="20" />
						</template>
					</NcButton>
				</div>

				<!-- Description -->
				<NcTextArea
					v-model="form.description"
					:label="t('planninq', 'Description')"
					rows="3" />

				<!-- Color -->
				<div class="project-settings-sidebar__field">
					<label class="project-settings-sidebar__label" for="sidebar-color">
						{{ t('planninq', 'Color') }}
					</label>
					<input
						id="sidebar-color"
						v-model="form.color"
						type="color"
						class="project-settings-sidebar__color"
						:aria-label="t('planninq', 'Project color')">
				</div>

				<!-- Icon -->
				<NcTextField
					v-model="form.icon"
					:label="t('planninq', 'Icon (emoji)')"
					:placeholder="t('planninq', 'e.g. 📁 🚀')" />

				<!-- Portfolio: its managers read the project (projects-grouping-hierarchy-fields) -->
				<NcSelect
					v-model="form.portfolio"
					:options="portfolioOptions"
					:clearable="false"
					:inputLabel="t('planninq', 'Portfolio')"
					label="label"
					data-testid="project-portfolio" />

				<!-- Parent: a programme above this project (projects-grouping-hierarchy-fields) -->
				<NcSelect
					v-model="form.parent"
					:options="parentChoices"
					:clearable="false"
					:inputLabel="t('planninq', 'Part of')"
					label="label"
					data-testid="project-parent" />

				<!-- Auto-scheduling on the timeline (planning-timeline-editing); the schema lets only the owner or an admin save it -->
				<NcCheckboxRadioSwitch
					v-model="form.autoSchedule"
					type="switch"
					aria-describedby="project-auto-schedule-hint"
					data-testid="project-auto-schedule">
					{{ t('planninq', 'Move blocked tasks along when a task slips') }}
				</NcCheckboxRadioSwitch>
				<p id="project-auto-schedule-hint" class="project-settings-sidebar__hint">
					{{ t('planninq', 'On the timeline, a later due date offers to move the tasks it blocks. Only "blocks" links count, and tasks only move later.') }}
				</p>

				<!-- The shared workflow the board's columns follow (projects-templates-shared-workflow) -->
				<NcSelect
					v-if="mayEditCaseLink && workflowOptions.length > 1"
					:modelValue="workflowOptions.find((option) => option.id === (project.workflow || null))"
					:options="workflowOptions"
					:clearable="false"
					:inputLabel="t('planninq', 'Workflow')"
					label="label"
					data-testid="project-workflow"
					@update:modelValue="pickWorkflow" />

				<!-- A template is listed under Templates and offered when a project is created (projects-templates-shared-workflow) -->
				<NcCheckboxRadioSwitch
					v-if="mayEditCaseLink"
					v-model="form.isTemplate"
					type="switch"
					data-testid="project-is-template">
					{{ t('planninq', 'Use as template') }}
				</NcCheckboxRadioSwitch>

				<!-- Project fields an admin defined (projects-grouping-hierarchy-fields) -->
				<div
					v-for="field in projectFields"
					:key="field.key"
					class="project-settings-sidebar__field"
					:data-testid="`project-field-${field.key}`">
					<NcSelect
						v-if="field.type === 'choice'"
						v-model="fieldForm[field.key]"
						:options="field.options || []"
						:inputLabel="field.required ? t('planninq', '{label} (required)', { label: field.label }) : field.label" />
					<NcCheckboxRadioSwitch v-else-if="field.type === 'boolean'" v-model="fieldForm[field.key]">
						{{ field.label }}
					</NcCheckboxRadioSwitch>
					<NcTextField
						v-else
						v-model="fieldForm[field.key]"
						:type="field.type === 'number' ? 'number' : (field.type === 'date' ? 'date' : 'text')"
						:label="field.required ? t('planninq', '{label} (required)', { label: field.label }) : field.label" />
					<p
						v-if="missingFields.includes(field.key)"
						class="project-settings-sidebar__error"
						role="alert"
						:data-testid="`project-field-${field.key}-error`">
						{{ t('planninq', '{label} is required', { label: field.label }) }}
					</p>
				</div>

				<!-- Case link (case-link-editing): owners and managers pick,
				     change and clear it; other members see it as a link. -->
				<div class="project-settings-sidebar__field">
					<CaseLinkField
						v-model="form.caseReference"
						:editable="mayEditCaseLink"
						testid="project-case" />
					<CaseHandoverSection v-if="project.caseReference" :project="project" />
				</div>

				<NcButton
					variant="primary"
					:disabled="saving"
					@click="saveDetails">
					<template v-if="saving" #icon>
						<NcLoadingIcon :size="16" />
					</template>
					{{ saving ? t('planninq', 'Saving…') : t('planninq', 'Save') }}
				</NcButton>

				<!-- Copy the project with the parts the manager picks (projects-templates-shared-workflow) -->
				<NcButton v-if="mayEditCaseLink" data-testid="project-copy" @click="showCopyDialog = true">
					{{ t('planninq', 'Copy project') }}
				</NcButton>
			</div>
		</NcAppSidebarTab>

		<!-- Members tab -->
		<NcAppSidebarTab
			id="members"
			:name="t('planninq', 'Members')"
			:order="2">
			<template #icon>
				<AccountGroupOutline :size="20" />
			</template>

			<div class="project-settings-sidebar__section">
				<p v-if="project && !mayManageMembers" class="project-settings-sidebar__hint" data-testid="members-read-only">
					{{ t('planninq', 'Only the owner and managers change who is on this project.') }}
				</p>
				<OwnerGroupPicker
					v-if="project"
					:projectId="project.id"
					:ownerGroup="ownerGroup"
					:groupName="ownerGroup ? (memberGroupNames[ownerGroup] || '') : ''"
					:canChange="mayChangeOwnerGroup"
					@changed="onOwnerGroupChanged" />
				<MemberSearch
					v-if="project && mayManageMembers"
					:projectId="project.id"
					:existingMembers="onProjectUsers"
					:existingGroups="onProjectGroups"
					@added="onMemberAdded" />

				<ul class="project-settings-sidebar__members" role="list" data-testid="project-members">
					<li
						v-for="entry in memberRows"
						:key="entry.key"
						class="project-settings-sidebar__member"
						:data-testid="`project-member-${entry.key}`">
						<NcAvatar
							v-if="entry.type === 'user'"
							:user="entry.id"
							:displayName="entry.name"
							:size="32"
							:aria-label="entry.name" />
						<AccountGroupOutline v-else :size="32" />
						<span class="project-settings-sidebar__member-name">
							{{ entry.name }}
							<span v-if="entry.type === 'group'" class="project-settings-sidebar__member-note">
								{{ t('planninq', 'Everyone in this group') }}
							</span>
						</span>
						<div class="project-settings-sidebar__member-actions">
							<NcSelect
								v-if="mayManageMembers && entry.role !== 'owner'"
								:modelValue="roleOption(entry.role)"
								:options="roleOptions"
								:inputLabel="t('planninq', 'Role of {name}', { name: entry.name })"
								:labelOutside="false"
								:clearable="false"
								:searchable="false"
								class="project-settings-sidebar__role"
								:data-testid="`member-role-${entry.key}`"
								@update:modelValue="(option) => changeRole(entry, option)" />
							<span v-else class="project-settings-sidebar__role-name">{{ roleLabel(entry.role) }}</span>
							<!-- Leave project (current user) -->
							<NcButton
								v-if="entry.type === 'user' && entry.id === currentUid"
								variant="tertiary"
								:aria-label="t('planninq', 'Leave project')"
								@click="showLeaveDialog = true">
								{{ t('planninq', 'Leave project') }}
							</NcButton>
							<!-- Remove a group -->
							<NcButton
								v-else-if="mayManageMembers && entry.role !== 'owner' && entry.type === 'group'"
								variant="tertiary-no-background"
								:aria-label="t('planninq', 'Remove {name}', { name: entry.name })"
								@click="removeGroup(entry.id)">
								<template #icon>
									<CloseIcon :size="16" />
								</template>
							</NcButton>
							<!-- Remove member (other users) -->
							<NcButton
								v-else-if="mayManageMembers && entry.role !== 'owner'"
								variant="tertiary-no-background"
								:aria-label="t('planninq', 'Remove {name}', { name: entry.name })"
								@click="confirmRemoveMember(entry.id)">
								<template #icon>
									<CloseIcon :size="16" />
								</template>
							</NcButton>
						</div>
					</li>
				</ul>

				<!-- Assigned task warning before removal -->
				<div v-if="removalWarning" class="project-settings-sidebar__warning" role="alert">
					{{ removalWarning }}
					<NcButton variant="error" @click="executeRemoval">
						{{ t('planninq', 'Remove anyway') }}
					</NcButton>
					<NcButton @click="cancelRemoval">
						{{ t('planninq', 'Cancel') }}
					</NcButton>
				</div>
			</div>
		</NcAppSidebarTab>

		<!-- Columns tab: the board's lanes as a keyboard-friendly list -->
		<NcAppSidebarTab
			v-if="project"
			id="columns"
			:name="t('planninq', 'Columns')"
			:order="3">
			<template #icon>
				<ViewColumnOutline :size="20" />
			</template>
			<p v-if="project.workflow" class="project-settings-sidebar__hint" data-testid="project-columns-workflow">
				{{ t('planninq', 'The columns follow the project\'s workflow. An admin changes them in the workflow.') }}
			</p>
			<ColumnSettingsList
				:projectId="project.id"
				:canManage="canManageColumns && !project.workflow"
				@changed="$emit('columnsChanged')" />
		</NcAppSidebarTab>

		<!-- Share tab: read-only board links, for owners and managers (projects-public-share 3.1) -->
		<NcAppSidebarTab
			v-if="project && mayManageMembers"
			id="share"
			:name="t('planninq', 'Share')"
			:order="4">
			<template #icon>
				<LinkVariant :size="20" />
			</template>
			<ProjectShareSection :project="project" />
		</NcAppSidebarTab>

		<!-- Danger zone tab -->
		<NcAppSidebarTab
			id="danger"
			:name="t('planninq', 'Danger zone')"
			:order="5">
			<template #icon>
				<AlertCircleOutline :size="20" />
			</template>

			<div class="project-settings-sidebar__section">
				<!-- Restore an archived project (projects-lifecycle-policy) -->
				<div v-if="lifecycle.restore" class="project-settings-sidebar__danger-item">
					<p>{{ t('planninq', 'Bring this project back to the active list.') }}</p>
					<NcButton variant="primary" data-testid="project-restore" @click="doRestore">
						{{ t('planninq', 'Restore project') }}
					</NcButton>
				</div>

				<!-- Export the whole project (project-data-export): owners and managers only -->
				<div v-if="mayExport" class="project-settings-sidebar__danger-item">
					<p>{{ t('planninq', 'Download everything in this project as a zip in your Files.') }}</p>
					<NcButton data-testid="project-export" @click="showExportDialog = true">
						{{ t('planninq', 'Export project') }}
					</NcButton>
				</div>

				<div v-if="lifecycle.archive" class="project-settings-sidebar__danger-item">
					<p>{{ t('planninq', 'Archive this project. It will no longer appear in the active list.') }}</p>
					<NcButton
						v-if="!confirmArchive"
						variant="warning"
						@click="confirmArchive = true">
						{{ t('planninq', 'Archive project') }}
					</NcButton>
					<div v-else class="project-settings-sidebar__confirm-row">
						<span>{{ t('planninq', 'Are you sure?') }}</span>
						<NcButton variant="warning" @click="doArchive">
							{{ t('planninq', 'Yes, archive') }}
						</NcButton>
						<NcButton @click="confirmArchive = false">
							{{ t('planninq', 'Cancel') }}
						</NcButton>
					</div>
				</div>

				<div class="project-settings-sidebar__danger-item">
					<p>{{ t('planninq', 'Permanently delete this project and all its tasks.') }}</p>
					<NcButton variant="error" @click="showDeleteDialog = true">
						{{ t('planninq', 'Delete project') }}
					</NcButton>
				</div>
			</div>
		</NcAppSidebarTab>

		<!-- Dialogs -->
		<ProjectLeaveDialog
			v-if="showLeaveDialog && project"
			:projectId="project.id"
			@close="showLeaveDialog = false"
			@left="onLeft" />

		<WorkflowMoveDialog
			v-if="movingWorkflow && project"
			:project="project"
			:workflow="movingWorkflow.workflow"
			@close="movingWorkflow = null"
			@moved="onWorkflowMoved" />

		<ProjectCopyDialog
			v-if="showCopyDialog && project"
			:project="project"
			@close="showCopyDialog = false"
			@copied="onCopied" />

		<ProjectExportDialog
			v-if="showExportDialog && project"
			:projectId="project.id"
			@close="showExportDialog = false" />

		<ProjectDeleteDialog
			v-if="showDeleteDialog && project"
			:project="project"
			@close="showDeleteDialog = false"
			@deleted="onDeleted" />
	</NcAppSidebar>
</template>

<script>
import { getCurrentUser } from '@nextcloud/auth'
import { showError, showSuccess } from '@nextcloud/dialogs'
/**
 * ProjectSettingsSidebar.
 *
 * NcAppSidebar with Details/Members/Danger tabs for editing a project,
 * managing members, and archive/delete actions. The Details tab carries the
 * project's case link, which owners and managers may change. The Share tab
 * makes read-only board links (projects-public-share).
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-6
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-7
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-10
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-13
 * @spec openspec/changes/archive/2026-11-24-case-link-editing/tasks.md#task-1.1
 * @spec openspec/changes/archive/2026-11-25-projects-public-share/tasks.md#task-3.1
 */
import {
	NcAppSidebar,
	NcAppSidebarTab,
	NcAvatar,
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcSelect,
	NcTextArea,
	NcTextField,
} from '@nextcloud/vue'
import AccountGroupOutline from 'vue-material-design-icons/AccountGroupOutline.vue'
import AlertCircleOutline from 'vue-material-design-icons/AlertCircleOutline.vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import ContentCopy from 'vue-material-design-icons/ContentCopy.vue'
import LinkVariant from 'vue-material-design-icons/LinkVariant.vue'
import PencilIcon from 'vue-material-design-icons/Pencil.vue'
import ViewColumnOutline from 'vue-material-design-icons/ViewColumnOutline.vue'
import ProjectCopyDialog from '../dialogs/ProjectCopyDialog.vue'
import ProjectDeleteDialog from '../dialogs/ProjectDeleteDialog.vue'
import ProjectExportDialog from '../dialogs/ProjectExportDialog.vue'
import ProjectLeaveDialog from '../dialogs/ProjectLeaveDialog.vue'
import WorkflowMoveDialog from '../dialogs/WorkflowMoveDialog.vue'
import CaseHandoverSection from './CaseHandoverSection.vue'
import CaseLinkField from './CaseLinkField.vue'
import ColumnSettingsList from './ColumnSettingsList.vue'
import MemberSearch from './MemberSearch.vue'
import OwnerGroupPicker from './OwnerGroupPicker.vue'
import ProjectShareSection from './ProjectShareSection.vue'
import { listWorkflows } from '../api/workflows.js'
import { useSettingsStore } from '../store/modules/settings.js'
import { useProjectsStore } from '../store/projects.js'
import { canEditCaseLink } from '../utils/caseLink.js'
import { projectAddress } from '../utils/mailIntake.js'
import { memberEntries } from '../utils/memberSearch.js'
import { portfolioIdOf, sortPortfolios } from '../utils/portfolioGrouping.js'
import { customFieldValues, missingRequired, sortFields } from '../utils/projectFields.js'
import { lifecycleButtons } from '../utils/projectLifecycle.js'
import { ASSIGNABLE_ROLES, canManageMembers, canSetOwnerGroup, currentGroupIds, ownerGroupOf, projectRole } from '../utils/projectRole.js'
import { parentIdOf, parentOptions, parentRefusal } from '../utils/projectTree.js'
import { displayNames, groupNames } from '../utils/userNames.js'
import { keyEditable, keyRefusal, normaliseProjectKey } from '../utils/workItemKeys.js'

/**
 * The sidebar's dialogs, all closed: leave, delete and export.
 *
 * @return {{showLeaveDialog: boolean, showDeleteDialog: boolean, showExportDialog: boolean}}
 */
function closedDialogs() {
	return { showLeaveDialog: false, showDeleteDialog: false, showCopyDialog: false, showExportDialog: false }
}

/**
 * The details form of a project, filled from the project when there is one.
 *
 * @spec exclude Component state factory, split out of data() to keep it short.
 * @param {object|null} project The project being edited.
 * @return {object}
 */
function projectForm(project) {
	return {
		title: project?.title || '',
		key: project?.key || '',
		description: project?.description || '',
		color: project?.color || '#0082c9',
		icon: project?.icon || '',
		portfolio: null,
		parent: null,
		autoSchedule: project?.autoSchedule === true,
		caseReference: project?.caseReference || null,
		isTemplate: project?.isTemplate === true,
	}
}

export default {
	name: 'ProjectSettingsSidebar',

	components: {
		CaseHandoverSection,
		CaseLinkField,
		LinkVariant,
		NcAppSidebar,
		NcAppSidebarTab,
		NcAvatar,
		NcButton,
		NcCheckboxRadioSwitch,
		NcLoadingIcon,
		NcSelect,
		NcTextField,
		NcTextArea,
		AccountGroupOutline,
		AlertCircleOutline,
		CloseIcon,
		ContentCopy,
		PencilIcon,
		ViewColumnOutline,
		ColumnSettingsList,
		MemberSearch,
		OwnerGroupPicker,
		ProjectShareSection,
		ProjectLeaveDialog,
		ProjectCopyDialog,
		ProjectDeleteDialog,
		WorkflowMoveDialog,
		ProjectExportDialog,
	},

	props: {
		project: {
			type: Object,
			default: null,
		},
	},

	emits: ['close', 'archived', 'restored', 'deleted', 'columnsChanged'],

	data() {
		return {
			internalOpen: true,
			activeTab: 'details',
			saving: false,
			confirmArchive: false,
			...closedDialogs(),
			// The shared workflows a manager can put the project on, and the move being confirmed.
			workflows: [],
			movingWorkflow: null,
			removalWarning: null,
			pendingRemoveUid: null,
			form: projectForm(this.project),

			projectFields: [],
			fieldForm: {},
			// The lifecycle actions OpenRegister offers on this project; null until read.
			projectActions: null,
			missingFields: [],

			portfolios: [],

			// Display names of the people and names of the groups on the Members tab.
			memberNames: {},
			memberGroupNames: {},
		}
	},

	computed: {
		/**
		 * The project as the store holds it now, so a member added or removed
		 * shows at once; the prop is the object the sidebar was opened with.
		 *
		 * @return {object}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-3.2
		 */
		currentProject() {
			const active = this.projectsStore.activeProject
			return active && this.project && active.id === this.project.id ? active : (this.project || {})
		},

		/**
		 * The Members tab rows: people by display name, then groups by name.
		 *
		 * @return {Array<object>}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-3.2
		 */
		memberRows() {
			return memberEntries(this.currentProject, this.memberNames, this.memberGroupNames)
		},

		/**
		 * Whether the caller may export the whole project: its owner or a
		 * manager, directly or through a group, as the export endpoint checks.
		 *
		 * @return {boolean}
		 *
		 * @spec openspec/changes/archive/2026-11-24-project-data-export/tasks.md#task-4.1
		 */
		mayExport() {
			return canManageMembers(projectRole(this.currentProject, this.currentUid, currentGroupIds()))
		},

		/**
		 * Whether the caller may set or clear the owning group: the owner,
		 * anyone in the owning group, or an admin.
		 *
		 * @return {boolean}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.1
		 */
		mayChangeOwnerGroup() {
			return getCurrentUser()?.isAdmin === true || canSetOwnerGroup(projectRole(this.currentProject, this.currentUid, currentGroupIds()))
		},

		/**
		 * The group that owns the project, or null.
		 *
		 * @return {string|null}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.1
		 */
		ownerGroup() {
			return ownerGroupOf(this.currentProject)
		},

		/**
		 * Whether the caller may change who is on the project: the owner, a
		 * manager (directly or through a group) or an admin.
		 *
		 * @return {boolean}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.3
		 */
		mayManageMembers() {
			return getCurrentUser()?.isAdmin === true || canManageMembers(projectRole(this.currentProject, this.currentUid, currentGroupIds()))
		},

		/**
		 * Whether the caller may change the project's case link: the owner, a
		 * manager or an admin. Other members see the link only.
		 *
		 * @return {boolean}
		 *
		 * @spec openspec/changes/archive/2026-11-24-case-link-editing/tasks.md#task-1.1
		 */
		mayEditCaseLink() {
			return canEditCaseLink(projectRole(this.currentProject, this.currentUid, currentGroupIds()), getCurrentUser()?.isAdmin === true)
		},

		/**
		 * Everyone already on the project in person, whatever their role.
		 *
		 * @return {Array<string>}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.3
		 */
		onProjectUsers() {
			return this.memberRows.filter((row) => row.type === 'user').map((row) => row.id)
		},

		/**
		 * Every group already on the project, whatever its role.
		 *
		 * @return {Array<string>}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.3
		 */
		onProjectGroups() {
			return this.memberRows.filter((row) => row.type === 'group').map((row) => row.id)
		},

		/**
		 * The roles a manager hands out, as picker options.
		 *
		 * @return {Array<{id: string, label: string}>}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.3
		 */
		roleOptions() {
			return ASSIGNABLE_ROLES.map((role) => ({ id: role, label: this.roleLabel(role) }))
		},

		/**
		 * @spec exclude Store passthrough — returns the projects Pinia store.
		 */
		projectsStore() {
			return useProjectsStore()
		},

		/**
		 * @spec exclude Auth passthrough — returns the current user's UID.
		 */
		currentUid() {
			return getCurrentUser()?.uid || ''
		},

		/**
		 * The workflows as select options, after "No workflow".
		 *
		 * @return {Array<{id: string|null, label: string, workflow: object|null}>}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/tasks.md#task-2.5
		 */
		workflowOptions() {
			return [
				{ id: null, label: this.t('planninq', 'No workflow'), workflow: null },
				...this.workflows.map((workflow) => ({ id: workflow.id, label: workflow.title, workflow })),
			]
		},

		/**
		 * Whether the current user may manage the board columns: the project
		 * owner or an admin, the rule the server enforces too.
		 *
		 * @return {boolean}
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-4.2
		 */
		canManageColumns() {
			return getCurrentUser()?.isAdmin === true || (!!this.currentUid && this.project?.owner === this.currentUid)
		},

		/**
		 * Which of Archive and Restore the Danger zone shows.
		 *
		 * @return {{archive: boolean, restore: boolean}}
		 *
		 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-1.4
		 */
		lifecycle() {
			return lifecycleButtons(this.project, this.projectActions)
		},

		/**
		 * Whether the key may still change: until a task carries it.
		 *
		 * @return {boolean}
		 *
		 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-1.3
		 */
		canEditKey() {
			return keyEditable(this.project)
		},

		/**
		 * No parent, then every project the user reads except this one and its subprojects.
		 *
		 * @return {Array<{id: string, label: string}>}
		 *
		 * @spec openspec/changes/projects-grouping-hierarchy-fields/tasks.md#task-2.1
		 */
		parentChoices() {
			return [
				{ id: '', label: this.t('planninq', 'No parent project') },
				...parentOptions(this.projectsStore.projects, this.project).map((p) => ({ id: String(p.id), label: String(p.title ?? '') })),
			]
		},

		/**
		 * No portfolio, then every portfolio in list order.
		 *
		 * @return {Array<{id: string, label: string}>}
		 *
		 * @spec openspec/changes/projects-grouping-hierarchy-fields/tasks.md#task-1.2
		 */
		portfolioOptions() {
			return [
				{ id: '', label: this.t('planninq', 'No portfolio') },
				...sortPortfolios(this.portfolios).map((p) => ({ id: String(p.id), label: String(p.title ?? '') })),
			]
		},

		/**
		 * The project's task address while mail intake is on, or null.
		 *
		 * @return {string|null}
		 *
		 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/specs/task-mail-intake/spec.md#requirement-each-project-with-a-key-has-a-task-address
		 */
		taskAddress() {
			const settings = useSettingsStore().settings ?? {}
			if (settings.mail_intake_enabled !== '1') {
				return null
			}
			return projectAddress(settings.mail_intake_address, this.project?.key)
		},
	},

	watch: {
		memberRows: {
			immediate: true,
			/**
			 * Resolve the names on the Members tab whenever its lists change.
			 *
			 * @param {Array<object>} rows The Members tab rows.
			 *
			 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-3.2
			 */
			async handler(rows) {
				const users = rows.filter((row) => row.type === 'user' && !(row.id in this.memberNames)).map((row) => row.id)
				const groups = rows.filter((row) => row.type === 'group' && !(row.id in this.memberGroupNames)).map((row) => row.id)
				if (users.length) {
					this.memberNames = { ...this.memberNames, ...(await displayNames(users)) }
				}
				if (groups.length) {
					this.memberGroupNames = { ...this.memberGroupNames, ...(await groupNames(groups)) }
				}
			},
		},

		/**
		 * @spec exclude Framework glue — syncs the project prop into the edit form on change.
		 * @param {object} newVal The updated project object.
		 */
		project(newVal) {
			if (newVal) {
				this.form.title = newVal.title || ''
				this.form.key = newVal.key || ''
				this.form.description = newVal.description || ''
				this.form.color = newVal.color || '#0082c9'
				this.form.icon = newVal.icon || ''
				this.form.portfolio = this.portfolioOption(newVal)
				this.form.parent = this.parentOption(newVal)
				this.form.autoSchedule = newVal.autoSchedule === true
				this.form.isTemplate = newVal.isTemplate === true
				this.form.caseReference = newVal.caseReference || null
				this.fieldForm = { ...(newVal.customFields || {}) }
				this.missingFields = []
				this.loadActions()
			}
		},
	},

	/**
	 * Load the portfolios for the Portfolio field.
	 *
	 * @spec openspec/changes/projects-grouping-hierarchy-fields/tasks.md#task-1.2
	 */
	async mounted() {
		const [portfolios, fields] = await Promise.all([
			this.projectsStore.fetchPortfolios(),
			this.projectsStore.fetchProjectFields(),
			this.projectsStore.projects.length ? Promise.resolve() : this.projectsStore.fetchProjects(),
		])
		this.portfolios = portfolios
		this.projectFields = sortFields(fields)
		this.workflows = await listWorkflows().catch(() => [])
		this.fieldForm = { ...(this.project?.customFields || {}) }
		this.form.portfolio = this.portfolioOption(this.project)
		this.form.parent = this.parentOption(this.project)
		this.loadActions()
		// The task address needs the mail intake settings (tasks-create-by-email task 1.3).
		const settings = useSettingsStore()
		if (settings.settings?.mail_intake_enabled === undefined) {
			settings.fetchSettings()
		}
	},

	methods: {
		/**
		 * Copy the project's task address.
		 *
		 * @spec openspec/changes/archive/2026-11-24-tasks-create-by-email/specs/task-mail-intake/spec.md#requirement-each-project-with-a-key-has-a-task-address
		 */
		async copyTaskAddress() {
			try {
				await navigator.clipboard.writeText(this.taskAddress)
				showSuccess(this.t('planninq', 'Address copied'))
			} catch {
				showError(this.t('planninq', 'The address could not be copied'))
			}
		},

		/**
		 * Read the lifecycle actions OpenRegister offers on the project.
		 *
		 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-1.4
		 */
		async loadActions() {
			this.projectActions = this.project?.id ? await this.projectsStore.fetchProjectActions(this.project.id) : null
		},

		/**
		 * Restore the archived project, then show Archive again.
		 *
		 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-1.4
		 */
		async doRestore() {
			const restored = await this.projectsStore.restoreProject(this.project.id)
			if (!restored) {
				showError(this.t('planninq', 'Could not restore the project'))
				return
			}
			showSuccess(this.t('planninq', 'Project restored'))
			this.$emit('restored', restored)
			await this.loadActions()
		},

		/**
		 * The option of a project's portfolio, or No portfolio.
		 *
		 * @param {object} project The project.
		 * @return {{id: string, label: string}}
		 *
		 * @spec openspec/changes/projects-grouping-hierarchy-fields/tasks.md#task-1.2
		 */
		portfolioOption(project) {
			const id = portfolioIdOf(project)
			return this.portfolioOptions.find((option) => option.id === id) || this.portfolioOptions[0]
		},

		/**
		 * The option of a project's parent, or No parent project.
		 *
		 * @param {object} project The project.
		 * @return {{id: string, label: string}}
		 *
		 * @spec openspec/changes/projects-grouping-hierarchy-fields/tasks.md#task-2.1
		 */
		parentOption(project) {
			const id = parentIdOf(project)
			return this.parentChoices.find((option) => option.id === id) || this.parentChoices[0]
		},

		/**
		 * Persist title/description/color/icon edits with a PATCH of the Details fields only.
		 *
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-7
		 * @spec openspec/changes/archive/2026-09-30-planning-timeline-editing/tasks.md#task-3.1
		 */
		async saveDetails() {
			this.missingFields = missingRequired(this.projectFields, this.fieldForm)
			if (this.missingFields.length) {
				return
			}
			this.saving = true
			const firstKey = !this.project.key && !!normaliseProjectKey(this.form.key)
			try {
				const saved = await this.projectsStore.patchProject(this.project.id, this.detailsPatch())
				this.reportSaved(saved, firstKey)
			} catch {
				showError(this.t('planninq', 'Could not save project'))
			} finally {
				this.saving = false
			}
		},

		/**
		 * The Details fields to PATCH, with the key only when it may be edited,
		 * and the case link and template flag only for an owner, manager or admin.
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/tasks.md#task-1.1
		 * @return {object}
		 */
		detailsPatch() {
			const details = { ...this.textDetails(), ...this.linkDetails(), autoSchedule: this.form.autoSchedule === true, customFields: this.customFieldsPatch() }
			if (this.canEditKey) {
				details.key = normaliseProjectKey(this.form.key) || null
			}
			if (this.mayEditCaseLink) {
				details.caseReference = this.form.caseReference || null
				details.isTemplate = this.form.isTemplate === true
			}
			return details
		},

		/**
		 * The trimmed text and colour fields of the form.
		 *
		 * @return {object}
		 */
		textDetails() {
			return {
				title: this.form.title.trim(),
				description: this.form.description.trim() || undefined,
				color: this.form.color,
				icon: this.form.icon.trim() || undefined,
			}
		},

		/**
		 * The portfolio and parent links of the form, null when unset.
		 *
		 * @return {object}
		 */
		linkDetails() {
			return {
				portfolio: this.form.portfolio?.id || null,
				parent: this.form.parent?.id || null,
			}
		},

		/**
		 * The stored custom fields with cleared and edited values applied.
		 *
		 * @return {object}
		 */
		customFieldsPatch() {
			return { ...(this.project.customFields || {}), ...this.clearedFields(), ...customFieldValues(this.projectFields, this.fieldForm) }
		},

		/**
		 * Tell the user how the save went; a refused save resets the parent choice.
		 *
		 * @param {object|null} saved The saved project, or null when refused
		 * @param {boolean} firstKey Whether this save gave the project its first key
		 */
		reportSaved(saved, firstKey) {
			if (!saved) {
				showError(this.saveFailure(this.projectsStore.error))
				this.form.parent = this.parentOption(this.project)
				return
			}
			showSuccess(firstKey
				? this.t('planninq', 'Project saved. The existing tasks get their numbers in the background.')
				: this.t('planninq', 'Project saved'))
		},

		/**
		 * The defined fields emptied in the form, so a cleared value is removed rather than kept.
		 *
		 * @return {object}
		 *
		 * @spec openspec/changes/projects-grouping-hierarchy-fields/tasks.md#task-3.3
		 */
		clearedFields() {
			return Object.fromEntries(this.projectFields.map((field) => [field.key, undefined]))
		},

		/**
		 * The message for a project save the server refused.
		 *
		 * @param {string} error The store's error text.
		 * @return {string}
		 *
		 * @spec openspec/changes/projects-grouping-hierarchy-fields/tasks.md#task-2.1
		 */
		saveFailure(error) {
			const key = {
				used: this.t('planninq', 'This key is already used by another project.'),
				format: this.t('planninq', 'Use 2 to 10 letters and digits, starting with a letter.'),
				fixed: this.t('planninq', 'The key cannot change once tasks carry it.'),
			}[keyRefusal(error)]
			if (key) {
				return key
			}
			return {
				cycle: this.t('planninq', 'A project cannot sit under one of its own subprojects.'),
				depth: this.t('planninq', 'Projects nest three levels deep at most: programme, project and subproject.'),
			}[parentRefusal(error)] || this.t('planninq', 'Could not save project')
		},

		/**
		 * Remember the owning group's name and refresh the project after it changes.
		 *
		 * @param {object} group The group picked, `{ id, name }`, with id null when cleared.
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.1
		 */
		onOwnerGroupChanged(group) {
			if (group?.id && group.name) {
				this.memberGroupNames = { ...this.memberGroupNames, [group.id]: group.name }
			}
			this.projectsStore.fetchProject(this.project.id)
		},

		/**
		 * Remember the picked name and refresh the project after a member is added.
		 *
		 * @param {object} option The person or group added.
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-3.2
		 */

		onMemberAdded(option) {
			if (option?.type === 'group') {
				this.memberGroupNames = { ...this.memberGroupNames, [option.id]: option.displayName }
			} else if (option?.id) {
				this.memberNames = { ...this.memberNames, [option.id]: option.displayName }
			}
			this.projectsStore.fetchProject(this.project.id)
		},

		/**
		 * The word for a role.
		 *
		 * @param {string} role A role.
		 * @return {string}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.3
		 */
		roleLabel(role) {
			return {
				owner: this.t('planninq', 'Owner'),
				manager: this.t('planninq', 'Manager'),
				member: this.t('planninq', 'Member'),
				viewer: this.t('planninq', 'Viewer'),
			}[role] || role
		},

		/**
		 * The picker option for a role.
		 *
		 * @param {string} role A role.
		 * @return {{id: string, label: string}}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.3
		 */
		roleOption(role) {
			return { id: role, label: this.roleLabel(role) }
		},

		/**
		 * Give a person or a group another role.
		 *
		 * @param {object} entry The Members tab row.
		 * @param {{id: string}|null} option The picked role.
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.4
		 */
		async changeRole(entry, option) {
			if (!option || option.id === entry.role) {
				return
			}
			const updated = await this.projectsStore.setMemberRole(this.project.id, entry.id, entry.type, option.id)
			if (!updated) {
				showError(this.t('planninq', 'Could not change the role'))
			}
		},

		/**
		 * Stop sharing the project with a group.
		 *
		 * @param {string} gid The group id.
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-3.2
		 */
		async removeGroup(gid) {
			try {
				await this.projectsStore.setMemberRole(this.project.id, gid, 'group', null)
			} catch {
				showError(this.t('planninq', 'Could not remove the group'))
			}
		},

		/**
		 * Show assigned-task warning before removing a member.
		 * Queries the task count first (read-only); only removes if count is zero.
		 *
		 * @param {string} uid Nextcloud UID to remove
		 *
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-10
		 */
		async confirmRemoveMember(uid) {
			const count = await this.projectsStore.getMemberTaskCount(this.project.id, uid)
			if (count > 0) {
				// Show warning — do NOT remove yet.
				this.pendingRemoveUid = uid
				this.removalWarning = this.t('planninq', '{name} has {tasks} assigned in this project', {
					name: uid,
					tasks: this.n('planninq', '{count} task', '{count} tasks', count, { count }),
				})
			} else {
				// No assigned tasks — remove immediately.
				await this.projectsStore.removeMember(this.project.id, uid)
				await this.projectsStore.fetchProject(this.project.id)
			}
		},

		/**
		 * Confirm a pending member removal after the assigned-task warning —
		 * removes the member and refreshes the project.
		 *
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-10
		 */
		async executeRemoval() {
			if (this.pendingRemoveUid) {
				await this.projectsStore.removeMember(this.project.id, this.pendingRemoveUid)
				await this.projectsStore.fetchProject(this.project.id)
			}
			this.cancelRemoval()
		},

		/**
		 * @spec exclude State-reset glue — clears the pending member-removal warning.
		 */
		cancelRemoval() {
			this.removalWarning = null
			this.pendingRemoveUid = null
		},

		/**
		 * Archive the project from the danger-zone tab.
		 *
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-6
		 */
		async doArchive() {
			const result = await this.projectsStore.archiveProject(this.project.id)
			if (result) {
				this.$emit('archived')
				this.$emit('close')
			}
			this.confirmArchive = false
		},

		/**
		 * @spec exclude Event-wiring glue — closes the sidebar and routes to Projects after leaving.
		 */
		onLeft() {
			this.showLeaveDialog = false
			this.$emit('close')
			this.$router.push({ name: 'Projects' })
		},

		/**
		 * Ask to confirm a different workflow before the board's columns change.
		 *
		 * @param {{id: string|null, workflow: object|null}} option The picked option.
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/tasks.md#task-2.5
		 */
		pickWorkflow(option) {
			if (option.id !== (this.project.workflow || null)) {
				this.movingWorkflow = option
			}
		},

		/**
		 * @spec exclude Event-wiring glue — closes the dialog and tells the board its columns changed.
		 */
		onWorkflowMoved() {
			this.movingWorkflow = null
			this.$emit('columnsChanged')
		},

		/**
		 * Open the copy's board once the copy is made.
		 *
		 * @param {object} copy The new project.
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-templates-shared-workflow/tasks.md#task-1.3
		 */
		onCopied(copy) {
			this.showCopyDialog = false
			this.projectsStore.projects = [...this.projectsStore.projects, copy]
			this.$emit('close')
			this.$router.push({ name: 'ProjectBoard', params: { id: copy.id } })
		},

		/**
		 * @spec exclude Event-wiring glue — re-emits deleted/close after a project delete.
		 */
		onDeleted() {
			this.showDeleteDialog = false
			this.$emit('deleted')
			this.$emit('close')
		},
	},
}
</script>

<style scoped>
.project-settings-sidebar__section {
	display: flex;
	flex-direction: column;
	gap: 16px;
	padding: 8px 0;
}

.project-settings-sidebar__field {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.project-settings-sidebar__error {
	margin: 4px 0 0;
	color: var(--color-error-text);
}

.project-settings-sidebar__label {
	font-size: 13px;
	font-weight: 500;
	color: var(--color-main-text);
}

.project-settings-sidebar__address {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline);
	word-break: break-all;
}

.project-settings-sidebar__readonly {
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.project-settings-sidebar__color {
	width: 48px;
	height: 36px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	cursor: pointer;
	padding: 2px;
	background: none;
}

.project-settings-sidebar__members {
	list-style: none;
	margin: 0;
	padding: 0;
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.project-settings-sidebar__member {
	display: flex;
	align-items: center;
	gap: 10px;
}

.project-settings-sidebar__member-name {
	display: flex;
	flex: 1;
	flex-direction: column;
	font-size: 14px;
}

.project-settings-sidebar__hint {
	margin: 0 0 8px;
	color: var(--color-text-maxcontrast);
}

.project-settings-sidebar__role {
	min-width: 140px;
}

.project-settings-sidebar__role-name {
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.project-settings-sidebar__member-note {
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.project-settings-sidebar__member-actions {
	flex-shrink: 0;
}

.project-settings-sidebar__warning {
	padding: 12px;
	border-radius: var(--border-radius);
	background: var(--color-warning-background);
	color: var(--color-warning-text);
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.project-settings-sidebar__danger-item {
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding-bottom: 16px;
	border-bottom: 1px solid var(--color-border);
}

.project-settings-sidebar__danger-item:last-child {
	border-bottom: none;
}

.project-settings-sidebar__confirm-row {
	display: flex;
	align-items: center;
	gap: 8px;
	flex-wrap: wrap;
}

.project-settings-sidebar__hint {
	margin: 0 0 calc(var(--default-grid-baseline) * 2);
	color: var(--color-text-maxcontrast);
}
</style>
