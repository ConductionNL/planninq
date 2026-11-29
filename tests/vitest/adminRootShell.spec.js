/**
 * The admin settings page renders inside the shared CnAdminSettingsShell
 * (adopt-cnapproot-manifest-shell, task 3.1), in the tabs board PlBeheer
 * draws (admin-settings-tabs).
 *
 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-3
 * @spec openspec/changes/admin-settings-tabs/tasks.md#task-2.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */
import { parse } from '@vue/compiler-sfc'
import { readFileSync } from 'node:fs'
import { describe, expect, it, vi } from 'vitest'
import { loadSfcWithImports } from './support/sfc.js'

const ADMIN_ROOT = new URL('../../src/views/settings/AdminRoot.vue', import.meta.url)
const SHELL = { name: 'CnAdminSettingsShell' }
const SETTINGS = { name: 'Settings' }
const TAB_IDS = ['general', 'labels', 'reminders', 'working-days', 'code-forges']

/**
 * A labels store stub.
 *
 * @param {Array} labels - the labels it holds
 * @return {object} the store and its fetch spy
 */
function labelsStore(labels = []) {
	const store = { labels, loading: false, fetchLabels: vi.fn(async () => undefined) }
	return { store, useLabelsStore: () => store }
}

/**
 * Load AdminRoot with its imports stubbed.
 *
 * @param {object} stubs - initializeStores and useLabelsStore
 * @return {Promise<object>} the component options
 */
async function load({ initializeStores = vi.fn(async () => undefined), useLabelsStore = labelsStore().useLabelsStore } = {}) {
	const { options } = await loadSfcWithImports(ADMIN_ROOT, {
		modules: {
			'@conduction/nextcloud-vue': { CnAdminSettingsShell: SHELL },
			'./Settings.vue': { default: SETTINGS },
			'../../store/labels.js': { useLabelsStore },
			'../../store/store.js': { initializeStores },
		},
	})
	return options
}

/**
 * A component instance stand-in for computed getters.
 *
 * @return {object} `this` with t()
 */
function vmWithT() {
	return { t: (_app, text) => text }
}

/**
 * The root element of the component's template.
 *
 * @return {object} the template AST node
 */
function rootElement() {
	const { descriptor } = parse(readFileSync(ADMIN_ROOT, 'utf8'))
	const elements = descriptor.template.ast.children.filter((node) => node.type === 1)
	expect(elements).toHaveLength(1)
	return elements[0]
}

/**
 * The static attributes and directives of a template element, by name.
 *
 * @param {object} node - the element
 * @return {object} name to value (an expression's source for a directive)
 */
function attributesOf(node) {
	return Object.fromEntries(node.props.map((prop) => (prop.type === 6
		? [prop.name, prop.value?.content]
		: [`v-${prop.name}`, prop.exp?.content])))
}

describe('AdminRoot', () => {
	it('uses the library shell and planninq\'s own Settings form', async () => {
		const options = await load()

		expect(options.name).toBe('AdminRoot')
		expect(options.components).toEqual({ CnAdminSettingsShell: SHELL, Settings: SETTINGS })
	})

	it('renders the shell in the board look with underline, lazily mounted tabs, the open one in the fragment', () => {
		const root = rootElement()
		expect(root.tag).toBe('CnAdminSettingsShell')
		expect(attributesOf(root)).toEqual({
			appId: 'planninq',
			appName: 'Planninq',
			look: 'board',
			'v-bind': 'tabs',
			tabsVariant: 'underline',
			tabInFragment: undefined,
			lazyTabs: undefined,
		})
	})

	it('puts one Settings form per tab in that tab\'s slot, once the stores are ready', async () => {
		const root = rootElement()
		const slots = root.children.filter((node) => node.type === 1)
		expect(slots.map((node) => node.tag)).toEqual(['template'])
		expect(attributesOf(slots[0])).toMatchObject({ 'v-for': 'panel in panels' })
		const slotDirective = slots[0].props.find((prop) => prop.type === 7 && prop.name === 'slot')
		expect(slotDirective.arg.content).toBe('panel.slot')
		const forms = slots[0].children.filter((node) => node.type === 1)
		expect(forms.map((node) => node.tag)).toEqual(['Settings'])
		expect(attributesOf(forms[0])).toEqual({ 'v-if': 'storesReady', 'v-bind': 'panel.tab' })

		const options = await load()
		expect(options.computed.panels.call(vmWithT())).toEqual(TAB_IDS.map((tab) => ({ tab, slot: `tab-${tab}` })))
	})

	it('draws the strip of board PlBeheer in its order', async () => {
		const options = await load()
		const tabs = options.computed.tabs.call(vmWithT())
		expect(tabs.map((tab) => tab.id)).toEqual(TAB_IDS)
		expect(tabs.map((tab) => tab.label)).toEqual(['General', 'Labels', 'Reminders', 'Working days', 'Code forges'])
		expect(tabs[1].count).toBeUndefined()
	})

	it('counts the labels on the Labels tab once they are loaded', async () => {
		const { useLabelsStore } = labelsStore([{ id: 1 }, { id: 2 }, { id: 3 }])
		const options = await load({ useLabelsStore })
		const tabs = options.computed.tabs.call(vmWithT())
		expect(tabs.find((tab) => tab.id === 'labels').count).toBe(3)
		expect(tabs.filter((tab) => tab.count !== undefined)).toHaveLength(1)
	})

	it('shows the form only after the stores are initialised, then loads the labels', async () => {
		let release
		const initializeStores = vi.fn(() => new Promise((resolve) => {
			release = resolve
		}))
		const { store, useLabelsStore } = labelsStore()
		const options = await load({ initializeStores, useLabelsStore })
		const vm = options.data()
		expect(vm.storesReady).toBe(false)

		const created = options.created.call(vm)
		expect(initializeStores).toHaveBeenCalledOnce()
		expect(vm.storesReady).toBe(false)
		expect(store.fetchLabels).not.toHaveBeenCalled()

		release()
		await created
		expect(vm.storesReady).toBe(true)
		expect(store.fetchLabels).toHaveBeenCalledOnce()
	})
})
