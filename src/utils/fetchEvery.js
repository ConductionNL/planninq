/**
 * Reading a whole OpenRegister collection, page by page.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/projects/spec.md
 */

/**
 * Largest page OpenRegister will return. Asking for more is silently capped.
 *
 * The underscore prefix is required: OpenRegister reads an unprefixed `limit`
 * as a property filter, which matches nothing and returns an empty collection.
 */
const MAX_PAGE = 1000

/**
 * Read an ENTIRE collection, following pages until it is exhausted.
 *
 * OpenRegister pages at 20 by default and caps a page at 1000, and this store
 * reads whole collections for three purposes that are all wrong when truncated:
 * rendering a board, COUNTING, and cascade-DELETING. A 21-task project rendered
 * 20 tasks and reported "20" as its total; worse, deleting it removed one page
 * of tasks and left the rest as orphans, while every call reported success.
 *
 * Raising the page size alone does not fix it — the largest project on our own
 * instance holds 2,015 tasks, so a single `_limit=1000` read still silently
 * dropped half of it. Only following `_page` to exhaustion is correct.
 *
 * A refused page reads as an empty one by default: the shared store's
 * fetchCollection records the failure on `errors[schema]` and returns [].
 * Pass `{ failOnError: true }` to throw it instead, so a caller with an error
 * state (the projects list's "Could not load projects") can show it rather
 * than the empty state.
 *
 * @param {object} objectStore the shared OpenRegister object store
 * @param {string} schema      schema slug to read
 * @param {object} filters     property filters (no control params)
 * @param {{failOnError?: boolean}} options `failOnError` throws a refused page as an Error carrying `status`
 * @return {Promise<Array>} every row in the collection
 *
 * @spec openspec/specs/projects/spec.md
 */
export async function fetchEvery(objectStore, schema, filters = {}, options = {}) {
	const collected = { out: [], seen: new Set() }
	for (let page = 1; ; page++) {
		const batch = await readPage(objectStore, schema, { ...filters, _limit: MAX_PAGE, _page: page }, options.failOnError === true)
		const rows = Array.isArray(batch) ? batch : []

		// Keep only rows we have not already collected. This is also the
		// termination guard: a server that ignored `_page` would hand back the
		// same full batch forever, and a `rows.length < MAX_PAGE` check alone
		// would loop until the tab died. Zero NEW rows means there is no more
		// collection to read, whatever the server thinks it is doing.
		const added = collectNew(rows, collected)
		if (added === 0 || rows.length < MAX_PAGE) {
			break
		}
	}
	return collected.out
}

/**
 * One page of a collection; with `failOnError` a refused read throws.
 *
 * @param {object}  objectStore the shared OpenRegister object store
 * @param {string}  schema      schema slug to read
 * @param {object}  params      filters and page parameters
 * @param {boolean} failOnError throw the store's recorded failure instead of returning []
 * @return {Promise<Array|object>} the page as fetchCollection returned it
 *
 * @spec openspec/specs/projects/spec.md
 */
async function readPage(objectStore, schema, params, failOnError) {
	if (!failOnError) {
		return objectStore.fetchCollection(schema, params)
	}
	const outcome = { error: null }
	const batch = await objectStore.fetchCollection(schema, params, { outcome })
	if (outcome.error) {
		const failure = new Error(outcome.error.message || 'fetch-error')
		failure.status = outcome.error.status
		throw failure
	}
	return batch
}

/**
 * The key a row is deduplicated by, or undefined when it has none.
 *
 * @param {object} row a collection row
 * @return {string|number|undefined} the row's id, uuid or @self id
 */
function rowKey(row) {
	return row?.id ?? row?.uuid ?? row?.['@self']?.id
}

/**
 * Append the rows not collected yet; a row without a key is always appended.
 *
 * @param {Array}                   rows      one page of rows
 * @param {{out: Array, seen: Set}} collected the rows so far and their keys
 * @return {number} how many rows were appended
 */
function collectNew(rows, collected) {
	let added = 0
	for (const row of rows) {
		const key = rowKey(row)
		if (key !== undefined && collected.seen.has(key)) {
			continue
		}
		if (key !== undefined) {
			collected.seen.add(key)
		}
		collected.out.push(row)
		added++
	}
	return added
}
