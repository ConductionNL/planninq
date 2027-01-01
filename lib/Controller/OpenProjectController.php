<?php

/**
 * Planninq OpenProject Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * GET /api/openproject/status for any signed-in person, and
 * GET /api/openproject/portfolios for the admin who links a portfolio.
 *
 * @category Controller
 * @package  OCA\Planninq\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/openproject-portfoliq-link/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\Planninq\Controller;

use OCA\Planninq\Kernel\AppIdentity;
use OCA\Planninq\Service\OpenProjectLinkService;
use OCA\Planninq\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * What the OpenProject link offers the current person.
 *
 * @spec openspec/changes/openproject-portfoliq-link/specs/openproject-portfoliq-link/spec.md
 */
class OpenProjectController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest              $request     The request.
	 * @param OpenProjectLinkService $link        The OpenProject side of the link.
	 * @param IUserSession          $userSession The caller.
	 */
	public function __construct(
		IRequest $request,
		private readonly OpenProjectLinkService $link,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Whether the link can work for the current person.
	 *
	 * @return Http\JSONResponse `{available, connected, reason}`; 401 without a session.
	 *
	 * @spec openspec/changes/openproject-portfoliq-link/tasks.md#task-2.1
	 */
	#[NoAdminRequired]
	public function status(): Http\JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new Http\JSONResponse(['message' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}

		return new Http\JSONResponse($this->link->status(userId: $user->getUID()));
	}//end status()

	/**
	 * The OpenProject portfolios and programmes the admin sees, for the link picker.
	 *
	 * @return Http\JSONResponse `{portfolios}`; 401 without a session.
	 *
	 * @spec openspec/changes/openproject-portfoliq-link/tasks.md#task-2.1
	 */
	#[Http\Attribute\AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function portfolios(): Http\JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new Http\JSONResponse(['message' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}

		return new Http\JSONResponse(['portfolios' => $this->link->portfolios(userId: $user->getUID())]);
	}//end portfolios()
}//end class
