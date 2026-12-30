<?php

/**
 * WorkItemKeyService tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

require_once __DIR__ . '/../Support/InMemoryLockingProvider.php';

use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use OCA\Planninq\Service\WorkItemKeyService;
use OCA\Planninq\Tests\Support\FunctionShadow;
use OCA\Planninq\Tests\Unit\Support\InMemoryLockingProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The key service without OpenRegister to write to, and its bulk reservations.
 */
class WorkItemKeyServiceTest extends TestCase {

	/**
	 * An ObjectService double recording the counter values the project saves write.
	 *
	 * @return object
	 */
	private function countingObjectService(): object {
		return new class {
			/**
			 * The counter value of each project save.
			 *
			 * @var list<int|null>
			 */
			public array $counters = [];

			/**
			 * Record a save.
			 *
			 * @param array $object        The data.
			 * @param mixed $options       The save options.
			 * @param bool  $_rbac         Whether RBAC applies.
			 * @param bool  $_multitenancy Whether multitenancy applies.
			 *
			 * @return array
			 */
			public function saveObject(array $object, mixed $options, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->counters[] = ($object['nextTaskNumber'] ?? null);
				return $object;
			}
		};
	}//end countingObjectService()

	/**
	 * The key service over a project with this data and an ObjectService double.
	 *
	 * @param array|null $project       The stored project, null when there is none.
	 * @param object     $objectService The ObjectService double.
	 * @param int|null   $reads         How often the project may be read, null for any.
	 *
	 * @return WorkItemKeyService
	 */
	private function keyService(?array $project, object $objectService, ?int $reads = null): WorkItemKeyService {
		$membership = $this->createMock(ProjectMembershipServiceInterface::class);
		$membership->method('isAvailable')->willReturn(true);
		$read = $membership->expects($reads === null ? $this->any() : $this->exactly($reads))->method('objectData');
		$read->willReturn($project);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		return new WorkItemKeyService(membership: $membership, container: $container, locking: new InMemoryLockingProvider(), logger: $this->createMock(LoggerInterface::class));
	}//end keyService()

	/**
	 * A bulk write takes its numbers in one counter write and hands them out in order; after it, a create takes its own.
	 *
	 * @return void
	 */
	public function testABulkWriteReservesItsKeysInOneCounterWrite(): void {
		$objects = $this->countingObjectService();
		$keys    = $this->keyService(project: ['key' => 'verg', 'nextTaskNumber' => 7], objectService: $objects);

		$handedOut = $keys->withKeysReserved(
			reservation: ['project' => 'p-1', 'count' => 3],
			work: static fn (): array => [$keys->nextTaskKey(projectId: 'p-1'), $keys->nextTaskKey(projectId: 'p-1'), $keys->nextTaskKey(projectId: 'p-1')]
		);

		$this->assertSame(['VERG-7', 'VERG-8', 'VERG-9'], $handedOut);
		$this->assertSame([10], $objects->counters, 'one counter write for the three');

		$this->assertSame('VERG-7', $keys->nextTaskKey(projectId: 'p-1'), 'outside the bulk write the counter is read again');
		$this->assertCount(2, $objects->counters);
	}//end testABulkWriteReservesItsKeysInOneCounterWrite()

	/**
	 * A project without a key is read once for the whole bulk write, and its tasks get no key.
	 *
	 * @return void
	 */
	public function testAKeylessProjectIsReadOnceForTheBulkWrite(): void {
		$objects = $this->countingObjectService();
		$keys    = $this->keyService(project: ['title' => 'No key'], objectService: $objects, reads: 1);

		$handedOut = $keys->withKeysReserved(
			reservation: ['project' => 'p-2', 'count' => 2],
			work: static fn (): array => [$keys->nextTaskKey(projectId: 'p-2'), $keys->nextTaskKey(projectId: 'p-2')]
		);

		$this->assertSame([null, null], $handedOut);
		$this->assertSame([], $objects->counters);
	}//end testAKeylessProjectIsReadOnceForTheBulkWrite()

	/**
	 * A write of one task reserves nothing up front; the create numbers itself.
	 *
	 * @return void
	 */
	public function testASingleCreateReservesNothingUpFront(): void {
		$objects = $this->countingObjectService();
		$keys    = $this->keyService(project: ['key' => 'VERG', 'nextTaskNumber' => 4], objectService: $objects, reads: 0);

		$this->assertSame('done', $keys->withKeysReserved(reservation: ['project' => 'p-3', 'count' => 1], work: static fn (): string => 'done'));
		$this->assertSame([], $objects->counters);
	}//end testASingleCreateReservesNothingUpFront()

	/**
	 * Without OpenRegister the key is still handed out, the counter is not written, and that is logged.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheCounterIsNotWritten(): void {
		$membership = $this->createMock(ProjectMembershipServiceInterface::class);
		$membership->method('isAvailable')->willReturn(false);
		$membership->method('objectData')->willReturn(['key' => 'verg', 'nextTaskNumber' => 7]);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Planninq: OpenRegister is not installed; task numbers not written',
			['schema' => 'project']
		);

		$keys = new WorkItemKeyService(membership: $membership, container: $container, locking: new InMemoryLockingProvider(), logger: $logger);

		$this->assertSame('VERG-7', $keys->nextTaskKey(projectId: 'p-1'));
	}//end testWithoutOpenRegisterTheCounterIsNotWritten()

	/**
	 * Drop the class_exists override.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * An ObjectService double that bulk-merges, answering each merge with this many rows written.
	 *
	 * @param int $written The rows each merge reports as updated.
	 *
	 * @return object
	 */
	private function mergingObjectService(int $written): object {
		return new class ($written) {
			/**
			 * The rows of each bulk merge.
			 *
			 * @var list<array>
			 */
			public array $merges = [];

			/**
			 * The counter value of each full project save.
			 *
			 * @var list<int|null>
			 */
			public array $counters = [];

			/**
			 * Constructor.
			 *
			 * @param int $written The rows each merge reports as updated.
			 */
			public function __construct(private int $written) {
			}

			/**
			 * Record a bulk merge.
			 *
			 * @param array $objects       The rows.
			 * @param mixed $options       The bulk options.
			 * @param bool  $_rbac         Whether RBAC applies.
			 * @param bool  $_multitenancy Whether multitenancy applies.
			 *
			 * @return array
			 */
			public function saveObjects(array $objects, mixed $options, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->merges[] = $objects;
				return ['statistics' => ['updated' => $this->written]];
			}

			/**
			 * Record a full save.
			 *
			 * @param array $object        The data.
			 * @param mixed $options       The save options.
			 * @param bool  $_rbac         Whether RBAC applies.
			 * @param bool  $_multitenancy Whether multitenancy applies.
			 *
			 * @return array
			 */
			public function saveObject(array $object, mixed $options, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->counters[] = ($object['nextTaskNumber'] ?? null);
				return $object;
			}
		};
	}//end mergingObjectService()

	/**
	 * A create writes only the counter field onto the project, in one merge, and saves no whole project.
	 *
	 * @return void
	 */
	public function testTheCounterIsMergedAsOneField(): void {
		$objects = $this->mergingObjectService(written: 1);
		$keys    = $this->keyService(project: ['key' => 'verg', 'title' => 'Vergunningen', 'nextTaskNumber' => 4], objectService: $objects);

		$this->assertSame('VERG-4', $keys->nextTaskKey(projectId: 'p-1'));
		$this->assertSame([[['id' => 'p-1', 'nextTaskNumber' => 5]]], $objects->merges);
		$this->assertSame([], $objects->counters, 'no full save of the project');
	}//end testTheCounterIsMergedAsOneField()

	/**
	 * A merge that writes nothing falls back to the full save of the project, so the counter still moves.
	 *
	 * @return void
	 */
	public function testARefusedMergeFallsBackToTheFullSave(): void {
		$objects = $this->mergingObjectService(written: 0);
		$keys    = $this->keyService(project: ['key' => 'verg', 'nextTaskNumber' => 4], objectService: $objects);

		$this->assertSame('VERG-4', $keys->nextTaskKey(projectId: 'p-1'));
		$this->assertCount(1, $objects->merges);
		$this->assertSame([5], $objects->counters);
	}//end testARefusedMergeFallsBackToTheFullSave()

	/**
	 * A merge that throws falls back to the full save of the project, and the failure is logged.
	 *
	 * @return void
	 */
	public function testAThrowingMergeFallsBackToTheFullSave(): void {
		$objects = new class {
			/**
			 * The counter value of each full project save.
			 *
			 * @var list<int|null>
			 */
			public array $counters = [];

			/**
			 * Fail the bulk merge.
			 *
			 * @param array $objects       The rows.
			 * @param mixed $options       The bulk options.
			 * @param bool  $_rbac         Whether RBAC applies.
			 * @param bool  $_multitenancy Whether multitenancy applies.
			 *
			 * @return array
			 */
			public function saveObjects(array $objects, mixed $options, bool $_rbac = true, bool $_multitenancy = true): array {
				throw new \RuntimeException('bulk save unavailable');
			}

			/**
			 * Record a full save.
			 *
			 * @param array $object        The data.
			 * @param mixed $options       The save options.
			 * @param bool  $_rbac         Whether RBAC applies.
			 * @param bool  $_multitenancy Whether multitenancy applies.
			 *
			 * @return array
			 */
			public function saveObject(array $object, mixed $options, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->counters[] = ($object['nextTaskNumber'] ?? null);
				return $object;
			}
		};
		$membership = $this->createMock(ProjectMembershipServiceInterface::class);
		$membership->method('isAvailable')->willReturn(true);
		$membership->method('objectData')->willReturn(['key' => 'verg', 'nextTaskNumber' => 4]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$warnings = [];
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(static function (string $message) use (&$warnings): void {
			$warnings[] = $message;
		});
		$keys = new WorkItemKeyService(membership: $membership, container: $container, locking: new InMemoryLockingProvider(), logger: $logger);

		$this->assertSame('VERG-4', $keys->nextTaskKey(projectId: 'p-1'));
		$this->assertSame([5], $objects->counters);
		$this->assertContains('Planninq: the counter merge failed; saving the project instead', $warnings);
	}//end testAThrowingMergeFallsBackToTheFullSave()

	/**
	 * An OpenRegister without the system-operation scope still gets the write, unscoped, and that is logged.
	 *
	 * @return void
	 */
	public function testWithoutTheSystemScopeTheWriteGoesThroughUnscoped(): void {
		$membership = $this->createMock(ProjectMembershipServiceInterface::class);
		$membership->method('isAvailable')->willReturn(true);
		$objectService = new class {
			/**
			 * The saves, as [object, rbac, multitenancy].
			 *
			 * @var list<array{0: array, 1: bool, 2: bool}>
			 */
			public array $saved = [];

			/**
			 * Record a save.
			 *
			 * @param array $object        The data.
			 * @param mixed $options       The save options.
			 * @param bool  $_rbac         Whether RBAC applies.
			 * @param bool  $_multitenancy Whether multitenancy applies.
			 *
			 * @return array
			 */
			public function saveObject(array $object, mixed $options, bool $_rbac=true, bool $_multitenancy=true): array {
				$this->saved[] = [$object, $_rbac, $_multitenancy];
				return $object;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\\OpenRegister\\Service\\ObjectService')->willReturn($objectService);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Planninq: OpenRegister has no system-operation scope; task numbers written without it',
			['schema' => 'task']
		);
		FunctionShadow::override(
			'class_exists',
			static fn (array $args, callable $real): bool => ($args[0] === 'OCA\\OpenRegister\\Service\\SystemOperationContext' ? false : $real(...$args))
		);
		FunctionShadow::override(
			'interface_exists',
			static fn (array $args, callable $real): bool => ($args[0] === 'OCA\\OpenRegister\\Kernel\\Contracts\\SystemOperationContextInterface' ? false : $real(...$args))
		);

		$keys = new WorkItemKeyService(membership: $membership, container: $container, locking: new InMemoryLockingProvider(), logger: $logger);
		(new ReflectionMethod(WorkItemKeyService::class, 'writeAsSystem'))->invoke($keys, ['schema' => 'task', 'uuid' => 't-1'], ['key' => 'VERG-8']);

		$this->assertSame([[['key' => 'VERG-8'], false, false]], $objectService->saved);
	}//end testWithoutTheSystemScopeTheWriteGoesThroughUnscoped()
}//end class
