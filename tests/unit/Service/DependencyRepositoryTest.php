<?php

/**
 * Tests for DependencyRepository: how dependency edges and project tasks are read from OpenRegister.
 *
 * @category Tests
 * @package  OCA\Planninq\Tests\Unit\Service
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

namespace OCA\Planninq\Tests\Unit\Service;

use OCA\Planninq\Exception\DependencyValidationException;
use OCA\Planninq\Service\DependencyRepository;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for DependencyRepository.
 */
#[CoversClass(DependencyRepository::class)]
#[UsesClass(\OCA\Planninq\Exception\DependencyValidationException::class)]
class DependencyRepositoryTest extends TestCase {

	/**
	 * Build the repository over a container and an app manager.
	 *
	 * @param bool        $installed Whether OpenRegister is installed.
	 * @param object|null $service   What the container returns, null for a container that throws.
	 *
	 * @return DependencyRepository
	 */
	private function repository(bool $installed, ?object $service=null): DependencyRepository {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn($installed);

		$container = $this->createMock(ContainerInterface::class);
		if ($service === null) {
			$container->method('get')->willThrowException(new \RuntimeException('no service'));
		} else {
			$container->method('get')->willReturn($service);
		}

		return new DependencyRepository(
			container: $container,
			logger: $this->createMock(LoggerInterface::class),
			appManager: $appManager,
		);
	}//end repository()

	/**
	 * An object service double answering the searches with the rows it was given.
	 *
	 * @param array<string, mixed> $tasks The answer to a task search.
	 * @param array<string, mixed> $edges The answer to an edge search.
	 *
	 * @return object
	 */
	private function service(mixed $tasks=[], mixed $edges=[]): object {
		return new class($tasks, $edges) {
			/** @var array<int, array<string, mixed>> */
			public array $calls = [];

			public function __construct(private mixed $tasks, private mixed $edges)
			{
			}

			public function searchObjectsBySlug(object $target, array $filters=[], bool $_rbac=true, bool $_multitenancy=true): mixed
			{
				$this->calls[] = ['schema' => $target->schema, 'filters' => $filters, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				return ($target->schema === 'task') ? $this->tasks : $this->edges;
			}
		};
	}//end service()

	/**
	 * Without OpenRegister installed the repository refuses before it touches the container.
	 *
	 * @return void
	 */
	public function testObjectServiceRefusesWhenOpenRegisterIsNotInstalled(): void {
		try {
			$this->repository(installed: false, service: $this->service())->objectService();
			$this->fail('Expected the unavailable refusal.');
		} catch (DependencyValidationException $e) {
			$this->assertSame(DependencyValidationException::CODE_UNAVAILABLE, $e->getCode());
			$this->assertSame('OpenRegister is not available.', $e->getMessage());
		}
	}//end testObjectServiceRefusesWhenOpenRegisterIsNotInstalled()

	/**
	 * A container that cannot produce the service is reported as unavailable, not as a crash.
	 *
	 * @return void
	 */
	public function testObjectServiceRefusesWhenTheContainerFails(): void {
		$this->expectException(DependencyValidationException::class);
		$this->expectExceptionCode(DependencyValidationException::CODE_UNAVAILABLE);

		$this->repository(installed: true, service: null)->objectService();
	}//end testObjectServiceRefusesWhenTheContainerFails()

	/**
	 * An installed OpenRegister hands back the container's object service.
	 *
	 * @return void
	 */
	public function testObjectServiceReturnsTheContainersService(): void {
		$service = $this->service();

		$this->assertSame($service, $this->repository(installed: true, service: $service)->objectService());
	}//end testObjectServiceReturnsTheContainersService()

	/**
	 * An empty task id is not looked up at all.
	 *
	 * @return void
	 */
	public function testFetchTaskWithoutAnIdReturnsNull(): void {
		$this->assertNull($this->repository(installed: true)->fetchTask(objectService: new \stdClass(), taskId: ''));
	}//end testFetchTaskWithoutAnIdReturnsNull()

	/**
	 * Task ids come out of entities, rows with an id and the paged result shape, and rows without an id are dropped.
	 *
	 * @return void
	 */
	public function testFetchProjectTaskIdsReadsEveryRowShapeAndDropsRowsWithoutAnId(): void {
		$entity = new class {
			public function getUuid(): string
			{
				return 'task-1';
			}
		};
		$service = $this->service(tasks: ['results' => [$entity, ['@self' => ['id' => 'task-2']], ['title' => 'no id'], 'junk']]);

		$ids = $this->repository(installed: true)->fetchProjectTaskIds(objectService: $service, projectId: 'proj-a');

		$this->assertSame(['task-1', 'task-2'], $ids);
		$this->assertSame('task', $service->calls[0]['schema']);
		$this->assertSame(['project' => 'proj-a'], $service->calls[0]['filters']);
	}//end testFetchProjectTaskIdsReadsEveryRowShapeAndDropsRowsWithoutAnId()

	/**
	 * A search that answers nothing usable gives no task ids.
	 *
	 * @return void
	 */
	public function testFetchProjectTaskIdsIsEmptyForAnUnusableAnswer(): void {
		$ids = $this->repository(installed: true)->fetchProjectTaskIds(objectService: $this->service(tasks: null), projectId: 'proj-a');

		$this->assertSame([], $ids);
	}//end testFetchProjectTaskIdsIsEmptyForAnUnusableAnswer()

	/**
	 * Every edge is read as the system, and an edge carries its row id in `id`.
	 *
	 * @return void
	 */
	public function testFetchAllEdgesReadsEveryEdgeAsTheSystemWithItsId(): void {
		$service = $this->service(edges: [
			['@self' => ['id' => 'e1'], 'blocker' => 'a', 'blocked' => 'b'],
			['@self' => ['id' => 'e2'], 'blocker' => 'b', 'blocked' => 'c'],
		]);

		$edges = $this->repository(installed: true)->fetchAllEdges(objectService: $service);

		$this->assertCount(2, $edges);
		$this->assertSame('e1', $edges[0]['id']);
		$this->assertSame('b', $edges[1]['blocker']);
		$this->assertSame('dependency', $service->calls[0]['schema']);
		$this->assertFalse($service->calls[0]['rbac']);
		$this->assertFalse($service->calls[0]['multitenancy']);
	}//end testFetchAllEdgesReadsEveryEdgeAsTheSystemWithItsId()

	/**
	 * Only the edges whose blocker is a task of the project are kept.
	 *
	 * @return void
	 */
	public function testFetchProjectEdgesKeepsOnlyEdgesBlockedByATaskOfTheProject(): void {
		$service = $this->service(
			tasks: [['@self' => ['id' => 't1']], ['@self' => ['id' => 't2']]],
			edges: [
				['@self' => ['id' => 'e1'], 'blocker' => 't1', 'blocked' => 'x'],
				['@self' => ['id' => 'e2'], 'blocker' => 'other', 'blocked' => 't2'],
				['@self' => ['id' => 'e3'], 'blocked' => 't1'],
			]
		);

		$edges = $this->repository(installed: true)->fetchProjectEdges(objectService: $service, projectId: 'proj-a');

		$this->assertSame(['e1'], array_column($edges, 'id'));
	}//end testFetchProjectEdgesKeepsOnlyEdgesBlockedByATaskOfTheProject()

	/**
	 * A project without tasks has no edges, and the edges are not even read.
	 *
	 * @return void
	 */
	public function testFetchProjectEdgesIsEmptyWhenTheProjectHasNoTasks(): void {
		$service = $this->service(tasks: [], edges: [['@self' => ['id' => 'e1'], 'blocker' => 't1']]);

		$this->assertSame([], $this->repository(installed: true)->fetchProjectEdges(objectService: $service, projectId: 'proj-a'));
		$this->assertCount(1, $service->calls);
	}//end testFetchProjectEdgesIsEmptyWhenTheProjectHasNoTasks()
}//end class
