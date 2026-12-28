/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * How a project row presents its status and members: the label, the chip
 * variant and the member count. Pure, so the list item and its tests share one
 * answer.
 *
 * @spec openspec/specs/project-display/spec.md
 */

/**
 * The NcChip variant of each known status; anything else is `secondary`, the
 * chip's own default.
 *
 * @type {Record<string, string>}
 */
const STATUS_VARIANTS = {
	active: 'success',
	archived: 'warning',
	completed: 'secondary',
	cancelled: 'error',
}

/**
 * The label a project's status shows as.
 *
 * The caller passes the already translated labels, so every string stays a
 * literal `t()` call the l10n audit can see.
 *
 * @param {string|null|undefined} status The project's status.
 * @param {{labels: Record<string, string>, fallback: string}} translated The translated label of each known status, and the label shown when the status is empty.
 * @return {string} The label, the raw status when it is unknown, or the fallback when empty.
 *
 * @spec openspec/specs/project-display/spec.md#requirement-project-status-label-mapping-req-pxd-001
 */
export function statusLabelOf(status, translated) {
	return translated.labels[status] || status || translated.fallback
}

/**
 * The NcChip variant a project's status shows with.
 *
 * @param {string|null|undefined} status The project's status.
 * @return {string} The chip variant.
 *
 * @spec openspec/specs/project-display/spec.md#requirement-project-status-chip-type-mapping-req-pxd-002
 */
export function statusVariantOf(status) {
	return STATUS_VARIANTS[status] || 'secondary'
}

/**
 * How many members a project lists.
 *
 * @param {{members?: unknown}} project The project.
 * @return {number} The length of its members array, or 0 when it has none.
 *
 * @spec openspec/specs/project-display/spec.md#requirement-project-member-count-display-req-pxd-004
 */
export function memberCountOf(project) {
	return Array.isArray(project?.members) ? project.members.length : 0
}
