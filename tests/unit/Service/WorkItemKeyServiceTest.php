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
 * The key service without OpenRegister to write to.
 */
class WorkItemKeyServiceTest extends TestCase {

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
