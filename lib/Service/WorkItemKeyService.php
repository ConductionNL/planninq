<?php

/**
 * Planninq WorkItemKeyService
 *
 * Project keys and readable task keys (VERG-42). A project key is two to ten
 * letters and digits starting with a letter, unique across all projects. A
 * task key is the project key and the next number of the project's counter
 * `nextTaskNumber`, read and bumped under a per-project lock so two creates
 * never get the same number.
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
 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Project keys and the task numbers drawn from them.
 */
class WorkItemKeyService {

	/**
	 * Prefix of the per-project lock around the counter.
	 *
	 * @var string
	 */
	public const LOCK_PREFIX = 'planninq/task-key/';

	/**
	 * The project field that holds the next task number.
	 *
	 * @var string
	 */
	public const COUNTER = 'nextTaskNumber';

	/**
	 * Attempts to take the lock before a create is refused.
	 *
	 * @var integer
	 */
	private const LOCK_ATTEMPTS = 50;

	/**
	 * Microseconds between two lock attempts.
	 *
	 * @var integer
	 */
	private const LOCK_WAIT = 20000;


	/**
	 * Projects whose counter this request is writing right now, uuid => true.
	 *
	 * Static, so every instance of the service (the listener's, the job's)
	 * sees the write in flight.
	 *
	 * @var array<string,bool>
	 */
	private static array $counterWrites = [];

	/**
	 * Keys reserved for a bulk write still running, by project UUID; `keyless` when the project has no key.
	 *
	 * @var array<string,array{keyless:bool,keys:array<int,string>}>
	 */
	private static array $pools = [];

	/**
	 * Constructor.
	 *
	 * @param ProjectMembershipServiceInterface $membership Reads projects and tasks as the system.
	 * @param ContainerInterface                $container  Resolves OpenRegister's ObjectService.
	 * @param ILockingProvider                  $locking    The per-project counter lock.
	 * @param LoggerInterface                   $logger     The logger.
	 * @param OpenRegisterSystemScope $systemScope OpenRegister's system-operation scope, through its contract.
	 */
	public function __construct(
		private ProjectMembershipServiceInterface $membership,
		private ContainerInterface $container,
		private ILockingProvider $locking,
		private LoggerInterface $logger,
		private readonly OpenRegisterSystemScope $systemScope = new OpenRegisterSystemScope(),
	) {
	}//end __construct()

	/**
	 * A key as it is stored: trimmed and uppercase.
	 *
	 * @param mixed $key The key as sent.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-1.2
	 */
	public function normalise(mixed $key): string {
		if (is_string($key) === false) {
			return '';
		}

		return strtoupper(trim($key));
	}//end normalise()

	/**
	 * Whether a stored key has the project key format.
	 *
	 * @param string $key The normalised key.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-1.2
	 */
	public function isValidFormat(string $key): bool {
		return preg_match('/^[A-Z][A-Z0-9]{1,9}$/', $key) === 1;
	}//end isValidFormat()

	/**
	 * Whether another project already uses a key, whether or not the caller can read it.
	 *
	 * @param string $key       The normalised key.
	 * @param string $projectId The project that may keep its own key.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-1.2
	 */
	public function isTaken(string $key, string $projectId = ''): bool {
		foreach ($this->membership->rows(schema: ProjectMembershipServiceInterface::PROJECT_SCHEMA, filters: ['key' => $key]) as $row) {
			if ($row['id'] !== $projectId) {
				return true;
			}
		}

		return false;
	}//end isTaken()

	/**
	 * Whether a project has numbered any task, after which its key stays.
	 *
	 * @param array<string,mixed> $project The stored project.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-1.3
	 */
	public function hasNumberedTasks(array $project): bool {
		return (int)($project[self::COUNTER] ?? 0) > 1;
	}//end hasNumberedTasks()

	/**
	 * Whether this request is writing a project's counter itself right now.
	 *
	 * The project guard keeps the counter to the system, and it knows the
	 * system by OpenRegister's system-operation scope. A write made while
	 * portaliq acts as an app runs under OpenRegister's anonymous evaluation,
	 * which reports that scope as inactive, so the guard put the old counter
	 * back and every portal report drew the same number. The counter write
	 * this service makes is the system's whatever the scope says.
	 *
	 * @param string $projectId The project UUID.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.2
	 */
	public function writesCounter(string $projectId): bool {
		return isset(self::$counterWrites[$projectId]);
	}//end writesCounter()

	/**
	 * The key for a new task in a project, or null when the project has no key.
	 *
	 * @param string $projectId The project UUID.
	 *
	 * @return string|null
	 *
	 * @throws LockedException When the counter stays locked by other creates.
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.2
	 */
	public function nextTaskKey(string $projectId): ?string {
		if (array_key_exists($projectId, self::$pools) === true) {
			$pool = self::$pools[$projectId];
			if ($pool['keyless'] === true) {
				return null;
			}

			if ($pool['keys'] !== []) {
				return array_shift(self::$pools[$projectId]['keys']);
			}
		}

		$keys = $this->reserve(projectId: $projectId, count: 1);

		return ($keys[0] ?? null);
	}//end nextTaskKey()

	/**
	 * Run a write of many new tasks with their keys taken from the counter in one go.
	 *
	 * Every task create numbers itself through nextTaskKey(), which locks the
	 * counter and saves the project once per task. A bulk write (a plan import
	 * or a board import) knows how many tasks it creates, so the
	 * numbers are reserved once up front and handed out from memory while the
	 * work runs. Numbers the work does not use stay unused, as a deleted task's
	 * number does.
	 *
	 * @param array{project:string,count:int} $reservation The project UUID and how many tasks the work creates at most.
	 * @param callable                        $work        The writes.
	 *
	 * @return mixed What the work returns.
	 *
	 * @throws LockedException When the counter stays locked by other creates.
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.2
	 */
	public function withKeysReserved(array $reservation, callable $work): mixed {
		$projectId = $reservation['project'];
		if ($projectId === '' || $reservation['count'] < 2 || array_key_exists($projectId, self::$pools) === true) {
			return $work();
		}

		$keys = $this->reserve(projectId: $projectId, count: $reservation['count']);
		self::$pools[$projectId] = ['keyless' => ($keys === []), 'keys' => $keys];
		try {
			return $work();
		} finally {
			unset(self::$pools[$projectId]);
		}
	}//end withKeysReserved()

	/**
	 * Give a project's keyless tasks keys, oldest first; tasks with a key keep it.
	 *
	 * @param string $projectId The project UUID.
	 *
	 * @return int The number of tasks numbered.
	 *
	 * @throws LockedException When the counter stays locked by other creates.
	 *
	 * @spec openspec/changes/tasks-readable-keys/tasks.md#task-2.3
	 */
	public function numberTasks(string $projectId): int {
		$tasks = array_values(
			array_filter(
				$this->tasksOf(projectId: $projectId),
				static fn (array $task): bool => trim((string)($task['data']['key'] ?? '')) === ''
			)
		);
		if ($tasks === []) {
			return 0;
		}

		$keys = $this->reserve(projectId: $projectId, count: count($tasks));
		foreach ($keys as $index => $key) {
			$task = $tasks[$index];
			$this->writeAsSystem(target: ['schema' => 'task', 'uuid' => $task['id']], data: array_merge($task['data'], ['key' => $key]));
		}

		return count($keys);
	}//end numberTasks()

	/**
	 * Take a run of numbers from a project's counter under its lock.
	 *
	 * @param string $projectId The project UUID.
	 * @param int    $count     How many numbers.
	 *
	 * @return array<int,string> The keys, empty when the project has no key.
	 *
	 * @throws LockedException When the counter stays locked.
	 */
	private function reserve(string $projectId, int $count): array {
		$path = self::LOCK_PREFIX . $projectId;
		$this->lock(path: $path);

		try {
			$project = $this->membership->objectData(schema: ProjectMembershipServiceInterface::PROJECT_SCHEMA, id: $projectId);
			$key     = $this->normalise(key: ($project['key'] ?? null));
			if ($project === null || $key === '') {
				return [];
			}

			$next = $this->counterStart(project: $project, scope: ['projectId' => $projectId, 'key' => $key]);
			$keys = [];
			for ($offset = 0; $offset < $count; $offset++) {
				$keys[] = $key . '-' . ($next + $offset);
			}

			$this->storeCounter(project: $project, counter: ['projectId' => $projectId, 'value' => ($next + $count)]);

			return $keys;
		} finally {
			$this->locking->releaseLock($path, ILockingProvider::LOCK_EXCLUSIVE);
		}
	}//end reserve()

	/**
	 * First number to hand out: the stored counter, or one past the highest used.
	 *
	 * @param array<string,mixed>                $project The project data.
	 * @param array{projectId: string, key: string} $scope   The project UUID and its normalised key.
	 *
	 * @return int The first number.
	 */
	private function counterStart(array $project, array $scope): int {
		$next = (int)($project[self::COUNTER] ?? 0);
		if ($next < 1) {
			$next = ($this->highestNumber(projectId: $scope['projectId'], key: $scope['key']) + 1);
		}

		return $next;
	}//end counterStart()

	/**
	 * Write the project's counter without re-triggering the counter listener.
	 *
	 * @param array<string,mixed>                $project The project data.
	 * @param array{projectId: string, value: int} $counter The project UUID and the new counter value.
	 *
	 * @return void
	 */
	private function storeCounter(array $project, array $counter): void {
		$projectId = $counter['projectId'];
		$value     = $counter['value'];
		self::$counterWrites[$projectId] = true;
		try {
			if ($this->mergeCounter(projectId: $projectId, value: $value) === false) {
				$this->writeAsSystem(
					target: ['schema' => ProjectMembershipServiceInterface::PROJECT_SCHEMA, 'uuid' => $projectId],
					data: array_merge($project, [self::COUNTER => $value])
				);
			}
		} finally {
			unset(self::$counterWrites[$projectId]);
		}
	}//end storeCounter()

	/**
	 * Write only the counter field onto the stored project, in one bulk merge.
	 *
	 * A full save of the project ran its update path (events, guards, the
	 * whole object) for every new task, about a third of a task create. The
	 * merge writes the one field as the system and nothing else of the project.
	 *
	 * @param string $projectId The project UUID, just read from the store.
	 * @param int    $value     The new counter value.
	 *
	 * @return bool Whether the merge wrote the counter; false means write it with a full save.
	 */
	private function mergeCounter(string $projectId, int $value): bool {
		$fields = [$projectId => [self::COUNTER => $value]];
		try {
			$merged = $this->runMerge(fields: $fields);
		} catch (\Throwable $e) {
			$this->logger->warning('Planninq: the counter merge failed; saving the project instead', ['exception' => $e->getMessage()]);
			return false;
		}

		return ($merged !== null && $merged['written'] === 1 && $merged['refused'] === 0);
	}//end mergeCounter()

	/**
	 * Run the project merge, in the system scope when OpenRegister has one.
	 *
	 * @param array<string,array<string,mixed>> $fields The fields to write, by project uuid.
	 *
	 * @return array{written:int,refused:int}|null The merge's counts, or null when OpenRegister cannot merge.
	 */
	private function runMerge(array $fields): ?array {
		$objectService = $this->mergingObjectService();
		if ($objectService === null) {
			return null;
		}

		$merge = static fn (): array => (new ObjectFieldMerge(objectService: $objectService))->merge(
			schema: ProjectMembershipServiceInterface::PROJECT_SCHEMA,
			fields: $fields
		);

		return match ($this->systemScope->available()) {
			true => $this->systemScope->run($merge),
			false => $merge(),
		};
	}//end runMerge()

	/**
	 * OpenRegister's ObjectService when it can bulk-merge, else null.
	 *
	 * @return object|null
	 */
	private function mergingObjectService(): ?object {
		if ($this->openRegisterAvailable() === false) {
			return null;
		}

		$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		return match (method_exists($objectService, 'saveObjects')) {
			true => $objectService,
			false => null,
		};
	}//end mergingObjectService()

	/**
	 * Take the lock, waiting a moment for a create that holds it.
	 *
	 * @param string $path The lock path.
	 *
	 * @return void
	 *
	 * @throws LockedException When it stays held.
	 */
	private function lock(string $path): void {
		for ($attempt = 1; $attempt <= self::LOCK_ATTEMPTS; $attempt++) {
			try {
				$this->locking->acquireLock($path, ILockingProvider::LOCK_EXCLUSIVE, 'planninq task numbers');
				return;
			} catch (LockedException $e) {
				if ($attempt === self::LOCK_ATTEMPTS) {
					throw $e;
				}

				usleep(self::LOCK_WAIT);
			}
		}
	}//end lock()

	/**
	 * The highest number among the project's task keys that start with its key.
	 *
	 * @param string $projectId The project UUID.
	 * @param string $key       The project key.
	 *
	 * @return int
	 */
	private function highestNumber(string $projectId, string $key): int {
		$highest = 0;
		$pattern = '/^' . preg_quote($key, '/') . '-(\d+)$/';
		foreach ($this->tasksOf(projectId: $projectId) as $task) {
			if (preg_match($pattern, (string)($task['data']['key'] ?? ''), $match) === 1) {
				$highest = max($highest, (int)$match[1]);
			}
		}

		return $highest;
	}//end highestNumber()

	/**
	 * The tasks of a project, in the order the register returns them (creation order).
	 *
	 * @param string $projectId The project UUID.
	 *
	 * @return array<int,array{id:string,data:array<string,mixed>}>
	 */
	private function tasksOf(string $projectId): array {
		return $this->membership->rows(schema: 'task', filters: ['project' => $projectId]);
	}//end tasksOf()

	/**
	 * Write an object as the system: no RBAC, no events, so the counter guard lets it through.
	 *
	 * @param array{schema:string,uuid:string} $target The schema slug and the object UUID.
	 * @param array<string,mixed>              $data   The full object data.
	 *
	 * @return void
	 */
	private function writeAsSystem(array $target, array $data): void {
		['schema' => $schema, 'uuid' => $uuid] = $target;
		if ($this->openRegisterAvailable() === false) {
			$this->logger->warning('Planninq: OpenRegister is not installed; task numbers not written', ['schema' => $schema]);
			return;
		}

		$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		$write         = static fn () => $objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: ProjectMembershipService::REGISTER, schema: $schema),
				uuid: $uuid,
				policy: new SavePolicy(silent: true, validation: false)
			),
			_rbac: false,
			_multitenancy: false
		);

		$scope = $this->systemScope;
		if ($scope->available() === false) {
			$this->logger->warning('Planninq: OpenRegister has no system-operation scope; task numbers written without it', ['schema' => $schema]);
			$write();
			return;
		}

		$scope->run($write);
	}//end writeAsSystem()

	/**
	 * Whether OpenRegister is installed, so there is anything to write.
	 *
	 * @return bool
	 */
	private function openRegisterAvailable(): bool {
		return $this->membership->isAvailable();
	}//end openRegisterAvailable()
}//end class
