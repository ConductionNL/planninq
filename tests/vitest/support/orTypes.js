/**
 * Make an OpenRegister property readable by Ajv.
 *
 * OpenRegister knows a `file` type (task.photos is an array of files) that
 * JSON Schema does not, so Ajv refuses the whole schema. A file property
 * accepts what OpenRegister accepts on write: a data address or URL
 * (string), a Nextcloud file id (integer) or a stored file object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

const FILE_VALUE = ['string', 'integer', 'object']

/**
 * Copy a property with every `file` type swapped for the values a file accepts.
 * The register itself is never changed.
 *
 * @param {object} property An OpenRegister property (or a nested items schema).
 * @return {object} The property as Ajv can compile it.
 */
export function withFileTypes(property) {
	if (property === null || typeof property !== 'object' || Array.isArray(property)) {
		return property
	}
	const copy = { ...property }
	if (copy.type === 'file') {
		copy.type = FILE_VALUE
	} else if (Array.isArray(copy.type) && copy.type.includes('file')) {
		copy.type = [...new Set(copy.type.flatMap((type) => (type === 'file' ? FILE_VALUE : [type])))]
	}
	if (copy.items) {
		copy.items = withFileTypes(copy.items)
	}
	if (copy.properties) {
		copy.properties = Object.fromEntries(Object.entries(copy.properties).map(([name, value]) => [name, withFileTypes(value)]))
	}
	return copy
}
