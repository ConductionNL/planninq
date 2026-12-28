/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * How a project row shows its status and its members: the label, the chip variant
 * and the member count.
 *
 * @spec openspec/specs/project-display/spec.md
 */
import { describe, expect, it } from 'vitest'
import { memberCountOf, statusLabelOf, statusVariantOf } from '../../src/utils/projectDisplay.js'

const labels = {
	active: 'Active',
	archived: 'Archived',
	completed: 'Completed',
	cancelled: 'Cancelled',
	requested: 'Requested',
	rejected: 'Not approved',
}

describe('the status label of a project row', () => {
	// @spec openspec/specs/project-display/spec.md#scenario-active-status
	it('labels an active project Active', () => {
		expect(statusLabelOf('active', { labels, fallback: 'Active' })).toBe('Active')
	})

	// @spec openspec/specs/project-display/spec.md#scenario-archived-status
	it('labels an archived project Archived', () => {
		expect(statusLabelOf('archived', { labels, fallback: 'Active' })).toBe('Archived')
	})

	// @spec openspec/specs/project-display/spec.md#scenario-completed-status
	it('labels a completed project Completed', () => {
		expect(statusLabelOf('completed', { labels, fallback: 'Active' })).toBe('Completed')
	})

	// @spec openspec/specs/project-display/spec.md#scenario-unknown-status-falls-back-to-raw-value
	it('shows the raw status when it is not a known one', () => {
		expect(statusLabelOf('on-hold', { labels, fallback: 'Active' })).toBe('on-hold')
	})

	// @spec openspec/specs/project-display/spec.md#scenario-empty-status-falls-back-to-active
	it('labels a project without a status Active', () => {
		expect(statusLabelOf(null, { labels, fallback: 'Active' })).toBe('Active')
		expect(statusLabelOf(undefined, { labels, fallback: 'Active' })).toBe('Active')
		expect(statusLabelOf('', { labels, fallback: 'Active' })).toBe('Active')
	})

	it('uses the translated labels it is given, not the English ones', () => {
		expect(statusLabelOf('archived', { labels: { archived: 'Gearchiveerd' }, fallback: 'Actief' })).toBe('Gearchiveerd')
		expect(statusLabelOf(null, { labels: {}, fallback: 'Actief' })).toBe('Actief')
	})
})

describe('the chip variant of a project row', () => {
	// @spec openspec/specs/project-display/spec.md#scenario-active-status-is-a-success-chip
	it('shows an active project as a success chip', () => {
		expect(statusVariantOf('active')).toBe('success')
	})

	// @spec openspec/specs/project-display/spec.md#scenario-archived-status-is-a-warning-chip
	it('shows an archived project as a warning chip', () => {
		expect(statusVariantOf('archived')).toBe('warning')
	})

	// The spec says `default` for these two; NcChip has no such variant, so the row answers
	// `secondary`, the chip's own default. The spec's scenarios name this test in an exclusion line.
	it('shows a completed project as the chip default', () => {
		expect(statusVariantOf('completed')).toBe('secondary')
	})

	it('shows an unknown or empty status as the chip default', () => {
		expect(statusVariantOf('on-hold')).toBe('secondary')
		expect(statusVariantOf(null)).toBe('secondary')
	})
})

describe('the member count of a project row', () => {
	// @spec openspec/specs/project-display/spec.md#scenario-project-with-members
	it('counts the entries of the members array', () => {
		expect(memberCountOf({ members: ['a', 'b', 'c'] })).toBe(3)
	})

	// @spec openspec/specs/project-display/spec.md#scenario-project-with-no-members-array
	it('is 0 without a members array', () => {
		expect(memberCountOf({})).toBe(0)
		expect(memberCountOf({ members: null })).toBe(0)
		expect(memberCountOf({ members: 'x' })).toBe(0)
		expect(memberCountOf(null)).toBe(0)
	})
})
