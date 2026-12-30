<?php

/**
 * Planninq BoardColumnService
 *
 * Owns a project's board columns on the server: the column objects a new
 * project starts with (mapped from the admin's default column titles), and the
 * one-off placement of every task that has no column yet, so a board that
 * grouped cards by status before keeps every card once it groups them by
 * column.
 *
 * @category Service
 * @package  OCA\Planninq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Creates default columns and places column-less tasks into a column.
 *
 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-2.1
 */
class BoardColumnService {

	/**
	 * The register every planninq object lives in.
	 *
	 * @var string
	 */
	private const REGISTER = 'planninq';

	/**
	 * Fallback column titles when the admin setting is empty or unreadable.
	 *
	 * @var array<int,string>
	 */
	public const FALLBACK_TITLES = ['To do', 'In progress', 'Review', 'Done'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface                $container  Resolves OpenRegister's ObjectService at runtime.
	 * @param ProjectMembershipServiceInterface $membership Reads planninq objects with RBAC off.
	 * @param SettingsService                   $settings   Holds the admin's default column titles.
	 * @param LoggerInterface                   $logger     The logger.
	 * @param IAppManager                       $appManager Tells whether OpenRegister is installed.
	 */
	public function __construct(
		private ContainerInterface $container,
		private ProjectMembershipServiceInterface $membership,
		private SettingsService $settings,
		private LoggerInterface $logger,
		private IAppManager $appManager,
	) {
	}//end __construct()

	/**
	 * Map a list of column titles to column objects.
	 *
	 * Every column is active except the last, which is the done column. The
	 * mapped status follows the position: the first column opens a task, the
	 * last finishes it, every column between puts it in progress.
	 *
	 * @param array<int,string> $titles    The column titles, left to right.
	 * @param string            $projectId The project the columns belong to.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-1.2
	 */
	public function columnObjects(array $titles, string $projectId): array {
		$titles = self::usableTitles(titles: $titles);
		$last    = (count($titles) - 1);
		$columns = [];
		foreach ($titles as $index => $title) {
			$columns[] = [
				'title'   => $title,
				'project' => $projectId,
				'order'   => $index,
			] + self::positionKind(index: $index, last: $last);
		}

		return $columns;
	}//end columnObjects()

	/**
	 * The trimmed, non-empty titles, or the fallback titles when none is left.
	 *
	 * @param array<int,mixed> $titles The column titles as given.
	 *
	 * @return array<int,string>
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-1.2
	 */
	public static function usableTitles(array $titles): array {
		$titles = array_values(
			array_filter(
				array_map(static fn (mixed $title): string => trim((string)$title), $titles),
				static fn (string $title): bool => $title !== ''
			)
		);

		if ($titles === []) {
			return self::FALLBACK_TITLES;
		}

		return $titles;
	}//end usableTitles()

	/**
	 * A column's type and mapped status from its position: the first opens a
	 * task, the last is the done column, every column between is in progress.
	 *
	 * @param int $index The column's position, from 0.
	 * @param int $last  The last position.
	 *
	 * @return array{type:string,status:string}
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-1.2
	 */
	public static function positionKind(int $index, int $last): array {
		if ($index === $last) {
			return ['type' => 'done', 'status' => 'done'];
		}

		if ($index === 0) {
			return ['type' => 'active', 'status' => 'open'];
		}

		return ['type' => 'active', 'status' => 'in_progress'];
	}//end positionKind()

	/**
	 * The admin's default column titles, or the fallback when the setting is unusable.
	 *
	 * @return array<int,string>
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-1.2
	 */
	public function defaultTitles(): array {
		$raw     = (string)($this->settings->getAdminSettings()['default_columns'] ?? '');
		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false || $decoded === []) {
			return self::FALLBACK_TITLES;
		}

		return array_values(array_map(static fn (mixed $title): string => (string)$title, $decoded));
	}//end defaultTitles()

	/**
	 * Create a project's default columns from the admin setting.
	 *
	 * Writes with RBAC off: the caller has already been allowed to create the
	 * project (the policy gate in ProjectController) or is a repair step.
	 *
	 * @param string $projectId The new project's UUID.
	 *
	 * @return array<int,array<string,mixed>> The saved columns, id included.
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-1.2
	 */
	public function createDefaultColumns(string $projectId): array {
		if ($projectId === '' || $this->appManager->isInstalled('openregister') === false) {
			return [];
		}

		$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		$columns       = $this->columnObjects(titles: $this->defaultTitles(), projectId: $projectId);
		if (method_exists($objectService, 'saveObjects') === true) {
			return $this->createAllColumns(objectService: $objectService, columns: $columns);
		}

		return $this->saveEachColumn(objectService: $objectService, columns: $columns);
	}//end createDefaultColumns()

	/**
	 * Save the columns one by one; the columns that were saved, id included.
	 *
	 * @param object                         $objectService OpenRegister's object service.
	 * @param array<int,array<string,mixed>> $columns       The columns to save.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function saveEachColumn(object $objectService, array $columns): array {
		$saved = [];
		foreach ($columns as $column) {
			$id = $this->saveColumn(objectService: $objectService, column: $column);
			if ($id !== null) {
				$saved[] = ['id' => $id] + $column;
			}
		}

		return $saved;
	}//end saveEachColumn()

	/**
	 * Create the default columns in one bulk write; the columns it created, id included.
	 *
	 * Each column gets its uuid up front, so the write creates it under that
	 * uuid. A column the write did not create is logged and left out, as a
	 * refused single save is.
	 *
	 * @param object                         $objectService OpenRegister's object service, with saveObjects().
	 * @param array<int,array<string,mixed>> $columns       The columns to create.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function createAllColumns(object $objectService, array $columns): array {
		$rows = array_map(static fn (array $column): array => ['id' => self::newUuid()] + $column, $columns);

		try {
			$result = $objectService->saveObjects(objects: $rows, options: self::bulkOptions(), _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			$context = ['project' => ($columns[0]['project'] ?? ''), 'exception' => $e->getMessage()];
			$this->logger->error('Planninq: could not create the default columns', $context);
			return [];
		}

		return $this->createdRows(rows: $rows, result: (array)$result);
	}//end createAllColumns()

	/**
	 * The options of the bulk column write: validated, with events and audit, as a single save is.
	 *
	 * @return BulkSaveOptions
	 */
	private static function bulkOptions(): BulkSaveOptions {
		$defaults = new BulkBatchDefaults(register: self::REGISTER, schema: 'column');

		return new BulkSaveOptions(defaults: $defaults, validation: true, events: true, audit: true);
	}//end bulkOptions()

	/**
	 * The rows the bulk write reports as created; each other row is logged.
	 *
	 * @param array<int,array<string,mixed>> $rows   The rows sent, each with its uuid.
	 * @param array<string,mixed>            $result The bulk save's result.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function createdRows(array $rows, array $result): array {
		$created = array_flip(array_map(static fn (mixed $row): string => self::savedId(row: $row), (array)($result['saved'] ?? [])));
		$saved   = [];
		foreach ($rows as $row) {
			if (isset($created[$row['id']]) === true) {
				$saved[] = $row;
				continue;
			}

			$this->logger->error('Planninq: could not create a default column', ['project' => $row['project'], 'column' => $row['title']]);
		}

		return $saved;
	}//end createdRows()

	/**
	 * The uuid of one object a bulk save reports as created.
	 *
	 * @param mixed $row The object as the bulk save reports it.
	 *
	 * @return string
	 */
	private static function savedId(mixed $row): string {
		$row = (array)$row;

		return (string)($row['@self']['id'] ?? ($row['uuid'] ?? ($row['id'] ?? '')));
	}//end savedId()

	/**
	 * A random version 4 uuid.
	 *
	 * @return string
	 */
	private static function newUuid(): string {
		$bytes    = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}//end newUuid()

	/**
	 * Save one default column; its uuid, or null when the save failed.
	 *
	 * @param object              $objectService OpenRegister's object service.
	 * @param array<string,mixed> $column        The column to save.
	 *
	 * @return string|null
	 */
	private function saveColumn(object $objectService, array $column): ?string {
		try {
			$entity = $objectService->saveObject(
				object: $column,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: 'column')),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			$context = ['project' => ($column['project'] ?? ''), 'column' => $column['title'], 'exception' => $e->getMessage()];
			$this->logger->error('Planninq: could not create a default column', $context);
			return null;
		}

		return (string)($entity?->getUuid() ?? '');
	}//end saveColumn()

	/**
	 * Give every task of a project that has no column, and is not cancelled, a column.
	 *
	 * Creates the default columns first when the project has none. Tasks that
	 * already carry a column are never touched, so a second run writes nothing.
	 *
	 * @param string $projectId The project UUID.
	 *
	 * @return array{created:int,assigned:int}
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-2.1
	 */
	public function assignColumns(string $projectId): array {
		$columns = array_map(
			static fn (array $row): array => ['id' => $row['id']] + $row['data'],
			$this->membership->rows(schema: 'column', filters: ['project' => $projectId])
		);
		$created = 0;
		if ($columns === []) {
			$columns = $this->createDefaultColumns(projectId: $projectId);
			$created = count($columns);
		}

		usort($columns, static fn (array $a, array $b): int => ((int)($a['order'] ?? 0) <=> (int)($b['order'] ?? 0)));

		if ($this->appManager->isInstalled('openregister') === false) {
			return ['created' => $created, 'assigned' => 0];
		}

		return ['created' => $created, 'assigned' => $this->placeTasks(projectId: $projectId, columns: $columns)];
	}//end assignColumns()

	/**
	 * Give each open task of a project without a column the column its status asks for.
	 *
	 * @param string                         $projectId The project UUID.
	 * @param array<int,array<string,mixed>> $columns   The project's columns, in board order.
	 *
	 * @return int The number of tasks that got a column.
	 */
	private function placeTasks(string $projectId, array $columns): int {
		$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		$assigned      = 0;
		foreach ($this->membership->rows(schema: 'task', filters: ['project' => $projectId]) as $task) {
			$status = $this->statusToPlace(task: $task);
			if ($status === null) {
				continue;
			}

			$column = $this->columnForStatus(columns: $columns, status: $status);
			if ($column === null || $column['id'] === '') {
				continue;
			}

			$placed    = ['id' => $task['id'], 'data' => array_replace($task['data'], ['column' => $column['id']])];
			$assigned += $this->writeColumn(objectService: $objectService, task: $placed);
		}

		return $assigned;
	}//end placeTasks()

	/**
	 * The status a task is placed by, or null when it keeps its column or stays in the backlog as cancelled.
	 *
	 * @param array<string,mixed> $task The task row: id and data.
	 *
	 * @return string|null
	 */
	private function statusToPlace(array $task): ?string {
		$status = (string)($task['data']['status'] ?? 'open');
		if (empty($task['data']['column']) === false || $status === 'cancelled') {
			return null;
		}

		return $status;
	}//end statusToPlace()

	/**
	 * Run assignColumns() over every project.
	 *
	 * @return array{projects:int,created:int,assigned:int}
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-2.1
	 */
	public function assignAll(): array {
		$totals = ['projects' => 0, 'created' => 0, 'assigned' => 0];
		foreach ($this->membership->rows(schema: 'project', filters: []) as $project) {
			$result = $this->assignColumns(projectId: $project['id']);
			$totals['projects']++;
			$totals['created']  += $result['created'];
			$totals['assigned'] += $result['assigned'];
		}

		return $totals;
	}//end assignAll()

	/**
	 * The column a task with this status belongs in.
	 *
	 * A done task goes to the done column. Any other task goes to the first
	 * column mapped to its status, else the first active column.
	 *
	 * @param array<int,array<string,mixed>> $columns The project's columns, in order.
	 * @param string                         $status  The task status.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-2.1
	 */
	public function columnForStatus(array $columns, string $status): ?array {
		foreach ($this->statusMatchers(status: $status) as $match) {
			$column = $this->firstMatching(columns: $columns, match: $match);
			if ($column !== null) {
				return $column;
			}
		}

		return ($columns[0] ?? null);
	}//end columnForStatus()

	/**
	 * The column tests for a task status, most specific first: the done column
	 * for a done task, a column mapped to the status, then any active column for
	 * a task that is not done.
	 *
	 * @param string $status The task status.
	 *
	 * @return array<int,callable(array<string,mixed>):bool>
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-2.1
	 */
	private function statusMatchers(string $status): array {
		return [
			static fn (array $column): bool => ($status === 'done' && ($column['type'] ?? 'active') === 'done'),
			static fn (array $column): bool => (($column['status'] ?? null) === $status),
			static fn (array $column): bool => ($status !== 'done' && ($column['type'] ?? 'active') !== 'done'),
		];
	}//end statusMatchers()

	/**
	 * The first column, in order, that the test accepts.
	 *
	 * @param array<int,array<string,mixed>> $columns The project's columns, in order.
	 * @param callable                       $match   The test a column must pass.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-2.1
	 */
	private function firstMatching(array $columns, callable $match): ?array {
		foreach ($columns as $column) {
			if ($match($column) === true) {
				return $column;
			}
		}

		return null;
	}//end firstMatching()

	/**
	 * Store a task's column, logging and counting nothing on failure.
	 *
	 * @param object                                    $objectService OpenRegister's ObjectService.
	 * @param array{id:string,data:array<string,mixed>} $task          The task row with its new column.
	 *
	 * @return int 1 when written, 0 when not.
	 */
	private function writeColumn(object $objectService, array $task): int {
		try {
			$objectService->saveObject(
				object: $task['data'],
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: self::REGISTER, schema: 'task'),
					uuid: $task['id'],
					policy: new SavePolicy(silent: true)
				),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Planninq: could not place a task in a board column',
				['task' => $task['id'], 'exception' => $e->getMessage()]
			);
			return 0;
		}

		return 1;
	}//end writeColumn()
}//end class
