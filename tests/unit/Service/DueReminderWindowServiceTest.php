<?php

/**
 * Tests for DueReminderWindowService: the lead time reaches the live task schema's rule.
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

use OCA\Planninq\Service\DueReminderWindowService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/task-notifications/spec.md
 */
class DueReminderWindowServiceTest extends TestCase {
	private const MAPPER = 'OCA\OpenRegister\Db\SchemaMapper';

	/**
	 * A configuration that carries the taskDueSoon rule.
	 *
	 * @return array<string,mixed>
	 */
	private function configurationWithRule(): array {
		return ['x-openregister-notifications' => ['taskDueSoon' => ['trigger' => ['filter' => ['dueDate' => ['operator' => 'withinNext', 'value' => 'PT24H']]]]]];
	}

	/**
	 * The service wired to an installed (or missing) OpenRegister and the given mapper.
	 */
	private function service(bool $installed, ?object $mapper, ?LoggerInterface $logger = null): DueReminderWindowService {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->with('openregister')->willReturn($installed);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(self::MAPPER)->willReturn($mapper);

		return new DueReminderWindowService($apps, $container, ($logger ?? $this->createMock(LoggerInterface::class)));
	}

	/**
	 * A schema double that remembers the configuration it was given.
	 */
	private function schema(array $configuration): object {
		return new class($configuration) {
			public function __construct(
				public array $configuration,
			) {
			}

			public function getConfiguration(): array {
				return $this->configuration;
			}

			public function setConfiguration(array $configuration): void {
				$this->configuration = $configuration;
			}
		};
	}

	/**
	 * A mapper double returning the given schemas and counting updates.
	 *
	 * @param array<int,object>|mixed $schemas What findBySlug answers.
	 */
	private function mapper(mixed $schemas): object {
		return new class($schemas) {
			public int $updates = 0;

			public function __construct(
				private mixed $schemas,
			) {
			}

			public function findBySlug(string $slug): mixed {
				return $this->schemas;
			}

			public function update(object $schema): void {
				$this->updates++;
			}
		};
	}

	public function testLeadHoursBecomeAnIsoDuration(): void {
		$service = $this->service(installed: true, mapper: null);

		$this->assertSame('PT24H', $service->leadHoursToDuration(24));
		$this->assertSame('PT72H', $service->leadHoursToDuration(72));
	}

	public function testPatchWritesTheLeadTimeIntoTheDueSoonRule(): void {
		$schema = $this->schema($this->configurationWithRule());
		$mapper = $this->mapper([$schema]);

		$this->service(installed: true, mapper: $mapper)->patch(48);

		$filter = $schema->configuration['x-openregister-notifications']['taskDueSoon']['trigger']['filter']['dueDate'];
		$this->assertSame(['operator' => 'withinNext', 'value' => 'PT48H'], $filter);
		$this->assertSame(1, $mapper->updates);
	}

	public function testPatchDoesNothingWhenOpenRegisterIsNotInstalled(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info');
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturn(false);

		(new DueReminderWindowService($apps, $container, $logger))->patch(24);
	}

	public function testPatchSkipsWhenThereIsNoTaskSchema(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('task schema not found'));
		$mapper = $this->mapper([]);

		$this->service(installed: true, mapper: $mapper, logger: $logger)->patch(24);

		$this->assertSame(0, $mapper->updates);
	}

	public function testPatchSkipsWhenTheSchemaLookupIsNotAList(): void {
		$mapper = $this->mapper(null);

		$this->service(installed: true, mapper: $mapper)->patch(24);

		$this->assertSame(0, $mapper->updates);
	}

	public function testPatchLeavesASchemaWithoutTheRuleAlone(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('taskDueSoon rule not present'));
		$schema = $this->schema(['other' => true]);
		$mapper = $this->mapper([$schema]);

		$this->service(installed: true, mapper: $mapper, logger: $logger)->patch(24);

		$this->assertSame(['other' => true], $schema->configuration);
		$this->assertSame(0, $mapper->updates);
	}

	public function testPatchLogsAndSwallowsAFailure(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('failed to patch'), ['exception' => 'boom']);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturn(true);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('boom'));

		(new DueReminderWindowService($apps, $container, $logger))->patch(24);
	}
}
