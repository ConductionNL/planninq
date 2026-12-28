/*!
 * A person's default project view (admin-user-settings, User Settings
 * Dialog): a project opened without a view in its link opens in it, a link
 * that names a view still opens that view, and switching back to the default
 * drops `view` from the link.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/admin-user-settings/spec.md#requirement-user-settings-dialog-mvp
 */

import { describe, expect, it } from 'vitest'
import { defaultPageView, PAGE_VIEWS, pageView, pageViewQuery } from '../../src/utils/boardView.js'

describe('defaultPageView', () => {
	it('keeps a known view and reads anything else as the board', () => {
		expect(defaultPageView('list')).toBe('list')
		expect(defaultPageView('week')).toBe('week')
		expect(defaultPageView('kanban')).toBe('board')
		expect(defaultPageView(undefined)).toBe('board')
		expect(defaultPageView('')).toBe('board')
	})
})

describe('pageView with a default view', () => {
	it('opens a link without a view in the default view', () => {
		expect(pageView({}, 'list')).toBe('list')
		expect(pageView({ view: 'nonsense' }, 'week')).toBe('week')
	})

	it('still opens the view a link names', () => {
		expect(pageView({ view: 'board' }, 'list')).toBe('board')
		expect(pageView({ view: 'week' }, 'list')).toBe('week')
	})
})

describe('pageViewQuery with a default view', () => {
	it('names the board in the link when the board is not the default', () => {
		expect(pageViewQuery({ view: 'list', label: 'bug' }, { view: 'board', fallback: 'list' })).toEqual({ label: 'bug', view: 'board' })
	})

	it('drops the view when switching to the default', () => {
		expect(pageViewQuery({ view: 'board' }, { view: 'list', fallback: 'list' })).toEqual({})
	})

	it('reads back what it writes for every default', () => {
		for (const fallback of PAGE_VIEWS) {
			for (const view of PAGE_VIEWS) {
				expect(pageView(pageViewQuery({ due: 'overdue' }, { view, fallback }), fallback)).toBe(view)
			}
		}
	})
})
