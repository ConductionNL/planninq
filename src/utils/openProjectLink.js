// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

/**
 * The admin side of the OpenProject link: what the settings section reads and writes.
 * The server endpoints own every rule (admin check, name taken from OpenProject, system
 * scope); these helpers only call them and shape the answers for the section.
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#requirement-an-admin-links-a-planninq-portfolio-to-an-openproject-portfolio
 */

/**
 * The endpoints under the app's base url.
 *
 * @param {string} base The app's base url.
 * @return {object} The urls.
 */
export function openProjectUrls(base) {
	return {
		status: `${base}/api/openproject/status`,
		portfolios: `${base}/api/openproject/portfolios`,
		link: (id) => `${base}/api/portfolios/${encodeURIComponent(id)}/openproject-link`,
	}
}

/**
 * Whether the section shows at all. An instance without integration_openproject
 * answers `available` false, and then nothing changes.
 *
 * @param {object|null} status The `GET /api/openproject/status` answer.
 * @return {boolean}
 */
export function sectionVisible(status) {
	return Boolean(status && status.available === true)
}

/**
 * Read the status, and the OpenProject portfolios only when the admin is connected.
 *
 * @param {object} http axios-like client.
 * @param {object} urls From openProjectUrls().
 * @return {Promise<{status: object, choices: Array}>}
 */
export async function loadOpenProject(http, urls) {
	const { data: status } = await http.get(urls.status)
	if (!sectionVisible(status) || status.connected !== true) {
		return { status, choices: [] }
	}
	const { data } = await http.get(urls.portfolios)
	const choices = (Array.isArray(data?.portfolios) ? data.portfolios : [])
		.filter((entry) => Number.isInteger(entry?.projectId))
		.map((entry) => ({ projectId: entry.projectId, label: entry.name || String(entry.projectId), type: entry.type || '' }))
	return { status, choices }
}

/**
 * What a portfolio row shows: its link when it has one, else the picker.
 *
 * @param {object} portfolio A projectPortfolio object.
 * @return {{linked: boolean, name: string, href: string, state: string, linkedBy: string}}
 */
export function linkOf(portfolio) {
	const link = portfolio?.openproject
	if (!link || typeof link !== 'object' || link.projectId === undefined || link.projectId === null) {
		return { linked: false, name: '', href: '', state: '', linkedBy: '' }
	}
	const href = typeof link.href === 'string' && /^https?:\/\//.test(link.href) ? link.href : ''
	return {
		linked: true,
		name: String(link.name || link.projectId),
		href,
		state: String(link.state || 'linked'),
		linkedBy: String(link.linkedBy || ''),
	}
}

/**
 * Link a planninq portfolio. The server stores the name from OpenProject's own list.
 *
 * @param {object} http axios-like client.
 * @param {object} urls From openProjectUrls().
 * @param {string} portfolioId The planninq portfolio.
 * @param {number} projectId The OpenProject portfolio or programme.
 * @return {Promise<object>} The stored `openproject` value.
 */
export async function linkPortfolio(http, urls, portfolioId, projectId) {
	const { data } = await http.post(urls.link(portfolioId), { projectId })
	return data?.openproject ?? null
}

/**
 * Remove the link of a planninq portfolio.
 *
 * @param {object} http axios-like client.
 * @param {object} urls From openProjectUrls().
 * @param {string} portfolioId The planninq portfolio.
 * @return {Promise<null>}
 */
export async function unlinkPortfolio(http, urls, portfolioId) {
	await http.delete(urls.link(portfolioId))
	return null
}
