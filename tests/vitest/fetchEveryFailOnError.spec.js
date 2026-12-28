/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * fetchEvery() with `failOnError`: a refused page throws the store's recorded
 * failure instead of reading as an empty collection.
 *
 * @spec openspec/specs/projects/spec.md
 */
import { describe, expect, it, vi } from 'vitest'
import { fetchEvery } from '../../src/utils/fetchEvery.js'

/**
 * A store whose fetchCollection refuses like the shared one: records the failure on the outcome sink and returns [].
 *
 * @param {object|null} failure - the failure to record, or null to answer rows
 * @return {object} the stub store
 */
function store(failure) {
	return {
		fetchCollection: vi.fn(async (schema, params, options) => {
			if (failure) {
				if (options?.outcome) {
					options.outcome.error = failure
				}
				return []
			}
			return [{ id: 'p1' }]
		}),
	}
}

describe('fetchEvery failOnError', () => {
	it('throws the refusal with its status and message', async () => {
		const refused = store({ status: 500, message: 'An unexpected server error occurred. Please try again.' })
		await expect(fetchEvery(refused, 'project', {}, { failOnError: true })).rejects.toMatchObject({
			status: 500,
			message: 'An unexpected server error occurred. Please try again.',
		})
	})

	it('reads a refusal as an empty collection without the option', async () => {
		const refused = store({ status: 403, message: 'nope' })
		await expect(fetchEvery(refused, 'project')).resolves.toEqual([])
		expect(refused.fetchCollection).toHaveBeenCalledWith('project', { _limit: 1000, _page: 1 })
	})

	it('returns the rows when the read succeeds', async () => {
		const ok = store(null)
		await expect(fetchEvery(ok, 'project', { status: 'active' }, { failOnError: true })).resolves.toEqual([{ id: 'p1' }])
		expect(ok.fetchCollection.mock.calls[0][2]).toEqual({ outcome: { error: null } })
	})
})
