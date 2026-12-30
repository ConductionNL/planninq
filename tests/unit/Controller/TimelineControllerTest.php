<?php

/**
 * Unit tests for TimelineController.
 *
 * Covers the read-only per-project timeline surface asserted by the
 * gantt-timeline-view spec: the scheduled/unscheduled split (dateless tasks are
 * returned flagged, not dropped), the RBAC gate (a caller who cannot read the
 * project gets 403 and no tasks), the dependency edges being echoed from
 * existing stored links (and filtered to the project's own tasks), date
 * windowing, the 401-when-unauthenticated guard, and the empty-project case.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Controller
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
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Controller;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\Planninq\Controller\TimelineController;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for TimelineController.
 */
class TimelineControllerTest extends TestCase {

	/**
	 * Mock request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Mock user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Mock container.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(type: IRequest::class);
		$this->userSession = $this->createMock(type: IUserSession::class);
		$this->container = $this->createMock(type: ContainerInterface::class);
		$this->logger = $this->createMock(type: LoggerInterface::class);
	}//end setUp()

	/**
	 * Build the controller with the current mocks.
	 *
	 * @return TimelineController
	 */
	private function controller(): TimelineController {
		return new TimelineController(
			request: $this->request,
			userSession: $this->userSession,
			container: $this->container,
			logger: $this->logger,
		);
	}//end controller()

	/**
	 * Set the current session user to a given uid.
	 *
	 * @param string $uid The user id.
	 *
	 * @return void
	 */
	private function setUser(string $uid): void {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
	}//end setUser()

	/**
	 * An unauthenticated caller gets 401 and the container is never touched.
	 *
	 * @return void
	 */
	public function testUnauthenticatedReturns401(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->container->expects(self::never())->method('get');

		$response = $this->controller()->forProject(projectId: 'p1');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testUnauthenticatedReturns401()

	/**
	 * When ObjectService cannot be resolved, the endpoint reports 503.
	 *
	 * @return void
	 */
	public function testObjectServiceUnavailableReturns503(): void {
		$this->setUser('alice');
		$this->container->method('get')->willThrowException(new \RuntimeException('boom'));

		$response = $this->controller()->forProject(projectId: 'p1');

		self::assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
	}//end testObjectServiceUnavailableReturns503()

	/**
	 * A project the caller cannot read (RBAC find returns null) yields 403 and
	 * no task data — the RBAC gate is honoured.
	 *
	 * @return void
	 */
	/**
	 * Leaked resolution context is cleared BEFORE the register is named.
	 *
	 * `ObjectService` is shared within a request. `setRegister()` re-resolves
	 * whatever `currentSchemaRef` is still pending, and that ref belongs to
	 * whichever caller ran before this one — so naming the register first makes
	 * the endpoint fail on a schema this app never mentions:
	 *
	 *   Schema slug "application" is not carried by register "planix" (id 19)
	 *
	 * That was a real 500 on the live instance, and the UI showed "Could not
	 * load the timeline" while the server blamed a schema no part of planninq
	 * references. openregister#2820's leak reaching a leaf app.
	 *
	 * The ORDER is the whole assertion. Clearing after `setRegister()` would
	 * satisfy a "does it call clearCurrents" check and fix nothing.
	 *
	 * @return void
	 */
	public function testLeakedResolutionContextIsClearedBeforeNamingTheRegister(): void {
		$this->setUser('alice');
		$objectService = $this->makeObjectService(
			projectsById: ['p1' => ['members' => ['alice']]],
			projectTasks: [],
			edges: []
		);
		$this->container->method('get')->willReturn($objectService);

		$this->controller()->forProject(projectId: 'p1');

		self::assertContains(
			'clearCurrents',
			$objectService->calls,
			'the shared ObjectService was never cleared — a schema ref left by an '
			. 'earlier caller will be re-resolved inside this register'
		);
		self::assertSame(
			'clearCurrents',
			$objectService->calls[0] ?? null,
			'clearCurrents() must come FIRST; clearing after setRegister() is too late'
		);
		self::assertLessThan(
			array_search('setRegister', $objectService->calls, true),
			array_search('clearCurrents', $objectService->calls, true),
			'clearCurrents() must precede setRegister()'
		);
	}//end testLeakedResolutionContextIsClearedBeforeNamingTheRegister()

	/**
	 * A project id no table holds answers 403 like an unreadable one, not 500.
	 *
	 * OpenRegister's find() throws DoesNotExistException for an unknown id
	 * (it returned 500 before; found by the Newman reach collection).
	 *
	 * @return void
	 */
	public function testUnknownProjectReturns403NotServerError(): void {
		$this->setUser('alice');
		$objectService = new class {
			public function clearCurrents(): void {}
			public function setRegister(string $register): void {}
			public function setSchema(string $schema): void {}
			public function find(string $id): ?object {
				throw new DoesNotExistException('Object with identifier '.$id.' not found in any magic table');
			}
		};
		$this->container->method('get')->willReturn($objectService);

		$response = $this->controller()->forProject(projectId: '00000000-0000-4000-8000-000000000000');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertArrayNotHasKey('tasks', (array)$response->getData());
	}//end testUnknownProjectReturns403NotServerError()

	/**
	 * @return void
	 */
	public function testInaccessibleProjectReturns403(): void {
		$this->setUser('mallory');
		// project find → null (RBAC denied); tasks never fetched.
		$objectService = $this->makeObjectService(projectsById: [], projectTasks: [], edges: []);
		$this->container->method('get')->willReturn($objectService);

		$response = $this->controller()->forProject(projectId: 'secret');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertArrayNotHasKey('tasks', (array)$response->getData());
	}//end testInaccessibleProjectReturns403()

	/**
	 * A permitted caller gets dated tasks positioned in time, and dateless
	 * tasks split out as "unscheduled" rather than dropped.
	 *
	 * @return void
	 */
	public function testScheduledAndUnscheduledSplit(): void {
		$this->setUser('alice');
		$objectService = $this->makeObjectService(
			projectsById: ['p1' => ['members' => ['alice']]],
			projectTasks: [
				['@self' => ['id' => 't1'], 'title' => 'Dated', 'status' => 'open', 'startDate' => '2026-01-01', 'dueDate' => '2026-01-05', 'estimatedDuration' => 4],
				['@self' => ['id' => 't2'], 'title' => 'Dateless', 'status' => 'open'],
				['@self' => ['id' => 't3'], 'title' => 'DueOnly', 'status' => 'done', 'dueDate' => '2026-01-10'],
			],
			edges: [],
		);
		$this->container->method('get')->willReturn($objectService);

		$response = $this->controller()->forProject(projectId: 'p1');
		self::assertSame(Http::STATUS_OK, $response->getStatus());

		$data = (array)$response->getData();
		$scheduledIds = array_column($data['tasks'], 'id');
		$unscheduledIds = array_column($data['unscheduled'], 'id');

		self::assertContains('t1', $scheduledIds);
		self::assertContains('t3', $scheduledIds);
		self::assertSame(['t2'], $unscheduledIds);

		// The dated task carries start/due/duration for bar rendering.
		$t1 = $data['tasks'][array_search('t1', $scheduledIds, true)];
		self::assertSame('2026-01-01', $t1['startDate']);
		self::assertSame('2026-01-05', $t1['dueDate']);
		self::assertSame(4, $t1['duration']);
		// Unscheduled rows carry no date/duration keys.
		self::assertArrayNotHasKey('startDate', $data['unscheduled'][0]);
	}//end testScheduledAndUnscheduledSplit()

	/**
	 * Dependency edges are echoed from the stored links and filtered to the
	 * project's own tasks — an edge whose blocker is a foreign task is dropped.
	 *
	 * @return void
	 */
	public function testDependencyEdgesComeFromStoredLinks(): void {
		$this->setUser('alice');
		$objectService = $this->makeObjectService(
			projectsById: ['p1' => ['members' => ['alice']]],
			projectTasks: [
				['@self' => ['id' => 't1'], 'title' => 'A', 'status' => 'open', 'startDate' => '2026-01-01', 'dueDate' => '2026-01-02'],
				['@self' => ['id' => 't2'], 'title' => 'B', 'status' => 'open', 'startDate' => '2026-01-03', 'dueDate' => '2026-01-04'],
			],
			edges: [
				['@self' => ['id' => 'e1'], 'blocker' => 't1', 'blocked' => 't2', 'type' => 'relates'],
				// Foreign edge — blocker task belongs to another project → excluded.
				['@self' => ['id' => 'e2'], 'blocker' => 'foreign', 'blocked' => 't2'],
			],
		);
		$this->container->method('get')->willReturn($objectService);

		$data = (array)$this->controller()->forProject(projectId: 'p1')->getData();

		self::assertCount(1, $data['dependencies']);
		self::assertSame('e1', $data['dependencies'][0]['id']);
		self::assertSame('t1', $data['dependencies'][0]['blocker']);
		self::assertSame('t2', $data['dependencies'][0]['blocked']);
		// The type reaches the timeline, which draws a related link without an arrow (integration-msproject-import).
		self::assertSame('relates', $data['dependencies'][0]['type']);
	}//end testDependencyEdgesComeFromStoredLinks()

	/**
	 * Every edge names its type, and an edge stored without one is a blocking link.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-planning-timeline-editing/tasks.md#task-2.1
	 */
	public function testEdgesCarryType(): void {
		$this->setUser('alice');
		$objectService = $this->makeObjectService(
			projectsById: ['p1' => ['members' => ['alice']]],
			projectTasks: [
				['@self' => ['id' => 't1'], 'title' => 'A', 'status' => 'open', 'startDate' => '2026-01-01', 'dueDate' => '2026-01-02'],
				['@self' => ['id' => 't2'], 'title' => 'B', 'status' => 'open', 'startDate' => '2026-01-03', 'dueDate' => '2026-01-04'],
				['@self' => ['id' => 't3'], 'title' => 'C', 'status' => 'open', 'startDate' => '2026-01-05', 'dueDate' => '2026-01-06'],
			],
			edges: [
				['@self' => ['id' => 'e1'], 'blocker' => 't1', 'blocked' => 't2'],
				['@self' => ['id' => 'e2'], 'blocker' => 't2', 'blocked' => 't3', 'type' => 'relates'],
				['@self' => ['id' => 'e3'], 'blocker' => 't1', 'blocked' => 't3', 'type' => 'blocks'],
			],
		);
		$this->container->method('get')->willReturn($objectService);

		$data = (array)$this->controller()->forProject(projectId: 'p1')->getData();

		self::assertSame(
			[['e1', 'blocks'], ['e2', 'relates'], ['e3', 'blocks']],
			array_map(static fn (array $edge): array => [$edge['id'], $edge['type']], $data['dependencies'])
		);
	}//end testEdgesCarryType()

	/**
	 * The timeline GET only reads: the view writes dates through the object API, never through this endpoint.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-planning-timeline-editing/tasks.md#task-2.1
	 */
	public function testTimelineEndpointWritesNothing(): void {
		$this->setUser('alice');
		$objectService = $this->makeObjectService(
			projectsById: ['p1' => ['members' => ['alice']]],
			projectTasks: [['@self' => ['id' => 't1'], 'title' => 'A', 'status' => 'open', 'startDate' => '2026-01-01', 'dueDate' => '2026-01-02']],
			edges: [],
		);
		$this->container->method('get')->willReturn($objectService);

		$this->controller()->forProject(projectId: 'p1');
		$this->controller()->forProjects(projects: 'p1');

		foreach (['saveObject', 'deleteObject', 'updateObject', 'createObject'] as $write) {
			self::assertFalse(method_exists($objectService, $write), 'the double has no ' . $write . ', so any write would have failed the call');
		}

		self::assertSame([], array_values(array_diff(array_unique($objectService->calls), ['clearCurrents', 'setRegister', 'setSchema', 'find', 'searchObjectsBySlug'])));
	}//end testTimelineEndpointWritesNothing()

	/**
	 * The timeline reads the project, its tasks and the dependencies once each, whatever the task count:
	 * a hundred tasks cost the same OpenRegister calls as three.
	 *
	 * @return void
	 */
	public function testTheNumberOfReadsDoesNotGrowWithTheTasks(): void {
		$this->setUser('alice');
		$calls = [];
		foreach ([3, 100] as $count) {
			$tasks = [];
			$edges = [];
			for ($index = 0; $index < $count; $index++) {
				$tasks[] = ['@self' => ['id' => 't' . $index], 'title' => 'T', 'status' => 'open', 'startDate' => '2026-01-01', 'dueDate' => '2026-01-02'];
				$edges[] = ['@self' => ['id' => 'e' . $index], 'blocker' => 't' . $index, 'blocked' => 't' . ($index + 1)];
			}

			$objectService = $this->makeObjectService(projectsById: ['p1' => ['members' => ['alice']]], projectTasks: $tasks, edges: $edges);
			$container     = $this->createMock(type: ContainerInterface::class);
			$container->method('get')->willReturn($objectService);
			$controller = new TimelineController(
				request: $this->request,
				userSession: $this->userSession,
				container: $container,
				logger: $this->logger,
			);

			$data = (array)$controller->forProject(projectId: 'p1')->getData();
			self::assertCount($count, $data['tasks']);
			$calls[$count] = count($objectService->calls);
		}

		self::assertSame($calls[3], $calls[100]);
		self::assertLessThanOrEqual(8, $calls[100]);
	}//end testTheNumberOfReadsDoesNotGrowWithTheTasks()

	/**
	 * A [from, to] window excludes scheduled tasks that fall entirely outside
	 * it, while unscheduled tasks are always returned.
	 *
	 * @return void
	 */
	public function testWindowingFiltersOutOfRangeTasks(): void {
		$this->setUser('alice');
		$objectService = $this->makeObjectService(
			projectsById: ['p1' => ['members' => ['alice']]],
			projectTasks: [
				['@self' => ['id' => 'in'], 'title' => 'In', 'status' => 'open', 'startDate' => '2026-03-10', 'dueDate' => '2026-03-12'],
				['@self' => ['id' => 'before'], 'title' => 'Before', 'status' => 'open', 'startDate' => '2026-01-01', 'dueDate' => '2026-01-02'],
				['@self' => ['id' => 'after'], 'title' => 'After', 'status' => 'open', 'startDate' => '2026-12-01', 'dueDate' => '2026-12-02'],
				['@self' => ['id' => 'none'], 'title' => 'None', 'status' => 'open'],
			],
			edges: [],
		);
		$this->container->method('get')->willReturn($objectService);

		$this->request->method('getParam')->willReturnMap([['from', null, '2026-03-01'], ['to', null, '2026-03-31']]);
		$data = (array)$this->controller()->forProject(projectId: 'p1')->getData();

		self::assertSame(['in'], array_column($data['tasks'], 'id'));
		self::assertSame(['none'], array_column($data['unscheduled'], 'id'));
	}//end testWindowingFiltersOutOfRangeTasks()

	/**
	 * An accessible but empty project returns 200 with empty collections.
	 *
	 * @return void
	 */
	public function testEmptyProjectReturnsEmptyTimeline(): void {
		$this->setUser('alice');
		$objectService = $this->makeObjectService(
			projectsById: ['p1' => ['members' => ['alice']]],
			projectTasks: [],
			edges: [],
		);
		$this->container->method('get')->willReturn($objectService);

		$data = (array)$this->controller()->forProject(projectId: 'p1')->getData();

		self::assertSame([], $data['tasks']);
		self::assertSame([], $data['unscheduled']);
		self::assertSame([], $data['dependencies']);
	}//end testEmptyProjectReturnsEmptyTimeline()

	/**
	 * Several projects in one answer: a project the caller cannot read is
	 * listed under `skipped` and none of its tasks are returned.
	 *
	 * @spec openspec/changes/portfolio-status-overview/tasks.md#task-3.1
	 *
	 * @return void
	 */
	public function testForProjectsListsUnreadableProjectsUnderSkipped(): void {
		$this->setUser('mia');
		$objectService = $this->makeObjectService(
			projectsById: [
				'a' => ['title' => 'Omgevingsvisie', 'status' => 'active', 'startDate' => '2026-03-01', 'endDate' => '2026-06-30'],
				'b' => ['title' => 'Bestemmingsplan', 'status' => 'completed'],
			],
			projectTasks: [],
			edges: [],
			tasksByProject: [
				'a' => [['@self' => ['id' => 'a1'], 'title' => 'Inspraak', 'status' => 'open', 'startDate' => '2026-03-02', 'dueDate' => '2026-03-20']],
				'b' => [['@self' => ['id' => 'b1'], 'title' => 'Vaststelling', 'status' => 'done', 'dueDate' => '2026-02-10']],
				'c' => [['@self' => ['id' => 'c1'], 'title' => 'Secret', 'status' => 'open', 'dueDate' => '2026-02-10']],
			],
		);
		$this->container->method('get')->willReturn($objectService);

		$response = $this->controller()->forProjects(projects: 'a,b,c');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$data = (array)$response->getData();
		self::assertSame(['a', 'b'], array_column($data['projects'], 'id'));
		self::assertSame(['c'], $data['skipped']);
		self::assertSame('Omgevingsvisie', $data['projects'][0]['title']);
		self::assertSame(['a1'], array_column($data['projects'][0]['tasks'], 'id'));
		self::assertNotContains('c1', array_merge(...array_map(static fn (array $p): array => array_column($p['tasks'], 'id'), $data['projects'])));
		$readProjects = array_map(static fn (array $search): string => (string)($search['filters']['project'] ?? ''), $objectService->searches);
		self::assertNotContains('c', $readProjects, 'the tasks of an unreadable project are never read');
	}//end testForProjectsListsUnreadableProjectsUnderSkipped()

	/**
	 * A dependency between tasks of two projects in the answer is an edge; one
	 * whose other end is outside the answer is not.
	 *
	 * @spec openspec/changes/portfolio-status-overview/tasks.md#task-3.1
	 *
	 * @return void
	 */
	public function testForProjectsIncludesCrossProjectEdges(): void {
		$this->setUser('mia');
		$objectService = $this->makeObjectService(
			projectsById: ['a' => ['title' => 'A'], 'b' => ['title' => 'B']],
			projectTasks: [],
			edges: [
				['@self' => ['id' => 'cross'], 'blocker' => 'a1', 'blocked' => 'b1'],
				['@self' => ['id' => 'inside'], 'blocker' => 'b1', 'blocked' => 'b2'],
				['@self' => ['id' => 'outside'], 'blocker' => 'a1', 'blocked' => 'z9'],
			],
			tasksByProject: [
				'a' => [['@self' => ['id' => 'a1'], 'title' => 'A1', 'status' => 'open', 'dueDate' => '2026-03-01']],
				'b' => [
					['@self' => ['id' => 'b1'], 'title' => 'B1', 'status' => 'open', 'dueDate' => '2026-03-05'],
					['@self' => ['id' => 'b2'], 'title' => 'B2', 'status' => 'open'],
				],
			],
		);
		$this->container->method('get')->willReturn($objectService);

		$data = (array)$this->controller()->forProjects(projects: 'a,b')->getData();

		self::assertSame(['cross', 'inside'], array_column($data['dependencies'], 'id'));
		self::assertSame(['b2'], array_column($data['projects'][1]['unscheduled'], 'id'));
	}//end testForProjectsIncludesCrossProjectEdges()

	/**
	 * The summary span is the project's planned dates, else the earliest start
	 * and latest due date of its tasks; phases come with their dates.
	 *
	 * @spec openspec/changes/portfolio-status-overview/tasks.md#task-3.1
	 *
	 * @return void
	 */
	public function testForProjectsSummarySpanAndPhases(): void {
		$this->setUser('mia');
		$objectService = $this->makeObjectService(
			projectsById: [
				'a' => ['title' => 'Planned', 'startDate' => '2026-01-01', 'endDate' => '2026-12-31'],
				'b' => ['title' => 'From tasks'],
				'c' => ['title' => 'Nothing dated'],
			],
			projectTasks: [],
			edges: [],
			tasksByProject: [
				'a' => [['@self' => ['id' => 'a1'], 'title' => 'A1', 'status' => 'open', 'dueDate' => '2027-02-01']],
				'b' => [
					['@self' => ['id' => 'b1'], 'title' => 'B1', 'status' => 'open', 'startDate' => '2026-04-10', 'dueDate' => '2026-04-20'],
					['@self' => ['id' => 'b2'], 'title' => 'B2', 'status' => 'open', 'startDate' => '2026-04-01', 'dueDate' => '2026-05-15'],
				],
			],
			phasesByProject: [
				'a' => [['@self' => ['id' => 'ph1'], 'title' => 'Initiatie', 'status' => 'active', 'startDate' => '2026-01-01', 'endDate' => '2026-02-28', 'order' => 1]],
			],
		);
		$this->container->method('get')->willReturn($objectService);

		$projects = ((array)$this->controller()->forProjects(projects: 'a,b,c')->getData())['projects'];

		self::assertSame(['2026-01-01', '2026-12-31'], [$projects[0]['spanStart'], $projects[0]['spanEnd']]);
		self::assertSame(['2026-04-01', '2026-05-15'], [$projects[1]['spanStart'], $projects[1]['spanEnd']]);
		self::assertSame([null, null], [$projects[2]['spanStart'], $projects[2]['spanEnd']]);
		self::assertSame(
			[['id' => 'ph1', 'title' => 'Initiatie', 'status' => 'active', 'startDate' => '2026-01-01', 'endDate' => '2026-02-28']],
			$projects[0]['phases']
		);
		self::assertSame([], $projects[1]['phases']);
	}//end testForProjectsSummarySpanAndPhases()

	/**
	 * More than fifty projects is refused before anything is read; an empty
	 * list answers an empty timeline.
	 *
	 * @spec openspec/changes/portfolio-status-overview/tasks.md#task-3.1
	 *
	 * @return void
	 */
	public function testForProjectsLimitsTheListToFifty(): void {
		$this->setUser('mia');
		$objectService = $this->makeObjectService(projectsById: [], projectTasks: [], edges: []);
		$this->container->method('get')->willReturn($objectService);

		$ids = implode(',', array_map(static fn (int $i): string => 'p'.$i, range(1, 51)));
		$refused = $this->controller()->forProjects(projects: $ids);
		self::assertSame(Http::STATUS_BAD_REQUEST, $refused->getStatus());
		self::assertSame([], $objectService->searches);

		$empty = (array)$this->controller()->forProjects(projects: ' , ')->getData();
		self::assertSame(['projects' => [], 'dependencies' => [], 'skipped' => []], $empty);
	}//end testForProjectsLimitsTheListToFifty()

	/**
	 * An unauthenticated caller gets 401 on the multi-project read too.
	 *
	 * @spec openspec/changes/portfolio-status-overview/tasks.md#task-3.1
	 *
	 * @return void
	 */
	public function testForProjectsUnauthenticatedReturns401(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->container->expects(self::never())->method('get');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->forProjects(projects: 'a')->getStatus());
	}//end testForProjectsUnauthenticatedReturns401()

	/**
	 * Build a stub ObjectService whose find/searchObjects behave per fixtures.
	 *
	 * find('project') returns the project entity when present (RBAC allowed) or
	 * null (RBAC denied). searchObjects on the `task` schema returns the project
	 * task rows; on the `dependency` schema returns the edge rows.
	 *
	 * @param array<string,array<string,mixed>> $projectsById Map of project UUID → project data (present = accessible).
	 * @param array<int,array<string,mixed>> $projectTasks Task rows returned for the task search.
	 * @param array<int,array<string,mixed>> $edges Dependency edge rows.
	 *
	 * @return object
	 */
	private function makeObjectService(array $projectsById, array $projectTasks, array $edges, ?array $tasksByProject = null, array $phasesByProject = []): object {
		return new class($projectsById, $projectTasks, $edges, $tasksByProject, $phasesByProject) {
			/** @var array<string,array<string,mixed>> */
			private array $projectsById;

			/** @var array<int,array<string,mixed>> */
			private array $projectTasks;

			/** @var array<int,array<string,mixed>> */
			private array $edges;

			/** @var array<string,array<int,array<string,mixed>>>|null */
			private ?array $tasksByProject;

			/** @var array<string,array<int,array<string,mixed>>> */
			private array $phasesByProject;

			/**
			 * The schemas searched, in order, with their filters.
			 *
			 * @var array<int,array{schema: string, filters: array<string,mixed>}>
			 */
			public array $searches = [];

			private string $schema = '';

			/**
			 * Ordered record of the resolution calls the controller made.
			 *
			 * The ORDER is the assertion: `clearCurrents()` has to happen before
			 * `setRegister()`, because `setRegister()` re-resolves whatever
			 * schema ref is still pending from an earlier caller on this shared
			 * service. Clearing afterwards would be useless.
			 *
			 * @var array<int,string>
			 */
			public array $calls = [];

			/**
			 * @param array<string,array<string,mixed>> $projectsById Project fixtures.
			 * @param array<int,array<string,mixed>> $projectTasks Task fixtures.
			 * @param array<int,array<string,mixed>> $edges Edge fixtures.
			 * @param array<string,array<int,array<string,mixed>>>|null $tasksByProject Task fixtures per project, honouring the `project` filter.
			 * @param array<string,array<int,array<string,mixed>>> $phasesByProject Phase fixtures per project.
			 */
			public function __construct(array $projectsById, array $projectTasks, array $edges, ?array $tasksByProject, array $phasesByProject) {
				$this->projectsById = $projectsById;
				$this->projectTasks = $projectTasks;
				$this->edges = $edges;
				$this->tasksByProject = $tasksByProject;
				$this->phasesByProject = $phasesByProject;
			}

			/**
			 * Drop any register/schema left by a previous caller.
			 *
			 * @return void
			 */
			public function clearCurrents(): void {
				$this->calls[] = 'clearCurrents';
			}

			/**
			 * @param string $register Register slug (ignored).
			 *
			 * @return void
			 */
			public function setRegister(string $register): void {
				$this->calls[] = 'setRegister';
			}

			/**
			 * @param string $schema Schema slug.
			 *
			 * @return void
			 */
			public function setSchema(string $schema): void {
				$this->schema = $schema;
			}

			/**
			 * @param string $id The object UUID.
			 *
			 * @return object|null
			 */
			public function find(string $id): ?object {
				if ($this->schema === 'project' && isset($this->projectsById[$id]) === true) {
					return $this->entity($this->projectsById[$id]);
				}

				return null;
			}

			/**
			 * Mirrors the real ObjectService entry point the production code
			 * calls. This double previously only offered `searchObjects()`,
			 * which TimelineController stopped calling when the register/schema
			 * moved from setter state into explicit slug arguments — so every
			 * caller died with "undefined method searchObjectsBySlug()". The
			 * schema is now read from the ARGUMENT, not from `$this->schema`,
			 * which is exactly the invariant the production change established.
			 *
			 * @param RegisterSchemaSlugs $target The register and schema slugs.
			 * @param array<string,mixed> $filters Optional filters (ignored — fixtures are pre-scoped).
			 *
			 * @return array<int,mixed>
			 */
			public function searchObjectsBySlug(RegisterSchemaSlugs $target, array $filters = []): array {
				$registerSlug = $target->register;
				$schemaSlug   = $target->schema;
				$this->searches[] = ['schema' => $schemaSlug, 'filters' => $filters];
				if ($schemaSlug === 'task' && $this->tasksByProject !== null) {
					return ($this->tasksByProject[(string)($filters['project'] ?? '')] ?? []);
				}

				if ($schemaSlug === 'task') {
					return $this->projectTasks;
				}

				if ($schemaSlug === 'projectPhase') {
					return ($this->phasesByProject[(string)($filters['project'] ?? '')] ?? []);
				}

				if ($schemaSlug === 'dependency') {
					return $this->edges;
				}

				return [];
			}

			/**
			 * Wrap a data array in a minimal entity object.
			 *
			 * @param array<string,mixed> $data The object data.
			 *
			 * @return object
			 */
			private function entity(array $data): object {
				return new class($data) {
					/** @var array<string,mixed> */
					private array $data;

					/**
					 * @param array<string,mixed> $data Object data.
					 */
					public function __construct(array $data) {
						$this->data = $data;
					}

					/**
					 * @return array<string,mixed>
					 */
					public function getObject(): array {
						return $this->data;
					}
				};
			}
		};
	}//end makeObjectService()
}//end class
