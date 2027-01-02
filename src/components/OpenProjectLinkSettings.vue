<!-- SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl> -->
<!-- SPDX-License-Identifier: EUPL-1.2 -->
<template>
	<!-- OpenProject link (openproject-portfoliq-link task 3.1): link each portfolio to an OpenProject portfolio -->
	<CnSettingsSection
		v-if="visible"
		:name="t('planninq', 'OpenProject')"
		:description="t('planninq', 'Link each portfolio to a portfolio or programme in OpenProject, so its projects can be steered there.')"
		data-testid="openproject-settings">
		<p v-if="!connected" class="openproject-settings__note" data-testid="openproject-not-connected">
			{{ t('planninq', 'Connect your OpenProject account in the OpenProject integration first.') }}
		</p>
		<ul class="openproject-settings__rows">
			<li
				v-for="row in rows"
				:key="row.id"
				class="openproject-settings__row"
				:data-testid="`openproject-row-${row.id}`">
				<span class="openproject-settings__title">{{ row.title }}</span>
				<template v-if="row.link.linked">
					<a
						v-if="row.link.href"
						:href="row.link.href"
						target="_blank"
						rel="noopener noreferrer"
						:data-testid="`openproject-open-${row.id}`">
						{{ t('planninq', 'Open in OpenProject') }}: {{ row.link.name }}
					</a>
					<span v-else>{{ row.link.name }}</span>
					<NcButton
						:disabled="busy === row.id"
						:data-testid="`openproject-unlink-${row.id}`"
						@click="unlink(row.id)">
						{{ t('planninq', 'Remove link') }}
					</NcButton>
					<p v-if="row.link.state === 'reconnect'" class="openproject-settings__state" role="status">
						{{ t('planninq', 'Reconnect needed: {name} must connect their OpenProject account again.', { name: row.link.linkedBy }) }}
					</p>
					<p v-else-if="row.link.state === 'gone'" class="openproject-settings__state" role="status">
						{{ t('planninq', 'The linked OpenProject portfolio no longer exists.') }}
					</p>
				</template>
				<template v-else-if="connected">
					<NcSelect
						v-model="picked[row.id]"
						:options="choices"
						:inputLabel="t('planninq', 'Link to an OpenProject portfolio')"
						label="label"
						:data-testid="`openproject-pick-${row.id}`" />
					<NcButton
						variant="primary"
						:disabled="!picked[row.id] || busy === row.id"
						:data-testid="`openproject-link-${row.id}`"
						@click="link(row.id)">
						{{ t('planninq', 'Link') }}
					</NcButton>
				</template>
			</li>
		</ul>
		<p
			v-if="failed"
			class="openproject-settings__message openproject-settings__message--error"
			role="status"
			data-testid="openproject-message">
			{{ t('planninq', 'Could not save the link. Please try again.') }}
		</p>
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcSelect } from '@nextcloud/vue'
import { useProjectsStore } from '../store/projects.js'
import { linkOf, linkPortfolio, loadOpenProject, openProjectUrls, sectionVisible, unlinkPortfolio } from '../utils/openProjectLink.js'

/**
 * OpenProjectLinkSettings: the admin section that links each planninq portfolio to a
 * portfolio or programme in OpenProject. Hidden entirely when integration_openproject
 * is not installed.
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#requirement-an-admin-links-a-planninq-portfolio-to-an-openproject-portfolio
 */
export default {
	name: 'OpenProjectLinkSettings',

	components: {
		CnSettingsSection,
		NcButton,
		NcSelect,
	},

	data() {
		return {
			status: null,
			choices: [],
			portfolios: [],
			picked: {},
			busy: '',
			failed: false,
		}
	},

	computed: {
		/**
		 * @return {boolean} Whether integration_openproject is there.
		 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#scenario-no-integration_openproject
		 */
		visible() {
			return sectionVisible(this.status)
		},

		/**
		 * @return {boolean} Whether the admin connected their OpenProject account.
		 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#scenario-an-admin-links-ruimte
		 */
		connected() {
			return this.status?.connected === true
		},

		/**
		 * @return {Array<{id: string, title: string, link: object}>} One row per portfolio.
		 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#scenario-an-admin-links-ruimte
		 */
		rows() {
			return this.portfolios
				.map((portfolio) => ({ id: String(portfolio.id ?? portfolio.uuid ?? ''), title: portfolio.title || '', link: linkOf(portfolio) }))
				.filter((row) => row.id !== '')
		},
	},

	/**
	 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#requirement-an-admin-links-a-planninq-portfolio-to-an-openproject-portfolio
	 */
	async created() {
		await this.load()
	},

	methods: {
		t,

		/**
		 * @return {object} The endpoints.
		 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#requirement-an-admin-links-a-planninq-portfolio-to-an-openproject-portfolio
		 */
		urls() {
			return openProjectUrls(generateUrl('/apps/planninq'))
		},

		/**
		 * Read the status, the OpenProject choices and the planninq portfolios.
		 *
		 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#requirement-an-admin-links-a-planninq-portfolio-to-an-openproject-portfolio
		 */
		async load() {
			try {
				const { status, choices } = await loadOpenProject(axios, this.urls())
				this.status = status
				this.choices = choices
				if (sectionVisible(status)) {
					this.portfolios = await useProjectsStore().fetchPortfolios()
				}
			} catch {
				this.status = null
			}
		},

		/**
		 * @param {string} id The planninq portfolio.
		 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#scenario-an-admin-links-ruimte
		 */
		async link(id) {
			const choice = this.picked[id]
			if (!choice) {
				return
			}
			await this.write(id, () => linkPortfolio(axios, this.urls(), id, choice.projectId))
		},

		/**
		 * @param {string} id The planninq portfolio.
		 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#requirement-an-admin-links-a-planninq-portfolio-to-an-openproject-portfolio
		 */
		async unlink(id) {
			await this.write(id, () => unlinkPortfolio(axios, this.urls(), id))
		},

		/**
		 * Run one write and put the stored value on the row.
		 *
		 * @param {string} id The planninq portfolio.
		 * @param {function(): Promise<object|null>} call The write, answering the stored `openproject` value.
		 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md#requirement-an-admin-links-a-planninq-portfolio-to-an-openproject-portfolio
		 */
		async write(id, call) {
			this.busy = id
			this.failed = false
			try {
				const stored = await call()
				this.portfolios = this.portfolios.map((portfolio) => (String(portfolio.id ?? portfolio.uuid) === id ? { ...portfolio, openproject: stored } : portfolio))
			} catch {
				this.failed = true
			} finally {
				this.busy = ''
			}
		},
	},
}
</script>

<style scoped>
.openproject-settings__rows {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin-bottom: 12px;
}

.openproject-settings__row {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
}

.openproject-settings__title {
	min-width: 160px;
	font-weight: bold;
}

.openproject-settings__state,
.openproject-settings__note {
	width: 100%;
	color: var(--color-text-maxcontrast);
}

.openproject-settings__message--error {
	color: var(--color-error-text);
}
</style>
