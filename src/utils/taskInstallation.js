/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The id of the installation a task is done at, or '' without one.
 *
 * @param {object|null} task The task.
 * @return {string} The installation's id.
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-client-tells-the-technician-how-to-get-in
 */
export function installationIdOf(task) {
	const ref = task?.installation
	const id = typeof ref === 'object' && ref !== null ? (ref.id ?? ref['@self']?.id) : ref
	return typeof id === 'string' ? id.trim() : ''
}

/**
 * The task page's rows for its installation: where it is, and how the
 * technician gets in as the client wrote it (board zuidwaard/PnJob 'Toegang').
 * No rows without an installation; no access row while the client wrote none.
 *
 * @param {object|null} installation The installation.
 * @param {(text: string) => string} translate Planninq's translator.
 * @return {Array<{key: string, label: string, value: string}>} The rows.
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-client-tells-the-technician-how-to-get-in
 */
export function installationFields(installation, translate) {
	if (!installation) {
		return []
	}
	const where = [installation.title, installation.address]
		.filter((part) => typeof part === 'string' && part.trim() !== '')
		.join(' · ')
	const rows = [{ key: 'installation', label: translate('Installation'), value: where }]
	const access = typeof installation.accessNote === 'string' ? installation.accessNote.trim() : ''
	if (access !== '') {
		rows.push({ key: 'accessNote', label: translate('Access for the technician'), value: access })
	}
	return rows
}
