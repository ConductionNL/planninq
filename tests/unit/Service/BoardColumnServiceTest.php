<?php

/**
 * Tests for BoardColumnService: default columns and the one-off column placement.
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

require_once __DIR__ . '/../Support/RecordedGolden.php';

require_once __DIR__ . '/../Support/ObjectServiceDouble.php';
require_once __DIR__ . '/../Support/InMemoryObjectService.php';
require_once __DIR__ . '/../Support/MembershipFixture.php';
require_once __DIR__ . '/../Support/RegisterSchemaValidation.php';

use OCA\Planninq\Service\BoardColumnService;
use OCA\Planninq\Service\SettingsService;
use OCA\Planninq\Tests\Unit\Support\InMemoryObjectService;
use OCA\Planninq\Tests\Unit\Support\MembershipFixture;
use OCP\App\IAppManager;
use OCA\Planninq\Tests\Unit\Support\RegisterSchemaValidation;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

class BoardColumnServiceTest extends TestCase {
	use \OCA\Planninq\Tests\Unit\Support\RecordedGolden;
	use MembershipFixture;
	use RegisterSchemaValidation;

	private const PROJECT = '11111111-1111-4111-8111-111111111111';

	protected function setUp(): void {
		parent::setUp();
		// Assigns a UUID to a create, as OpenRegister does.
		$this->objects = new class extends InMemoryObjectService {
			private int $next = 0;
			public function saveObject(
				array|object $object,
				ObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): ?object {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$silent = $options->policy->silent ?? false;
				$_validation = $options->policy->validation ?? true;
				if ($uuid === null) {
					$this->next++;
					$uuid = sprintf('00000000-0000-4000-8000-%012d', $this->next);
				}
				return parent::saveObject($object, new ObjectSaveOptions(target: $options->target, uuid: $uuid, extend: $options->extend, uploadedFiles: $options->uploadedFiles, policy: $options->policy, actor: $options->actor), $_rbac, $_multitenancy);
			}
		};
		$this->objects->seed('project', self::PROJECT, ['title' => 'Vergunningen', 'owner' => 'carol', 'members' => ['carol']]);
	}//end setUp()

	private function service(string $defaultColumns = '["Intake","Work","Closed"]'): BoardColumnService {
		$settings = $this->createMock(type: SettingsService::class);
		$settings->method('getAdminSettings')->willReturn(['default_columns' => $defaultColumns]);

		return new BoardColumnService(
			container: $this->container(),
			membership: $this->membershipService(),
			settings: $settings,
			logger: $this->createMock(type: LoggerInterface::class),
			appManager: $this->openRegisterInstalled()
		);
	}//end service()

	/**
	 * Scenario "The admin changed the defaults": Intake, Work and Closed, with Closed the done column.
	 *
	 * @spec openspec/specs/admin-user-settings/spec.md#scenario-configure-default-columns
	 */
	public function testAdminDefaultsBecomeColumnsWithTheLastAsDone(): void {
		$saved = $this->service()->createDefaultColumns(projectId: self::PROJECT);

		self::assertSame(['Intake', 'Work', 'Closed'], array_column($saved, 'title'));
		self::assertSame(['active', 'active', 'done'], array_column($saved, 'type'));
		self::assertSame(['open', 'in_progress', 'done'], array_column($saved, 'status'));
		self::assertSame([0, 1, 2], array_column($saved, 'order'));
		self::assertCount(3, $this->objects->rows['column']);
	}//end testAdminDefaultsBecomeColumnsWithTheLastAsDone()

	public function testEmptySettingFallsBackToFourColumns(): void {
		$saved = $this->service(defaultColumns: '[]')->createDefaultColumns(projectId: self::PROJECT);

		self::assertSame(['To do', 'In progress', 'Review', 'Done'], array_column($saved, 'title'));
		self::assertSame('done', $saved[3]['type']);
	}//end testEmptySettingFallsBackToFourColumns()

	/**
	 * The exact payload written into OpenRegister validates against the real column schema.
	 */
	public function testEveryColumnPayloadValidatesAgainstTheRegisterSchema(): void {
		$this->service()->createDefaultColumns(projectId: self::PROJECT);

		foreach ($this->objects->saves as $save) {
			self::assertSame('column', $save['schema']);
			self::assertSame([], $this->registerSchemaErrors(slug: 'column', payload: $save['object']));
		}
	}//end testEveryColumnPayloadValidatesAgainstTheRegisterSchema()

	/**
	 * Control: the validator refuses what the register refuses, so a green above means something.
	 */
	public function testTheValidatorRefusesAColumnTheRegisterRefuses(): void {
		self::assertNotSame([], $this->registerSchemaErrors(slug: 'column', payload: ['title' => 'x', 'project' => self::PROJECT, 'order' => 0, 'type' => 'weird']));
		self::assertNotSame([], $this->registerSchemaErrors(slug: 'column', payload: ['title' => 'x', 'project' => self::PROJECT, 'order' => 0, 'status' => 'finished']));
	}//end testTheValidatorRefusesAColumnTheRegisterRefuses()

	/**
	 * Scenario "An upgraded board": every status lands in the matching column, and a rerun writes nothing.
	 */
	public function testAssignColumnsPlacesTasksByStatusAndIsIdempotent(): void {
		$statuses = ['open', 'in_progress', 'blocked', 'done', 'cancelled'];
		foreach ($statuses as $i => $status) {
			$this->objects->seed('task', 'task-' . $status, ['title' => 'T' . $i, 'status' => $status, 'project' => self::PROJECT]);
		}

		$first = $this->service()->assignColumns(projectId: self::PROJECT);

		self::assertSame(['created' => 3, 'assigned' => 4], $first);
		$byTitle = [];
		foreach ($this->objects->rows['column'] as $id => $column) {
			$byTitle[$column['title']] = $id;
		}

		$tasks = $this->objects->rows['task'];
		self::assertSame($byTitle['Intake'], $tasks['task-open']['column']);
		self::assertSame($byTitle['Work'], $tasks['task-in_progress']['column']);
		self::assertSame($byTitle['Intake'], $tasks['task-blocked']['column'], 'no blocked column: the first active one');
		self::assertSame($byTitle['Closed'], $tasks['task-done']['column']);
		self::assertArrayNotHasKey('column', $tasks['task-cancelled'], 'a cancelled task stays in the backlog');

		foreach ($this->objects->saves as $save) {
			if ($save['schema'] === 'task') {
				self::assertSame([], $this->registerSchemaErrors(slug: 'task', payload: $save['object']));
			}
		}

		$savesBefore = count($this->objects->saves);
		$second      = $this->service()->assignColumns(projectId: self::PROJECT);
		self::assertSame(['created' => 0, 'assigned' => 0], $second);
		self::assertCount($savesBefore, $this->objects->saves, 'the second run writes nothing');
	}//end testAssignColumnsPlacesTasksByStatusAndIsIdempotent()

	public function testAssignAllWalksEveryProject(): void {
		$this->objects->seed('task', 'task-1', ['title' => 'A', 'status' => 'open', 'project' => self::PROJECT]);

		$totals = $this->service()->assignAll();

		self::assertSame(['projects' => 1, 'created' => 3, 'assigned' => 1], $totals);
	}//end testAssignAllWalksEveryProject()
	/**
	 * A default column OpenRegister refuses is logged with its title and skipped; the rest still land.
	 *
	 * @return void
	 */
	public function testARefusedDefaultColumnIsLoggedAndSkipped(): void {
		$this->objects->failingSaves = ['00000000-0000-4000-8000-000000000002'];
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Planninq: could not create a default column',
			$this->callback(static fn (array $context): bool => ($context['project'] === self::PROJECT && $context['column'] === 'Work' && $context['exception'] === 'save refused for 00000000-0000-4000-8000-000000000002'))
		);

		$saved = $this->serviceWithLogger(logger: $logger)->createDefaultColumns(projectId: self::PROJECT);

		self::assertSame(['Intake', 'Closed'], array_column($saved, 'title'));
		self::assertSame(['00000000-0000-4000-8000-000000000001', '00000000-0000-4000-8000-000000000003'], array_column($saved, 'id'));
	}//end testARefusedDefaultColumnIsLoggedAndSkipped()

	/**
	 * With OpenRegister's bulk save the default columns are created in one write, each under a new uuid.
	 *
	 * @return void
	 */
	public function testWithBulkSavesTheDefaultColumnsAreOneWrite(): void {
		$bulk = $this->useBulkSaves(refused: []);

		$saved = $this->service()->createDefaultColumns(projectId: self::PROJECT);

		self::assertSame(['Intake', 'Work', 'Closed'], array_column($saved, 'title'));
		self::assertCount(1, $bulk->writes);
		self::assertSame(array_column($saved, 'id'), array_column($bulk->writes[0][0], 'id'));
		self::assertSame(['planninq', 'column', true, true, true], [$bulk->writes[0][1]->defaults->register, $bulk->writes[0][1]->defaults->schema, $bulk->writes[0][1]->validation, $bulk->writes[0][1]->events, $bulk->writes[0][1]->audit]);
		self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $saved[0]['id']);
		self::assertSame([], $bulk->saves, 'no column is saved one by one');
	}//end testWithBulkSavesTheDefaultColumnsAreOneWrite()

	/**
	 * A column the bulk write does not create is logged and left out; a failed write creates none.
	 *
	 * @return void
	 */
	public function testABulkWriteLogsTheColumnsItDidNotCreate(): void {
		$this->useBulkSaves(refused: ['Work']);
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Planninq: could not create a default column',
			['project' => self::PROJECT, 'column' => 'Work']
		);

		self::assertSame(['Intake', 'Closed'], array_column($this->serviceWithLogger(logger: $logger)->createDefaultColumns(projectId: self::PROJECT), 'title'));

		$this->useBulkSaves(refused: ['*']);
		$failing = $this->createMock(type: LoggerInterface::class);
		$failing->expects($this->once())->method('error')->with('Planninq: could not create the default columns');

		self::assertSame([], $this->serviceWithLogger(logger: $failing)->createDefaultColumns(projectId: self::PROJECT));
	}//end testABulkWriteLogsTheColumnsItDidNotCreate()

	/**
	 * Swap the store for one with OpenRegister's bulk save.
	 *
	 * @param list<string> $refused Titles the bulk save does not create; `*` makes the whole write throw.
	 *
	 * @return InMemoryObjectService The store, with `writes` (every bulk write, as [rows, options]).
	 */
	private function useBulkSaves(array $refused): InMemoryObjectService {
		$this->objects = new class($refused) extends InMemoryObjectService {
			/**
			 * Every bulk write, as [rows, options].
			 *
			 * @var list<array{0: array, 1: object}>
			 */
			public array $writes = [];

			/**
			 * Constructor.
			 *
			 * @param list<string> $refused The titles not created.
			 */
			public function __construct(private readonly array $refused) {
			}

			/**
			 * Create every row whose title is not refused.
			 *
			 * @param array  $objects       The rows.
			 * @param object $options       The options.
			 * @param bool   $_rbac         Whether RBAC applies.
			 * @param bool   $_multitenancy Whether multitenancy applies.
			 *
			 * @return array
			 */
			public function saveObjects(array $objects, object $options, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->writes[] = [$objects, $options];
				if ($this->refused === ['*']) {
					throw new \RuntimeException('bulk refused');
				}

				$saved = [];
				foreach ($objects as $row) {
					if (in_array($row['title'], $this->refused, true) === false) {
						$saved[] = ['@self' => ['id' => $row['id']], 'title' => $row['title']];
					}
				}

				return ['saved' => $saved, 'statistics' => ['saved' => count($saved)]];
			}
		};

		return $this->objects;
	}//end useBulkSaves()

	/**
	 * Without a project id no column is written at all.
	 *
	 * @return void
	 */
	public function testNoProjectIdCreatesNothing(): void {
		self::assertSame([], $this->service()->createDefaultColumns(projectId: ''));
		self::assertSame([], $this->objects->saves);
	}//end testNoProjectIdCreatesNothing()

	/**
	 * When no column could be created, an open task finds no column and is left as it is.
	 *
	 * @return void
	 */
	public function testATaskWithNoColumnToGoToIsLeftUnplaced(): void {
		$this->objects->seed('task', 'task-open', ['title' => 'Open', 'status' => 'open', 'project' => self::PROJECT]);
		$this->objects->failingSaves = [
			'00000000-0000-4000-8000-000000000001',
			'00000000-0000-4000-8000-000000000002',
			'00000000-0000-4000-8000-000000000003',
		];

		$result = $this->service()->assignColumns(projectId: self::PROJECT);

		self::assertSame(['created' => 0, 'assigned' => 0], $result);
		self::assertSame([], array_values(array_filter($this->objects->saves, static fn (array $save): bool => ($save['schema'] === 'task'))));
		self::assertArrayNotHasKey('column', $this->objects->rows['task']['task-open']);
	}//end testATaskWithNoColumnToGoToIsLeftUnplaced()

	/**
	 * With only done columns and no status match, an open task falls back to the first column; no columns gives null.
	 *
	 * @return void
	 */
	public function testColumnForStatusFallsBackToTheFirstColumn(): void {
		$columns = [
			['id' => 'a', 'type' => 'done', 'status' => 'done'],
			['id' => 'b', 'type' => 'done', 'status' => 'cancelled'],
		];

		self::assertSame('a', $this->service()->columnForStatus(columns: $columns, status: 'blocked')['id']);
		self::assertSame('b', $this->service()->columnForStatus(columns: $columns, status: 'cancelled')['id']);
		self::assertNull($this->service()->columnForStatus(columns: [], status: 'open'));
		self::assertSame('c', $this->service()->columnForStatus(columns: [$columns[0], ['id' => 'c', 'type' => 'active', 'status' => 'open']], status: 'blocked')['id'], 'an unmapped status takes the first active column, not the done one');
	}//end testColumnForStatusFallsBackToTheFirstColumn()

	/**
	 * The column tests apply in order: a done task takes the done column before a
	 * column mapped to "done", and a mapped status takes its column before the
	 * first active one.
	 *
	 * @return void
	 */
	public function testColumnForStatusPrefersTheMostSpecificColumn(): void {
		$columns = [
			['id' => 'todo', 'type' => 'active'],
			['id' => 'review', 'type' => 'active', 'status' => 'review'],
			['id' => 'mapped-done', 'type' => 'active', 'status' => 'done'],
			['id' => 'finished', 'type' => 'done'],
		];

		$service = $this->service();

		self::assertSame(expected: 'finished', actual: $service->columnForStatus(columns: $columns, status: 'done')['id']);
		self::assertSame(expected: 'review', actual: $service->columnForStatus(columns: $columns, status: 'review')['id']);
		self::assertSame(expected: 'todo', actual: $service->columnForStatus(columns: $columns, status: 'open')['id']);
		self::assertSame(
			expected: 'mapped-done',
			actual: $service->columnForStatus(columns: array_slice($columns, 0, 3), status: 'done')['id'],
			message: 'without a done column, a done task takes the column mapped to done'
		);
	}//end testColumnForStatusPrefersTheMostSpecificColumn()

	/**
	 * The service with a logger the test can watch.
	 *
	 * @param LoggerInterface $logger The logger double.
	 *
	 * @return BoardColumnService
	 */
	private function serviceWithLogger(LoggerInterface $logger): BoardColumnService {
		$settings = $this->createMock(type: SettingsService::class);
		$settings->method('getAdminSettings')->willReturn(['default_columns' => '["Intake","Work","Closed"]']);

		return new BoardColumnService(
			container: $this->container(),
			membership: $this->membershipService(),
			settings: $settings,
			logger: $logger,
			appManager: $this->openRegisterInstalled()
		);
	}//end serviceWithLogger()

	private function openRegisterInstalled(bool $installed = true): IAppManager {
		$appManager = $this->createMock(type: IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(static fn (string $app): bool => ($app === 'openregister' && $installed === true));
		return $appManager;
	}//end openRegisterInstalled()

	/**
	 * What placing tasks writes, recorded on the code before its helpers changed.
	 *
	 * @return void
	 */
	public function testPlacingTasksMatchesTheRecording(): void {
		foreach (['open', 'in_progress', 'done', 'cancelled', 'unknown'] as $number => $status) {
			$this->objects->seed('task', 't-' . $status, ['title' => 'T' . $number, 'project' => self::PROJECT, 'status' => $status]);
		}

		$this->objects->seed('task', 't-placed', ['title' => 'Placed', 'project' => self::PROJECT, 'status' => 'open', 'column' => 'kept']);
		$this->objects->failingSaves = ['t-done'];
		$result = $this->service()->assignColumns(projectId: self::PROJECT);

		$this->assertMatchesRecording(
			name: 'board-column-placing',
			recorded: ['result' => $result, 'saves' => $this->objects->saves, 'tasks' => $this->objects->rows['task']]
		);
	}//end testPlacingTasksMatchesTheRecording()

	/**
	 * Position decides type and status: first opens, last is done, the rest is in progress.
	 *
	 * @return void
	 */
	public function testPositionKindFollowsThePosition(): void {
		$this->assertSame(expected: ['type' => 'active', 'status' => 'open'], actual: BoardColumnService::positionKind(index: 0, last: 2));
		$this->assertSame(expected: ['type' => 'active', 'status' => 'in_progress'], actual: BoardColumnService::positionKind(index: 1, last: 2));
		$this->assertSame(expected: ['type' => 'done', 'status' => 'done'], actual: BoardColumnService::positionKind(index: 2, last: 2));
		$this->assertSame(expected: ['type' => 'done', 'status' => 'done'], actual: BoardColumnService::positionKind(index: 0, last: 0));
	}//end testPositionKindFollowsThePosition()

	/**
	 * Titles are trimmed, blanks dropped, and nothing left gives the fallback.
	 *
	 * @return void
	 */
	public function testUsableTitlesTrimsAndFallsBack(): void {
		$this->assertSame(expected: ['To do', 'Done'], actual: BoardColumnService::usableTitles(titles: [' To do ', '', '  ', 'Done']));
		$this->assertSame(expected: BoardColumnService::usableTitles(titles: []), actual: BoardColumnService::usableTitles(titles: ['', ' ']));
		$this->assertNotSame(expected: [], actual: BoardColumnService::usableTitles(titles: []));
	}//end testUsableTitlesTrimsAndFallsBack()
}//end class
