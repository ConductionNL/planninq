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
use OCA\Planninq\Tests\Unit\Support\InMemoryLockingProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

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
}//end class
