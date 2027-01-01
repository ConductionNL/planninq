<?php

/**
 * Planninq TaskCalendarTaskStore
 *
 * The OpenRegister side of the task export (planning-calendar): the project
 * title a VTODO carries, the tasks the switch-on backfill reads, and the
 * silent system write that stores a task's VTODO UID. Read and written as the
 * system, because the export runs for users other than the actor and in a
 * background job with no user.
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
 * @spec openspec/changes/archive/2026-09-30-planning-calendar/tasks.md#task-2.3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Task and project reads and the UID write-back for the export.
 *
 * @spec openspec/changes/archive/2026-09-30-planning-calendar/tasks.md#task-2.3
 */
class TaskCalendarTaskStore {

	/**
	 * OpenRegister's object service.
	 */
	private const OBJECT_SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

	/**
	 * The planninq register slug.
	 */
	private const REGISTER = 'planninq';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Lazy OpenRegister resolution.
	 * @param LoggerInterface    $logger    Diagnostics.
	 * @param OpenRegisterSystemScope $systemScope OpenRegister's system-operation scope, through its contract.
	 */
	public function __construct(
		private ContainerInterface $container,
		private LoggerInterface $logger,
		private readonly OpenRegisterSystemScope $systemScope = new OpenRegisterSystemScope(),
	) {
	}//end __construct()

	/**
	 * A project's title, read as the system; '' when it does not resolve.
	 *
	 * @param string $projectId The project uuid.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-09-30-planning-calendar/tasks.md#task-2.3
	 */
	public function projectTitle(string $projectId): string {
		if ($projectId === '') {
			return '';
		}

		$entity = $this->findProject(projectId: $projectId);
		$data = $this->rowData(row: $entity);

		return $this->text(value: ($data['title'] ?? ''));
	}//end projectTitle()

	/**
	 * A project read as the system; null when it cannot be read.
	 *
	 * @param string $projectId The project uuid.
	 *
	 * @return mixed The project, or null.
	 */
	private function findProject(string $projectId): mixed {
		try {
			return $this->container->get(self::OBJECT_SERVICE)->find(
				id: $projectId,
				options: new ObjectFindOptions(register: self::REGISTER, schema: 'project'),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			return null;
		}
	}//end findProject()

	/**
	 * Every planninq task, keyed by uuid, read as the system (the backfill picks the user's own).
	 *
	 * OpenRegister filters a property by equality, so a list property such as
	 * `sharedWith` cannot be searched for a member.
	 *
	 * @param string $userId The user.
	 *
	 * @return array<string,array<string,mixed>>
	 *
	 * @spec openspec/changes/archive/2026-09-30-planning-calendar/tasks.md#task-2.3
	 */
	public function tasksOf(string $userId): array {
		try {
			$results = $this->container->get(self::OBJECT_SERVICE)->searchObjectsBySlug(
				target: new RegisterSchemaSlugs(register: self::REGISTER, schema: 'task'),
				filters: [],
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			$this->logger->warning('Planninq: the task export backfill could not read tasks', ['user' => $userId, 'exception' => $e->getMessage()]);
			return [];
		}

		return $this->keyedById(rows: $this->resultRows(results: $results));
	}//end tasksOf()

	/**
	 * The data of each row, keyed by its task id; a row without an id is left out.
	 *
	 * @param array<mixed> $rows The search rows or entities.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function keyedById(array $rows): array {
		$tasks = [];
		foreach ($rows as $row) {
			$data = $this->rowData(row: $row);
			$id   = $this->rowId(row: $row, data: $data);
			if ($id !== '') {
				$tasks[$id] = $data;
			}
		}

		return $tasks;
	}//end keyedById()

	/**
	 * The rows of a search answer, with or without its `results` wrapper.
	 *
	 * @param mixed $results What the search returned.
	 *
	 * @return array<mixed>
	 */
	private function resultRows(mixed $results): array {
		if (is_array($results) === true && array_key_exists('results', $results) === true) {
			return (array)$results['results'];
		}

		return (array)$results;
	}//end resultRows()

	/**
	 * A row's task id: an entity's uuid, else the id in its data.
	 *
	 * @param mixed               $row  The search row or entity.
	 * @param array<string,mixed> $data The row's data.
	 *
	 * @return string
	 */
	private function rowId(mixed $row, array $data): string {
		if (is_object($row) === true && is_callable([$row, 'getUuid']) === true) {
			return (string)$row->getUuid();
		}

		return $this->text(value: ($data['id'] ?? ($data['@self']['id'] ?? '')));
	}//end rowId()

	/**
	 * Store the VTODO UID on the task as a silent system write, so it raises no event.
	 *
	 * @param string              $taskId The task uuid.
	 * @param array<string,mixed> $task   The task data.
	 * @param string              $uid    The UID.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-planning-calendar/tasks.md#task-2.3
	 */
	public function storeUid(string $taskId, array $task, string $uid): void {
		$scope = $this->systemScope;
		if ($scope->available() === false) {
			return;
		}

		unset($task['@self'], $task['id']);
		$task['calendarEventUid'] = $uid;
		try {
			$this->saveSilently(taskId: $taskId, task: $task);
		} catch (\Throwable $e) {
			$this->logger->warning('Planninq: could not store the calendar UID on a task', ['task' => $taskId, 'exception' => $e->getMessage()]);
		}
	}//end storeUid()

	/**
	 * Save a task as the system without raising an event.
	 *
	 * @param string              $taskId The task uuid.
	 * @param array<string,mixed> $task   The task data.
	 *
	 * @return void
	 */
	private function saveSilently(string $taskId, array $task): void {
		$objectService = $this->container->get(self::OBJECT_SERVICE);
		$this->systemScope->run(
			static fn () => $objectService->saveObject(
				object: $task,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: self::REGISTER, schema: 'task'),
					uuid: $taskId,
					policy: new SavePolicy(silent: true)
				),
				_rbac: false,
				_multitenancy: false
			)
		);
	}//end saveSilently()

	/**
	 * The data of a search row or entity.
	 *
	 * @param mixed $row The row.
	 *
	 * @return array<string,mixed>
	 */
	private function rowData(mixed $row): array {
		if (is_object($row) === true && is_callable([$row, 'getObject']) === true) {
			return (array)$row->getObject();
		}

		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return (array)$row->jsonSerialize();
		}

		return (array)$row;
	}//end rowData()

	/**
	 * A scalar as a string; anything else as ''.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-09-30-planning-calendar/tasks.md#task-2.3
	 */
	public function text(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return '';
	}//end text()
}//end class
