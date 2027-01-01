<?php

/**
 * Planninq Timeline Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Read-only HTTP surface for the per-project Gantt / timeline view. Returns a
 * project's tasks laid out for a time axis — each with its `startDate`,
 * `dueDate`, and `duration` (read from the task's `estimatedDuration`) plus
 * status — together with the project's existing dependency links so the
 * frontend can draw the edges. Dateless tasks are returned flagged
 * "unscheduled" rather than dropped.
 *
 * All reads go through the OpenRegister ObjectService (ADR-022), so the
 * response is RBAC/tenancy-scoped: a caller who cannot read the project sees
 * none of its tasks. The controller introduces NO new schema, NO new storage,
 * and NO scheduling engine — it is a pure read surface over data that the
 * `task` schema and the archived `task-dependencies` capability already store.
 *
 * @category Controller
 * @package  OCA\Planninq\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/gantt-timeline-view/specs/gantt-timeline-view/spec.md
 */

declare(strict_types=1);

namespace OCA\Planninq\Controller;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\Planninq\Kernel\AppIdentity;
use OCA\Planninq\Service\ReadsObjectResults;
use OCA\Planninq\Service\ReadsObjectRowId;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Controller for the read-only project timeline.
 *
 * `forProject()` declares `#[NoAdminRequired]` (any authenticated user) and
 * `#[NoCSRFRequired]` (a GET read with no state change). Authorisation is not
 * an admin shortcut: the project is fetched through ObjectService with RBAC on,
 * so a caller without access to the project gets a 403 and no task data
 * (gate-5 route-auth, gate-7 no-admin-idor — the RBAC find IS the guard).
 *
 * @spec openspec/changes/gantt-timeline-view/specs/gantt-timeline-view/spec.md
 * @spec openspec/specs/platform-baseline/spec.md#requirement-sign-in-is-the-nextcloud-sign-in-req-plb-005
 * @spec openspec/specs/platform-baseline/spec.md#requirement-the-second-factor-guards-every-planninq-route-req-plb-006
 */
class TimelineController extends Controller {
	use ReadsObjectRowId;
	use ReadsObjectResults;


	/**
	 * OpenRegister register slug owning the Planninq schemas.
	 *
	 * Moved from `planix` to `planninq` together with the MigrateRegisterSlug
	 * repair step, which renames the register ROW. This literal only resolves
	 * because that step runs first: OpenRegister looks a register up by slug and
	 * by nothing else, so a renamed slug here without the row rename would find
	 * no register at all.
	 *
	 * @var string
	 */
	private const REGISTER = 'planninq';

	/**
	 * OpenRegister ObjectService FQCN, resolved at runtime so planninq carries no
	 * compile-time dependency on the openregister package (ADR-022).
	 *
	 * @var string
	 */
	private const OR_OBJECT_SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

	/**
	 * The most projects one multi-project timeline read accepts.
	 *
	 * @var integer
	 */
	private const MAX_PROJECTS = 50;

	/**
	 * Constructor for the TimelineController.
	 *
	 * @param IRequest $request The request object.
	 * @param IUserSession $userSession The current user session.
	 * @param ContainerInterface $container The DI container (resolves OR ObjectService at runtime).
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private ContainerInterface $container,
		private LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Return a project's tasks laid out for a time axis, plus its dependency links.
	 *
	 * The response splits tasks into `tasks` (those carrying a `startDate` or
	 * `dueDate`, optionally windowed by `from`/`to`) and `unscheduled` (dateless
	 * tasks, never dropped). `dependencies` echoes the existing stored edges
	 * whose blocker task belongs to this project — the timeline renders what
	 * `task-dependencies` already persists and never creates a new edge.
	 *
	 * The optional query parameters `from` and `to` (ISO dates) bound the window.
	 *
	 * @param string $projectId The OR UUID of the project.
	 *
	 * @return JSONResponse 200 with the timeline payload; 401 if unauthenticated;
	 *                      403 if the caller cannot access the project; 503 if OR
	 *                      is unavailable.
	 *
	 * @spec openspec/changes/gantt-timeline-view/specs/gantt-timeline-view/spec.md#requirement-a-projects-tasks-can-be-viewed-on-a-time-axis
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function forProject(string $projectId): JSONResponse {
		$objectService = $this->projectReader(projectId: $projectId);
		if ($objectService instanceof JSONResponse) {
			return $objectService;
		}

		$request = ['projectId' => $projectId, 'from' => $this->queryParam(name: 'from'), 'to' => $this->queryParam(name: 'to')];
		return new JSONResponse($this->projectTimeline(objectService: $objectService, request: $request));
	}//end forProject()

	/**
	 * The ObjectService once the signed-in caller may read the project; else 401, 503 or 403.
	 *
	 * @param string $projectId The OR UUID of the project.
	 *
	 * @return object|JSONResponse
	 */
	private function projectReader(string $projectId): object {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Authentication required.'], Http::STATUS_UNAUTHORIZED);
		}

		$objectService = $this->objectService();
		if ($objectService instanceof JSONResponse) {
			return $objectService;
		}

		// RBAC gate: a caller who cannot see the project gets null → 403 with
		// no tasks, satisfying "a caller MUST NOT see tasks of a project they cannot access".
		if ($this->readableProject(objectService: $objectService, projectId: $projectId) === null) {
			return new JSONResponse(['error' => 'Project not found or not accessible.'], Http::STATUS_FORBIDDEN);
		}

		return $objectService;
	}//end projectReader()

	/**
	 * A query parameter of the request as a string, or null when it is absent.
	 *
	 * @param string $name The parameter, `from` or `to` (ISO date).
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
	 * The OpenRegister ObjectService, or a 503 answer when it is not available.
	 *
	 * @return object|JSONResponse
	 */
	private function objectService(): object {
		try {
			return $this->container->get(self::OR_OBJECT_SERVICE);
		} catch (\Throwable $e) {
			$this->logger->error('Planninq: OpenRegister ObjectService unavailable', ['exception' => $e->getMessage()]);
			return new JSONResponse(['error' => 'OpenRegister is not available.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}
	}//end objectService()

	/**
	 * Read a project through ObjectService with RBAC on: null when the caller cannot see it.
	 *
	 * Drops anything an earlier caller left on the SHARED ObjectService first.
	 * Without that the endpoint answers 500 with a schema name it never asked
	 * for (`Schema slug "application" is not carried by register "planix"`):
	 * `setRegister()` re-resolves whatever `currentSchemaRef` is pending inside
	 * the register it is given, and that ref belongs to whichever caller ran
	 * before in this request. This is openregister#2820's leak reaching a leaf
	 * app: fixing it in OpenRegister's own controllers (#2858/#2860) does not
	 * protect an app that holds the service itself.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param string $projectId UUID of the project.
	 *
	 * @return object|null Null when the caller cannot see the project or it does not exist.
	 */
	private function readableProject(object $objectService, string $projectId): ?object {
		if (method_exists($objectService, 'clearCurrents') === true) {
			$objectService->clearCurrents();
		}

		$objectService->setRegister(self::REGISTER);
		$objectService->setSchema('project');
		try {
			return $objectService->find(id: $projectId);
		} catch (DoesNotExistException) {
			// An identifier no table holds reads like one the caller cannot see: 403, no tasks.
			return null;
		}
	}//end readableProject()

	/**
	 * The timeline of one readable project: scheduled rows in the window, dateless rows, and its stored edges.
	 *
	 * @param object                                              $objectService The OR ObjectService.
	 * @param array{projectId:string,from:?string,to:?string} $request       The project and the window.
	 *
	 * @return array<string,mixed>
	 */
	private function projectTimeline(object $objectService, array $request): array {
		$rows   = $this->splitRows(tasks: $this->fetchProjectTasks(objectService: $objectService, projectId: $request['projectId']));
		$window = ['from' => $request['from'], 'to' => $request['to']];
		$ids    = array_fill_keys(array_column(array_merge($rows['scheduled'], $rows['unscheduled']), 'id'), true);

		return [
			'projectId' => $request['projectId'],
			'window' => $window,
			'tasks' => array_values(array_filter($rows['scheduled'], fn (array $row): bool => $this->withinWindow(row: $row, window: $window))),
			'unscheduled' => $rows['unscheduled'],
			'dependencies' => $this->fetchProjectDependencies(objectService: $objectService, taskIdSet: $ids),
		];
	}//end projectTimeline()

	/**
	 * Timeline rows of tasks, split into scheduled ones and dateless ones (without date fields).
	 *
	 * @param array<int,array<string,mixed>> $tasks The tasks.
	 *
	 * @return array{scheduled:list<array<string,mixed>>,unscheduled:list<array<string,mixed>>}
	 */
	private function splitRows(array $tasks): array {
		$rows = ['scheduled' => [], 'unscheduled' => []];
		foreach ($tasks as $task) {
			$row = $this->timelineRow(task: $task);
			if ($row['startDate'] === null && $row['dueDate'] === null) {
				unset($row['startDate'], $row['dueDate'], $row['duration']);
				$rows['unscheduled'][] = $row;
				continue;
			}

			$rows['scheduled'][] = $row;
		}

		return $rows;
	}//end splitRows()

	/**
	 * Return several projects on one time axis, for the portfolio timeline.
	 *
	 * Each id is read through the same RBAC-scoped find as `forProject()`. A
	 * project the caller cannot read is listed under `skipped` and none of its
	 * tasks are read. Every readable project comes back with its summary span
	 * (its planned dates, else the earliest start and latest due date of its
	 * tasks), its phases and its task rows. `dependencies` holds every stored
	 * edge whose two ends are tasks in the answer, across projects too.
	 *
	 * @param string $projects Comma-separated project UUIDs, at most MAX_PROJECTS.
	 *
	 * @return JSONResponse 200 with {projects, dependencies, skipped}; 400 over the
	 *                      limit; 401 if unauthenticated; 503 if OR is unavailable.
	 *
	 * @spec openspec/changes/portfolio-status-overview/tasks.md#task-3.1
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function forProjects(string $projects = ''): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Authentication required.'], Http::STATUS_UNAUTHORIZED);
		}

		$ids     = array_values(array_unique(array_filter(array_map('trim', explode(',', $projects)), static fn (string $id): bool => $id !== '')));
		$refusal = $this->refuseProjectList(ids: $ids);
		if ($refusal !== null) {
			return $refusal;
		}

		$objectService = $this->objectService();
		if ($objectService instanceof JSONResponse) {
			return $objectService;
		}

		return new JSONResponse($this->projectsTimeline(objectService: $objectService, ids: $ids));

	}//end forProjects()

	/**
	 * The answer to a project list that is read no further: 400 over the limit, an empty timeline for no ids.
	 *
	 * @param array<int,string> $ids The requested project UUIDs.
	 *
	 * @return JSONResponse|null Null when the list is read.
	 */
	private function refuseProjectList(array $ids): ?JSONResponse {
		if (count($ids) > self::MAX_PROJECTS) {
			return new JSONResponse(['error' => 'At most '.self::MAX_PROJECTS.' projects can be read at once.'], Http::STATUS_BAD_REQUEST);
		}

		if ($ids === []) {
			return new JSONResponse(['projects' => [], 'dependencies' => [], 'skipped' => []]);
		}

		return null;
	}//end refuseProjectList()

	/**
	 * The multi-project answer: readable projects, the edges between their tasks, and the ids skipped.
	 *
	 * @param object            $objectService The OR ObjectService.
	 * @param array<int,string> $ids           The requested project UUIDs.
	 *
	 * @return array{projects:list<array<string,mixed>>,dependencies:list<array<string,mixed>>,skipped:list<string>}
	 */
	private function projectsTimeline(object $objectService, array $ids): array {
		$answer = ['projects' => [], 'skipped' => []];
		$taskIdSet = [];
		foreach ($ids as $projectId) {
			$entry = $this->projectEntry(objectService: $objectService, projectId: $projectId);
			if ($entry === null) {
				$answer['skipped'][] = $projectId;
				continue;
			}

			$taskIdSet += array_fill_keys(array_column(array_merge($entry['tasks'], $entry['unscheduled']), 'id'), true);
			$answer['projects'][] = $entry;
		}

		$edges = $this->fetchProjectDependencies(objectService: $objectService, taskIdSet: $taskIdSet);

		return [
			'projects' => $answer['projects'],
			'dependencies' => array_values(array_filter($edges, static fn (array $edge): bool => isset($taskIdSet[$edge['blocked']]))),
			'skipped' => $answer['skipped'],
		];
	}//end projectsTimeline()

	/**
	 * One project of the multi-project answer, or null when the caller cannot read it.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param string $projectId UUID of the project.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/changes/portfolio-status-overview/tasks.md#task-3.1
	 */
	private function projectEntry(object $objectService, string $projectId): ?array {
		$project = $this->readableProject(objectService: $objectService, projectId: $projectId);
		if ($project === null) {
			return null;
		}

		$data = $this->extractData(row: $project);
		$rows = $this->splitRows(tasks: $this->fetchProjectTasks(objectService: $objectService, projectId: $projectId));
		$span = $this->summarySpan(project: $data, tasks: $rows['scheduled']);

		return [
			'id' => $projectId,
			'title' => (string)($data['title'] ?? ''),
			'status' => (string)($data['status'] ?? ''),
			'spanStart' => $span[0],
			'spanEnd' => $span[1],
			'phases' => $this->fetchProjectPhases(objectService: $objectService, projectId: $projectId),
			'tasks' => $rows['scheduled'],
			'unscheduled' => $rows['unscheduled'],
		];

	}//end projectEntry()

	/**
	 * A project's summary span: its planned dates, else the earliest start and
	 * the latest due date of its dated tasks, else [null, null].
	 *
	 * @param array<string,mixed> $project The project data.
	 * @param array<int,array<string,mixed>> $tasks The project's scheduled timeline rows.
	 *
	 * @return array{0: string|null, 1: string|null}
	 *
	 * @spec openspec/changes/portfolio-status-overview/tasks.md#task-3.1
	 */
	private function summarySpan(array $project, array $tasks): array {
		$starts = $this->datesOf(tasks: $tasks, fields: ['startDate', 'dueDate']);
		$dues   = $this->datesOf(tasks: $tasks, fields: ['dueDate', 'startDate']);

		$first = null;
		if ($starts !== []) {
			$first = min($starts);
		}

		$last = null;
		if ($dues !== []) {
			$last = max($dues);
		}

		return [
			($this->nullableDate(value: ($project['startDate'] ?? null)) ?? $first),
			($this->nullableDate(value: ($project['endDate'] ?? null)) ?? $last),
		];
	}//end summarySpan()

	/**
	 * The dates of the rows by the first field, with the second as fallback, rows with neither left out.
	 *
	 * @param array<int,array<string,mixed>> $tasks  The timeline rows.
	 * @param array{0:string,1:string}       $fields The field read first, then the one read when the first is empty.
	 *
	 * @return array<int,mixed>
	 */
	private function datesOf(array $tasks, array $fields): array {
		$dates = [];
		foreach ($tasks as $row) {
			$date = ($row[$fields[0]] ?? $row[$fields[1]] ?? null);
			if ($date !== null) {
				$dates[] = $date;
			}
		}

		return $dates;
	}//end datesOf()

	/**
	 * A project's phases as {id, title, status, startDate, endDate}, in phase order.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param string $projectId UUID of the project.
	 *
	 * @return array<int,array<string,string|null>>
	 *
	 * @spec openspec/changes/portfolio-status-overview/tasks.md#task-3.1
	 */
	private function fetchProjectPhases(object $objectService, string $projectId): array {
		$results = $objectService->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: self::REGISTER, schema: 'projectPhase'),
			filters: ['project' => $projectId]
		);

		$phases = [];
		foreach ($this->normaliseResults(results: $results) as $row) {
			$phases[] = $this->phaseOf(row: $row);
		}

		return $this->inOrder(phases: $phases);
	}//end fetchProjectPhases()

	/**
	 * The phases sorted by their order, with the order itself left off.
	 *
	 * @param array<int,array<string,mixed>> $phases The phases, each with its `order`.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function inOrder(array $phases): array {
		usort($phases, static fn (array $one, array $two): int => $one['order'] <=> $two['order']);

		return array_map(
			static function (array $phase): array {
				unset($phase['order']);
				return $phase;
			},
			$phases
		);
	}//end inOrder()

	/**
	 * One phase row as the timeline reads it, its order included.
	 *
	 * @param mixed $row The search row or entity.
	 *
	 * @return array<string,mixed>
	 */
	private function phaseOf(mixed $row): array {
		$data = $this->extractData(row: $row);

		return [
			'order' => (int)($data['order'] ?? 0),
			'id' => $this->extractId(row: $row),
			'title' => (string)($data['title'] ?? ''),
			'status' => (string)($data['status'] ?? ''),
			'startDate' => $this->nullableDate(value: ($data['startDate'] ?? null)),
			'endDate' => $this->nullableDate(value: ($data['endDate'] ?? null)),
		];
	}//end phaseOf()

	/**
	 * Fetch every task in a project as a plain data array.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param string $projectId UUID of the project.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function fetchProjectTasks(object $objectService, string $projectId): array {
		// `searchObjectsBySlug()`, not `searchObjects()`.
		//
		// This call used to be `setRegister()/setSchema()` followed by
		// `searchObjects(filters: [...])`, and it was broken twice over:
		//
		// 1. `ObjectService::searchObjects()` has no `$filters` parameter — its
		// signature is `searchObjects(array $query = [], …)`. PHP therefore
		// raised `Unknown named parameter $filters` and the whole endpoint
		// returned a 500. The Timeline view rendered "Could not load the
		// timeline / An unexpected error occurred." on every project.
		//
		// 2. Even without that, `searchObjects()` does NOT read the register or
		// schema left on the service by `setRegister()/setSchema()`. It logs
		// `[MagicMapper] searchObjects() called without register/schema
		// context` and matches nothing, so the fix could not have been to drop
		// the argument name.
		//
		// `searchObjectsBySlug()` is the supported slug-aware entry point: it
		// resolves both slugs to numeric IDs, merges them into the `@self` block
		// and delegates to `searchObjects()`. Direct keys such as `project` stay
		// at the top level and hit the object-JSON filter path.
		$results = $objectService->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: self::REGISTER, schema: 'task'),
			filters: ['project' => $projectId]
		);

		$tasks = [];
		foreach ($this->normaliseResults(results: $results) as $row) {
			$data = $this->extractData(row: $row);
			$data['id'] = $this->extractId(row: $row);
			if ($data['id'] !== '') {
				$tasks[] = $data;
			}
		}

		return $tasks;
	}//end fetchProjectTasks()

	/**
	 * Fetch the existing dependency edges whose blocker task belongs to the
	 * project (its task-id set). Reads — never re-derives or persists — the
	 * links that `task-dependencies` already stores.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param array<string,bool> $taskIdSet Set of the project's task UUIDs.
	 *
	 * @return array<int,array<string,string>> Edges as {id, blocker, blocked, type}.
	 */
	private function fetchProjectDependencies(object $objectService, array $taskIdSet): array {
		if ($taskIdSet === []) {
			return [];
		}

		// See fetchProjectTasks(): `searchObjects()` ignores the register/schema
		// left on the service by `setRegister()/setSchema()` and logs
		// `[MagicMapper] searchObjects() called without register/schema context`
		// before matching nothing. This one did not 500 — it silently returned
		// an empty edge set, so every timeline rendered with no dependency
		// arrows and nothing said so.
		$results = $objectService->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: self::REGISTER, schema: 'dependency')
		);

		$edges = [];
		foreach ($this->normaliseResults(results: $results) as $row) {
			$data = $this->extractData(row: $row);
			$blocker = (string)($data['blocker'] ?? '');
			$blocked = (string)($data['blocked'] ?? '');
			if (isset($taskIdSet[$blocker]) === false) {
				continue;
			}

			$edges[] = [
				'id' => $this->extractId(row: $row),
				'blocker' => $blocker,
				'blocked' => $blocked,
				'type' => (string)($data['type'] ?? 'blocks'),
			];
		}

		return $edges;
	}//end fetchProjectDependencies()

	/**
	 * Project a raw task array onto the timeline row shape.
	 *
	 * `duration` is read from the task's `estimatedDuration` field (the schema
	 * carries no separate `duration` property); empty date strings collapse to
	 * null so the scheduled/unscheduled split is unambiguous.
	 *
	 * @param array<string,mixed> $task The raw task data.
	 *
	 * @return array<string,mixed>
	 */
	private function timelineRow(array $task): array {
		return [
			'id' => (string)($task['id'] ?? ''),
			'title' => (string)($task['title'] ?? ''),
			'status' => (string)($task['status'] ?? ''),
			'priority' => (string)($task['priority'] ?? ''),
			'startDate' => $this->nullableDate(value: ($task['startDate'] ?? null)),
			'dueDate' => $this->nullableDate(value: ($task['dueDate'] ?? null)),
			'duration' => ($task['estimatedDuration'] ?? null),
			'percentComplete' => ($task['percentComplete'] ?? null),
		];

	}//end timelineRow()

	/**
	 * Normalise a date-ish value to a non-empty string or null.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string|null
	 */
	private function nullableDate(mixed $value): ?string {
		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end nullableDate()

	/**
	 * Decide whether a scheduled row overlaps the requested [from, to] window.
	 *
	 * A missing bound is open-ended. A task with only one of start/due is
	 * treated as a point on that single date. When neither bound is supplied
	 * every scheduled row passes.
	 *
	 * @param array<string,mixed>                $row    The timeline row (start/due may be null).
	 * @param array{from:?string,to:?string} $window Lower and upper bound (ISO dates), each null when open.
	 *
	 * @return bool
	 */
	private function withinWindow(array $row, array $window): bool {
		return $this->startsAfter(row: $row, to: $window['to']) === false && $this->endsBefore(row: $row, from: $window['from']) === false;
	}//end withinWindow()

	/**
	 * Whether a row starts after the window's end; never without an end.
	 *
	 * @param array<string,mixed> $row The timeline row (startDate/dueDate).
	 * @param string|null $to Upper bound (ISO date) or null.
	 *
	 * @return bool
	 */
	private function startsAfter(array $row, ?string $to): bool {
		$start = ($row['startDate'] ?? $row['dueDate']);
		return $to !== null && $start !== null && $start > $to;
	}//end startsAfter()

	/**
	 * Whether a row ends before the window's start; never without a start.
	 *
	 * @param array<string,mixed> $row The timeline row (startDate/dueDate).
	 * @param string|null $from Lower bound (ISO date) or null.
	 *
	 * @return bool
	 */
	private function endsBefore(array $row, ?string $from): bool {
		$end = ($row['dueDate'] ?? $row['startDate']);
		return $from !== null && $end !== null && $end < $from;
	}//end endsBefore()
}//end class
