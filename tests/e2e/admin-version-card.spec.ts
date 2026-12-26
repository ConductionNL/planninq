/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The version card on the General tab reports whether the configuration is
 * behind the installed version. The page's own initial state drives it
 * (`version`, `configuredVersion`, `isUpToDate` from OpenRegister's
 * GenericAdminSettings), so each test rewrites those two states in the HTML.
 *
 *   @e2e admin-user-settings::cnversioninfocard-update-available
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from './base-url.ts'

const PAGE = `${BASE_URL}/index.php/settings/admin/planninq`

/**
 * Open the admin page with the configured version and up-to-date state replaced.
 *
 * @param page - the Playwright page
 * @param configured - the configured version the page reports, or null for the installed one
 * @return the installed version the page carries
 */
async function openWith(
	page: Page,
	configured: string | null,
): Promise<string> {
	let installed = ''
	await page.route(PAGE, async (route) => {
		const response = await route.fetch()
		let html = await response.text()
		const version
			= /id="initial-state-planninq-version"[^>]*value="([^"]*)"/.exec(html)
				?? /value="([^"]*)"[^>]*id="initial-state-planninq-version"/.exec(html)
		installed = version
			? JSON.parse(Buffer.from(version[1], 'base64').toString())
			: ''
		const shown = configured ?? installed
		const encode = (value: unknown) => Buffer.from(JSON.stringify(value)).toString('base64')
		html = html
			.replace(
				/(<input[^>]*id="initial-state-planninq-configuredVersion"[^>]*value=")[^"]*(")/,
				`$1${encode(shown)}$2`,
			)
			.replace(
				/(<input[^>]*id="initial-state-planninq-isUpToDate"[^>]*value=")[^"]*(")/,
				`$1${encode(shown === installed)}$2`,
			)
		await route.fulfill({ response, body: html })
	})
	await page.goto(PAGE)
	await expect(page.getByTestId('cn-admin-settings-tabs')).toBeVisible({
		timeout: 30_000,
	})
	expect(installed).not.toBe('')
	return installed
}

test.describe('Admin version card', () => {
	test('a configuration behind the installed version shows the update indicator and the re-import action', async ({
		page,
	}) => {
		const installed = await openWith(page, '0.0.1')
		const card = page.locator('.cn-version-info')
		await expect(card).toBeVisible()
		await expect(card).toContainText(installed)
		await expect(card.getByTestId('cn-version-info-configured')).toContainText('0.0.1')
		await expect(card.getByRole('button', { name: 'Update', exact: true })).toBeEnabled()
		await expect(card.getByRole('button', { name: 'Import configuration again' })).toBeVisible()
	})

	test('a configuration at the installed version reads up to date, with no update to press', async ({
		page,
	}) => {
		const installed = await openWith(page, null)
		const card = page.locator('.cn-version-info')
		await expect(card).toBeVisible()
		await expect(card.getByTestId('cn-version-info-configured')).toContainText(installed)
		await expect(card.getByRole('button', { name: 'Update', exact: true })).toHaveCount(0)
		await expect(card.getByRole('button', { name: 'Up to date' })).toBeDisabled()
	})

	test('the card stays on the General tab', async ({ page }) => {
		await openWith(page, '0.0.1')
		await expect(page.locator('.cn-version-info')).toBeVisible()
		await page.getByRole('tab', { name: /Labels/ }).click()
		await expect(page.locator('.cn-version-info')).toHaveCount(0)
	})
})
