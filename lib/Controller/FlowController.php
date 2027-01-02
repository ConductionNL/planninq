<?php

/**
 * Planninq Flow Controller
 *
 * Read-only endpoints for the Flow tab and the portfolio flow page: the
 * cumulative flow (tasks per column per day) and the lead and cycle time of
 * finished tasks, replayed from OpenRegister's audit trail server-side by
 * FlowHistoryService. Writes nothing.
 *
 * @category Controller
 * @package  OCA\Planninq\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-10-01-portfolio-flow-reports/tasks.md#task-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Controller;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\Planninq\Kernel\AppIdentity;
use OCA\Planninq\Service\FlowHistoryService;
use OCA\Planninq\Service\FlowProjectQuery;
use OCA\Planninq\Service\PortfolioFlowCombiner;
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
 * The flow of a project or a portfolio.
 *
 * Both methods are `#[NoAdminRequired]` reads. The guard is the RBAC find:
 * the project (or portfolio) is read through ObjectService with RBAC on, and
 * a caller who cannot read it gets 403 before any task or history is read
 * (gate-7 no-admin-idor). A portfolio covers only the projects the caller
 * can read, because those are found with RBAC on as well.
 *
 * @spec openspec/changes/archive/2026-10-01-portfolio-flow-reports/tasks.md#task-1.2
 * @spec openspec/specs/platform-baseline/spec.md#requirement-sign-in-is-the-nextcloud-sign-in-req-plb-005
 * @spec openspec/specs/platform-baseline/spec.md#requirement-the-second-factor-guards-every-planninq-route-req-plb-006
 */
class FlowController extends Controller {

	/**
	 * Most projects in one portfolio request, like the portfolio timeline.
	 *
	 * @var int
	 */
	public const MAX_PROJECTS = 50;

	private const REGISTER = 'planninq';

	private const OR_OBJECT_SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

	/**
	 * Constructor.
	 *
	 * @param IRequest           $request     The request
	 * @param IUserSession       $userSession The signed-in user
	 * @param ContainerInterface $container   Resolves OpenRegister's ObjectService
	 * @param FlowHistoryService $flow        The flow reader
	 * @param PortfolioFlowCombiner $combiner Adds the projects' flows up
	 * @param LoggerInterface    $logger      Logger
	 */
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private ContainerInterface $container,
		private FlowHistoryService $flow,
		private PortfolioFlowCombiner $combiner,
		private LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The flow of one project: `GET /api/projects/{projectId}/flow?from=&to=`.
	 *
	 * The query parameters `from` (first day, Y-m-d, default 29 days before `to`)
	 * and `to` (last day, Y-m-d, default today) set the window.
	 *
	 * @param string $projectId The project's UUID
	 *
	 * @return JSONResponse 200 with the flow; 400 on a bad or too long window;
	 *                      401 signed out; 403 when the project is not readable;
	 *                      503 without OpenRegister.
	 *
	 * @spec openspec/changes/archive/2026-10-01-portfolio-flow-reports/tasks.md#task-1.2
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function forProject(string $projectId): JSONResponse {
		$started = $this->start(target: ['schema' => 'project', 'id' => $projectId, 'refusal' => 'Project not found or not accessible.']);
		if ($started instanceof JSONResponse) {
			return $started;
		}

		[$objectService, $window] = $started;
		$query          = new FlowProjectQuery(objectService: $objectService, projectId: $projectId, from: $window[0], to: $window[1]);
		$flow           = $this->flow->forProject($query);
		$flow['window'] = ['from' => $window[0]->format('Y-m-d'), 'to' => $window[1]->format('Y-m-d')];

		return new JSONResponse($flow);
	}//end forProject()

	/**
	 * The flow of every project in a portfolio the caller can read:
	 * `GET /api/portfolios/{portfolioId}/flow?from=&to=`.
	 *
	 * The query parameters `from` and `to` set the window, as for forProject().
	 *
	 * @param string $portfolioId The portfolio's UUID
	 *
	 * @return JSONResponse 200 with per-project flows and one combined
	 *                      summary; 400, 401, 403 and 503 as forProject().
	 *
	 * @spec openspec/changes/archive/2026-10-01-portfolio-flow-reports/tasks.md#task-1.2
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function forPortfolio(string $portfolioId): JSONResponse {
		$target  = ['schema' => 'projectPortfolio', 'id' => $portfolioId, 'refusal' => 'Portfolio not found or not accessible.'];
		$started = $this->start(target: $target);
		if ($started instanceof JSONResponse) {
			return $started;
		}

		[$objectService, $window] = $started;
		return new JSONResponse($this->portfolioBody(objectService: $objectService, portfolio: ['id' => $portfolioId, 'window' => $window]));
	}//end forPortfolio()

	/**
	 * The summed flow of a portfolio's readable projects, for the flow dashboard:
	 * `GET /api/portfolio-flow?portfolio=&period=&projects=`.
	 *
	 * `portfolio` is the portfolio's UUID; `period` the number of days ending today
	 * (default 90); `projects` a comma separated list of project UUIDs to add up
	 * (default: all). The answer is that of forPortfolio() plus `combined`: the
	 * chosen projects' columns, days, finished tasks and summary added up.
	 *
	 * @return JSONResponse 200 with the flow; 400 without a portfolio or on a bad
	 *                      period; 401, 403 and 503 as forProject().
	 *
	 * @spec openspec/changes/declarative-pages-g3-2-portfolio-flow/tasks.md#task-2.2
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function combined(): JSONResponse {
		$target = $this->combinedTarget();
		if ($target === null) {
			return $this->badWindow();
		}

		$objectService = $this->begin();
		if ($objectService instanceof JSONResponse) {
			return $objectService;
		}

		if ($this->flow->canRead(objectService: $objectService, schema: 'projectPortfolio', id: $target['id']) === false) {
			return new JSONResponse(['error' => 'Portfolio not found or not accessible.'], Http::STATUS_FORBIDDEN);
		}

		return new JSONResponse($this->combinedBody(objectService: $objectService, target: $target));
	}//end combined()

	/**
	 * The portfolio's flow with the chosen projects added up under `combined`.
	 *
	 * @param object                                                                         $objectService The ObjectService.
	 * @param array{id: string, window: array{0: \DateTimeImmutable, 1: \DateTimeImmutable}} $target        The portfolio and window.
	 *
	 * @return array<string,mixed>
	 */
	private function combinedBody(object $objectService, array $target): array {
		$body = $this->portfolioBody(objectService: $objectService, portfolio: $target);

		return $body + ['combined' => $this->combiner->combine(projects: $this->chosenProjects(projects: $body['projects']))];
	}//end combinedBody()

	/**
	 * The portfolio and the window a combined-flow request asks for, or null when either is not acceptable.
	 *
	 * @return array{id: string, window: array{0: \DateTimeImmutable, 1: \DateTimeImmutable}}|null
	 */
	private function combinedTarget(): ?array {
		$id   = (string)$this->request->getParam('portfolio', '');
		$days = (int)$this->request->getParam('period', 90);
		if ($id === '' || $days < 1 || $days > FlowHistoryService::MAX_DAYS) {
			return null;
		}

		$end    = $this->flow->window(from: null, to: null)[1];
		$window = $this->flow->window(from: $end->modify('-' . ($days - 1) . ' days')->format('Y-m-d'), to: null);

		if ($window === null) {
			return null;
		}

		return ['id' => $id, 'window' => $window];
	}//end combinedTarget()

	/**
	 * The projects the request names in `projects` (comma separated), or all of them when it names none.
	 *
	 * @param array<int,array<string,mixed>> $projects The portfolio's project flows.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function chosenProjects(array $projects): array {
		$chosen = array_filter(explode(',', (string)$this->request->getParam('projects', '')));
		if ($chosen === []) {
			return $projects;
		}

		return array_values(array_filter($projects, static fn (array $project): bool => in_array($project['projectId'] ?? '', $chosen, true)));
	}//end chosenProjects()

	/**
	 * The ObjectService and the window of a flow request, once the caller may read its project or portfolio.
	 *
	 * @param array{schema:string,id:string,refusal:string} $target The schema and id to read, and the refusal when it is not readable.
	 *
	 * @return array{0:object,1:array{0:\DateTimeImmutable,1:\DateTimeImmutable}}|JSONResponse The ObjectService and window, or 400, 401, 403 or 503.
	 */
	private function start(array $target): array|JSONResponse {
		$objectService = $this->begin();
		if ($objectService instanceof JSONResponse) {
			return $objectService;
		}

		$window = $this->flow->window(from: $this->queryParam(name: 'from'), to: $this->queryParam(name: 'to'));
		if ($window === null) {
			return $this->badWindow();
		}

		if ($this->flow->canRead(objectService: $objectService, schema: $target['schema'], id: $target['id']) === false) {
			return new JSONResponse(['error' => $target['refusal']], Http::STATUS_FORBIDDEN);
		}

		return [$objectService, $window];
	}//end start()

	/**
	 * A query parameter of the request as a string, or null when it is absent.
	 *
	 * @param string $name The parameter, `from` or `to` (Y-m-d).
	 *
	 * @return string|null
	 */
	private function queryParam(string $name): ?string {
		$value = $this->request->getParam($name);
		if (is_string($value) === false) {
			return null;
		}

		return $value;
	}//end queryParam()

	/**
	 * The per-project flows and combined summary of a portfolio.
	 *
	 * @param object                                  $objectService OpenRegister's ObjectService.
	 * @param array{id: string, window: array<mixed>} $portfolio     The portfolio's UUID and the first and last day.
	 *
	 * @return array The response body.
	 */
	private function portfolioBody(object $objectService, array $portfolio): array {
		$window   = $portfolio['window'];
		$projects = $this->portfolioProjects(objectService: $objectService, portfolioId: $portfolio['id']);
		$flows    = array_map(
			fn (array $project): array => $this->projectFlow(project: $project, scope: ['objectService' => $objectService, 'window' => $window]),
			array_slice($projects, 0, self::MAX_PROJECTS)
		);

		return [
			'portfolioId' => $portfolio['id'],
			'window'      => ['from' => $window[0]->format('Y-m-d'), 'to' => $window[1]->format('Y-m-d')],
			'projects'    => $flows,
			'skipped'     => max(0, count($projects) - self::MAX_PROJECTS),
			'summary'     => $this->flow->summarise(finished: array_merge([], ...array_column($flows, 'finished'))),
		];
	}//end portfolioBody()

	/**
	 * One project's flow, titled.
	 *
	 * @param array                                    $project The project, with its id and title.
	 * @param array{objectService: object, window: array} $scope   OpenRegister's ObjectService and the first and last day.
	 *
	 * @return array The flow with its title.
	 */
	private function projectFlow(array $project, array $scope): array {
		[$from, $to] = $scope['window'];
		$query       = new FlowProjectQuery(objectService: $scope['objectService'], projectId: $project['id'], from: $from, to: $to);

		return array_merge($this->flow->forProject($query), ['title' => $project['title']]);
	}//end projectFlow()

	/**
	 * A signed-in user and OpenRegister's ObjectService, or the error answer.
	 *
	 * @return object|JSONResponse
	 */
	private function begin(): object {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Authentication required.'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$objectService = $this->container->get(self::OR_OBJECT_SERVICE);
		} catch (\Throwable $e) {
			$this->logger->error('Planninq: OpenRegister ObjectService unavailable', ['exception' => $e->getMessage()]);
			return new JSONResponse(['error' => 'OpenRegister is not available.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		// Drop a register or schema an earlier caller left on the shared
		// service (openregister#2820), as TimelineController does.
		if (method_exists($objectService, 'clearCurrents') === true) {
			$objectService->clearCurrents();
		}

		return $objectService;
	}//end begin()

	/**
	 * The portfolio's projects the caller can read, as id and title.
	 *
	 * @param object $objectService OpenRegister's ObjectService
	 * @param string $portfolioId   The portfolio
	 *
	 * @return array<int,array{id: string, title: string}>
	 */
	private function portfolioProjects(object $objectService, string $portfolioId): array {
		$results = $objectService->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: self::REGISTER, schema: 'project'),
			filters: ['portfolio' => $portfolioId, '_limit' => FlowHistoryService::MAX_ROWS]
		);
		if (is_array($results) === true && array_key_exists('results', $results) === true) {
			$results = (array)$results['results'];
		}

		$projects = [];
		foreach ((array)$results as $row) {
			$project = $this->flow->plainRow(result: $row);
			if ($project['id'] !== '') {
				$projects[] = ['id' => $project['id'], 'title' => (string)($project['title'] ?? '')];
			}
		}

		return $projects;
	}//end portfolioProjects()

	/**
	 * The answer to a bad window.
	 *
	 * @return JSONResponse
	 */
	private function badWindow(): JSONResponse {
		return new JSONResponse(
			['error' => 'Give from and to as YYYY-MM-DD, from before to, at most ' . FlowHistoryService::MAX_DAYS . ' days apart.'],
			Http::STATUS_BAD_REQUEST
		);
	}//end badWindow()
}//end class
