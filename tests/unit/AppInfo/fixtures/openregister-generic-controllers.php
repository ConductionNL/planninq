<?php

/**
 * Test fixture: openregister's generic dashboard and preferences controllers,
 * recording the arguments the leaf factories pass.
 *
 * Loaded only by AppHostUiFactoriesTest, in a separate process, so the
 * declarations never reach another test.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Controller;

/**
 * Records the dashboard controller's arguments.
 */
class GenericDashboardController {
	/**
	 * Constructor.
	 *
	 * @param string $appName The app id.
	 * @param object $request The request.
	 */
	public function __construct(
		public readonly string $appName,
		public readonly object $request,
	) {
	}//end __construct()
}//end class

/**
 * Records the preferences controller's arguments.
 */
class GenericPreferencesController {
	/**
	 * Constructor.
	 *
	 * @param string $appName     The app id.
	 * @param object $request     The request.
	 * @param object $config      The config.
	 * @param object $userSession The user session.
	 */
	public function __construct(
		public readonly string $appName,
		public readonly object $request,
		public readonly object $config,
		public readonly object $userSession,
	) {
	}//end __construct()
}//end class
