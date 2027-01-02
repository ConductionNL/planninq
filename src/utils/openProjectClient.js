// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { openProjectUrls } from './openProjectLink.js'

/**
 * The OpenProject section's client: the app's own urls over Nextcloud's axios. Kept apart from
 * openProjectLink.js so those helpers stay testable without a browser.
 *
 * @return {{http: object, urls: object}}
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#requirement-an-admin-links-a-planninq-portfolio-to-an-openproject-portfolio
 */
export function appClient() {
	return { http: axios, urls: openProjectUrls(generateUrl('/apps/planninq')) }
}
