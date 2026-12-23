/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * projects-public-share task 2.1: a read-only board opened by link, by a
 * visitor without an account.
 *
 * The share is made the way decision 1 describes it: an OpenRegister view on
 * the project's columns and tasks, and a `read` access link on that view. The
 * password and revoke cases mint through OpenRegister's API as the project's
 * owner; "the Share tab creates and switches off a link" drives the Share tab
 * (task 3.1) as the owner. The visitor's half runs in a
 * fresh browser context with an empty storage state, so no session leaks in.
 * Base URL and credentials come from the environment (tests/e2e/base-url.ts,
 * tests/e2e/portfolio-api.ts).
 *
 *   @e2e project-public-share::creating-a-link-and-opening-it-without-an-account
 *   @e2e project-public-share::a-password-protected-link
 *   @e2e project-public-share::a-revoked-link-stops-working
 *   @e2e project-public-share::a-link-made-by-a-member-shows-up-for-the-manager
 */

import type { APIRequestContext, Browser } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { BASE_URL } from './base-url.ts'
import { PLANNINQ_ROOT } from './nav.ts'
import { ADMIN_USER, adminApi, createObject, createUser, removeObjects, removeUser } from './portfolio-api.ts'

const OR = '/index.php/apps/openregister/api'
const MEMBER = `lid${Date.now().toString(36)}`

type Share = { anchor: string, linkId: number, viewId: string }

async function makeView(api: APIRequestContext, projectId: string, title: string, isPublic = false): Promise<string> {
	const view = await api.post(`${OR}/views`, {
		data: { name: title, isPublic, query: { registers: ['planninq'], schemas: ['column', 'task'], filters: { project: projectId } } },
	})
	expect(view.ok(), `view: ${view.status()}`).toBe(true)
	const viewBody = await view.json()
	const created = viewBody.view ?? viewBody
	return String(created.uuid ?? created.id)
}

async function shareBoard(api: APIRequestContext, projectId: string, title: string, password?: string, existingView?: string): Promise<Share> {
	const viewId = existingView ?? await makeView(api, projectId, title)

	const expiresAt = new Date(Date.now() + 7 * 24 * 3600 * 1000).toISOString()
	const link = await api.post(`${OR}/access-links`, {
		data: { subjectType: 'view', subjectId: viewId, capabilities: ['read'], expiresAt, label: title, ...(password ? { password } : {}) },
	})
	expect(link.status(), 'mint').toBe(201)
	const linkBody = await link.json()
	const anchor = String(linkBody.anchor ?? linkBody.link?.anchor ?? String(linkBody.url ?? '').split('/').pop())

	return { anchor, linkId: Number(linkBody.id ?? linkBody.link?.id), viewId }
}

async function visitorPage(browser: Browser) {
	const context = await browser.newContext({ baseURL: BASE_URL, storageState: { cookies: [], origins: [] } })
	return { context, page: await context.newPage() }
}

test.describe('a project board shared by link', () => {
	let api: APIRequestContext
	const made: Array<[string, string]> = []
	let projectId = ''
	let labelId = ''
	const title = `Fietspad ${Date.now()}`

	test.beforeAll(async () => {
		api = await adminApi()
		await createUser(api, MEMBER)
		projectId = await createObject(api, 'project', { title, key: `FP${Date.now() % 100000}`, managers: [ADMIN_USER], members: [MEMBER] })
		made.push(['project', projectId])
		// Task labels are references to label objects (uuid format), not free words.
		labelId = await createObject(api, 'label', { title: 'road', color: '#4376FC' })
		made.push(['label', labelId])
		const columnId = await createObject(api, 'column', { title: 'To do', project: projectId, order: 1 })
		made.push(['column', columnId])
		const taskId = await createObject(api, 'task', {
			title: 'Paint the lines',
			project: projectId,
			column: columnId,
			columnOrder: 1,
			status: 'open',
			description: 'Ask Pieter for the paint',
			labels: [labelId],
		})
		made.push(['task', taskId])
	})

	test.afterAll(async () => {
		await removeObjects(api, made)
		await removeUser(api, MEMBER)
		await api.dispose()
	})

	// @e2e project-public-share::creating-a-link-and-opening-it-without-an-account
	test('creating a link and opening it without an account', async ({ browser }) => {
		const share = await shareBoard(api, projectId, title)
		const { context, page } = await visitorPage(browser)
		try {
			const response = await page.goto(`/index.php/apps/planninq/public/${share.anchor}`)
			expect(response?.headers()['x-robots-tag']).toContain('noindex')
			await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', /noindex/)
			await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible()
			await expect(page.getByRole('region', { name: 'To do' })).toContainText('Paint the lines')
			await expect(page.locator('.planninq-public-board__label')).toHaveCount(1)
			// People and free text never leave through a link (decision 3).
			await expect(page.getByText('Ask Pieter for the paint')).toHaveCount(0)
			await expect(page.locator('form:not(.planninq-public-board__password), textarea')).toHaveCount(0)
		} finally {
			await context.close()
			await api.delete(`${OR}/access-links/${share.linkId}`, { failOnStatusCode: false })
			await api.delete(`${OR}/views/${share.viewId}`, { failOnStatusCode: false })
		}
	})

	// @e2e project-public-share::a-password-protected-link
	test('a password-protected link', async ({ browser }) => {
		const share = await shareBoard(api, projectId, title, 'fiets-2026')
		const { context, page } = await visitorPage(browser)
		try {
			await page.goto(`/index.php/apps/planninq/public/${share.anchor}`)
			await expect(page.getByText('This board is closed with a password.')).toBeVisible()
			await page.getByLabel('Password').fill('wrong')
			await page.getByRole('button', { name: 'Open board' }).click()
			await expect(page.getByRole('alert')).toContainText('That password is not right.')
			await page.getByLabel('Password').fill('fiets-2026')
			await page.getByRole('button', { name: 'Open board' }).click()
			await expect(page.getByRole('region', { name: 'To do' })).toContainText('Paint the lines')
		} finally {
			await context.close()
			await api.delete(`${OR}/access-links/${share.linkId}`, { failOnStatusCode: false })
			await api.delete(`${OR}/views/${share.viewId}`, { failOnStatusCode: false })
		}
	})

	test('the Share tab creates a link and switches it off', async ({ browser, page }) => {
		await page.goto(new URL(`projects/${projectId}`, PLANNINQ_ROOT).toString())
		await page.getByRole('button', { name: 'Project settings' }).click()
		await page.getByRole('tab', { name: 'Share' }).click()
		await page.getByRole('button', { name: 'Create link' }).click()
		const url = await page.getByLabel('Link', { exact: true }).inputValue()
		expect(url).toMatch(/\/apps\/planninq\/public\/[A-Za-z0-9]+$/)
		await expect(page.getByRole('button', { name: 'Copy link' })).toBeVisible()
		const listed = page.getByTestId('project-share-links').getByRole('listitem')
		await expect(listed).toHaveCount(1)

		const { context, page: visitor } = await visitorPage(browser)
		try {
			await visitor.goto(url)
			await expect(visitor.getByRole('region', { name: 'To do' })).toContainText('Paint the lines')
			await expect(visitor.getByText('Ask Pieter for the paint')).toHaveCount(0)

			await listed.first().getByRole('button', { name: 'Switch off' }).click()
			await expect(page.getByTestId('project-share-empty')).toBeVisible()
			await visitor.reload()
			await expect(visitor.getByRole('alert')).toContainText('This link does not work any more.')
		} finally {
			await context.close()
		}
	})

	// @e2e project-public-share::a-revoked-link-stops-working
	test('a revoked link stops working', async ({ browser }) => {
		const share = await shareBoard(api, projectId, title)
		await api.delete(`${OR}/access-links/${share.linkId}`)
		const { context, page } = await visitorPage(browser)
		try {
			await page.goto(`/index.php/apps/planninq/public/${share.anchor}`)
			await expect(page.getByRole('alert')).toContainText('This link does not work any more.')
			await expect(page.getByText('Paint the lines')).toHaveCount(0)
		} finally {
			await context.close()
			await api.delete(`${OR}/views/${share.viewId}`, { failOnStatusCode: false })
		}
	})

	// @e2e project-public-share::a-link-made-by-a-member-shows-up-for-the-manager
	test('a link made by a member shows up for the manager', async ({ page }) => {
		const memberApi = await request.newContext({
			baseURL: BASE_URL,
			// No cookies: the config's admin session would otherwise outrank the member's credentials.
			storageState: { cookies: [], origins: [] },
			httpCredentials: { username: MEMBER, password: `Planninq-e2e-${MEMBER}!`, send: 'always' },
			extraHTTPHeaders: { 'Content-Type': 'application/json', 'OCS-APIRequest': 'true', Accept: 'application/json' },
		})
		let share: Share | null = null
		// The project's view is the manager's and open to its members; the member mints a link on it.
		const viewId = await makeView(api, projectId, title, true)
		try {
			share = await shareBoard(memberApi, projectId, title, undefined, viewId)
			await page.goto(new URL(`projects/${projectId}`, PLANNINQ_ROOT).toString())
			await page.getByRole('button', { name: 'Project settings' }).click()
			await page.getByRole('tab', { name: 'Share' }).click()
			const entry = page.getByTestId(`project-share-link-${share.linkId}`)
			await expect(entry).toContainText(`Made by ${MEMBER}`)
			await expect(entry.getByRole('button', { name: 'Switch off' })).toBeEnabled()
			await entry.getByRole('button', { name: 'Switch off' }).click()
			await expect(entry).toHaveCount(0)
		} finally {
			if (share) {
				await api.delete(`${OR}/access-links/${share.linkId}`, { failOnStatusCode: false })
			}
			await api.delete(`${OR}/views/${viewId}`, { failOnStatusCode: false })
			await memberApi.dispose()
		}
	})
})
