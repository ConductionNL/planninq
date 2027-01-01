/*!
 * The owner's Edit button on the declared report page: shown only to the
 * report's owner, and a saved report reloads the page.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-3
 */

import { afterEach, describe, expect, it, vi } from 'vitest'
import { loadSfcWithImports } from './support/sfc.js'

const COMPONENT = new URL('../../src/components/ReportOwnerActions.vue', import.meta.url)

describe('the report owner actions', async () => {
	const fetchReport = vi.fn()
	const fetchProjects = vi.fn(async () => {})
	const store = { projects: [{ id: 'p1', title: 'One' }, { '@self': { id: 'p2' }, title: 'Two' }], fetchProjects }
	const { options } = await loadSfcWithImports(COMPONENT, {
		vue: async () => ({}),
		modules: {
			'@nextcloud/auth': { getCurrentUser: () => ({ uid: 'anna' }) },
			'@nextcloud/vue': { NcButton: {} },
			'../api/reports.js': { fetchReport },
			'../store/projects.js': { useProjectsStore: () => store },
		},
	})

	afterEach(() => {
		vi.clearAllMocks()
	})

	/**
	 * A stand-in instance of the component.
	 *
	 * @param {object} report The loaded report.
	 * @return {object} The instance, with its computed values readable.
	 */
	function instance(report) {
		const vm = { report, projects: [], editing: true, $route: { params: { id: 'r1' } } }
		Object.defineProperty(vm, 'isOwner', { get: options.computed.isOwner.bind(vm) })
		return vm
	}

	it('is shown to the report owner only', () => {
		expect(instance({ owner: 'anna' }).isOwner).toBe(true)
		expect(instance({ owner: 'bob' }).isOwner).toBe(false)
		expect(instance({}).isOwner).toBe(false)
	})

	it('reads the report of the route and the viewer\'s projects', async () => {
		fetchReport.mockResolvedValue({ id: 'r1', owner: 'anna' })
		const vm = instance({})
		await options.methods.load.call(vm)

		expect(fetchReport).toHaveBeenCalledWith('r1')
		expect(vm.report.owner).toBe('anna')
		expect(vm.projects).toEqual([{ id: 'p1', title: 'One' }, { id: 'p2', title: 'Two' }])
	})

	it('leaves the button out when the report cannot be read', async () => {
		fetchReport.mockRejectedValue(new Error('403'))
		const vm = instance({ owner: 'anna' })
		await options.methods.load.call(vm)

		expect(vm.isOwner).toBe(false)
	})

	it('closes the builder and reloads the page once the report is saved', () => {
		const reload = vi.fn()
		vi.stubGlobal('window', { location: { reload } })
		const vm = instance({ owner: 'anna', title: 'Old' })
		options.methods.onSaved.call(vm, { title: 'New' })
		vi.unstubAllGlobals()

		expect(vm.editing).toBe(false)
		expect(vm.report.title).toBe('New')
		expect(reload).toHaveBeenCalledTimes(1)
	})
})
