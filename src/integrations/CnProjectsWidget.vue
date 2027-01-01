<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div v-if="!summarised" class="pq-projects-widget">
		<p v-if="error" class="pq-projects-widget__error">
			{{ error }}
		</p>

		<template v-else>
			<div v-if="showTotals && !carded" class="pq-projects-widget__figure">
				<span class="pq-projects-widget__value">{{
					displayCount
				}}</span>
				<span class="pq-projects-widget__unit">{{ countLabel }}</span>
				<span v-if="budgetTotal > 0" class="pq-projects-widget__budget">
					{{ formatAmount(budgetTotal) }}
				</span>
			</div>

			<p v-if="loading" class="pq-projects-widget__empty">
				{{ t('planninq', 'Loading projects') }}
			</p>
			<p
				v-else-if="projects.length === 0 && caseTasks.length === 0 && !carded"
				class="pq-projects-widget__empty">
				{{ emptyLabel }}
			</p>
			<ul v-else-if="projects.length > 0" class="pq-projects-widget__list">
				<li
					v-for="project in visibleProjects"
					:key="project.id"
					class="pq-projects-widget__row">
					<a
						class="pq-projects-widget__row-title"
						:href="projectUrl(project)">
						{{ project.title || t('planninq', 'Untitled project') }}
					</a>
					<span class="pq-projects-widget__row-status">{{
						statusLabel(project.status)
					}}</span>
					<span
						v-if="project.billable"
						class="pq-projects-widget__row-billable">
						{{ t('planninq', 'Billable') }}
					</span>
					<span
						v-if="Number(project.budgetAmount) > 0"
						class="pq-projects-widget__row-budget">
						{{ formatAmount(project.budgetAmount) }}
					</span>
				</li>
			</ul>

			<ul
				v-if="!loading && caseTasks.length > 0"
				class="pq-projects-widget__list"
				:aria-label="t('planninq', 'Planninq tasks of this case')"
				data-testid="case-tasks">
				<li
					v-for="task in caseTasks"
					:key="task.id"
					class="pq-projects-widget__row">
					<a
						class="pq-projects-widget__row-title"
						:href="taskUrl(task)">
						{{ taskTitle(task) }}
					</a>
					<span
						v-if="planningLabel(task)"
						class="pq-projects-widget__row-status"
						data-testid="case-task-planning">{{ planningLabel(task) }}</span>
				</li>
			</ul>

			<p v-if="truncated" class="pq-projects-widget__more">
				{{ moreLabel }}
			</p>

			<div v-if="!carded" class="pq-projects-widget__actions">
				<button
					type="button"
					class="pq-projects-widget__action"
					@click="openProjects">
					{{ t('planninq', 'Open in Planninq') }}
				</button>
				<button
					v-if="canCreate"
					type="button"
					class="pq-projects-widget__action"
					@click="openNewProject">
					{{ t('planninq', 'New project') }}
				</button>
			</div>
		</template>
	</div>
</template>

<script>
/**
 * CnProjectsWidget — the projects belonging to whatever object hosts this leaf.
 *
 * Planninq owns projects, so planninq renders them. The consuming app places
 * this leaf and passes the object context; it does not query planninq's
 * register itself.
 *
 * That indirection is the point. Pipelinq used to list a client's projects from
 * its OWN manifest against `register: pipelinq`, which meant that on an install
 * without the owning app the table rendered empty — indistinguishable from a
 * client that genuinely has no projects. A leaf cannot render at all when its
 * app is absent, so the failure mode disappears rather than being handled.
 *
 * THREE SURFACES, THREE QUESTIONS. The host tells us which one it mounted:
 *
 *   - `single-entity` — the host property IS a project uuid (the AD-18
 *     `referenceType: 'planninq-projects'` marker, which is how shillinq's
 *     `ProjectAssignment.projectId` renders). We show that one project.
 *     NOT `ProjectBudget.projectId`, which $refs shillinq's own
 *     AnalyticalDimension and is a cost-accounting dimension, not this.
 *   - `detail-page` — the host object is something projects hang off, so far
 *     always a client. We show the projects whose `client` is that object.
 *   - the dashboards — there is no host object. We show active projects.
 *
 * FILTERING IS A BARE FIELD NAME. OpenRegister's object API reads `client=<uuid>`
 * and IGNORES `_filters[client]` / `filter[client]` — measured against the live
 * API 2026-09-02, where the bracketed form returned every row while looking
 * exactly like a filtered read. The symptom is always "too much data", never an
 * error, which is why `guardRows()` re-checks every row and the count comes from
 * what survived it rather than from the server's own total.
 */
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { newProjectQuery } from '../utils/caseBridge.js'
import { leafHeader, leafSummary } from './leafHeader.js'
import {
	budgetOf,
	caseTaskParams,
	guardCaseTasks,
	guardRows,
	idOf,
	isCaseHost,
	referencedIds,
	scopeParams,
	SINGLE_ENTITY,
} from './projectScope.js'

/** Planninq's own register slug — the projects live here, not in the host's. */
const PLANNINQ_REGISTER = 'planninq'

/** The schema this widget reads. */
const PROJECT_SCHEMA = 'project'

/** The schema of the tasks a case links through `zaakUuid`. */
const TASK_SCHEMA = 'task'

/**
 * The rows of an OpenRegister list answer: its `results`, the answer itself
 * when it is a plain list, or none.
 *
 * @param {object|Array<object>|null} data The answer body.
 * @return {Array<object>} The rows.
 *
 * @spec openspec/specs/project-delivery/spec.md#requirement-the-leaf-answers-the-question-its-surface-asked-v1
 */
function resultRows(data) {
	if (Array.isArray(data?.results)) {
		return data.results
	}
	return Array.isArray(data) ? data : []
}

export default {
	name: 'CnProjectsWidget',

	// The host also passes `register` and `schema` for the object it mounted us
	// on. They are deliberately NOT declared: `project` has exactly one property
	// that points at a host object (`client`), so there is nothing for the host's
	// own type to select between. Declaring them to ignore them is how a prop
	// starts looking load-bearing. Vue forwards them as attrs regardless, so the
	// day a second host relationship exists they can be picked up here.
	props: {
		/** The host object's uuid, or the project uuid on `single-entity`. */
		objectId: {
			type: String,
			default: '',
		},

		/** The host object's register, as the host passes it (a slug on Dossiq's case page). */
		register: {
			type: String,
			default: '',
		},

		/** The host object's schema; `case` scopes the list to projects linked to the case. */
		schema: {
			type: String,
			default: '',
		},

		/** The render surface the host mounted us into. */
		surface: {
			type: String,
			default: 'detail-page',
		},

		/** How many projects to list. */
		limit: {
			type: Number,
			default: 5,
		},

		/**
		 * Set by a host that draws the card (nextcloud-vue integration-leaf-card):
		 * the leaf then reports its count, actions and empty state here and
		 * renders only its rows.
		 */
		onHeader: {
			type: Function,
			default: null,
		},

		/**
		 * Set by a "linked" card (nextcloud-vue linked-integrations-card): the
		 * leaf then draws nothing and reports a summary here.
		 */
		onSummary: {
			type: Function,
			default: null,
		},
	},

	data() {
		return {
			projects: [],
			caseTasks: [],
			planningNames: {},
			total: 0,
			loading: false,
			error: '',
		}
	},

	computed: {
		/**
		 * @spec exclude Trivial getter: the host object's register and schema, for the case scope.
		 */
		host() {
			return { register: this.register, schema: this.schema }
		},

		/**
		 * True when this surface renders one named project rather than a list.
		 *
		 * @return {boolean} Whether the host handed us a project uuid.
		 */
		isSingleEntity() {
			return this.surface === SINGLE_ENTITY
		},

		/**
		 * True when the host object is something projects can hang off.
		 *
		 * @return {boolean} Whether to scope the list to the host object.
		 */
		isHostScoped() {
			return this.isSingleEntity === false && this.objectId !== ''
		},

		/**
		 * A count and budget headline only make sense for a list.
		 *
		 * @return {boolean} Whether to render the figure block.
		 *
		 * @spec openspec/specs/project-delivery/spec.md#requirement-the-leaf-answers-the-question-its-surface-asked-v1
		 */
		showTotals() {
			return this.isSingleEntity === false
		},

		/**
		 * A "New project" button only makes sense where a client is in scope.
		 *
		 * @return {boolean} Whether creating from here would know its client.
		 *
		 * @spec openspec/specs/project-delivery/spec.md#requirement-the-leaf-answers-the-question-its-surface-asked-v1
		 */
		canCreate() {
			return this.isHostScoped
		},

		/**
		 * The project count, or a dash while unknown.
		 *
		 * A dash rather than 0 on failure, deliberately: a zero that means "could
		 * not read" is the defect this whole leaf exists to remove.
		 *
		 * @return {string|number} The count, or '—'.
		 *
		 * @spec openspec/specs/project-delivery/spec.md#requirement-the-leaf-answers-the-question-its-surface-asked-v1
		 */
		displayCount() {
			if (this.error !== '') {
				return '—'
			}
			return this.total
		},

		/**
		 * @return {string} The noun the count is counting.
		 *
		 * @spec openspec/specs/project-delivery/spec.md#requirement-the-leaf-answers-the-question-its-surface-asked-v1
		 */
		countLabel() {
			return t('planninq', 'Projects')
		},

		/**
		 * @return {string} The empty state, phrased for the surface.
		 *
		 * @spec openspec/specs/project-delivery/spec.md#requirement-the-leaf-answers-the-question-its-surface-asked-v1
		 */
		emptyLabel() {
			if (this.isSingleEntity) {
				return t('planninq', 'This project could not be found')
			}
			if (this.isHostScoped && isCaseHost(this.host)) {
				return t('planninq', 'No projects for this case yet')
			}
			if (this.isHostScoped) {
				return t('planninq', 'No projects for this client yet')
			}
			return t('planninq', 'No projects yet')
		},

		/**
		 * @return {number} Summed budget of the projects in view.
		 *
		 * @spec openspec/specs/project-delivery/spec.md#requirement-the-leaf-answers-the-question-its-surface-asked-v1
		 */
		budgetTotal() {
			return budgetOf(this.projects)
		},

		/**
		 * @return {Array} At most `limit` projects.
		 *
		 * @spec openspec/specs/project-delivery/spec.md#requirement-the-leaf-answers-the-question-its-surface-asked-v1
		 */
		visibleProjects() {
			return this.projects.slice(0, this.limit)
		},

		/**
		 * @return {boolean} Whether more projects exist than are listed.
		 *
		 * @spec openspec/specs/project-delivery/spec.md#requirement-the-leaf-answers-the-question-its-surface-asked-v1
		 */
		truncated() {
			return this.total > this.visibleProjects.length
		},

		/**
		 * @return {string} The "and N more" line.
		 *
		 * @spec openspec/specs/project-delivery/spec.md#requirement-the-leaf-answers-the-question-its-surface-asked-v1
		 */
		moreLabel() {
			const rest = this.total - this.visibleProjects.length
			return t('planninq', 'and {count} more', { count: rest })
		},

		/**
		 * @return {boolean} Whether the host draws the card around this leaf.
		 *
		 * @spec openspec/specs/projects-leaf-library-card/spec.md#requirement-the-projects-leaf-takes-the-library-card
		 */
		carded() {
			return typeof this.onHeader === 'function'
		},

		/**
		 * @return {boolean} Whether a "linked" card shows this leaf as a summary.
		 *
		 * @spec openspec/specs/projects-leaf-summary/spec.md#requirement-the-projects-leaf-reports-a-summary-to-a-linked-card
		 */
		summarised() {
			return typeof this.onSummary === 'function'
		},

		/**
		 * @return {object|null} What the leaf reports to a "linked" card.
		 *
		 * @spec openspec/specs/projects-leaf-summary/spec.md#requirement-the-projects-leaf-reports-a-summary-to-a-linked-card
		 */
		hostSummary() {
			const actions = []
			if (this.canCreate) {
				actions.push({ label: t('planninq', 'New project'), run: () => this.openNewProject() })
			}
			actions.push({ label: t('planninq', 'Open in Planninq'), run: () => this.openProjects() })
			return leafSummary({
				loading: this.loading,
				error: this.error,
				total: this.total,
				noun: t('planninq', 'projects'),
				rows: [
					...this.visibleProjects.map((project) => ({
						label: project.title || t('planninq', 'Untitled project'),
						href: this.projectUrl(project),
						icon: 'FolderOutline',
					})),
					...this.caseTasks.map((task) => ({
						label: [this.taskTitle(task), this.planningLabel(task)].filter(Boolean).join(' · '),
						href: this.taskUrl(task),
						icon: 'CheckboxMarkedCircleOutline',
					})),
				],
				actions,
			})
		},

		/**
		 * @return {object} What the leaf reports to a host that draws its card.
		 *
		 * @spec openspec/specs/projects-leaf-library-card/spec.md#requirement-the-projects-leaf-takes-the-library-card
		 */
		hostHeader() {
			const actions = [{ label: t('planninq', 'Open in Planninq'), run: () => this.openProjects() }]
			if (this.canCreate) {
				actions.push({ label: t('planninq', 'New project'), run: () => this.openNewProject() })
			}
			return leafHeader({
				loading: this.loading,
				error: this.error,
				total: this.total,
				emptyLabel: this.emptyLabel,
				note: this.showTotals && this.budgetTotal > 0 ? this.formatAmount(this.budgetTotal) : '',
				actions,
			})
		},
	},

	watch: {
		objectId: 'load',
		surface: 'load',
		hostHeader: {
			handler(header) {
				if (this.carded) {
					this.onHeader(header)
				}
			},

			immediate: true,
		},

		hostSummary: {
			handler(summary) {
				if (this.summarised && summary !== null) {
					this.onSummary(summary)
				}
			},

			immediate: true,
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		t,

		/**
		 * Read the projects this surface is asking about from OpenRegister.
		 *
		 * @return {Promise<void>} Resolves when the list has settled.
		 *
		 * @spec openspec/specs/project-delivery/spec.md#requirement-the-leaf-answers-the-question-its-surface-asked-v1
		 */
		async load() {
			this.loading = true
			this.error = ''
			try {
				const rows = await this.fetchProjectRows()

				// A filter that did not run returns MORE than it should, and looks
				// like success. So the count comes from the rows this widget was
				// actually willing to show, never from the server's own total.
				this.projects = guardRows(rows, this.surface, this.objectId, this.host)
				this.total = this.projects.length
				await this.loadCaseTasks()
			} catch {
				// Say so rather than render an empty list. See the docblock.
				this.error = t('planninq', 'Could not load projects')
				this.projects = []
				this.total = 0
			} finally {
				this.loading = false
			}
		},

		/**
		 * On a case, read the planninq tasks linked to it (`task.zaakUuid`) and
		 * the names of their iterations and releases. A failure here leaves the
		 * projects standing and shows no tasks.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/iterations/tasks.md#task-4.1
		 */
		async loadCaseTasks() {
			if (!this.objectId || this.surface === SINGLE_ENTITY || !isCaseHost(this.host)) {
				return
			}
			this.caseTasks = []
			this.planningNames = {}
			try {
				const { data } = await axios.get(this.objectsUrl(TASK_SCHEMA), { params: { _limit: 20, ...caseTaskParams(this.objectId) } })
				this.caseTasks = guardCaseTasks(resultRows(data), this.objectId)
				this.planningNames = await this.fetchPlanningNames()
			} catch {
				this.caseTasks = []
			}
		},

		/**
		 * The names of the iterations and releases the case's tasks point at, by id.
		 *
		 * @return {Promise<object>} Id to name.
		 *
		 * @spec openspec/changes/iterations/tasks.md#task-4.1
		 */
		async fetchPlanningNames() {
			const wanted = [
				...referencedIds(this.caseTasks, 'iteration').map((id) => ['iteration', id]),
				...referencedIds(this.caseTasks, 'release').map((id) => ['projectRelease', id]),
			]
			const names = {}
			await Promise.all(wanted.map(async ([schema, id]) => {
				try {
					const { data } = await axios.get(this.objectsUrl(schema) + '/' + encodeURIComponent(id))
					names[id] = data?.name || data?.title || ''
				} catch {
					// A reference the reader may not open shows no name.
				}
			}))
			return names
		},

		/**
		 * The objects API url of one planninq schema.
		 *
		 * @param {string} schema The schema slug.
		 * @return {string}
		 *
		 * @spec openspec/changes/iterations/tasks.md#task-4.1
		 */
		objectsUrl(schema) {
			return generateUrl('/apps/openregister/api/objects/{register}/{schema}', { register: PLANNINQ_REGISTER, schema })
		},

		/**
		 * A task's key and title.
		 *
		 * @param {object} task The task row.
		 * @return {string}
		 *
		 * @spec openspec/changes/iterations/tasks.md#task-4.1
		 */
		taskTitle(task) {
			const title = task.title || t('planninq', 'Untitled task')
			return task.key ? `${task.key} ${title}` : title
		},

		/**
		 * The iteration and release a task is planned in, as one line.
		 *
		 * @param {object} task The task row.
		 * @return {string} Such as "Iteration: Sprint 12 · Release: 2.0", or ''.
		 *
		 * @spec openspec/changes/iterations/tasks.md#task-4.1
		 */
		planningLabel(task) {
			const parts = []
			const iteration = this.planningNames[referencedIds([task], 'iteration')[0] || '']
			const release = this.planningNames[referencedIds([task], 'release')[0] || '']
			if (iteration) {
				parts.push(t('planninq', 'Iteration: {name}', { name: iteration }))
			}
			if (release) {
				parts.push(t('planninq', 'Release: {name}', { name: release }))
			}
			return parts.join(' · ')
		},

		/**
		 * Deep link to one task inside planninq.
		 *
		 * @param {object} task The task row.
		 * @return {string}
		 *
		 * @spec openspec/changes/iterations/tasks.md#task-4.1
		 */
		taskUrl(task) {
			return generateUrl('/apps/planninq/projects/{id}/tasks/{taskId}', { id: idOf(typeof task.project === 'object' ? task.project : { id: task.project }), taskId: idOf(task) })
		},

		/**
		 * Ask OpenRegister for the projects this surface scopes to.
		 *
		 * @return {Promise<Array<object>>} The rows of the answer, [] when it holds no list.
		 *
		 * @spec openspec/specs/project-delivery/spec.md#requirement-the-leaf-answers-the-question-its-surface-asked-v1
		 */
		async fetchProjectRows() {
			const url = generateUrl(
				'/apps/openregister/api/objects/{register}/{schema}',
				{
					register: PLANNINQ_REGISTER,
					schema: PROJECT_SCHEMA,
				},
			)

			const { data } = await axios.get(url, {
				params: {
					_limit: 100,
					...scopeParams(this.surface, this.objectId, this.host),
				},
			})
			return resultRows(data)
		},

		/**
		 * Deep link to one project inside planninq.
		 *
		 * @param {object} project The project row.
		 * @return {string} The url of its board.
		 *
		 * @spec openspec/specs/project-delivery/spec.md#requirement-the-leaf-answers-the-question-its-surface-asked-v1
		 */
		projectUrl(project) {
			return generateUrl('/apps/planninq/projects/{id}', {
				id: idOf(project),
			})
		},

		/**
		 * Open planninq's project list.
		 *
		 * @return {void}
		 *
		 * @spec openspec/specs/project-delivery/spec.md#requirement-the-leaf-answers-the-question-its-surface-asked-v1
		 */
		openProjects() {
			window.open(generateUrl('/apps/planninq/projects'), '_self')
		},

		/**
		 * Open planninq's New project dialog with this client, or this case and
		 * its title, filled in.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/integration-case-bridge/tasks.md#task-1.2
		 */
		async openNewProject() {
			let title = ''
			if (isCaseHost(this.host) && this.register) {
				try {
					const { data } = await axios.get(generateUrl('/apps/openregister/api/objects/{register}/{schema}/{id}', {
						register: this.register,
						schema: this.schema,
						id: this.objectId,
					}))
					title = data?.title || ''
				} catch {
					// The link still carries the case; the dialog shows it without a title.
				}
			}
			const query = new URLSearchParams(newProjectQuery(this.objectId, this.host, title))
			window.open(generateUrl('/apps/planninq/projects') + '?' + query.toString(), '_self')
		},

		/**
		 * A project's status, in the reader's language.
		 *
		 * @param {string} status The stored enum value.
		 * @return {string} The label.
		 *
		 * @spec openspec/specs/project-delivery/spec.md#requirement-the-leaf-answers-the-question-its-surface-asked-v1
		 */
		statusLabel(status) {
			const labels = {
				active: t('planninq', 'Active'),
				archived: t('planninq', 'Archived'),
				completed: t('planninq', 'Completed'),
				cancelled: t('planninq', 'Cancelled'),
			}
			return labels[status] || status || ''
		},

		/**
		 * Format an amount as euros, without cents.
		 *
		 * @param {number} value The amount.
		 * @return {string} The formatted amount.
		 *
		 * @spec openspec/specs/project-delivery/spec.md#requirement-the-leaf-answers-the-question-its-surface-asked-v1
		 */
		formatAmount(value) {
			const n = Number(value) || 0
			try {
				return new Intl.NumberFormat(undefined, {
					style: 'currency',
					currency: 'EUR',
					maximumFractionDigits: 0,
				}).format(n)
			} catch {
				return String(Math.round(n))
			}
		},
	},
}
</script>

<style scoped>
.pq-projects-widget {
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding: 8px 0;
}

.pq-projects-widget__figure {
	display: flex;
	align-items: baseline;
	gap: 6px;
}

.pq-projects-widget__value {
	font-size: 1.6em;
	font-weight: 600;
}

.pq-projects-widget__unit {
	color: var(--color-text-maxcontrast);
}

.pq-projects-widget__budget {
	margin-inline-start: auto;
	color: var(--color-text-maxcontrast);
}

.pq-projects-widget__list {
	display: flex;
	flex-direction: column;
	gap: 4px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.pq-projects-widget__row {
	display: flex;
	align-items: baseline;
	gap: 8px;
}

.pq-projects-widget__row-title {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.pq-projects-widget__row-status,
.pq-projects-widget__row-billable,
.pq-projects-widget__row-budget {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.pq-projects-widget__row-budget {
	margin-inline-start: auto;
}

.pq-projects-widget__empty,
.pq-projects-widget__more {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.pq-projects-widget__error {
	margin: 0;
	color: var(--color-error-text, var(--color-error));
}

.pq-projects-widget__actions {
	display: flex;
	gap: 8px;
}
</style>
