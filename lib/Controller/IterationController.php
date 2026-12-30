<?php

/**
 * Planninq IterationController
 *
 * The close action of an iteration: it writes the iteration's versioned
 * snapshot at the server's time, which a person's own save cannot.
 *
 * @category Controller
 * @package  OCA\Planninq\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/iterations/tasks.md#task-2.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Controller;

use OCA\Planninq\Kernel\AppIdentity;
use OCA\Planninq\Service\IterationService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Iteration actions done on the server.
 *
 * @spec openspec/changes/iterations/tasks.md#task-2.2
 */
class IterationController extends Controller {

	use RunsProjectAction;

	/**
	 * Constructor.
	 *
	 * @param IRequest         $request    The request.
	 * @param IterationService $iterations Checks the caller's rights and closes an iteration.
	 * @param LoggerInterface  $logger     The logger.
	 */
	public function __construct(
		IRequest $request,
		private IterationService $iterations,
		private LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Close an iteration with a snapshot of its tasks. A person who works on the project only.
	 *
	 * @param string $iterationId The iteration UUID.
	 *
	 * @return JSONResponse 200 with the iteration; 401, 403, 404, 409 otherwise.
	 *
	 * @spec openspec/changes/iterations/tasks.md#task-2.2
	 */
	#[NoAdminRequired]
	public function close(string $iterationId): JSONResponse {
		return $this->run(action: fn (): array => $this->iterations->close(iterationId: $iterationId), context: 'iteration close');
	}//end close()
}//end class
