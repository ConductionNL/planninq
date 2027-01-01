<?php

/**
 * Planninq CapacityController
 *
 * `GET /api/capacity`: the capacity report in one response, open work per
 * person and per project, for the declared Portfolio page. Read-only; any
 * signed-in user may ask, and counts only the projects and tasks they may
 * read (CapacityReport reads through OpenRegister's object service).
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
 * @spec openspec/changes/declarative-pages-g3-2-portfolio/specs/people-capacity/spec.md#scenario-the-endpoint-adds-up-open-work-per-person
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Controller;

use DateTimeImmutable;
use Exception;
use OCA\Planninq\Kernel\AppIdentity;
use OCA\Planninq\Service\CapacityReport;
use OCA\Planninq\Service\CapacityScope;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The capacity report endpoint.
 */
class CapacityController extends Controller
{
    /**
     * @param IRequest       $request     The request.
     * @param IUserSession   $userSession The session, for the signed-in check.
     * @param CapacityReport $report      The report.
     */
    public function __construct(
        IRequest $request,
        private readonly IUserSession $userSession,
        private readonly CapacityReport $report,
    ) {
        parent::__construct(appName: AppIdentity::APP_ID, request: $request);
    }//end __construct()

    /**
     * The capacity report for a portfolio (`none` for projects without one) and chosen projects.
     *
     * @param string $portfolio A portfolio id, `none`, or '' for every project.
     * @param string $projects  Comma-separated project ids; '' for every project of the portfolio.
     *
     * @return JSONResponse 200 with {people, projects}; 401 when not signed in; 500 when the report cannot be read.
     *
     * @spec openspec/changes/declarative-pages-g3-2-portfolio/tasks.md#task-2
     */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function index(string $portfolio = '', string $projects = ''): JSONResponse
    {
        if ($this->userSession->getUser() === null) {
            return new JSONResponse(['error' => 'Authentication required.'], Http::STATUS_UNAUTHORIZED);
        }

        $ids   = array_values(array_unique(array_filter(array_map('trim', explode(',', $projects)), static fn (string $id): bool => $id !== '')));
        $scope = new CapacityScope(portfolio: $portfolio, projectIds: $ids);
        try {
            return new JSONResponse($this->report->report(scope: $scope, now: new DateTimeImmutable()));
        } catch (Exception) {
            return new JSONResponse(['error' => 'The capacity report could not be read.'], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }//end index()
}//end class
