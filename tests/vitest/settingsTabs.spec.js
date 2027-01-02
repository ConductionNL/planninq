/*!
 * The admin form draws one tab's sections (admin-settings-tabs): Labels holds
 * Label management and its dialogs, Herinneringen the due-date reminders,
 * Werkdagen the working calendar, Codeforges the code forges, and every other
 * section stays on Algemeen. Without a tab it draws every section.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/tasks.md#task-2.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { parse } from '@vue/compiler-sfc'
import { readFileSync } from 'node:fs'
import { describe, expect, it, vi } from 'vitest'
import { loadSfc } from './support/sfc.js'

const SETTINGS = new URL('../../src/views/settings/Settings.vue', import.meta.url)

/**
 * The top-level elements of the form with the tab each one is drawn on.
 *
 * @return {Array<{key: string, tab: string}>} the section name or component tag, and its tab
 */
function sectionsByTab() {
	const { descriptor } = parse(readFileSync(SETTINGS, 'utf8'))
	const root = descriptor.template.ast.children.find((node) => node.type === 1)
	return root.children.filter((node) => node.type === 1).map((node) => {
		const name = node.props.find((prop) => prop.type === 7 && prop.arg?.content === 'name')
		const condition = node.props.find((prop) => prop.type === 7 && prop.name === 'if')
		const tab = condition?.exp?.content.match(/shows\('([^']+)'\)/)?.[1] ?? ''
		const key = name ? name.exp.content.match(/'planninq', '([^']+)'/)[1] : node.tag
		return { key, tab }
	})
}

describe('Settings tabs', () => {
	it('puts every section on a tab', () => {
		const sections = sectionsByTab()
		expect(sections.filter((section) => section.tab === '')).toEqual([])
	})

	it('moves the sections board PlAdmin gives their own tab', () => {
		const byKey = Object.fromEntries(sectionsByTab().map((section) => [section.key, section.tab]))
		expect(byKey['Label management']).toBe('labels')
		expect(byKey.LabelEditDialog).toBe('labels')
		expect(byKey.LabelDeleteDialog).toBe('labels')
		expect(byKey['Notification settings']).toBe('reminders')
		expect(byKey.WorkingCalendarSettings).toBe('working-days')
		expect(byKey.CodeForgeSettings).toBe('code-forges')
	})

	it('keeps every other section on Algemeen, the first two in front', () => {
		const sections = sectionsByTab()
		const general = sections.filter((section) => section.tab === 'general').map((section) => section.key)
		expect(general.slice(0, 2)).toEqual(['Default project configuration', 'Project creation'])
		expect(general).toEqual(expect.arrayContaining([
			'Status reports',
			'Cost categories',
			'WorkTypeSettings',
			'Risk scale',
			'MailIntakeSettings',
			'RetentionSettings',
			'OpenProjectLinkSettings',
			'WorkflowSettings',
			'Register setup',
			'BoardImportSettings',
			'Configuration',
		]))
		expect(general).toHaveLength(13)
	})

	it('draws a tab\'s sections on that tab, and every section without a tab', () => {
		const { options } = loadSfc(SETTINGS)
		expect(options.props.tab.default).toBe('')
		const shows = (tab, id) => options.methods.shows.call({ tab }, id)
		expect(shows('labels', 'labels')).toBe(true)
		expect(shows('labels', 'general')).toBe(false)
		expect(shows('', 'labels')).toBe(true)
		expect(shows('', 'general')).toBe(true)
	})
})

describe('Settings label loading', () => {
	/**
	 * Run the form's created hook with stub stores.
	 *
	 * @param {string} tab - the tab drawn
	 * @param {object} labels - the labels store state
	 * @return {Promise<Function>} the fetch spy
	 */
	async function created(tab, labels) {
		const fetchLabels = vi.fn()
		const labelsStore = { loading: false, labels: [], ...labels, fetchLabels }
		const { loadSfcWithImports } = await import('./support/sfc.js')
		const { options } = await loadSfcWithImports(SETTINGS, {
			modules: {
				'../../store/labels.js': { useLabelsStore: () => labelsStore },
				'../../store/modules/settings.js': { useSettingsStore: () => ({ settings: {} }) },
			},
		})
		const vm = { ...options.data(), tab, loadGroups: vi.fn(), loadColumnList: vi.fn() }
		vm.shows = (id) => options.methods.shows.call(vm, id)
		options.created.call(vm)
		return fetchLabels
	}

	it('loads the labels on the Labels tab when nobody has', async () => {
		expect(await created('labels', {})).toHaveBeenCalledOnce()
	})

	it('leaves the load to AdminRoot when it is under way or done', async () => {
		expect(await created('labels', { loading: true })).not.toHaveBeenCalled()
		expect(await created('labels', { labels: [{ id: 1 }] })).not.toHaveBeenCalled()
	})

	it('loads no labels on another tab', async () => {
		expect(await created('general', {})).not.toHaveBeenCalled()
	})
})
