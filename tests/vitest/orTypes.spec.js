/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import Ajv from 'ajv'
import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { withFileTypes } from './support/orTypes.js'

describe('withFileTypes', () => {
	it('lets Ajv compile task.photos, an array of OpenRegister files, without changing the register', () => {
		const register = JSON.parse(readFileSync(new URL('../../lib/Settings/planninq_register.json', import.meta.url), 'utf8'))
		const photos = register.components.schemas.task.properties.photos
		const validate = new Ajv({ strict: false }).compile({ type: 'object', properties: { photos: withFileTypes(photos) } })
		expect(validate({ photos: ['data:image/jpeg;base64,AAAA', 42, { id: 7 }] })).toBe(true)
		expect(validate({ photos: [true] })).toBe(false)
		expect(photos.items.type).toBe('file')
	})

	it('swaps file inside a type list and in nested properties, and leaves other types alone', () => {
		expect(withFileTypes({ type: ['file', 'null'] }).type).toEqual(['string', 'integer', 'object', 'null'])
		expect(withFileTypes({ type: 'object', properties: { scan: { type: 'file' } } }).properties.scan.type).toEqual(['string', 'integer', 'object'])
		expect(withFileTypes({ type: 'string', format: 'uuid' })).toEqual({ type: 'string', format: 'uuid' })
	})
})
