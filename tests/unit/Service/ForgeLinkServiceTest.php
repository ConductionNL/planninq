<?php

/**
 * ForgeLinkService tests: reading every link and removing one.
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

use OCA\Planninq\Service\ForgeLinkService;
use OCA\Planninq\Service\ProjectMembershipService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The code-link reads and deletes, as the system.
 */
class ForgeLinkServiceTest extends TestCase {

	/**
	 * Every code link is read through the membership service, unfiltered.
	 *
	 * @return void
	 */
	public function testAllReadsEveryCodeLink(): void {
		$rows       = [['id' => 'l-1', 'data' => ['forgeId' => 'github:acme/portal#42']]];
		$membership = $this->createMock(ProjectMembershipService::class);
		$membership->expects($this->once())->method('rows')->with('forgeLink', [])->willReturn($rows);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ProjectMembershipService::class)->willReturn($membership);

		$this->assertSame($rows, (new ForgeLinkService(container: $container, logger: new NullLogger()))->all());
	}//end testAllReadsEveryCodeLink()

	/**
	 * A container without the membership service is refused.
	 *
	 * @return void
	 */
	public function testAllWithoutTheMembershipServiceIsRefused(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn(new \stdClass());

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('ProjectMembershipService is not available.');
		(new ForgeLinkService(container: $container, logger: new NullLogger()))->all();
	}//end testAllWithoutTheMembershipServiceIsRefused()

	/**
	 * A delete OpenRegister refuses is logged and answered with false.
	 *
	 * @return void
	 */
	public function testARefusedRemoveIsLoggedAndFalse(): void {
		$objects = new class {
			/**
			 * @param mixed ...$args The deletion.
			 *
			 * @return never
			 */
			public function deleteObject(mixed ...$args): never {
				throw new RuntimeException('locked');
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\\OpenRegister\\Service\\ObjectService')->willReturn($objects);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Planninq: could not replace a code link',
			['object' => 'l-1', 'exception' => 'locked']
		);

		$this->assertFalse((new ForgeLinkService(container: $container, logger: $logger))->remove(id: 'l-1'));
	}//end testARefusedRemoveIsLoggedAndFalse()
}//end class
