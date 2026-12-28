/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Board-column helpers: the pure derivations the board and the column
 * management screens share (boards-configurable-columns).
 *
 * A board lane is a `column` object of the project; a task sits in the lane its
 * `column` references, in `columnOrder` order. A task without a column is in
 * the backlog, not on the board.
 *
 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.1
 */

/** Gap between two neighbouring cards' `columnOrder`, so most moves write one card. */
export const ORDER_STEP = 1000

/**
 * The id of an OpenRegister object, wherever the response put it.
 *
 * @param {object} object The object.
 * @return {string|undefined}
 */
function idOf(object) {
	return object?.id ?? object?.uuid ?? object?.['@self']?.id
}

/**
 * The columns in lane order.
 *
 * @param {Array<object>} columns The project's columns.
 * @return {Array<object>}
 *
 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.1
 */
export function sortColumns(columns = []) {
	return [...(columns || [])].sort((a, b) => (Number(a?.order) || 0) - (Number(b?.order) || 0))
}

/**
 * The cards of a lane in their stored order.
 *
 * @param {Array<object>} tasks The lane's tasks.
 * @return {Array<object>}
 */
function sortCards(tasks) {
	return [...tasks].sort((a, b) => (Number(a?.columnOrder) || 0) - (Number(b?.columnOrder) || 0))
}

/**
 * Group tasks into the board's lanes.
 *
 * Every column id is a key, so an empty lane renders. A task without a column
 * is left out (it is in the backlog). A task whose column no longer exists
 * goes to the first lane, so no card drops off the board.
 *
 * @param {Array<object>} tasks   The project's tasks.
 * @param {Array<object>} columns The project's columns.
 * @return {{[columnId: string]: Array<object>}}
 *
 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.1
 */
export function groupTasksByColumn(tasks = [], columns = []) {
	const lanes = sortColumns(columns)
	const grouped = Object.fromEntries(lanes.map((column) => [idOf(column), []]))
	const laneOf = laneKeyFor(grouped, lanes.length ? idOf(lanes[0]) : null)
	for (const task of tasks || []) {
		const key = laneOf(task)
		if (key !== null) {
			grouped[key].push(task)
		}
	}
	return sortLanes(grouped)
}

/**
 * Which lane a task goes to: its own column when that lane exists, else the
 * first lane; null for a task without a column (it is in the backlog).
 *
 * @param {{[columnId: string]: Array<object>}} grouped The lanes by column id.
 * @param {string|null} first The first lane's column id.
 * @return {function(object): (string|null)}
 */
function laneKeyFor(grouped, first) {
	return (task) => {
		if (!task || !task.column) {
			return null
		}
		return Object.hasOwn(grouped, task.column) ? task.column : first
	}
}

/**
 * Every lane's cards in their order.
 *
 * @param {{[columnId: string]: Array<object>}} grouped The lanes by column id.
 * @return {{[columnId: string]: Array<object>}}
 */
function sortLanes(grouped) {
	for (const key of Object.keys(grouped)) {
		grouped[key] = sortCards(grouped[key])
	}
	return grouped
}

/**
 * The status a card gets when it lands in this column, or undefined to keep its own.
 *
 * @param {object} column The target column.
 * @return {string|undefined}
 *
 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.2
 */
export function mappedStatus(column) {
	if (column?.status) {
		return column.status
	}
	return column?.type === 'done' ? 'done' : undefined
}

/**
 * The `columnOrder` for a card put at the bottom of a list, or just before `beforeTask`.
 *
 * @param {Array<object>} laneTasks    The list's cards, without the moved card.
 * @param {object|null}   [beforeTask] The card to land in front of.
 * @return {number}
 *
 * @spec openspec/changes/backlog-list/tasks.md#task-2.1
 */
export function orderFor(laneTasks = [], beforeTask = null) {
	const lane = sortCards(laneTasks || [])
	const index = beforeTask ? lane.findIndex((task) => idOf(task) === idOf(beforeTask)) : -1
	if (index === -1) {
		return bottomOrder(lane)
	}
	const after = orderOf(lane[index])
	const before = index > 0 ? orderOf(lane[index - 1]) : after - ORDER_STEP
	return Math.floor((before + after) / 2)
}

/**
 * A card's `columnOrder` as a number, 0 when it has none.
 *
 * @param {object} task The card.
 * @return {number}
 */
function orderOf(task) {
	return Number(task.columnOrder) || 0
}

/**
 * The `columnOrder` below the last card of a sorted list.
 *
 * @param {Array<object>} lane The list's cards, in order.
 * @return {number}
 */
function bottomOrder(lane) {
	const last = lane.length ? orderOf(lane[lane.length - 1]) : 0
	return last + ORDER_STEP
}

/**
 * The PATCH that moves a card into a lane: at the bottom, or just before `beforeTask`.
 *
 * @param {object}        column       The target column.
 * @param {Array<object>} laneTasks    The target lane's cards, in order, without the moved card.
 * @param {object|null}   [beforeTask] The card to drop in front of.
 * @return {{column: string, columnOrder: number, status?: string}}
 *
 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.2
 */
export function buildMovePatch(column, laneTasks = [], beforeTask = null) {
	const patch = { column: idOf(column), columnOrder: orderFor(laneTasks, beforeTask) }
	const status = mappedStatus(column)
	if (status) {
		patch.status = status
	}
	return patch
}

/**
 * The `columnOrder` writes that move one card a step up (-1) or down (+1).
 *
 * One write when an integer fits between the new neighbours, otherwise the
 * whole lane renumbered in steps of ORDER_STEP. No write at the lane's edge.
 *
 * @param {Array<object>} laneTasks The lane's cards.
 * @param {object}        task      The card to move.
 * @param {number}        direction -1 for up, +1 for down.
 * @return {Array<{id: string, columnOrder: number}>}
 *
 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.4
 */
export function orderPatchesForStep(laneTasks, task, direction) {
	const lane = sortCards(laneTasks || [])
	const from = lane.findIndex((card) => idOf(card) === idOf(task))
	const to = from + direction
	if (from === -1 || to < 0 || to >= lane.length) {
		return []
	}
	const rest = lane.filter((_, i) => i !== from)
	const order = orderBetween(rest, to)
	if (order !== null) {
		return [{ id: idOf(task), columnOrder: order }]
	}
	rest.splice(to, 0, task)
	return rest.map((card, i) => ({ id: idOf(card), columnOrder: (i + 1) * ORDER_STEP }))
}

/**
 * The `columnOrder` for a card dropped into a slot, or null when no integer fits.
 *
 * @param {Array<object>} rest The lane's cards without the moved card, in order.
 * @param {number}        slot The index the card moves to.
 * @return {number|null}
 */
function orderBetween(rest, slot) {
	// Neighbours around the new slot, in the lane without the moved card.
	const above = slot > 0 ? Number(rest[slot - 1].columnOrder) || 0 : null
	const below = slot < rest.length ? Number(rest[slot].columnOrder) || 0 : null
	if (above === null) {
		return below - ORDER_STEP
	}
	if (below === null) {
		return above + ORDER_STEP
	}
	return below - above > 1 ? Math.floor((above + below) / 2) : null
}

/**
 * The lane header's count, against the WIP limit when there is one.
 *
 * @param {number}      count The cards in the lane.
 * @param {number|null} limit The lane's WIP limit; null or 0 means none.
 * @return {{text: string, over: boolean}}
 *
 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.3
 */
export function wipState(count, limit) {
	const max = Number(limit)
	if (!max || max < 1) {
		return { text: String(count), over: false }
	}
	return { text: `${count} / ${max}`, over: count > max }
}

/**
 * Whether a column may be removed: never the last done column.
 *
 * @param {Array<object>} columns The project's columns.
 * @param {object}        column  The column to remove.
 * @return {boolean}
 *
 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-4.2
 */
export function canRemoveColumn(columns, column) {
	if (column?.type !== 'done') {
		return true
	}
	return (columns || []).some((other) => other?.type === 'done' && idOf(other) !== idOf(column))
}

/**
 * The lane ids in their order after moving one lane a place left (-1) or
 * right (+1), or an empty list at the board's edge.
 *
 * @param {Array<object>} columns   The project's columns.
 * @param {object}        column    The column to move.
 * @param {number}        direction -1 for left, +1 for right.
 * @return {Array<string>}
 *
 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-4.1
 */
export function columnOrderAfterMove(columns, column, direction) {
	const lanes = sortColumns(columns)
	const from = lanes.findIndex((lane) => idOf(lane) === idOf(column))
	const to = from + direction
	if (from === -1 || to < 0 || to >= lanes.length) {
		return []
	}
	const moved = [...lanes]
	moved.splice(to, 0, moved.splice(from, 1)[0])
	return moved.map((lane) => idOf(lane))
}

/**
 * The column object the edit dialog writes, from its form fields.
 *
 * An empty or non-positive WIP limit means no limit (null). An empty status
 * keeps the card's own status (null). A done column always maps to `done`.
 *
 * @param {object} draft The form fields: title, wipLimit, color, status, done.
 * @return {{title: string, wipLimit: number|null, color?: string, status: string|null, type: string}}
 *
 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-4.1
 */
export function columnPayload(draft = {}) {
	const limit = Number.parseInt(draft.wipLimit, 10)
	const payload = {
		title: String(draft.title ?? '').trim(),
		wipLimit: Number.isInteger(limit) && limit > 0 ? limit : null,
		status: draft.done ? 'done' : (draft.status || null),
		type: draft.done ? 'done' : 'active',
	}
	if (draft.color) {
		payload.color = String(draft.color).toUpperCase()
	}
	return payload
}

/**
 * The board as a list: one row per card on the board, in lane order and then
 * card order, each with its column. A column-less task is in the backlog and
 * not listed, exactly as it is not on the board.
 *
 * @param {Array<object>} tasks   The tasks the board shows (after its filters).
 * @param {Array<object>} columns The project's columns.
 * @return {Array<{task: object, column: object}>}
 *
 * @spec openspec/changes/boards-list-toggle/tasks.md#task-1.1
 */
export function boardListRows(tasks = [], columns = []) {
	const lanes = sortColumns(columns)
	const grouped = groupTasksByColumn(tasks, lanes)
	return lanes.flatMap((column) => (grouped[idOf(column)] || []).map((task) => ({ task, column })))
}

/** Rank of each priority, lowest first, for sorting the list view. */
const PRIORITY_RANK = { low: 0, normal: 1, high: 2, urgent: 3 }

/** Rank of each task status, in lifecycle order, for sorting the list view. */
const STATUS_RANK = { open: 0, in_progress: 1, blocked: 2, done: 3, cancelled: 4 }

/**
 * How each list-view column reads its sort value from a row. Every reader
 * returns null for an empty value, so it sorts last in either direction.
 */
const LIST_SORT_READERS = {
	title: (row) => (row.task?.title ? String(row.task.title) : null),
	column: (row) => row.lane ?? null,
	assignee: (row, names) => {
		const id = row.task?.assignedTo
		return id ? String(names[id] || id) : null
	},
	dueDate: (row) => (row.task?.dueDate ? String(row.task.dueDate) : null),
	status: (row) => STATUS_RANK[row.task?.status || 'open'] ?? null,
	priority: (row) => PRIORITY_RANK[row.task?.priority || 'normal'] ?? null,
}

/**
 * The value a list-view row sorts on for one column; an empty value is null,
 * so it sorts last in either direction.
 *
 * @param {{task: object, column: object}} row The row.
 * @param {{key: string, names: object}} sort The column (title, column, assignee, dueDate, status or priority) and user id to display name, for the assignee.
 * @return {string|number|null}
 */
function listSortValue(row, { key, names }) {
	const read = Object.hasOwn(LIST_SORT_READERS, key) ? LIST_SORT_READERS[key] : null
	return read ? read(row, names) : null
}

/**
 * Each lane's position in board order, by column id, in the order the rows
 * first name it.
 *
 * @param {Array<{column: object}>} rows The rows in board order.
 * @return {Map<string, number>}
 */
function laneOrder(rows) {
	const laneIndex = new Map()
	rows.forEach((row) => {
		const id = idOf(row.column)
		if (!laneIndex.has(id)) {
			laneIndex.set(id, laneIndex.size)
		}
	})
	return laneIndex
}

/**
 * Two non-empty sort values compared: numbers by difference, text by locale,
 * case-insensitive and with numbers in natural order.
 *
 * @param {string|number} a The first value.
 * @param {string|number} b The second value.
 * @return {number}
 */
function compareSortValues(a, b) {
	return typeof a === 'number'
		? a - b
		: a.localeCompare(b, undefined, { sensitivity: 'base', numeric: true })
}

/**
 * The comparator for decorated list rows: empty values last either way,
 * equal rows in board order.
 *
 * @param {number} factor 1 for ascending, -1 for descending.
 * @return {function(object, object): number}
 */
function decoratedRowOrder(factor) {
	return (a, b) => {
		if (a.value === null || b.value === null) {
			return (a.value === null) - (b.value === null) || a.index - b.index
		}
		return compareSortValues(a.value, b.value) * factor || a.index - b.index
	}
}

/**
 * The list view's rows sorted on one column, ascending or descending. Rows
 * with an empty value go last either way; equal rows keep their board order
 * (lane, then card). Without a known key the board order is returned as is.
 *
 * @param {Array<{task: object, column: object}>} rows The rows in board order.
 * @param {{key: string, dir: string, names: object}} sort The column, `asc` or `desc`, and user id to display name for the assignee column.
 * @return {Array<{task: object, column: object}>}
 *
 * @spec openspec/specs/kanban-board/spec.md
 */
export function sortBoardListRows(rows = [], sort = {}) {
	const reading = sortReading(sort)
	if (reading === null) {
		return rows
	}
	const laneIndex = laneOrder(rows)
	const decorated = rows.map((row, index) => {
		const ranked = { ...row, lane: laneIndex.get(idOf(row.column)) }
		return { row, index, value: listSortValue(ranked, reading) }
	})
	decorated.sort(decoratedRowOrder(reading.factor))
	return decorated.map((entry) => entry.row)
}

/**
 * What a list sort reads: its known column key, the display names for the
 * assignee and the direction as a factor; null when the column is unknown.
 *
 * @param {{key: string, dir: string, names: object}|null} sort The requested sort.
 * @return {{key: string, names: object, factor: number}|null}
 */
function sortReading(sort) {
	if (!Object.hasOwn(LIST_SORT_READERS, String(sort?.key))) {
		return null
	}
	return { key: sort.key, names: sort.names || {}, factor: sort.dir === 'desc' ? -1 : 1 }
}
