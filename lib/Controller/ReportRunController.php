<?php

/**
 * Planninq ReportRunController.
 *
 * A saved report, run.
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
 * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Controller;

use OCA\Planninq\Kernel\AppIdentity;
use OCA\Planninq\Service\ReportRunService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A saved report, run with the caller's own rights.
 *
 * `#[NoAdminRequired]` read. The guard is the RBAC find of the report and
 * of each project it names: what the caller cannot read is not counted, and
 * a report the caller cannot read is a 404 (gate-7 no-admin-idor).
 *
 * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2.4
 */
class ReportRunController extends Controller
{
    private const OR_OBJECT_SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

    /**
     * @param IRequest           $request     The request.
     * @param IUserSession       $userSession The signed-in user.
     * @param ContainerInterface $container   Resolves OpenRegister's ObjectService.
     * @param ReportRunService   $reports     Runs the report.
     * @param LoggerInterface    $logger      Logger.
     */
    public function __construct(
        IRequest $request,
        private IUserSession $userSession,
        private ContainerInterface $container,
        private ReportRunService $reports,
        private LoggerInterface $logger,
    ) {
        parent::__construct(appName: AppIdentity::APP_ID, request: $request);
    }//end __construct()

    /**
     * Run one saved report: `GET /api/reports/{reportId}/run`.
     *
     * @param string $reportId The report's UUID.
     *
     * @return JSONResponse 200 with the report, its buckets and how many of its
     *                      projects are hidden; 401 signed out; 404 when the
     *                      report is not readable; 503 without OpenRegister.
     *
     * @spec openspec/changes/declarative-pages-g3-2-report-page/tasks.md#task-2.4
     */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function run(string $reportId): JSONResponse
    {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new JSONResponse(['error' => 'Authentication required.'], Http::STATUS_UNAUTHORIZED);
        }

        try {
            $objectService = $this->container->get(self::OR_OBJECT_SERVICE);
        } catch (\Throwable $e) {
            $this->logger->error('Planninq: OpenRegister ObjectService unavailable', ['exception' => $e->getMessage()]);
            return new JSONResponse(['error' => 'OpenRegister is not available.'], Http::STATUS_SERVICE_UNAVAILABLE);
        }

        // Drop a register or schema an earlier caller left on the shared service (openregister#2820).
        if (method_exists($objectService, 'clearCurrents') === true) {
            $objectService->clearCurrents();
        }

        $answer = $this->reports->run(objectService: $objectService, reportId: $reportId, userId: $user->getUID());
        if ($answer === null) {
            return new JSONResponse(['error' => 'Report not found or not accessible.'], Http::STATUS_NOT_FOUND);
        }

        return new JSONResponse($answer);
    }//end run()
}//end class
