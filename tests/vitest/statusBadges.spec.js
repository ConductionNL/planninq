/*!
 * The two small status badges: BlockedBadge (its tooltip counts the open
 * blockers) and HealthStatus (one icon and one word per status, and "No
 * report" when there is none). Their options are read with the translation
 * and icon imports stood in for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/task-dependencies/specs/kanban-board/spec.md
 * @spec openspec/changes/portfolio-status-overview/tasks.md#task-1.3
 */

import { describe, expect, it } from 'vitest'
import { loadSfcWithImports } from './support/sfc.js'

const translate = (app, text, vars = {}) => text.replace(/\{(\w+)\}/g, (match, key) => String(vars[key]))
const translatePlural = (app, one, many, count, vars = {}) => translate(app, count === 1 ? one : many, vars)

const icon = (name) => ({ name })
const icons = {
	'vue-material-design-icons/LockOutline.vue': { default: icon('LockOutline') },
	'vue-material-design-icons/AlertCircleOutline.vue': { default: icon('AlertCircleOutline') },
	'vue-material-design-icons/CheckCircleOutline.vue': { default: icon('CheckCircleOutline') },
	'vue-material-design-icons/CloseCircleOutline.vue': { default: icon('CloseCircleOutline') },
	'vue-material-design-icons/MinusCircleOutline.vue': { default: icon('MinusCircleOutline') },
	'@nextcloud/l10n': { translate, translatePlural },
}

/**
 * Read a component's options with the stand-in modules.
 *
 * @param {string} file - the file name under src/components
 * @return {Promise<object>} the component options
 */
async function load(file) {
	const { options } = await loadSfcWithImports(new URL(`../../src/components/${file}`, import.meta.url), { modules: icons })
	return options
}

describe('BlockedBadge', () => {
	it('defaults to not blocked with no open blockers', async () => {
		const { props } = await load('BlockedBadge.vue')

		expect(props.blocked.default).toBe(false)
		expect(props.openBlockerCount.default).toBe(0)
	})

	it('names one open blocker in the singular', async () => {
		const options = await load('BlockedBadge.vue')

		expect(options.computed.title.call({ openBlockerCount: 1 })).toBe('Blocked by 1 open task')
	})

	it('names several open blockers in the plural', async () => {
		const options = await load('BlockedBadge.vue')

		expect(options.computed.title.call({ openBlockerCount: 3 })).toBe('Blocked by 3 open tasks')
	})

	it('says only "Blocked" when no blocker count is known', async () => {
		const options = await load('BlockedBadge.vue')

		expect(options.computed.title.call({ openBlockerCount: 0 })).toBe('Blocked')
	})
})

describe('HealthStatus', () => {
	const t = translate

	it('picks a distinct icon for each status', async () => {
		const options = await load('HealthStatus.vue')
		const names = ['onTrack', 'atRisk', 'offTrack', ''].map((status) => options.computed.icon.call({ status }).name)

		expect(names).toEqual(['CheckCircleOutline', 'AlertCircleOutline', 'CloseCircleOutline', 'MinusCircleOutline'])
	})

	it('gives each status its word', async () => {
		const options = await load('HealthStatus.vue')
		const labels = ['onTrack', 'atRisk', 'offTrack'].map((status) => options.computed.label.call({ status, t }))

		expect(labels).toEqual(['On track', 'At risk', 'Off track'])
	})

	it('says "No report" for an empty or unknown status', async () => {
		const options = await load('HealthStatus.vue')

		expect(options.computed.label.call({ status: '', t })).toBe('No report')
		expect(options.computed.label.call({ status: 'unheard-of', t })).toBe('No report')
		expect(options.computed.icon.call({ status: 'unheard-of' }).name).toBe('MinusCircleOutline')
	})
})
