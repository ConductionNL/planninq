<?php
/**
 * Planninq setup status report.
 *
 * @category Controller
 * @package  OCA\Planninq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Controller;

use OCA\Planninq\Kernel\AppIdentity;
use OCA\Planninq\Service\DemoDataService;
use OCP\IAppConfig;

/**
 * The document GET /api/setup/status answers, also carried in the page's initial state.
 *
 * @spec exclude First-time-setup status document; ADR-042 contract, no per-app behavioural spec.
 */
class SetupStatusReport {
	/**
	 * Setup contract version; matches manifest.setup.version.
	 *
	 * @var integer
	 */
	public const SETUP_VERSION = 1;

	/**
	 * App-config key recording that the demo-data step was dealt with.
	 *
	 * @var string
	 */
	public const DEMO_DECIDED_KEY = 'demo_data_decided';

	/**
	 * App-config key holding the dataset the operator picked.
	 *
	 * @var string
	 */
	public const DATASET_KEY = 'demo_dataset';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig      $appConfig       App config the step state is read from.
	 * @param DemoDataService $demoDataService Lists the dataset choices.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly DemoDataService $demoDataService,
	) {

	}//end __construct()

	/**
	 * Per-step setup status for the wizard.
	 *
	 * `completed` is deliberately TRUE: this app declares no REQUIRED step, so setup never gates the app.
	 * Every id of `manifest.setup.steps` is reported: a step the server never reports stays open.
	 *
	 * @return array<string, mixed> The status document.
	 *
	 * @spec exclude First-time-setup status document; ADR-042 contract, no per-app behavioural spec.
	 */
	public function payload(): array {
		$demoDecided = $this->appConfig->getValueString(AppIdentity::APP_ID, self::DEMO_DECIDED_KEY, '') !== '';
		$picked      = $this->appConfig->getValueString(AppIdentity::APP_ID, self::DATASET_KEY, '');

		return [
			'version'   => self::SETUP_VERSION,
			'completed' => true,
			// The choice step reads its options from here: a dataset missing from this list can not be picked.
			'datasets'  => $this->demoDataService->listChoices(),
			'steps'     => [
				'welcome'   => ['done' => true],
				// Answered once a card was picked ("None" included) or a load ran.
				'demo-data' => ['done' => ($demoDecided === true || $picked !== '')],
				'done'      => ['done' => true],
			],
		];

	}//end payload()
}//end class
