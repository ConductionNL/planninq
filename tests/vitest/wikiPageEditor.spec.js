/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The wiki page editor's form: a required title, a Markdown field with a preview when the
 * Text app offers no editor, an Attach file button, notices for a refused attachment or
 * save, and Cancel and Save buttons where Save waits for a title and for a running save.
 *
 * @spec openspec/changes/projects-wiki/tasks.md#task-2.2
 */
import { describe, expect, it } from 'vitest'
import { renderScene } from './support/ssr.js'

const EDITOR = new URL('../../src/components/WikiPageEditor.vue', import.meta.url)

/**
 * Render the editor for a page.
 *
 * @param {object} page The page being edited.
 * @param {object} data The data to start from.
 * @return {Promise<{html: string, clicks: string[]}>} The HTML and what each click did.
 */
async function render(page = { id: 'w1', title: 'Crew plan', body: 'Hello **crew**' }, data = {}) {
	return renderScene(EDITOR, { props: { page }, data })
}

describe('the wiki page editor', () => {
	it('starts from the title and body of the page, with a labelled title field', async () => {
		const { html } = await render()

		expect(html).toContain('data-testid="wiki-page-title"')
		expect(html).toContain('Title')
		expect(html).toContain(':modelValue="Crew plan"')
		expect(html).toContain(':modelValue="Hello **crew**"')
	})

	it('offers a Markdown field with a rendered preview when the Text app has no editor', async () => {
		const { html } = await render()

		expect(html).toContain('data-testid="wiki-page-markdown"')
		expect(html).toContain('Preview')
		// Without a browser DOM the sanitiser is absent and renderBody escapes the markup, so the
		// preview shows the converted Markdown as text, never as live HTML.
		expect(html).toContain('data-testid="wiki-page-preview">&lt;p&gt;Hello &lt;strong&gt;crew&lt;/strong&gt;&lt;/p&gt;')
	})

	it('hides the Markdown field and its preview in text mode', async () => {
		const { html } = await render(undefined, { mode: 'text' })

		expect(html).not.toContain('data-testid="wiki-page-markdown"')
		expect(html).not.toContain('data-testid="wiki-page-preview"')
		expect(html).toContain('data-testid="wiki-page-text-editor"')
	})

	it('keeps the preview safe: a script in the body reaches it only as escaped text', async () => {
		const { html } = await render({ id: 'w1', title: 'T', body: 'Hi <script>alert(1)</script>' })

		expect(html).not.toContain('<script>alert(1)</script>')
		expect(html).toContain('&lt;script&gt;')
	})

	it('has an Attach file button that takes several files and a file input hidden from assistive technology', async () => {
		const { html } = await render()

		expect(html).toContain('data-testid="wiki-page-attach"')
		expect(html).toContain('Attach file')
		expect(html).toMatch(/type="file"[^>]*multiple/)
		expect(html).toContain('aria-hidden="true"')
	})

	it('shows a warning for an attachment that was not taken and an error for a save that failed, only when there is one', async () => {
		const quiet = (await render()).html
		const loud = (await render(undefined, { attachNotice: 'Too big', error: 'Someone else saved first' })).html

		expect(quiet).not.toContain('wiki-page-attach-notice')
		expect(quiet).not.toContain('wiki-page-error')
		expect(loud).toContain('data-testid="wiki-page-attach-notice"')
		expect(loud).toContain('Too big')
		expect(loud).toContain('data-testid="wiki-page-error"')
		expect(loud).toContain('Someone else saved first')
	})

	it('enables Save for a page with a title and disables it for a blank title, a running save or an attachment in progress', async () => {
		const disabled = async (page, data) => (await render(page, data)).html.match(/data-testid="wiki-page-save"[^>]*/)[0].includes(':disabled="true"')
		const page = { id: 'w1', title: 'Crew plan', body: '' }

		expect(await disabled(page, {})).toBe(false)
		expect(await disabled({ ...page, title: '   ' }, {})).toBe(true)
		expect(await disabled(page, { busy: true })).toBe(true)
		expect(await disabled(page, { attaching: true })).toBe(true)
	})

	it('has a Cancel button that asks to cancel', async () => {
		const { html } = await render()

		expect(html).toContain('data-testid="wiki-page-cancel"')
		expect(html).toContain('Cancel')
	})
})
