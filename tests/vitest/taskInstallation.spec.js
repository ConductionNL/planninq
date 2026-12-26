/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The installation and its access note on the task page (board zuidwaard/PnJob 'Toegang').
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-client-tells-the-technician-how-to-get-in
 */
import { describe, expect, it } from 'vitest'
import { installationFields, installationIdOf } from '../../src/utils/taskInstallation.js'

const t = (text) => ({ Installation: 'Installatie', 'Access for the technician': 'Toegang voor de monteur' })[text] || text

describe('installationIdOf', () => {
	it('reads a plain id, an expanded object and nothing', () => {
		expect(installationIdOf({ installation: 'abc' })).toBe('abc')
		expect(installationIdOf({ installation: { id: 'def' } })).toBe('def')
		expect(installationIdOf({ installation: null })).toBe('')
		expect(installationIdOf(null)).toBe('')
	})
})

describe('installationFields (scenario: the technician reads how to get in)', () => {
	it('shows where the installation is and the client\'s access note', () => {
		expect(installationFields({
			title: 'Warmtepomp Thermoflux Aqua 6 kW',
			address: 'Schoolstraat 9',
			accessNote: ' Achterom, de sleutel ligt bij de buren op nummer 7 ',
		}, t)).toEqual([
			{ key: 'installation', label: 'Installatie', value: 'Warmtepomp Thermoflux Aqua 6 kW · Schoolstraat 9' },
			{ key: 'accessNote', label: 'Toegang voor de monteur', value: 'Achterom, de sleutel ligt bij de buren op nummer 7' },
		])
	})

	it('leaves the access row out while the client wrote none, and everything out without an installation', () => {
		expect(installationFields({ title: 'Zonnepanelen', address: '' }, t)).toEqual([
			{ key: 'installation', label: 'Installatie', value: 'Zonnepanelen' },
		])
		expect(installationFields(null, t)).toEqual([])
	})
})
