/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { buildHeaders } from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import { showError } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
/**
 * Projects Pinia store.
 *
 * Uses the shared @conduction/nextcloud-vue objectStore for all OpenRegister
 * CRUD operations. Provides project-specific helpers on top.
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-6
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-7
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-8
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-9
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-10
 */
import { defineStore } from 'pinia'
import { fetchEvery } from '../utils/fetchEvery.js'
import { forgeLinkRefusal } from '../utils/forgeUrl.js'
import { hoursAppAvailable, readEntries, registerHourTypes } from '../utils/loggedHours.js'
import { isMine } from '../utils/myWork.js'
import { closePatch, refusalMessage } from '../utils/phaseHelpers.js'
import { canSeeProject } from '../utils/portfolioGrouping.js'
import { actionNames, transitionRequest } from '../utils/projectLifecycle.js'
import { currentGroupIds, rolePatch } from '../utils/projectRole.js'
import { removeProjectShares } from '../utils/projectShare.js'
import { responseBody } from '../utils/responseBody.js'
import { epicPatch } from '../utils/roadmapHelpers.js'
import { deleteRefusal, withTaskDefaults } from '../utils/taskEditing.js'
import { blockedStatePatch } from '../utils/taskHelpers.js'
import { columnCopy, columnTaskPatch, columnTasks, idOf, movePatch, taskCopy } from '../utils/taskMove.js'
import { useObjectStore } from './objectStore.js'

// The OpenRegister register SLUG, not the app id. It moved from `planix` to
// `planninq` together with the MigrateRegisterSlug repair step, which renames
// the register ROW: OR resolves a register by slug and by nothing else, so the
// literal and the row move in the same release or neither resolves.
const REGISTER = 'planninq'
const PROJECT_SCHEMA = 'project'
const COLUMN_SCHEMA = 'column'
const TASK_SCHEMA = 'task'
const TIME_ENTRY_SCHEMA = 'plannedTimeEntry'
const LABEL_SCHEMA = 'label'
const LOG_SCHEMA = 'projectLogEntry'
const RISK_SCHEMA = 'risk'
const STATUS_REPORT_SCHEMA = 'projectStatusReport'
const PORTFOLIO_SCHEMA = 'projectPortfolio'

/**
 * How many task PATCHes a bulk change runs at once (tasks-search-and-bulk,
 * design "Risks": a large selection must not open a request per task at once).
 */
export const BULK_CONCURRENCY = 4
const PHASE_SCHEMA = 'projectPhase'
const FINANCE_LINE_SCHEMA = 'financeLine'
const PROJECT_FIELD_SCHEMA = 'projectField'
const RELEASE_SCHEMA = 'projectRelease'
const ITERATION_SCHEMA = 'iteration'
const BOARD_FILTER_SCHEMA = 'boardFilter'
const BOARD_VIEW_SCHEMA = 'boardView'
const FORGE_LINK_SCHEMA = 'forgeLink'
const INSTALLATION_SCHEMA = 'installation'

/** The store error of a PATCH OpenRegister refused because the project changed since it was read (409). */
const ACL_CONFLICT = 'conflict'

/** The schemas registered on the shared object store, in registration order. The store refuses a read of any other type. */
const OBJECT_TYPES = [PROJECT_SCHEMA, COLUMN_SCHEMA, TASK_SCHEMA, TIME_ENTRY_SCHEMA, LABEL_SCHEMA, LOG_SCHEMA, RISK_SCHEMA, STATUS_REPORT_SCHEMA, PORTFOLIO_SCHEMA, PHASE_SCHEMA, FINANCE_LINE_SCHEMA, PROJECT_FIELD_SCHEMA, RELEASE_SCHEMA, ITERATION_SCHEMA, BOARD_FILTER_SCHEMA, BOARD_VIEW_SCHEMA, FORGE_LINK_SCHEMA, INSTALLATION_SCHEMA]

/**
 * The message of a caught error, or the fallback when it has none.
 *
 * @param {Error|object|null} err The caught error.
 * @param {string} fallback The store error to use instead.
 * @return {string}
 *
 * @spec openspec/specs/projects/spec.md
 */
function errorText(err, fallback) {
	return err?.message || fallback
}

/**
 * The status and message of a failed collection read.
 *
 * @param {Error|object} err The caught error.
 * @return {{status: number|undefined, message: string}}
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-6
 */
function readFailure(err) {
	return {
		status: err.response?.status ?? err.status,
		message: err.response?.data?.message ?? err.message ?? 'fetch-error',
	}
}

/**
 * The store error of an object read that came back empty: `forbidden` on a 403, otherwise `not-found`.
 *
 * @param {object|null} storeError The object store's error for the schema.
 * @return {string}
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-6
 */
function missingReason(storeError) {
	return (storeError?.status === 403 || storeError?.statusCode === 403) ? 'forbidden' : 'not-found'
}

/**
 * The store error of a refused project PATCH: `conflict` on a 409, otherwise the server message.
 *
 * @param {number} status The response status.
 * @param {object|null} body The response body.
 * @return {string}
 *
 * @spec openspec/specs/projects/spec.md
 */
function patchRefusal(status, body) {
	return status === 409 ? ACL_CONFLICT : (body?.message || 'patch-error')
}

/**
 * The request body of a lifecycle transition, with the input values when there are any.
 *
 * @param {object} body The transition body.
 * @param {object} [data] Input values the transition accepts.
 * @return {object}
 *
 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-1.3
 */
function transitionBody(body, data) {
	return data ? { ...body, data } : body
}

/**
 * A transition answer with the project id filled in from `@self` or the request.
 *
 * @param {object} answer The saved project OpenRegister returned.
 * @param {string} id The project the transition ran on.
 * @return {object}
 *
 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-1.3
 */
function withProjectId(answer, id) {
	return { ...answer, id: answer.id || answer['@self']?.id || id }
}

/**
 * The object URL of a write: the collection for a new object, the object itself otherwise.
 *
 * @param {string} schema The schema slug.
 * @param {string} [id] The object UUID, when it exists.
 * @return {string}
 *
 * @spec openspec/changes/planning-phase-gate-document/tasks.md#task-2.1
 */
function objectUrl(schema, id) {
	return id
		? generateUrl(`/apps/openregister/api/objects/planninq/${schema}/${id}`)
		: generateUrl(`/apps/openregister/api/objects/planninq/${schema}`)
}

/**
 * POST a record without an id, PATCH the given fields of one with an id, as
 * the caller; the saved record, or null when the server refuses it or the
 * request fails, which is logged under the action's name.
 *
 * @param {{schema: string, action: string}} write The schema and the store action writing it
 * @param {object} record The record, or the fields to change plus its id
 * @return {Promise<object|null>} The saved record, or null
 */
async function saveRecord(write, record) {
	const { id, ...fields } = record
	const url = objectUrl(write.schema, id)
	try {
		const response = await fetch(url, {
			method: id ? 'PATCH' : 'POST',
			headers: buildHeaders(),
			body: JSON.stringify(fields),
		})
		return response.ok ? await response.json() : null
	} catch (err) {
		console.error(`${write.action} error:`, err)
		return null
	}
}

/**
 * GET one planninq object with the caller's rights.
 *
 * @param {string} schema The schema slug.
 * @param {string} id     The object UUID.
 * @return {Promise<object|null>} The object, or null when it is not readable.
 *
 * @spec openspec/changes/archive/2026-09-30-boards-cross-project-board/tasks.md#task-2.2
 */
async function readObject(schema, id) {
	if (!id) {
		return null
	}
	try {
		const response = await fetch(generateUrl(`/apps/openregister/api/objects/planninq/${schema}/${id}`), { headers: buildHeaders() })
		return response.ok ? await response.json() : null
	} catch (err) {
		console.error('readObject error:', err)
		return null
	}
}

export const useProjectsStore = defineStore('projects', {
	state: () => ({
		/** @type {Array} */ projects: [],
		/** @type {object|null} */ activeProject: null,
		/** @type {object|null} */ activeTask: null,
		/** @type {boolean} */ loading: false,
		/** @type {string|null} */ error: null,
	}),

	actions: {
		// ── Internal helpers ──────────────────────────────────────────────

		/**
		 * @spec exclude Internal helper — lazily registers Planninq schemas on the shared object store and returns it.
		 */
		_objectStore() {
			const store = useObjectStore()
			// The schema constants ARE the canonical OR slugs
			// (lib/Settings/planninq_register.json), so they are passed as slug
			// hints too — liveUpdatesPlugin then derives the
			// or-collection-{registerSlug}-{schemaSlug} event key without a lazy
			// register/schema fetch on first subscribe().
			for (const schema of OBJECT_TYPES) {
				if (!store.objectTypeRegistry?.[schema]) {
					store.registerObjectType(schema, schema, REGISTER, { registerSlug: REGISTER, schemaSlug: schema })
				}
			}
			return store
		},

		/**
		 * @spec exclude Auth passthrough — returns the current user's UID.
		 */
		_currentUid() {
			return getCurrentUser()?.uid || ''
		},

		/**
		 * Merge saved fields into the listed project and the active one.
		 *
		 * @param {string} id Project ID
		 * @param {object} updated The saved fields
		 *
		 * @spec openspec/specs/projects/spec.md
		 */
		_mergeProject(id, updated) {
			this.projects = this.projects.map((p) => (p.id === id ? { ...p, ...updated } : p))
			if (this.activeProject?.id === id) {
				this.activeProject = { ...this.activeProject, ...updated }
			}
		},

		/**
		 * PATCH task fields; on a refusal `error` holds the server message or the fallback.
		 *
		 * @param {string} taskId Task UUID
		 * @param {{fields: object, failure: string, label: string}} request The fields, the fallback store error and the log label
		 * @return {Promise<object|null>} The updated task, or null on failure
		 *
		 * @spec openspec/specs/kanban-board/spec.md
		 */
		async _patchTask(taskId, request) {
			try {
				const url = generateUrl(`/apps/openregister/api/objects/planninq/task/${taskId}`)
				const response = await fetch(url, {
					method: 'PATCH',
					headers: buildHeaders(),
					body: JSON.stringify(request.fields),
				})
				if (!response.ok) {
					const errorData = await responseBody(response)
					this.error = errorData?.message || request.failure
					return null
				}
				return await response.json()
			} catch (err) {
				this.error = errorText(err, request.failure)
				console.error(`${request.label} error:`, err)
				return null
			}
		},

		// ── 2.2 fetchProjects ─────────────────────────────────────────────

		/**
		 * Fetch projects the current user is a member of.
		 *
		 * @param {object} filters Additional filters (e.g. { status: 'active' })
		 * @return {Promise<Array>}
		 *
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-6
		 */
		async fetchProjects(filters = {}) {
			this.loading = true
			this.error = null
			try {
				const objectStore = this._objectStore()
				const uid = this._currentUid()

				// Fetch all projects; client-side filter below keeps only member projects.
				// Note: server-side `members[]` array filter uses PostgreSQL jsonb syntax
				// which is incompatible with MariaDB — do not pass it as a query param.
				//
				// `_limit` is what makes "fetch all" true. OpenRegister pages at 20 by
				// default, and filtering for membership CLIENT-SIDE over a SERVER-PAGED
				// result is only correct when the page holds everything: on an instance
				// with 31 projects the user's own board simply stopped appearing in the
				// list, with no error and no empty state — it was on page two, and page
				// two was never requested. The bug scales with the instance, so it shows
				// up first for whoever has the most data.
				//
				// The underscore is not cosmetic: OpenRegister treats an unprefixed
				// `limit` as a PROPERTY filter, which matches nothing and returns an
				// empty collection — the same silent disappearance, one layer down.
				// failOnError: a refused read shows the list's error state and Retry, not "No projects yet".
				const results = await fetchEvery(objectStore, PROJECT_SCHEMA, filters, { failOnError: true })

				// Client-side guard: only projects the user is on or reads as a portfolio manager.
				// Members, and the managers of the project's portfolio (portfolioReaders).
				this.projects = uid
					? results.filter((p) => canSeeProject(p, uid, currentGroupIds(), getCurrentUser()?.isAdmin === true))
					: results

				return this.projects
			} catch (err) {
				const { status, message } = readFailure(err)
				this.error = message
				console.error('fetchProjects error:', { status, message, err })
				return []
			} finally {
				this.loading = false
			}
		},

		/**
		 * Apply a live-refetched project collection to store state, re-applying
		 * the same member filter `fetchProjects` uses. Called by the ProjectList
		 * live-update bridge when liveUpdatesPlugin refreshes the 'project'
		 * collection after an or-collection event.
		 *
		 * @param {Array} results Fresh collection results from the object store
		 * @return {Array} The filtered project list now in state
		 *
		 * @spec openspec/specs/realtime-updates/spec.md
		 */
		applyLiveProjects(results) {
			const uid = this._currentUid()
			const list = Array.isArray(results) ? results : []
			this.projects = uid
				? list.filter((p) => canSeeProject(p, uid, currentGroupIds()))
				: list
			return this.projects
		},

		// ── 2.3 fetchProject ──────────────────────────────────────────────

		/**
		 * Fetch a single project by ID.
		 * Sets error='forbidden' and redirects on 403.
		 *
		 * @param {string} id Project ID
		 * @return {Promise<object|null>}
		 *
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-6
		 */
		async fetchProject(id) {
			this.loading = true
			this.error = null
			try {
				const objectStore = this._objectStore()
				const project = await objectStore.fetchObject(PROJECT_SCHEMA, id)
				if (!project) {
					// A 403 error stored by the objectStore reads as forbidden.
					this.error = missingReason(objectStore.getError(PROJECT_SCHEMA))
					this.activeProject = null
					return null
				}
				this.activeProject = project
				return project
			} catch (err) {
				this.error = errorText(err, 'fetch-error')
				console.error('fetchProject error:', err)
				return null
			} finally {
				this.loading = false
			}
		},

		// ── 2.3b fetchTask ────────────────────────────────────────────────

		/**
		 * Fetch a single task by ID and store it on `activeTask`.
		 *
		 * Used by the task detail view (TaskDetail.vue) to render the task and
		 * mount the collaboration sidebar (comments / files / audit trail). Reads
		 * directly from OpenRegister via the shared object store (ADR-022) — no
		 * Planninq pass-through controller.
		 *
		 * @param {string} id Task UUID
		 * @return {Promise<object|null>} The task, or null on error / not found.
		 *
		 * @spec openspec/specs/task-collaboration/spec.md
		 */
		async fetchTask(id) {
			this.loading = true
			this.error = null
			try {
				const objectStore = this._objectStore()
				const task = await objectStore.fetchObject(TASK_SCHEMA, id)
				if (!task) {
					this.error = missingReason(objectStore.getError(TASK_SCHEMA))
					this.activeTask = null
					return null
				}
				this.activeTask = task
				return task
			} catch (err) {
				this.error = errorText(err, 'fetch-error')
				console.error('fetchTask error:', err)
				return null
			} finally {
				this.loading = false
			}
		},

		/**
		 * The installation a task is done at, or null when it cannot be read.
		 *
		 * @param {string} id The installation's id.
		 * @return {Promise<object|null>}
		 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-client-tells-the-technician-how-to-get-in
		 */
		async fetchInstallation(id) {
			try {
				return (await this._objectStore().fetchObject(INSTALLATION_SCHEMA, id)) || null
			} catch (err) {
				console.error('fetchInstallation error:', err)
				return null
			}
		},

		/**
		 * Ask whether a project key is well formed and free (tasks-readable-keys).
		 *
		 * @param {string} key The normalised key.
		 * @return {Promise<{valid: boolean, available: boolean}|null>} Null when the check failed.
		 *
		 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-1.2
		 */
		async checkProjectKey(key) {
			try {
				const url = generateUrl('/apps/planninq/api/projects/key-available') + '?key=' + encodeURIComponent(key)
				const response = await fetch(url, { headers: buildHeaders() })
				return response.ok ? await response.json() : null
			} catch {
				return null
			}
		},

		// ── 2.4 createProject ─────────────────────────────────────────────

		/**
		 * Create a new project via the Planninq server-side proxy endpoint.
		 *
		 * Posts to `/api/projects` (ProjectController::create) which enforces
		 * the `allow_project_creation` policy server-side BEFORE writing to OR,
		 * closing the TOCTOU gap where a caller could bypass the policy by
		 * posting directly to OR's generic object API (C1 fix).
		 *
		 * Owner and initial membership are set server-side; any values passed
		 * here for those fields are overridden by the controller.
		 *
		 * @param {object} data Project fields (title required)
		 * @return {Promise<object>} Created project
		 *
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-6
		 */
		async createProject(data) {
			this.loading = true
			this.error = null
			try {
				const url = generateUrl('/apps/planninq/api/projects')
				const response = await fetch(url, {
					method: 'POST',
					headers: buildHeaders(),
					body: JSON.stringify({ ...data, status: data.status || 'active' }),
				})

				if (!response.ok) {
					const errorData = await responseBody(response)
					const message = errorData?.error || 'create-error'
					this.error = message
					throw new Error(message)
				}

				const project = await response.json()

				this.projects = [...this.projects, project]

				// The server created the project's default columns in the same
				// request (ProjectController::create, boards-configurable-columns).
				return project
			} catch (err) {
				this.error = errorText(err, 'create-error')
				throw err
			} finally {
				this.loading = false
			}
		},

		// ── 2.5 updateProject ─────────────────────────────────────────────

		/**
		 * Update an existing project (full PUT via OR object store).
		 *
		 * Used for owner-initiated updates where ALL fields are provided.
		 * For partial/single-field updates (e.g. members-only changes) use
		 * patchProject() instead to avoid OR's PUT fill-missing-with-null
		 * semantics wiping fields like `owner` (C2 fix).
		 *
		 * @param {string} id Project ID
		 * @param {object} data Updated fields
		 * @return {Promise<object|null>}
		 *
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-7
		 */
		async updateProject(id, data) {
			this.loading = true
			this.error = null
			try {
				const objectStore = this._objectStore()
				const updated = await objectStore.saveObject(PROJECT_SCHEMA, { id, ...data })
				if (!updated) {
					this.error = errorText(objectStore.getError(PROJECT_SCHEMA), 'update-error')
					return null
				}

				this._mergeProject(id, updated)
				return updated
			} catch (err) {
				this.error = errorText(err, 'update-error')
				return null
			} finally {
				this.loading = false
			}
		},

		// ── 2.5b patchProject ────────────────────────────────────────────

		/**
		 * Partially update a project via OR's PATCH endpoint.
		 *
		 * OR PATCH merges the supplied fields with the existing object rather
		 * than replacing it (unlike PUT which fills missing schema properties
		 * with null). Use this for member-only or other single-field changes
		 * to avoid silently wiping `owner` and other required fields (C2 fix).
		 *
		 * @param {string} id Project ID
		 * @param {object} partial Only the fields to change
		 * @return {Promise<object|null>}
		 *
		 * @spec openspec/specs/projects/spec.md
		 */
		async patchProject(id, partial) {
			this.loading = true
			this.error = null
			try {
				const url = generateUrl(`/apps/openregister/api/objects/planninq/project/${id}`)
				const response = await fetch(url, {
					method: 'PATCH',
					headers: buildHeaders(),
					body: JSON.stringify(partial),
				})

				if (!response.ok) {
					this.error = patchRefusal(response.status, await responseBody(response))
					return null
				}

				const updated = await response.json()
				this._mergeProject(id, updated)
				return updated
			} catch (err) {
				this.error = errorText(err, 'patch-error')
				return null
			} finally {
				this.loading = false
			}
		},

		// ── 2.6 board columns ─────────────────────────────────────────────

		/**
		 * Fetch a project's board columns, in lane order.
		 *
		 * Reads the `column` schema straight from OpenRegister (ADR-022), which
		 * scopes the read to the project's members.
		 *
		 * @param {string} projectId Parent project UUID
		 * @return {Promise<Array>} The columns (empty array on error)
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.1
		 */
		async fetchColumns(projectId) {
			try {
				const objectStore = this._objectStore()
				const columns = await fetchEvery(objectStore, COLUMN_SCHEMA, { project: projectId })
				return Array.isArray(columns)
					? [...columns].sort((a, b) => (Number(a?.order) || 0) - (Number(b?.order) || 0))
					: []
			} catch (err) {
				console.error('fetchColumns error:', err)
				return []
			}
		},

		/**
		 * Write a column: POST when it has no id, PATCH the given fields when it has one.
		 *
		 * PATCH, not PUT, for the same reason as `updateTaskStatus`. The server
		 * refuses the write unless the caller owns the project or is an admin
		 * (ColumnOwnerGuardListener).
		 *
		 * @param {object} column The column, or the fields to change plus its id
		 * @return {Promise<object|null>} The saved column, or null on failure
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-4.1
		 */
		async saveColumn(column) {
			return saveRecord({ schema: COLUMN_SCHEMA, action: 'saveColumn' }, column)
		},

		/**
		 * Move or reorder cards in one server request. The server checks every
		 * card is a task of the project before it writes any, and runs the lane
		 * rules on each.
		 *
		 * @param {string} projectId The project
		 * @param {Array<object>} patches Each `{ id, column?, columnOrder?, status? }`
		 * @return {Promise<Array<object>|null>} The cards as stored, or null on failure
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.2
		 */
		async saveTaskOrder(projectId, patches) {
			try {
				const response = await fetch(generateUrl(`/apps/planninq/api/projects/${projectId}/tasks/order`), {
					method: 'POST',
					headers: buildHeaders(),
					body: JSON.stringify({ patches }),
				})
				return response.ok ? await response.json() : null
			} catch (err) {
				console.error('saveTaskOrder error:', err)
				return null
			}
		},

		/**
		 * Put the lanes in a new order in one server request.
		 *
		 * @param {string} projectId The project
		 * @param {Array<string>} columnIds The lanes in their new order
		 * @return {Promise<boolean>}
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-4.1
		 */
		async saveColumnOrder(projectId, columnIds) {
			try {
				const response = await fetch(generateUrl(`/apps/planninq/api/projects/${projectId}/columns/order`), {
					method: 'POST',
					headers: buildHeaders(),
					body: JSON.stringify({ columns: columnIds }),
				})
				return response.ok
			} catch (err) {
				console.error('saveColumnOrder error:', err)
				return false
			}
		},

		/**
		 * Remove a lane in one server request: its cards go to the bottom of
		 * another lane (or the backlog, for null), then the lane is deleted.
		 *
		 * @param {string} columnId The lane
		 * @param {string|null} targetId The lane the cards move to
		 * @return {Promise<boolean>}
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-4.2
		 */
		async removeColumn(columnId, targetId) {
			try {
				const response = await fetch(generateUrl(`/apps/planninq/api/columns/${columnId}/remove`), {
					method: 'POST',
					headers: buildHeaders(),
					body: JSON.stringify({ target: targetId }),
				})
				return response.ok
			} catch (err) {
				console.error('removeColumn error:', err)
				return false
			}
		},

		/**
		 * Delete a column. Its cards must have been moved first.
		 *
		 * @param {string} id Column UUID
		 * @return {Promise<boolean>} Whether the column is gone
		 *
		 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-4.2
		 */
		async deleteColumn(id) {
			try {
				const url = generateUrl(`/apps/openregister/api/objects/planninq/column/${id}`)
				const response = await fetch(url, { method: 'DELETE', headers: buildHeaders() })
				return response.ok
			} catch (err) {
				console.error('deleteColumn error:', err)
				return false
			}
		},

		/**
		 * Every log entry of a project. OpenRegister's read rule on the
		 * members list scopes the read to the project's members.
		 *
		 * @param {string} projectId Parent project UUID
		 * @return {Promise<Array>} The entries (empty array on error)
		 *
		 * @spec openspec/changes/projects-overview-logs-risks/tasks.md#task-2.2
		 */
		async fetchLogEntries(projectId) {
			try {
				const objectStore = this._objectStore()
				const entries = await fetchEvery(objectStore, LOG_SCHEMA, { project: projectId })
				return Array.isArray(entries) ? entries : []
			} catch (err) {
				console.error('fetchLogEntries error:', err)
				return []
			}
		},

		/**
		 * Write a log entry: POST when it has no id, PATCH the given fields when
		 * it has one. The server stamps the author, the time and the members
		 * list, and refuses a caller who is not on the project.
		 *
		 * @param {object} entry The entry, or the fields to change plus its id
		 * @return {Promise<object|null>} The saved entry, or null on failure
		 *
		 * @spec openspec/changes/projects-overview-logs-risks/tasks.md#task-2.2
		 */
		async saveLogEntry(entry) {
			return saveRecord({ schema: LOG_SCHEMA, action: 'saveLogEntry' }, entry)
		},

		/**
		 * Every risk of a project, scoped by OpenRegister to its members.
		 *
		 * @param {string} projectId Parent project UUID
		 * @return {Promise<Array>} The risks (empty array on error)
		 *
		 * @spec openspec/changes/projects-overview-logs-risks/tasks.md#task-3.2
		 */
		async fetchRisks(projectId) {
			try {
				const objectStore = this._objectStore()
				const risks = await fetchEvery(objectStore, RISK_SCHEMA, { project: projectId })
				return Array.isArray(risks) ? risks : []
			} catch (err) {
				console.error('fetchRisks error:', err)
				return []
			}
		},

		/**
		 * Write a risk: POST when it has no id, PATCH when it has one. The
		 * server calculates the score and refuses a caller not on the project.
		 *
		 * @param {object} risk The risk, or the fields to change plus its id
		 * @return {Promise<object|null>} The saved risk, or null on failure
		 *
		 * @spec openspec/changes/projects-overview-logs-risks/tasks.md#task-3.2
		 */
		async saveRisk(risk) {
			return saveRecord({ schema: RISK_SCHEMA, action: 'saveRisk' }, risk)
		},

		/**
		 * The finance lines of a project. OpenRegister returns them only to the
		 * owner, the portfolio managers, the finance import and admins.
		 *
		 * @param {string} projectId Parent project UUID
		 * @return {Promise<Array>} The lines (empty array on error)
		 *
		 * @spec openspec/changes/portfolio-finance/tasks.md#task-2.2
		 */
		async fetchFinanceLines(projectId) {
			try {
				const lines = await fetchEvery(this._objectStore(), FINANCE_LINE_SCHEMA, { project: projectId })
				return Array.isArray(lines) ? lines : []
			} catch (err) {
				console.error('fetchFinanceLines error:', err)
				return []
			}
		},

		/**
		 * Write a manual finance line: POST without an id, PATCH with one.
		 *
		 * @param {object} line The line fields, with `id` for an existing one
		 * @return {Promise<object|null>} The saved line, or null when refused
		 *
		 * @spec openspec/changes/portfolio-finance/tasks.md#task-2.2
		 */
		async saveFinanceLine(line) {
			return saveRecord({ schema: FINANCE_LINE_SCHEMA, action: 'saveFinanceLine' }, line)
		},

		/**
		 * Remove a manual finance line.
		 *
		 * @param {string} id The line UUID
		 * @return {Promise<boolean>} Whether it was removed
		 *
		 * @spec openspec/changes/portfolio-finance/tasks.md#task-2.2
		 */
		async deleteFinanceLine(id) {
			try {
				const response = await fetch(generateUrl(`/apps/openregister/api/objects/planninq/${FINANCE_LINE_SCHEMA}/${id}`), {
					method: 'DELETE',
					headers: buildHeaders(),
				})
				return response.ok
			} catch (err) {
				console.error('deleteFinanceLine error:', err)
				return false
			}
		},

		/**
		 * The finance lines of a portfolio's projects and the time booked on the
		 * projects whose money the viewer may see, for the portfolio totals.
		 * The lines are read with the one equality filter `portfolio = id`.
		 *
		 * @param {string} portfolioId The portfolio UUID
		 * @param {Array<object>} projects The portfolio's projects whose money the viewer may see
		 * @return {Promise<{lines: Array, entriesByProject: object}>}
		 *
		 * @spec openspec/changes/portfolio-finance/tasks.md#task-3.4
		 */
		async fetchPortfolioMoney(portfolioId, projects) {
			try {
				const [lines, ...entries] = await Promise.all([
					fetchEvery(this._objectStore(), FINANCE_LINE_SCHEMA, { portfolio: portfolioId }),
					...projects.map((project) => this.fetchProjectTimeEntries(project.id)),
				])
				return {
					lines: Array.isArray(lines) ? lines : [],
					entriesByProject: Object.fromEntries(projects.map((project, i) => [project.id, entries[i]])),
				}
			} catch (err) {
				console.error('fetchPortfolioMoney error:', err)
				return { lines: [], entriesByProject: {} }
			}
		},

		/**
		 * The project fields an admin defined, for the Details tab and the overview.
		 *
		 * @return {Promise<Array>} The field definitions (empty array on error)
		 *
		 * @spec openspec/changes/projects-grouping-hierarchy-fields/tasks.md#task-3.3
		 */
		async fetchProjectFields() {
			try {
				const fields = await fetchEvery(this._objectStore(), PROJECT_FIELD_SCHEMA, {})
				return Array.isArray(fields) ? fields : []
			} catch (err) {
				console.error('fetchProjectFields error:', err)
				return []
			}
		},

		/**
		 * Every time entry booked on a project, for its labour cost.
		 *
		 * @param {string} projectId Parent project UUID
		 * @return {Promise<Array>} The entries (empty array on error)
		 *
		 * @spec openspec/changes/portfolio-finance/tasks.md#task-2.1
		 * @spec openspec/changes/archive/2026-11-28-plannedtimeentry-reads-humaniqs-hours/specs/time-hours-owner/spec.md#requirement-planninq-pages-read-the-hours-from-humaniq
		 */
		async fetchProjectTimeEntries(projectId) {
			try {
				// The hours live on humaniq's TimeEntry (plannedtimeentry-reads-humaniqs-hours),
				// the rate on planninq's plannedTimeEntry beside it. Without humaniq a
				// project has no logged hours to cost.
				if (!hoursAppAvailable()) {
					return []
				}
				const store = registerHourTypes(this._objectStore(), REGISTER)
				const entries = await readEntries(store, { projectId }, fetchEvery)
				return Array.isArray(entries) ? entries : []
			} catch (err) {
				console.error('fetchProjectTimeEntries error:', err)
				return []
			}
		},

		/**
		 * Every status report of a project, scoped by OpenRegister to its members.
		 *
		 * @param {string} projectId Parent project UUID
		 * @return {Promise<Array>} The reports (empty array on error)
		 *
		 * @spec openspec/changes/portfolio-status-overview/tasks.md#task-1.3
		 */
		async fetchStatusReports(projectId) {
			try {
				const objectStore = this._objectStore()
				const reports = await fetchEvery(objectStore, STATUS_REPORT_SCHEMA, { project: projectId })
				return Array.isArray(reports) ? reports : []
			} catch (err) {
				console.error('fetchStatusReports error:', err)
				return []
			}
		},

		/**
		 * Write a new status report. The server calculates the overall status,
		 * refuses anyone but the project owner, and copies the newest report
		 * onto the project.
		 *
		 * @param {object} report The report payload
		 * @return {Promise<object|null>} The saved report, or null on failure
		 *
		 * @spec openspec/changes/portfolio-status-overview/tasks.md#task-1.3
		 */
		async saveStatusReport(report) {
			try {
				const response = await fetch(generateUrl(`/apps/openregister/api/objects/planninq/${STATUS_REPORT_SCHEMA}`), {
					method: 'POST',
					headers: buildHeaders(),
					body: JSON.stringify(report),
				})
				if (!response.ok) {
					return null
				}
				return await response.json()
			} catch (err) {
				console.error('saveStatusReport error:', err)
				return null
			}
		},

		/**
		 * Every portfolio. Every signed-in user reads their names, so lists can group by them.
		 *
		 * @return {Promise<Array>} The portfolios (empty array on error)
		 *
		 * @spec openspec/changes/projects-grouping-hierarchy-fields/tasks.md#task-1.2
		 */
		async fetchPortfolios() {
			try {
				const portfolios = await fetchEvery(this._objectStore(), PORTFOLIO_SCHEMA, {})
				return Array.isArray(portfolios) ? portfolios : []
			} catch (err) {
				console.error('fetchPortfolios error:', err)
				return []
			}
		},

		/**
		 * Every release of a project, scoped by OpenRegister to its members.
		 *
		 * @param {string} projectId Parent project UUID
		 * @return {Promise<Array>} The releases (empty array on error)
		 *
		 * @spec openspec/changes/backlog-releases-roadmap/tasks.md#task-2.1
		 */
		async fetchReleases(projectId) {
			try {
				const releases = await fetchEvery(this._objectStore(), RELEASE_SCHEMA, { project: projectId })
				return Array.isArray(releases) ? releases : []
			} catch (err) {
				console.error('fetchReleases error:', err)
				return []
			}
		},

		/**
		 * Every iteration of a project, scoped by OpenRegister to its members.
		 *
		 * @param {string} projectId Parent project UUID
		 * @return {Promise<Array>} The iterations (empty array on error)
		 *
		 * @spec openspec/changes/iterations/tasks.md#task-3.2
		 */
		async fetchIterations(projectId) {
			try {
				const iterations = await fetchEvery(this._objectStore(), ITERATION_SCHEMA, { project: projectId })
				return Array.isArray(iterations) ? iterations : []
			} catch (err) {
				console.error('fetchIterations error:', err)
				return []
			}
		},

		/**
		 * The saved filters of a project the user may read: their own, and the
		 * ones shared with the project (the register's read rule decides).
		 *
		 * @param {string} projectId Project UUID
		 * @return {Promise<Array<object>>}
		 *
		 * @spec openspec/changes/archive/2026-09-30-boards-filters/tasks.md#task-3.2
		 */
		async fetchBoardFilters(projectId) {
			try {
				const filters = await fetchEvery(this._objectStore(), BOARD_FILTER_SCHEMA, { project: projectId })
				return Array.isArray(filters) ? filters : []
			} catch (err) {
				console.error('fetchBoardFilters error:', err)
				return []
			}
		},

		/**
		 * Save a filter: POST without an id, PATCH with one. The server sets
		 * the owner (BoardFilterOwnerListener) and refuses a change by anyone
		 * else.
		 *
		 * @param {object} filter The fields, with `id` for an existing filter
		 * @return {Promise<object|null>} The saved filter, or null on failure
		 *
		 * @spec openspec/changes/archive/2026-09-30-boards-filters/tasks.md#task-3.2
		 */
		async saveBoardFilter(filter) {
			return saveRecord({ schema: BOARD_FILTER_SCHEMA, action: 'saveBoardFilter' }, filter)
		},

		/**
		 * Delete a saved filter.
		 *
		 * @param {string} id The filter UUID
		 * @return {Promise<boolean>} Whether it is gone
		 *
		 * @spec openspec/changes/archive/2026-09-30-boards-filters/tasks.md#task-3.2
		 */
		async deleteBoardFilter(id) {
			try {
				const url = generateUrl(`/apps/openregister/api/objects/planninq/${BOARD_FILTER_SCHEMA}/${id}`)
				const response = await fetch(url, { method: 'DELETE', headers: buildHeaders() })
				return response.ok
			} catch (err) {
				console.error('deleteBoardFilter error:', err)
				return false
			}
		},

		/**
		 * The code links of a task (integration-code-forge-links). OpenRegister
		 * returns them only to members of the task's project and admins.
		 *
		 * @param {string} taskId The task UUID
		 * @return {Promise<Array>} The links (empty array on error)
		 *
		 * @spec openspec/changes/archive/2026-09-30-integration-code-forge-links/tasks.md#task-2.2
		 */
		async fetchForgeLinks(taskId) {
			try {
				const links = await fetchEvery(this._objectStore(), FORGE_LINK_SCHEMA, { task: taskId })
				return Array.isArray(links) ? links : []
			} catch (err) {
				console.error('fetchForgeLinks error:', err)
				return []
			}
		},

		/**
		 * Add a code link by hand. The server fills the project from the task
		 * and refuses a second link to the same forge item on the task.
		 *
		 * @param {object} link The link fields, with `task`
		 * @return {Promise<{ok: boolean, duplicate: boolean}>} The outcome
		 *
		 * @spec openspec/changes/archive/2026-09-30-integration-code-forge-links/tasks.md#task-2.2
		 */
		async saveForgeLink(link) {
			try {
				const response = await fetch(generateUrl(`/apps/openregister/api/objects/planninq/${FORGE_LINK_SCHEMA}`), {
					method: 'POST',
					headers: buildHeaders(),
					body: JSON.stringify(link),
				})
				if (response.ok) {
					return { ok: true, duplicate: false }
				}
				const body = await response.json().catch(() => ({}))
				return { ok: false, duplicate: forgeLinkRefusal(body) === 'duplicate' }
			} catch (err) {
				console.error('saveForgeLink error:', err)
				return { ok: false, duplicate: false }
			}
		},

		/**
		 * Remove a code link.
		 *
		 * @param {string} id The link UUID
		 * @return {Promise<boolean>} Whether it is gone
		 *
		 * @spec openspec/changes/archive/2026-09-30-integration-code-forge-links/tasks.md#task-2.2
		 */
		async deleteForgeLink(id) {
			try {
				const response = await fetch(generateUrl(`/apps/openregister/api/objects/planninq/${FORGE_LINK_SCHEMA}/${id}`), {
					method: 'DELETE',
					headers: buildHeaders(),
				})
				return response.ok
			} catch (err) {
				console.error('deleteForgeLink error:', err)
				return false
			}
		},

		/**
		 * Read one cross-project view with the user's rights: null when it
		 * does not exist or is not shared with them.
		 *
		 * @param {string} id The view UUID
		 * @return {Promise<object|null>}
		 *
		 * @spec openspec/changes/archive/2026-09-30-boards-cross-project-board/tasks.md#task-2.2
		 */
		async fetchBoardView(id) {
			return readObject(BOARD_VIEW_SCHEMA, id)
		},

		/**
		 * Read one project with the user's rights and without touching the
		 * active project: null when they may not read it or it is gone
		 * (OpenRegister answers both with 404).
		 *
		 * @param {string} id The project UUID
		 * @return {Promise<object|null>}
		 *
		 * @spec openspec/changes/archive/2026-09-30-boards-cross-project-board/tasks.md#task-2.2
		 */
		async readProject(id) {
			return readObject(PROJECT_SCHEMA, id)
		},

		/**
		 * The cross-project views the user owns or that are shared with them
		 * (the register's read rule decides).
		 *
		 * @return {Promise<Array<object>>}
		 *
		 * @spec openspec/changes/archive/2026-09-30-boards-cross-project-board/tasks.md#task-3.1
		 */
		async fetchBoardViews() {
			try {
				const views = await fetchEvery(this._objectStore(), BOARD_VIEW_SCHEMA)
				return Array.isArray(views) ? views : []
			} catch (err) {
				console.error('fetchBoardViews error:', err)
				return []
			}
		},

		/**
		 * Save a view: POST without an id, PATCH with one. The server sets the
		 * owner and refuses a change by anyone else.
		 *
		 * @param {object} view The fields, with `id` for an existing view
		 * @return {Promise<object|null>} The saved view, or null on failure
		 *
		 * @spec openspec/changes/archive/2026-09-30-boards-cross-project-board/tasks.md#task-3.1
		 */
		async saveBoardView(view) {
			return saveRecord({ schema: BOARD_VIEW_SCHEMA, action: 'saveBoardView' }, view)
		},

		/**
		 * Delete a view; its projects and tasks stay.
		 *
		 * @param {string} id The view UUID
		 * @return {Promise<boolean>} Whether it is gone
		 *
		 * @spec openspec/changes/archive/2026-09-30-boards-cross-project-board/tasks.md#task-3.1
		 */
		async deleteBoardView(id) {
			try {
				const url = generateUrl(`/apps/openregister/api/objects/planninq/${BOARD_VIEW_SCHEMA}/${id}`)
				const response = await fetch(url, { method: 'DELETE', headers: buildHeaders() })
				return response.ok
			} catch (err) {
				console.error('deleteBoardView error:', err)
				return false
			}
		},

		/**
		 * Write a release: POST without an id, PATCH with one, so only the
		 * fields given are sent.
		 *
		 * @param {object} release The release fields, with `id` for an existing one
		 * @return {Promise<object|null>} The saved release, or null on failure
		 *
		 * @spec openspec/changes/backlog-releases-roadmap/tasks.md#task-2.1
		 */
		async saveRelease(release) {
			return saveRecord({ schema: RELEASE_SCHEMA, action: 'saveRelease' }, release)
		},

		/**
		 * Mark a release as released, in one server request. The server moves,
		 * clears or keeps the unfinished tasks as the member chose and stamps
		 * `releasedAt` with its own time; when a write fails the release stays
		 * planned.
		 *
		 * @param {object} release The release
		 * @param {string} choice 'move', 'clear' or 'keep'
		 * @param {string|null} targetId The release to move the tasks to
		 * @return {Promise<{ok: boolean}>}
		 *
		 * @spec openspec/changes/backlog-releases-roadmap/tasks.md#task-2.1
		 */
		async shipRelease(release, choice, targetId) {
			try {
				const response = await fetch(generateUrl(`/apps/planninq/api/releases/${release.id}/ship`), {
					method: 'POST',
					headers: buildHeaders(),
					body: JSON.stringify({ choice, target: targetId }),
				})
				return { ok: response.ok }
			} catch (err) {
				console.error('shipRelease error:', err)
				return { ok: false }
			}
		},

		/**
		 * Plan a task against a release, or clear it with null. Sends only `release`.
		 *
		 * @param {string} taskId Task UUID
		 * @param {string|null} releaseId Release UUID, or null
		 * @return {Promise<object|null>} The updated task, or null on failure
		 *
		 * @spec openspec/changes/backlog-releases-roadmap/tasks.md#task-2.1
		 */
		async setTaskRelease(taskId, releaseId) {
			return this.updateTask(taskId, { release: releaseId || null })
		},

		/**
		 * Write an iteration: POST without an id, PATCH with one, so only the
		 * fields given are sent.
		 *
		 * @param {object} iteration The iteration fields, with `id` for an existing one
		 * @return {Promise<object|null>} The saved iteration, or null on failure
		 *
		 * @spec openspec/changes/iterations/tasks.md#task-3.2
		 */
		async saveIteration(iteration) {
			return saveRecord({ schema: ITERATION_SCHEMA, action: 'saveIteration' }, iteration)
		},

		/**
		 * Close an iteration, in one server request that appends its snapshot
		 * at the server's time.
		 *
		 * @param {object} iteration The iteration
		 * @return {Promise<{ok: boolean}>}
		 *
		 * @spec openspec/changes/iterations/tasks.md#task-3.2
		 */
		async closeIteration(iteration) {
			try {
				const response = await fetch(generateUrl(`/apps/planninq/api/iterations/${iteration.id}/close`), {
					method: 'POST',
					headers: buildHeaders(),
				})
				return { ok: response.ok }
			} catch (err) {
				console.error('closeIteration error:', err)
				return { ok: false }
			}
		},

		/**
		 * Plan a task in an iteration, or clear it with null. Sends only `iteration`.
		 *
		 * @param {string} taskId Task UUID
		 * @param {string|null} iterationId Iteration UUID, or null
		 * @return {Promise<object|null>} The updated task, or null on failure
		 *
		 * @spec openspec/changes/iterations/tasks.md#task-3.2
		 */
		async setTaskIteration(taskId, iterationId) {
			return this.updateTask(taskId, { iteration: iterationId || null })
		},

		/**
		 * Link a task to an epic of its own project, or unlink it with null.
		 * Another project's epic, or an epic under an epic, is refused here
		 * and never sent.
		 *
		 * @param {object} task The task
		 * @param {object|null} epic The epic, or null
		 * @return {Promise<{ok: boolean, reason?: string, task?: object}>}
		 *
		 * @spec openspec/changes/backlog-releases-roadmap/tasks.md#task-2.3
		 */
		async setTaskEpic(task, epic) {
			const result = epicPatch(task, epic)
			if (!result.ok) {
				return result
			}
			const updated = await this.updateTask(task.id, result.patch)
			return updated ? { ok: true, task: updated } : { ok: false, reason: 'other' }
		},

		/**
		 * Every phase of a project, scoped by OpenRegister to its members.
		 *
		 * @param {string} projectId Parent project UUID
		 * @return {Promise<Array>} The phases (empty array on error)
		 *
		 * @spec openspec/changes/planning-phase-gate-document/tasks.md#task-2.1
		 */
		async fetchPhases(projectId) {
			try {
				const phases = await fetchEvery(this._objectStore(), PHASE_SCHEMA, { project: projectId })
				return Array.isArray(phases) ? phases : []
			} catch (err) {
				console.error('fetchPhases error:', err)
				return []
			}
		},

		/**
		 * Write a phase: POST without an id, PATCH with one.
		 *
		 * @param {object} phase The phase fields, with `id` for an existing one
		 * @return {Promise<{ok: boolean, phase?: object, reason?: string}>}
		 *
		 * @spec openspec/changes/planning-phase-gate-document/tasks.md#task-2.1
		 */
		async savePhase(phase) {
			const { id, ...fields } = phase
			try {
				const response = await fetch(objectUrl(PHASE_SCHEMA, id), {
					method: id ? 'PATCH' : 'POST',
					headers: buildHeaders(),
					body: JSON.stringify(fields),
				})
				const body = await responseBody(response)
				if (!response.ok) {
					return { ok: false, reason: refusalMessage(response.status, body) }
				}
				return { ok: true, phase: body }
			} catch (err) {
				console.error('savePhase error:', err)
				return { ok: false, reason: 'other' }
			}
		},

		/**
		 * Move a phase up (-1) or down (+1), in one server request that gives
		 * every phase of the project a distinct order.
		 *
		 * @param {string} projectId The project
		 * @param {string} id The phase to move
		 * @param {number} step -1 or +1
		 * @return {Promise<boolean>} Whether the move was saved
		 *
		 * @spec openspec/changes/planning-phase-gate-document/tasks.md#task-2.1
		 */
		async reorderPhase(projectId, id, step) {
			try {
				const response = await fetch(generateUrl(`/apps/planninq/api/projects/${projectId}/phases/move`), {
					method: 'POST',
					headers: buildHeaders(),
					body: JSON.stringify({ phase: id, step }),
				})
				return response.ok
			} catch (err) {
				console.error('reorderPhase error:', err)
				return false
			}
		},

		/**
		 * Write the dates of a run of tasks in one server request: the moved task
		 * and the tasks it pushes. The server checks the whole run first and
		 * writes nothing when a task is not in the project or a blocking link
		 * would break; it then writes the tasks in order and stops at the first
		 * write that fails.
		 *
		 * @param {string} projectId The project
		 * @param {Array<{id: string, startDate: string, dueDate: string}>} moves The new dates
		 * @return {Promise<{written: number, failed: string|null}|null>} The tasks written and the
		 *   task the run stopped at, or null when the run was refused or not sent
		 *
		 * @spec openspec/changes/archive/2026-09-30-planning-timeline-editing/tasks.md#task-3.3
		 * @spec openspec/changes/timeline-schedule-run-on-server/tasks.md#task-1.2
		 */
		async scheduleTasks(projectId, moves) {
			try {
				const response = await fetch(generateUrl(`/apps/planninq/api/projects/${projectId}/schedule`), {
					method: 'POST',
					headers: buildHeaders(),
					body: JSON.stringify({ moves }),
				})
				if (!response.ok) {
					return null
				}
				const body = await response.json()
				return { written: Number(body?.written ?? 0), failed: body?.failed ?? null }
			} catch (err) {
				console.error('scheduleTasks error:', err)
				return null
			}
		},

		/**
		 * Create an action from a log entry and link it from the entry, in one
		 * server request; nothing is left half-done when it fails.
		 *
		 * @param {string} entryId The log entry
		 * @param {object} task The action's task fields
		 * @return {Promise<{task: object, entry: object}|null>}
		 *
		 * @spec openspec/changes/projects-overview-logs-risks/tasks.md#task-2.3
		 */
		async addLogAction(entryId, task) {
			try {
				const response = await fetch(generateUrl(`/apps/planninq/api/log-entries/${entryId}/actions`), {
					method: 'POST',
					headers: buildHeaders(),
					body: JSON.stringify({ task }),
				})
				return response.ok ? await response.json() : null
			} catch (err) {
				console.error('addLogAction error:', err)
				return null
			}
		},

		/**
		 * Close a phase: its concluding document and status in one write, which
		 * OpenRegister's lifecycle guard accepts only with the file attached.
		 *
		 * @param {string} id The phase
		 * @param {string|number} fileId The concluding document on the phase
		 * @return {Promise<{ok: boolean, phase?: object, reason?: string}>}
		 *
		 * @spec openspec/changes/planning-phase-gate-document/tasks.md#task-2.4
		 */
		async closePhase(id, fileId) {
			return this.savePhase({ id, ...closePatch(fileId) })
		},

		// ── 2.7 archiveProject ────────────────────────────────────────────

		/**
		 * Run a lifecycle transition on a project through OpenRegister, which
		 * checks the caller's update right and the schema's lifecycle block.
		 *
		 * @param {string} id Project ID
		 * @param {string} action The transition: archive, restore, approve or reject
		 * @param {object} [data] Input values the transition accepts
		 * @return {Promise<object|null>} The saved project, or null on a refusal (message in `error`)
		 *
		 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-1.3
		 */
		async runProjectTransition(id, action, data) {
			this.error = null
			const { path, body } = transitionRequest(id, action)
			try {
				const response = await fetch(generateUrl(path), {
					method: 'POST',
					headers: buildHeaders(),
					body: JSON.stringify(transitionBody(body, data)),
				})
				const answer = await responseBody(response)
				if (!response.ok) {
					this.error = answer?.error || 'transition-error'
					return null
				}
				const updated = withProjectId(answer, id)
				this._mergeProject(id, updated)
				return updated
			} catch (err) {
				this.error = errorText(err, 'transition-error')
				return null
			}
		},

		/**
		 * The lifecycle actions OpenRegister offers the caller on a project.
		 *
		 * @param {string} id Project ID
		 * @return {Promise<string[]|null>} Action names, or null when the list could not be read
		 *
		 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-1.4
		 */
		async fetchProjectActions(id) {
			try {
				const url = generateUrl(`/apps/openregister/api/objects/${encodeURIComponent(id)}/available-actions`)
				const response = await fetch(url, { headers: buildHeaders() })
				return response.ok ? actionNames(await response.json()) : null
			} catch {
				return null
			}
		},

		/**
		 * Archive a project through the `archive` transition.
		 *
		 * @param {string} id Project ID
		 * @return {Promise<object|null>}
		 *
		 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-1.3
		 */
		async archiveProject(id) {
			const updated = await this.runProjectTransition(id, 'archive')
			if (updated) {
				// Remove from the active list (default filter excludes archived).
				this.projects = this.projects.filter((p) => p.id !== id)
			}
			return updated
		},

		/**
		 * Bring an archived project back through the `restore` transition.
		 *
		 * @param {string} id Project ID
		 * @return {Promise<object|null>}
		 *
		 * @spec openspec/changes/projects-lifecycle-policy/tasks.md#task-1.3
		 */
		async restoreProject(id) {
			return this.runProjectTransition(id, 'restore')
		},

		// ── 2.8 deleteProject ─────────────────────────────────────────────

		/**
		 * Delete a project with everything in it, in one server request.
		 *
		 * The server checks that the caller owns the project, then deletes its
		 * tasks, time entries, columns, phases, releases, risks, log entries,
		 * status reports, finance lines, saved filters and code links, and the
		 * project last; a failure part-way leaves the project, so deleting it
		 * again finishes the job.
		 *
		 * @param {string} id Project ID
		 * @return {Promise<boolean>} True when the project is gone
		 *
		 * @spec openspec/specs/projects/spec.md
		 */
		async deleteProject(id) {
			this.loading = true
			this.error = null
			try {
				const response = await fetch(generateUrl(`/apps/planninq/api/projects/${id}`), { method: 'DELETE', headers: buildHeaders() })
				if (!response.ok) {
					const body = await responseBody(response)
					this.error = body?.code || 'delete-error'
					showError(t('planninq', 'Could not delete the project. Please try again.'))
					return false
				}

				this.projects = this.projects.filter((p) => p.id !== id)
				if (this.activeProject?.id === id) {
					this.activeProject = null
				}

				// projects-public-share 3.2: the project's board links stop with it.
				await this.removeShares(id)

				return true
			} catch (err) {
				this.error = errorText(err, 'delete-error')
				showError(t('planninq', 'An error occurred during project deletion'))
				return false
			} finally {
				this.loading = false
			}
		},

		/**
		 * Revoke a deleted project's board links and delete its share views.
		 *
		 * The project is already gone, so a failure here only warns: deleting
		 * the share view is what ends every link on it.
		 *
		 * @param {string} id Project ID
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-11-25-projects-public-share/tasks.md#task-3.2
		 */
		async removeShares(id) {
			try {
				const result = await removeProjectShares(id)
				if (result.failed > 0) {
					showError(t('planninq', 'The project is deleted, but its board links could not all be switched off.'))
				}
			} catch {
				showError(t('planninq', 'The project is deleted, but its board links could not all be switched off.'))
			}
		},

		// ── 2.9 addMember ─────────────────────────────────────────────────

		/**
		 * Add a Nextcloud user as a project member.
		 *
		 * Uses PATCH (not PUT) so that only `members` is changed server-side.
		 * OR's PUT semantics fill every missing schema property with null,
		 * which would wipe `owner` and make the project uneditable (C2 fix).
		 *
		 * @param {string} projectId Project ID
		 * @param {string} userUid Nextcloud UID to add
		 * @return {Promise<object|null>}
		 *
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-10
		 */
		async addMember(projectId, userUid) {
			return this._writeRoles(projectId, (project) => {
				const members = Array.isArray(project.members) ? [...project.members] : []
				if (members.includes(userUid)) { // Guard against duplicates.
					return {}
				}
				members.push(userUid)
				return { members }
			})
		},

		/**
		 * Share a project with a Nextcloud group as members: everyone in the
		 * group reads and writes its tasks. PATCHes only `memberGroups`.
		 *
		 * @param {string} projectId Project ID
		 * @param {string} groupId Nextcloud group id
		 * @return {Promise<object|null>}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-3.1
		 */
		async addMemberGroup(projectId, groupId) {
			return this._writeRoles(projectId, (project) => {
				const memberGroups = Array.isArray(project.memberGroups) ? [...project.memberGroups] : []
				if (memberGroups.includes(groupId)) {
					return {}
				}
				memberGroups.push(groupId)
				return { memberGroups }
			})
		},

		/**
		 * Hand the project to a group, or take it back (gid null). PATCHes only
		 * `ownerGroups`, a list of at most one group.
		 *
		 * @param {string} projectId Project ID
		 * @param {string|null} gid Nextcloud group id, or null for no owning group
		 * @return {Promise<object|null>}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.1
		 */
		async setOwnerGroup(projectId, gid) {
			return this._writeRoles(projectId, (project) => {
				const ownerGroups = gid ? [gid] : []
				const before = Array.isArray(project.ownerGroups) ? project.ownerGroups : []
				if (before.length === ownerGroups.length && before.every((entry, index) => entry === ownerGroups[index])) {
					return {}
				}
				return { ownerGroups }
			})
		},

		/**
		 * Give a person or a group a role on the project, or take it away
		 * (role null). PATCHes only the lists that change.
		 *
		 * @param {string} projectId Project ID
		 * @param {string} id User or group id
		 * @param {'user'|'group'} type Whether the id is a user or a group
		 * @param {'manager'|'member'|'viewer'|null} role The new role
		 * @return {Promise<object|null>}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.4
		 */
		async setMemberRole(projectId, id, type, role) {
			return this._writeRoles(projectId, (project) => rolePatch(project, id, type, role))
		},

		/**
		 * Stop sharing a project with a group. PATCHes only `memberGroups`.
		 *
		 * @param {string} projectId Project ID
		 * @param {string} groupId Nextcloud group id
		 * @return {Promise<object|null>}
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-3.2
		 */
		async removeMemberGroup(projectId, groupId) {
			return this._writeRoles(projectId, (project) => ({
				memberGroups: (Array.isArray(project.memberGroups) ? project.memberGroups : []).filter((gid) => gid !== groupId),
			}))
		},

		/**
		 * Write a change to a project's role lists from the version just read.
		 *
		 * The lists are read, changed and written whole, so the write carries
		 * the `updated` stamp it was computed from (`_expectedUpdated`) and
		 * OpenRegister refuses it with 409 when someone changed the project in
		 * between. Then the change is computed again from a fresh read, once;
		 * a grant or a removal is never lost or undone silently.
		 *
		 * @param {string} projectId Project ID
		 * @param {function(object): object} change The PATCH for a project, `{}` for nothing to do
		 * @return {Promise<object|null>} The project, or null on failure
		 *
		 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-4.4
		 */
		async _writeRoles(projectId, change) {
			for (let attempt = 0; attempt < 2; attempt++) {
				const project = await this.fetchProject(projectId)
				if (!project) {
					return null
				}
				const patch = change(project)
				if (Object.keys(patch).length === 0) {
					return project
				}
				const saved = await this.patchProject(projectId, { ...patch, _expectedUpdated: project['@self']?.updated })
				if (saved || this.error !== ACL_CONFLICT) {
					return saved
				}
			}
			return null
		},

		// ── 2.10 getMemberTaskCount ───────────────────────────────────────

		/**
		 * Return the number of tasks currently assigned to a member in a project.
		 * Pure read — no side effects.
		 *
		 * @param {string} projectId Project ID
		 * @param {string} userUid Nextcloud UID to query
		 * @return {Promise<number>} Count of tasks assigned to that member
		 *
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-10
		 */
		async getMemberTaskCount(projectId, userUid) {
			try {
				const objectStore = this._objectStore()
				const tasks = await fetchEvery(objectStore, TASK_SCHEMA, {
					project: projectId,
					assignedTo: userUid,
				})
				return tasks.length
			} catch {
				return 0
			}
		},

		// ── 2.11 removeMember ─────────────────────────────────────────────

		/**
		 * Remove a member from a project (owner removing another member).
		 *
		 * Pure write — does NOT query or return task counts.
		 * Call getMemberTaskCount first if a warning is needed.
		 *
		 * Uses PATCH (not PUT) so that only `members` is changed server-side,
		 * avoiding OR's PUT fill-missing-with-null behaviour that would wipe
		 * `owner` and make the project permanently uneditable (C2 fix).
		 *
		 * For the current user removing themselves, use leaveProject() instead,
		 * which routes through a server-side proxy that bypasses the owner-match
		 * RBAC rule (C3 fix).
		 *
		 * @param {string} projectId Project ID
		 * @param {string} userUid Nextcloud UID to remove
		 * @return {Promise<object|null>} Updated project or null on failure
		 *
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-10
		 */
		async removeMember(projectId, userUid) {
			return this._writeRoles(projectId, (project) => {
				const patch = rolePatch(project, userUid, 'user', null)

				// Refuse to leave a project with no remaining members — an orphaned
				// project is inaccessible and unrecoverable without admin intervention.
				if (Array.isArray(patch.members) && patch.members.length === 0) {
					throw new Error('Cannot remove the last member from a project')
				}
				return patch
			})
		},

		// ── 2.12 leaveProject ────────────────────────────────────────────

		/**
		 * Current user leaves a project via the Planninq server-side proxy (C3 fix).
		 *
		 * Non-owner members cannot update a project through OR's normal write
		 * path because OR RBAC requires `match: { owner: "$userId" }` for updates.
		 * The `/api/projects/{id}/leave` endpoint validates membership and performs
		 * the update with `_rbac: false` (OR's server-trust escape hatch), so only
		 * the `members` array is changed and no other fields are affected.
		 *
		 * The caller is responsible for confirming last-member situations before
		 * calling this action (the server will also reject it with 422).
		 *
		 * @param {string} projectId Project ID
		 * @return {Promise<object|null>} Updated project or null on failure
		 *
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-10
		 */
		async leaveProject(projectId) {
			this.loading = true
			this.error = null
			try {
				const url = generateUrl(`/apps/planninq/api/projects/${projectId}/leave`)
				const response = await fetch(url, {
					method: 'POST',
					headers: buildHeaders(),
				})

				if (!response.ok) {
					const errorData = await response.json().catch(() => ({}))
					this.error = errorData?.error || 'leave-error'
					return null
				}

				const updated = await response.json()

				// Remove from local project list (user is no longer a member).
				this.projects = this.projects.filter((p) => p.id !== projectId)
				if (this.activeProject?.id === projectId) {
					this.activeProject = null
				}

				return updated
			} catch (err) {
				this.error = err.message || 'leave-error'
				return null
			} finally {
				this.loading = false
			}
		},

		/**
		 * Get task count for a project (used by delete dialog).
		 *
		 * @param {string} projectId Project ID
		 * @return {Promise<number>}
		 *
		 * @spec openspec/changes/retrofit-2026-05-24-annotate-planix/tasks.md#task-9
		 */
		async getTaskCount(projectId) {
			try {
				const objectStore = this._objectStore()
				const tasks = await fetchEvery(objectStore, TASK_SCHEMA, { project: projectId })
				return tasks.length
			} catch {
				return 0
			}
		},

		// ── 2.13 fetchTasks ───────────────────────────────────────────────

		/**
		 * Fetch all tasks of a project for the kanban board.
		 *
		 * Reads directly from OpenRegister via the shared object store (ADR-022) —
		 * there is no Planninq pass-through controller. OpenRegister scopes the read
		 * to objects the current user may see, so the board only ever shows tasks
		 * of a project the user is a member of (the board view additionally guards
		 * non-member access via `accessDenied`).
		 *
		 * @param {string} projectId Parent project UUID
		 * @return {Promise<Array>} The project's tasks (empty array on error)
		 *
		 * @spec openspec/specs/kanban-board/spec.md
		 */
		async fetchTasks(projectId) {
			try {
				const objectStore = this._objectStore()
				const tasks = await fetchEvery(objectStore, TASK_SCHEMA, { project: projectId })
				return Array.isArray(tasks) ? tasks : []
			} catch (err) {
				console.error('fetchTasks error:', err)
				return []
			}
		},

		// ── 2.13a fetchMyTasks ────────────────────────────────────────────

		/**
		 * Every task assigned to the current user or shared with them, in
		 * every project they can read (OpenRegister scopes task reads to the
		 * project's members), open and closed; My tasks filters further.
		 *
		 * One paged read of the task collection, filtered here: `sharedWith`
		 * is an array, and an array filter on the object list is not
		 * portable across databases (see fetchProjects).
		 *
		 * @return {Promise<Array>}
		 *
		 * @spec openspec/changes/portfolio-my-work-dashboard/tasks.md#task-1.1
		 */
		async fetchMyTasks() {
			const uid = this._currentUid()
			if (!uid) {
				return []
			}
			return (await this.fetchReadableTasks()).filter((task) => isMine(task, uid))
		},

		/**
		 * Every task the current user can read, in every project they can
		 * read, open and closed: one paged read of the task collection. The
		 * dashboard derives both its project progress bars and the user's
		 * tasks due this week from it.
		 *
		 * @return {Promise<Array>}
		 *
		 * @spec openspec/specs/dashboard-my-work/spec.md#scenario-recent-projects-list
		 */
		async fetchReadableTasks() {
			try {
				const tasks = await fetchEvery(this._objectStore(), TASK_SCHEMA, {})
				return Array.isArray(tasks) ? tasks : []
			} catch (err) {
				console.error('fetchMyTasks error:', err)
				return []
			}
		},

		// ── 2.13b fetchLabels ─────────────────────────────────────────────

		/**
		 * Fetch every app-wide label, for the board's card chips and its label
		 * filter.
		 *
		 * Reads the `label` schema straight from OpenRegister (ADR-022), NOT the
		 * `/apps/planninq/api/labels` admin endpoint the labels store uses: that
		 * one aggregates usage counts and answers 403 to anyone who is not an
		 * admin, so a board built on it would show no chips at all to the
		 * ordinary project members the board exists for. The schema's own
		 * authorization grants `read` to every authenticated user.
		 *
		 * Labels are app-wide, not per project, so this takes no filter — a task
		 * may reference any of them.
		 *
		 * @return {Promise<Array>} Every label object (empty array on error)
		 *
		 * @spec openspec/specs/kanban-board/spec.md
		 */
		async fetchLabels() {
			try {
				const objectStore = this._objectStore()
				const labels = await fetchEvery(objectStore, LABEL_SCHEMA)
				return Array.isArray(labels) ? labels : []
			} catch (err) {
				console.error('fetchLabels error:', err)
				return []
			}
		},

		// ── 2.14 updateTaskStatus ─────────────────────────────────────────

		/**
		 * Move a task to a new status column on the board.
		 *
		 * Uses PATCH (not PUT) so only `status` is changed: OpenRegister's PUT
		 * fills every missing schema property with null, which would wipe
		 * `title`, `project`, and other required fields (same root cause as the
		 * project C2 fix). OpenRegister enforces per-object RBAC on the write, so
		 * a user can only move tasks of a project they are a member of — there is
		 * no app-level `@NoAdminRequired` endpoint to bypass (ADR-005).
		 *
		 * @param {string} taskId Task UUID
		 * @param {string} status New status (one of the task schema's status enum)
		 * @return {Promise<object|null>} The updated task, or null on failure
		 *
		 * @spec openspec/specs/kanban-board/spec.md
		 */
		async updateTaskStatus(taskId, status) {
			return this._patchTask(taskId, { fields: { status }, failure: 'task-status-error', label: 'updateTaskStatus' })
		},

		// ── 2.14b createTask ──────────────────────────────────────────────

		/**
		 * Create a task through OpenRegister's object API (ADR-022). The
		 * server stamps the members list and refuses a caller who is not a
		 * member of the task's project (ProjectMemberAccessListener).
		 *
		 * A task without a status or priority gets `open` and `normal`. The
		 * server records the caller as `reporter` (TaskReporterGuardListener).
		 *
		 * @param {object} data The task fields; `title` and `project` at least
		 * @return {Promise<object|null>} The created task, or null on failure
		 *
		 * @spec openspec/changes/backlog-list/tasks.md#task-1.2
		 * @spec openspec/changes/tasks-create-edit-delete/tasks.md#task-1.1
		 */
		async createTask(data) {
			try {
				const url = generateUrl('/apps/openregister/api/objects/planninq/task')
				const response = await fetch(url, {
					method: 'POST',
					headers: buildHeaders(),
					body: JSON.stringify(withTaskDefaults(data)),
				})
				if (!response.ok) {
					return null
				}
				return await response.json()
			} catch (err) {
				console.error('createTask error:', err)
				return null
			}
		},

		// ── 2.14c deleteTask ──────────────────────────────────────────────

		/**
		 * Delete one task, unless it has logged time.
		 *
		 * A task with time entries is not deleted: the hours belong to the
		 * people who logged them, and the dialog offers to cancel the task
		 * instead. The server refuses the same (TaskReporterGuardListener),
		 * and also refuses anyone but the reporter, the project owner or an
		 * admin; the refusal's code says which.
		 *
		 * @param {string} taskId Task UUID
		 * @return {Promise<{deleted: boolean, reason?: string}>} `reason` is has-time, not-allowed or failed
		 *
		 * @spec openspec/changes/tasks-create-edit-delete/tasks.md#task-1.2
		 */
		async deleteTask(taskId) {
			try {
				const entries = await fetchEvery(this._objectStore(), TIME_ENTRY_SCHEMA, { task: taskId })
				if (entries.length > 0) {
					return { deleted: false, reason: 'has-time' }
				}
				const url = generateUrl(`/apps/openregister/api/objects/planninq/task/${taskId}`)
				const response = await fetch(url, { method: 'DELETE', headers: buildHeaders() })
				if (!response.ok) {
					const body = await response.json().catch(() => ({}))
					return { deleted: false, reason: deleteRefusal(body) }
				}
				return { deleted: true }
			} catch (err) {
				console.error('deleteTask error:', err)
				return { deleted: false, reason: 'failed' }
			}
		},

		// ── 2.14d subtasks, duplicate, delete a parent ────────────────────

		/**
		 * Copy a task and its subtasks in one server request: no dates, people,
		 * logged time or ticked checklist items.
		 *
		 * @param {object} task The task.
		 * @return {Promise<object|null>} The copy, or null when the copy failed
		 *
		 * @spec openspec/changes/tasks-subtasks-checklist/tasks.md#task-5.1
		 */
		async duplicateTask(task) {
			try {
				const response = await fetch(generateUrl(`/apps/planninq/api/tasks/${task.id}/duplicate`), { method: 'POST', headers: buildHeaders() })
				return response.ok ? await response.json() : null
			} catch (err) {
				console.error('duplicateTask error:', err)
				return null
			}
		},

		/**
		 * Delete a parent task, deleting its subtasks too or keeping them as
		 * separate tasks, in one server request. Nothing is deleted when any task
		 * that would go has logged time or may not be deleted by the caller.
		 *
		 * @param {object} task The parent.
		 * @param {string} mode `delete` or `detach`.
		 * @return {Promise<{deleted: boolean, reason?: string}>}
		 *
		 * @spec openspec/changes/tasks-subtasks-checklist/tasks.md#task-5.2
		 */
		async deleteTaskTree(task, mode) {
			try {
				const response = await fetch(generateUrl(`/apps/planninq/api/tasks/${task.id}?subtasks=${encodeURIComponent(mode)}`), { method: 'DELETE', headers: buildHeaders() })
				if (!response.ok) {
					return { deleted: false, reason: deleteRefusal(await response.json().catch(() => ({}))) }
				}
				return { deleted: true }
			} catch (err) {
				console.error('deleteTaskTree error:', err)
				return { deleted: false, reason: 'failed' }
			}
		},

		// ── 2.15 updateTask ────────────────────────────────────────────────

		/**
		 * Patch arbitrary task fields (e.g. `estimatedDuration`).
		 *
		 * Uses PATCH (not PUT) for the same reason as `updateTaskStatus`:
		 * OpenRegister's PUT nulls every unsupplied schema property, wiping
		 * required fields. OR enforces per-object RBAC on the write.
		 *
		 * @param {string} taskId Task UUID
		 * @param {object} patch  Fields to change
		 * @return {Promise<object|null>} The updated task, or null on failure
		 *
		 * @spec openspec/specs/time-tracking/spec.md
		 */
		async updateTask(taskId, patch) {
			return this._patchTask(taskId, { fields: patch, failure: 'task-update-error', label: 'updateTask' })
		},

		/**
		 * Block or unblock a task with an optional reason, optimistically: the
		 * task object shows the new state at once and gets its previous status
		 * and reason back when the write is refused. Unblocking clears the
		 * reason in the same PATCH.
		 *
		 * @param {object} task The task (mutated in place).
		 * @param {{blocked: boolean, reason?: string}} change Whether it is blocked and why.
		 * @return {Promise<{ok: boolean, task?: object}>} The saved task, or ok false with the task restored.
		 *
		 * @spec openspec/changes/archive/2026-12-05-blocked-task-reason-and-filter/tasks.md#task-3.1
		 */
		async setTaskBlocked(task, change) {
			const patch = blockedStatePatch(change.blocked, change.reason)
			const previous = { status: task.status, blockedReason: task.blockedReason ?? null }
			Object.assign(task, patch)
			const updated = await this._patchTask(idOf(task), { fields: patch, failure: 'task-blocked-error', label: 'setTaskBlocked' })
			if (!updated) {
				Object.assign(task, previous)
				return { ok: false }
			}
			return { ok: true, task: updated }
		},

		// ── 2.16 moveTaskToProject ─────────────────────────────────────────

		/**
		 * Move a task and its subtasks to another project: each lands in the
		 * target's backlog, and people who are not members of the target are
		 * cleared. The server removes the dependency links of every task whose
		 * project changes. The parent moves first; when it is refused nothing
		 * else is written.
		 *
		 * @param {object} task The task.
		 * @param {{target: object, subtasks?: Array<object>}} move The target project and the task's subtasks.
		 * @return {Promise<{ok: boolean, task?: object, failed: Array<string>}>} The moved task, and the subtasks that could not move.
		 *
		 * @spec openspec/changes/tasks-move-between-projects/tasks.md#task-2.1
		 */
		async moveTaskToProject(task, move) {
			const { target, subtasks = [] } = move
			const moved = await this._patchTask(idOf(task), { fields: movePatch(task, target), failure: 'task-move-error', label: 'moveTaskToProject' })
			if (!moved) {
				return { ok: false, failed: [] }
			}
			const failed = await this._patchEach(subtasks, { fieldsOf: (subtask) => movePatch(subtask, target), label: 'moveTaskToProject' })
			const result = { ...task, ...movePatch(task, target), ...moved }
			if (idOf(this.activeTask) === idOf(task)) {
				this.activeTask = result
			}
			return { ok: true, task: result, failed }
		},

		/**
		 * Patch each task in turn, collecting the ones that could not be written.
		 *
		 * @param {Array<object>} tasks The tasks.
		 * @param {{fieldsOf: function(object): object, label: string}} write The patch per task and the log label.
		 * @return {Promise<Array<string>>} The ids of the tasks that failed.
		 *
		 * @spec openspec/changes/tasks-move-between-projects/tasks.md#task-3.1
		 */
		async _patchEach(tasks, write) {
			const failed = []
			for (const task of tasks) {
				if (!(await this._patchTask(idOf(task), { fields: write.fieldsOf(task), failure: 'task-move-error', label: write.label }))) {
					failed.push(idOf(task))
				}
			}
			return failed
		},

		// ── 2.17 moveColumnToProject / copyColumnToProject ────────────────

		/**
		 * Move a column with its tasks to another project, appended last on
		 * its board. The column moves first; when that is refused nothing else
		 * is written. Its tasks keep the column and their place in it, their
		 * subtasks elsewhere on the board go to the target's backlog, and
		 * people who are not members of the target are cleared.
		 *
		 * @param {object} column The column.
		 * @param {{target: object, tasks: Array<object>, order: number}} move The target project, the board's tasks and the order that puts the column last on the target board.
		 * @return {Promise<{ok: boolean, failed: Array<string>}>} Whether the column moved, and the tasks that could not.
		 *
		 * @spec openspec/changes/tasks-move-between-projects/tasks.md#task-3.1
		 */
		async moveColumnToProject(column, move) {
			const { target, tasks, order } = move
			const moved = await this.saveColumn({ id: idOf(column), project: idOf(target), order })
			if (!moved) {
				return { ok: false, failed: [] }
			}
			const { inColumn, subtasks } = columnTasks(column, tasks)
			const label = 'moveColumnToProject'
			const failed = [
				...await this._patchEach(inColumn, { fieldsOf: (task) => columnTaskPatch(task, { target, columnId: idOf(column) }), label }),
				...await this._patchEach(subtasks, { fieldsOf: (subtask) => movePatch(subtask, target), label }),
			]
			return { ok: true, failed }
		},

		/**
		 * Copy a column with copies of its tasks to another project, appended
		 * last on its board. The source board is left as it was. When the new
		 * column cannot be created no task is copied.
		 *
		 * @param {object} column The column.
		 * @param {{target: object, tasks: Array<object>, order: number}} copy The target project, the board's tasks and the order that puts the column last on the target board.
		 * @return {Promise<{ok: boolean, column?: object, failed: Array<string>}>} The new column, and the tasks that could not be copied.
		 *
		 * @spec openspec/changes/tasks-move-between-projects/tasks.md#task-3.1
		 */
		async copyColumnToProject(column, copy) {
			const { target, tasks, order } = copy
			const created = await this.saveColumn(columnCopy(column, { target, order }))
			if (!created) {
				return { ok: false, failed: [] }
			}
			const failed = []
			for (const task of columnTasks(column, tasks).inColumn) {
				if (!(await this.createTask(taskCopy(task, { target, columnId: idOf(created) })))) {
					failed.push(idOf(task))
				}
			}
			return { ok: true, column: created, failed }
		},

		/**
		 * Change several tasks at once (tasks-search-and-bulk, design D2): each
		 * task is PATCHed through updateTask, at most BULK_CONCURRENCY at a time,
		 * and every task gets its own result so the caller can report how many
		 * were updated and keep the failed ones selected.
		 *
		 * The change is a patch object applied to every task, or a function from
		 * a task id to its patch, for a change that depends on the task (adding
		 * or removing one label keeps the labels the member did not see). A
		 * function that throws, or answers no patch, fails that task only.
		 *
		 * @param {Array<string>} ids The tasks to change
		 * @param {object|function(string): (object|null|Promise<object|null>)} patchOrOp The patch, or `(taskId) => patch`
		 * @return {Promise<{updated: Array<string>, failed: Array<string>, results: Array<{id: string, ok: boolean, task: object|null}>}>}
		 *
		 * @spec openspec/changes/tasks-search-and-bulk/tasks.md#task-2.2
		 */
		async bulkUpdateTasks(ids, patchOrOp) {
			const results = new Array(ids.length)
			let next = 0
			const worker = async () => {
				while (next < ids.length) {
					const index = next++
					const id = ids[index]
					let task = null
					try {
						const patch = typeof patchOrOp === 'function' ? await patchOrOp(id) : patchOrOp
						task = patch ? await this.updateTask(id, patch) : null
					} catch (err) {
						console.error('bulkUpdateTasks error:', err)
					}
					results[index] = { id, ok: task !== null, task }
				}
			}
			await Promise.all(Array.from({ length: Math.min(BULK_CONCURRENCY, ids.length) }, worker))

			return {
				updated: results.filter((result) => result.ok).map((result) => result.id),
				failed: results.filter((result) => !result.ok).map((result) => result.id),
				results,
			}
		},
	},
})
