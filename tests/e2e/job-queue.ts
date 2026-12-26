/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Run Nextcloud's background job queue from a test.
 *
 * OpenRegister delivers a notification through a queued job. A request to
 * /cron.php (AJAX and Webcron mode) runs exactly ONE job: the one checked
 * longest ago. A job queued during the test was checked "now", so it waits
 * behind every other job in the list (about 160 on a fresh install). One call
 * per read therefore never reaches it; the queue has to be walked.
 */

import type { APIRequestContext } from '@playwright/test'

/**
 * Walk the background job queue, one job per /cron.php request.
 *
 * @param api    Any request context (cron.php needs no login).
 * @param rounds How many jobs to run. The default covers a fresh install's whole list.
 */
export async function runJobQueue(api: APIRequestContext, rounds = 200): Promise<void> {
	for (let i = 0; i < rounds; i++) {
		await api.get('/cron.php', { failOnStatusCode: false })
	}
}
