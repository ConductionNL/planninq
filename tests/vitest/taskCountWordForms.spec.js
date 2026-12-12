/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The member-removal warning, the project delete dialog and the portfolio
 * bar no longer say '1 tasks'. The two sentences take the shared
 * '{count} task' / '{count} tasks' word forms as a {tasks} fragment; the
 * portfolio bar's label reads 'Open tasks: {count}'.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const SOURCE = path.join(ROOT, 'l10n/source')
const locales = fs.readdirSync(SOURCE).filter((f) => f.endsWith('.json')).map((f) => f.replace(/\.json$/, ''))
const catalogue = (locale) => JSON.parse(fs.readFileSync(path.join(SOURCE, `${locale}.json`), 'utf8')).translations
const read = (file) => fs.readFileSync(path.join(ROOT, file), 'utf8')

const REMOVAL = '{name} has {tasks} assigned in this project'
const DELETE = 'This will permanently delete {tasks} and all their time entries. This cannot be undone.'
const OPEN = 'Open tasks: {count}'
const TASK_FORMS = '_{count} task_::_{count} tasks_'
const OLD = [
	'{name} has {count} assigned tasks in this project',
	'This will permanently delete {count} tasks and all their time entries. This cannot be undone.',
	'{count} open tasks',
]

/**
 * Renders a sentence the way the component does for English.
 *
 * @param {string} sentence the catalogue value
 * @param {number} count how many tasks
 * @return {string} the sentence with its {tasks} fragment filled in
 */
function english(sentence, count) {
	const forms = catalogue('en')[TASK_FORMS]
	const fragment = forms[count === 1 ? 0 : 1].replace('{count}', String(count))
	return sentence.replace('{tasks}', fragment).replace('{name}', 'anna')
}

describe('task counts in the member warning, delete dialog and portfolio bar', () => {
	it.each(locales)('%s carries the new sentences with their placeholders and drops the old keys', (locale) => {
		const t = catalogue(locale)
		expect(t[REMOVAL]).toContain('{tasks}')
		expect(t[REMOVAL]).toContain('{name}')
		expect(t[DELETE]).toContain('{tasks}')
		expect(t[OPEN]).toContain('{count}')
		expect(Array.isArray(t[TASK_FORMS])).toBe(true)
		for (const key of OLD) {
			expect(t[key]).toBeUndefined()
		}
	})

	it('says one task in the singular and more in the plural', () => {
		const t = catalogue('en')
		expect(english(t[REMOVAL], 1)).toBe('anna has 1 task assigned in this project')
		expect(english(t[REMOVAL], 3)).toBe('anna has 3 tasks assigned in this project')
		expect(english(t[DELETE], 1)).toBe('This will permanently delete 1 task and all their time entries. This cannot be undone.')
	})

	it('builds the fragments through n() at the call sites', () => {
		expect(read('src/components/ProjectSettingsSidebar.vue'))
			.toContain("tasks: this.n('planninq', '{count} task', '{count} tasks', count, { count })")
		expect(read('src/dialogs/ProjectDeleteDialog.vue'))
			.toContain("n('planninq', '{count} task', '{count} tasks', taskCount, { count: taskCount })")
		expect(read('src/views/Portfolio.vue')).toContain("t('planninq', 'Open tasks: {count}', { count: row.open })")
	})
})
