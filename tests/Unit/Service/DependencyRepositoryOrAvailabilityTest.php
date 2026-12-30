<?php

/**
 * Unit tests for the dependency repository's availability checks.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Service
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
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
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins that OpenRegister's absence is reported cleanly and an empty task id reads nothing.
 */
#[CoversClass(\OCA\Planninq\Service\DependencyRepository::class)]
#[UsesClass(\OCA\Planninq\Exception\DependencyValidationException::class)]
class DependencyRepositoryOrAvailabilityTest extends TestCase {

	/**
	 * The container.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface $container;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The app manager.
	 *
	 * @var IAppManager&MockObject
	 */
	private IAppManager $appManager;

	/**
	 * The repository under test.
	 *
	 * @var DependencyRepository
	 */
	private DependencyRepository $repository;

	/**
	 * Build the repository over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->container  = $this->createMock(ContainerInterface::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$this->repository = new DependencyRepository($this->container, $this->logger, $this->appManager);
	}//end setUp()

	/**
	 * Without OpenRegister installed the container is never asked and the error is logged.
	 *
	 * @return void
	 */
	public function testObjectServiceRefusesWhenOpenRegisterIsNotInstalled(): void {
		$this->appManager->method('isInstalled')->with('openregister')->willReturn(false);
		$this->container->expects($this->never())->method('get');
		$this->logger->expects($this->once())->method('error');

		try {
			$this->repository->objectService();
			$this->fail('Expected a DependencyValidationException.');
		} catch (DependencyValidationException $e) {
			$this->assertSame(DependencyValidationException::CODE_UNAVAILABLE, $e->getCode());
			$this->assertSame('OpenRegister is not available.', $e->getMessage());
		}
	}//end testObjectServiceRefusesWhenOpenRegisterIsNotInstalled()

	/**
	 * An installed but broken OpenRegister answers the same unavailable error.
	 *
	 * @return void
	 */
	public function testObjectServiceReportsABrokenContainerAsUnavailable(): void {
		$this->appManager->method('isInstalled')->willReturn(true);
		$this->container->method('get')->willThrowException(new RuntimeException('boom'));
		$this->logger->expects($this->once())->method('error');

		$this->expectException(DependencyValidationException::class);
		$this->expectExceptionCode(DependencyValidationException::CODE_UNAVAILABLE);

		$this->repository->objectService();
	}//end testObjectServiceReportsABrokenContainerAsUnavailable()

	/**
	 * An installed OpenRegister hands back its object service from the container.
	 *
	 * @return void
	 */
	public function testObjectServiceReturnsTheContainersService(): void {
		$service = new \stdClass();
		$this->appManager->method('isInstalled')->willReturn(true);
		$this->container->expects($this->once())
			->method('get')
			->with('OCA\\OpenRegister\\Service\\ObjectService')
			->willReturn($service);

		$this->assertSame($service, $this->repository->objectService());
	}//end testObjectServiceReturnsTheContainersService()

	/**
	 * An empty task id reads nothing from the object service.
	 *
	 * @return void
	 */
	public function testFetchTaskWithEmptyIdReturnsNullWithoutReading(): void {
		$service = new class() {
			/**
			 * Calls the repository made.
			 *
			 * @var array<int, string>
			 */
			public array $calls = [];

			/**
			 * Records a register selection.
			 *
			 * @param string $register The register.
			 *
			 * @return void
			 */
			public function setRegister(string $register): void {
				$this->calls[] = 'setRegister';
			}

			/**
			 * Records a find.
			 *
			 * @return null
			 */
			public function find(): null {
				$this->calls[] = 'find';
				return null;
			}
		};

		$this->assertNull($this->repository->fetchTask($service, ''));
		$this->assertSame([], $service->calls);
	}//end testFetchTaskWithEmptyIdReturnsNullWithoutReading()
}//end class
