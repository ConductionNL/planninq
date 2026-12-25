<?php

/**
 * Scenario test: an admin changes the due-date reminder lead time.
 *
 * @category Test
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

use DateInterval;
use DateTimeImmutable;
use OCA\Planninq\Service\CreationPolicyService;
use OCA\Planninq\Service\DueReminderWindowService;
use OCA\Planninq\Service\ProjectPolicySchemaService;
use OCA\Planninq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Saving a new lead time through the admin settings stores it and moves the
 * live `taskDueSoon` rule window, so a task due inside the new window counts
 * as due-soon on the next evaluation.
 */
#[CoversClass(\OCA\Planninq\Service\SettingsService::class)]
#[CoversClass(\OCA\Planninq\Service\DueReminderWindowService::class)]
#[UsesClass(\OCA\Planninq\Service\CreationPolicyService::class)]
#[UsesClass(\OCA\Planninq\Service\ProjectPolicySchemaService::class)]
#[UsesClass(\OCA\Planninq\Service\SettingValueValidator::class)]
class LeadTimeChangeScenarioTest extends TestCase {

	/**
	 * App config values written during the test, by key.
	 *
	 * @var array<string,string>
	 */
	private array $stored = [];

	/**
	 * Schemas handed to SchemaMapper::update().
	 *
	 * @var array<int,object>
	 */
	private array $updated = [];

	/**
	 * Saving 48 hours stores the value and patches the live rule to PT48H,
	 * which makes a task due in 30 hours fall inside the due-soon window
	 * (it did not under the old 24-hour window).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/task-notifications/spec.md#scenario-admin-changes-the-lead-time
	 */
	public function testAdminChangesTheLeadTime(): void {
		$schema  = $this->taskSchema(window: 'PT24H');
		$service = $this->service(schema: $schema);

		$service->updateSettings(['due_reminder_lead_hours' => '48']);

		// THEN due_reminder_lead_hours = 48 is stored via IAppConfig.
		self::assertSame(expected: '48', actual: ($this->stored['due_reminder_lead_hours'] ?? null));

		// AND the live taskDueSoon rule's window is updated to 48 hours.
		self::assertCount(expectedCount: 1, haystack: $this->updated);
		$filter = $schema->getConfiguration()['x-openregister-notifications']['taskDueSoon']['trigger']['filter']['dueDate'];
		self::assertSame(expected: ['operator' => 'withinNext', 'value' => 'PT48H'], actual: $filter);
		self::assertSame(
			expected: ['channel' => 'notification'],
			actual: $schema->getConfiguration()['x-openregister-notifications']['taskDueSoon']['deliver'],
			message: 'The rest of the rule is left as it was'
		);

		// AND a task due in 30 hours is now inside the due-soon window.
		$now = new DateTimeImmutable('2026-12-19T12:00:00Z');
		$due = $now->add(new DateInterval('PT30H'));
		self::assertTrue($due <= $now->add(new DateInterval($filter['value'])), 'due in 30h is within the new window');
		self::assertFalse($due <= $now->add(new DateInterval('PT24H')), 'due in 30h was outside the old window');

	}//end testAdminChangesTheLeadTime()

	/**
	 * A rejected lead time leaves both the stored value and the live rule alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/task-notifications/spec.md#scenario-admin-changes-the-lead-time
	 */
	public function testRejectedLeadTimeDoesNotMoveTheWindow(): void {
		$schema  = $this->taskSchema(window: 'PT24H');
		$service = $this->service(schema: $schema);

		$service->updateSettings(['due_reminder_lead_hours' => '1000']);

		self::assertArrayNotHasKey(key: 'due_reminder_lead_hours', array: $this->stored);
		self::assertSame(expected: [], actual: $this->updated);
		self::assertSame(
			expected: 'PT24H',
			actual: $schema->getConfiguration()['x-openregister-notifications']['taskDueSoon']['trigger']['filter']['dueDate']['value']
		);

	}//end testRejectedLeadTimeDoesNotMoveTheWindow()

	/**
	 * The settings service wired to a recording app config and a fake OpenRegister schema mapper.
	 *
	 * @param object $schema The live task schema.
	 *
	 * @return SettingsService
	 */
	private function service(object $schema): SettingsService {
		$appConfig = $this->createMock(type: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->stored[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);

		$appManager = $this->createMock(type: IAppManager::class);
		$appManager->method('isInstalled')->willReturn(true);

		$mapper    = $this->schemaMapper(schema: $schema);
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => ($id === 'OCA\OpenRegister\Db\SchemaMapper') ? $mapper : throw new \RuntimeException('unexpected service ' . $id)
		);

		$logger      = $this->createMock(type: LoggerInterface::class);
		$userSession = $this->createMock(type: IUserSession::class);

		return new SettingsService(
			appConfig: $appConfig,
			config: $this->createMock(type: IConfig::class),
			appManager: $appManager,
			container: $container,
			userSession: $userSession,
			logger: $logger,
			dueReminderWindow: new DueReminderWindowService(appManager: $appManager, container: $container, logger: $logger),
			policySchema: new ProjectPolicySchemaService(appManager: $appManager, container: $container, logger: $logger),
			creationPolicy: new CreationPolicyService(
				appConfig: $appConfig,
				groupManager: $this->createMock(type: IGroupManager::class),
				userSession: $userSession,
			),
		);

	}//end service()

	/**
	 * A fake OpenRegister SchemaMapper that serves one task schema and records updates.
	 *
	 * @param object $schema The task schema.
	 *
	 * @return object
	 */
	private function schemaMapper(object $schema): object {
		$test = $this;
		return new class ($schema, $test) {
			/**
			 * Constructor.
			 *
			 * @param object                     $schema The task schema.
			 * @param LeadTimeChangeScenarioTest $test   The test, to record updates.
			 */
			public function __construct(private object $schema, private LeadTimeChangeScenarioTest $test) {
			}

			/**
			 * Schemas with the given slug.
			 *
			 * @param string $slug The slug.
			 *
			 * @return array<int,object>
			 */
			public function findBySlug(string $slug): array {
				return ($slug === 'task') ? [$this->schema] : [];
			}

			/**
			 * Record an update.
			 *
			 * @param object $schema The schema.
			 *
			 * @return object
			 */
			public function update(object $schema): object {
				$this->test->recordUpdate(schema: $schema);
				return $schema;
			}
		};

	}//end schemaMapper()

	/**
	 * Record a schema update from the fake mapper.
	 *
	 * @param object $schema The updated schema.
	 *
	 * @return void
	 */
	public function recordUpdate(object $schema): void {
		$this->updated[] = $schema;

	}//end recordUpdate()

	/**
	 * A live task schema with a taskDueSoon rule at the given window.
	 *
	 * @param string $window The ISO-8601 window.
	 *
	 * @return object
	 */
	private function taskSchema(string $window): object {
		$configuration = [
			'x-openregister-notifications' => [
				'taskDueSoon' => [
					'trigger' => ['filter' => ['dueDate' => ['operator' => 'withinNext', 'value' => $window]]],
					'deliver' => ['channel' => 'notification'],
				],
			],
		];
		return new class ($configuration) {
			/**
			 * Constructor.
			 *
			 * @param array<string,mixed> $configuration The configuration.
			 */
			public function __construct(private array $configuration) {
			}

			/**
			 * The configuration.
			 *
			 * @return array<string,mixed>
			 */
			public function getConfiguration(): array {
				return $this->configuration;
			}

			/**
			 * Replace the configuration.
			 *
			 * @param array<string,mixed> $configuration The configuration.
			 *
			 * @return void
			 */
			public function setConfiguration(array $configuration): void {
				$this->configuration = $configuration;
			}
		};

	}//end taskSchema()
}//end class
