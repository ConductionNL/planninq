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
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#requirement-an-admin-links-a-planninq-portfolio-to-an-openproject-portfolio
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
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#scenario-no-integration_openproject
 */
export function sectionVisible(status) {
	return Boolean(status && status.available === true)
}

/**
 * An address that is safe to link to: http(s) only, else an empty string.
 *
 * @param {string|undefined|null} href The stored address.
 * @return {string}
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#scenario-an-admin-links-ruimte
 */
export function safeHref(href) {
	const text = String(href ?? '')
	const lower = text.toLowerCase()
	return lower.startsWith('http://') || lower.startsWith('https://') ? text : ''
}

/**
 * Read the status, and the OpenProject portfolios only when the admin is connected.
 *
 * @param {object} http axios-like client.
 * @param {object} urls From openProjectUrls().
 * @return {Promise<{status: object, choices: Array}>}
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#scenario-an-admin-links-ruimte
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
 * Whether a stored `openproject` value is a link.
 *
 * @param {object|null|undefined} link The stored value.
 * @return {boolean}
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#scenario-an-admin-links-ruimte
 */
function isLink(link) {
	return Boolean(link) && typeof link === 'object' && link.projectId !== undefined && link.projectId !== null
}

/**
 * What a portfolio row shows: its link when it has one, else the picker.
 *
 * @param {object} portfolio A projectPortfolio object.
 * @return {{linked: boolean, name: string, href: string, state: string, linkedBy: string}}
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#scenario-an-admin-links-ruimte
 */
export function linkOf(portfolio) {
	const link = portfolio?.openproject
	if (!isLink(link)) {
		return { linked: false, name: '', href: '', state: '', linkedBy: '' }
	}
	return {
		linked: true,
		name: String(link.name || link.projectId),
		href: safeHref(link.href),
		state: String(link.state || 'linked'),
		linkedBy: String(link.linkedBy || ''),
	}
}

/**
 * The writes of the section, bound to one client and one set of urls. The server
 * stores the name from OpenProject's own list; the section sends only the id.
 *
 * @param {object} http axios-like client.
 * @param {object} urls From openProjectUrls().
 * @return {{link: function(string, number): Promise<object|null>, unlink: function(string): Promise<null>}} `link(portfolioId, projectId)` answers the stored value, `unlink(portfolioId)` answers null.
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#requirement-an-admin-links-a-planninq-portfolio-to-an-openproject-portfolio
 */
export function openProjectWrites(http, urls) {
	return {
		link: async (portfolioId, projectId) => (await http.post(urls.link(portfolioId), { projectId })).data?.openproject ?? null,
		unlink: async (portfolioId) => {
			await http.delete(urls.link(portfolioId))
			return null
		},
	}
}
