/*!
 * The screen a person sees when OpenRegister is not installed: App.vue's
 * dependency-missing slot, read without mounting it, and the manifest
 * dependency that triggers it. Only the Nextcloud router is stood in for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { loadSfcWithImports } from './support/sfc.js'

const app = await loadSfcWithImports(new URL('../../src/App.vue', import.meta.url), {
	modules: {
		'@nextcloud/router': {
			generateUrl: (path) => '/index.php' + path,
			imagePath: (name, file) => `/apps/${name}/img/${file}`,
		},
	},
})
const manifest = JSON.parse(readFileSync(new URL('../../src/manifest.json', import.meta.url), 'utf8'))

describe('the OpenRegister gate (scenario: OpenRegister not installed)', () => {
	it('asks the shell to check for OpenRegister before anything renders', () => {
		expect(manifest.dependencies).toEqual(['openregister'])
	})

	it('fills the dependency-missing screen with one centred empty state, no navigation', () => {
		expect(app.template).toMatch(/<template #dependency-missing>\s*<NcAppContent class="open-register-missing">\s*<NcEmptyContent/)
		expect(app.template).toContain("t('planninq', 'OpenRegister is required')")
		expect(app.template).toContain('This app needs OpenRegister to store and manage data.')
		expect(app.template).not.toMatch(/dependency-missing>[\s\S]*<CnAppNav/)
	})

	it('offers the install button to administrators only, pointing at the app store entry', () => {
		expect(app.template).toMatch(/<NcButton\s+v-if="isAdmin"\s+variant="primary"\s+:href="appStoreUrl">/)
		expect(app.template).toContain("t('planninq', 'Install OpenRegister')")
		expect(app.options.computed.appStoreUrl.call({})).toBe('/index.php/settings/apps/integration/openregister')
	})
})
