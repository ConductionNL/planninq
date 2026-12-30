<?php

/**
 * Planninq ProjectMembershipService
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Keeps a copy of each project's members on the objects that belong to it, so
 * OpenRegister can scope them with a rule it evaluates.
 *
 * WHY A COPY (planninq#681)
 * -------------------------
 * `task`, `column` and `projectPhase` limited every verb, and `plannedTimeEntry`
 * a read rule, to project members with
 * `{"project": {"$in": {"$lookup": {"schema": "project", ...}}}}`. OpenRegister
 * has no `$lookup` operator and no cross-schema operator of any kind. It stored
 * the rule and used the `$lookup` map as the literal operand of `$in`, so the
 * rule matched no row: members saw an empty board and a task create answered
 * 403 (verified live, see the issue and openregister#4089).
 *
 * OpenRegister does evaluate `{"members": {"$contains": "$userId"}}` on an array
 * property, on the list path and the single-object path alike; the `project`
 * schema already relies on it. So each of the four schemas now carries its own
 * `members` list. This service computes it (the project's `members` plus its
 * `owner`, who can always reach the project through OpenRegister's owner rule),
 * and writes it to every object of a project when that project's membership
 * changes, and to every existing object on upgrade.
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
 * @spec openspec/specs/projects/spec.md
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Computes and writes the denormalised `members` list of project-scoped objects.
 *
 * @spec openspec/specs/projects/spec.md
 */
class ProjectMembershipService implements ProjectMembershipServiceInterface {

	/**
	 * The role lists every project-scoped object carries besides `members`
	 * (projects-members-and-roles): users who only read, the groups who
	 * write (owning, manager and member groups) and the groups who only read.
	 */
	public const ROLE_FIELDS = ['viewers', 'memberGroups', 'viewerGroups'];

	/**
	 * The one scoped schema that may name its project only through its task.
	 *
	 * @var string
	 */
	private const TIME_ENTRY_SCHEMA = 'plannedTimeEntry';

	/**
	 * The scoped schema whose project is always its task's (integration-code-forge-links).
	 *
	 * @var string
	 */
	private const FORGE_LINK_SCHEMA = 'forgeLink';

	/**
	 * The dependency edge schema, scoped by the project of its tasks.
	 *
	 * @var string
	 */
	private const DEPENDENCY_SCHEMA = 'dependency';

	/**
	 * Largest `IN` list sent in one search, below the 1000-item cap some databases enforce.
	 *
	 * @var integer
	 */
	private const IN_CHUNK = 500;


	/**
	 * Members per project id for this request; null for a project that did not resolve.
	 *
	 * @var array<string, array<int,string>|null>
	 */
	private array $membersCache = [];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's ObjectService at runtime.
	 * @param IAppManager $appManager Tells whether OpenRegister is installed.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppManager $appManager,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether OpenRegister is installed, so there is anything to read or write.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/projects/spec.md
	 */
	public function isAvailable(): bool {
		return $this->appManager->isInstalled('openregister');
	}//end isAvailable()

	/**
	 * The members list a project hands down: the people who write its work,
	 * its members, its managers and its owner, sorted and distinct.
	 *
	 * @param array<string,mixed> $project The project data.
	 *
	 * @return array<int,string> The user ids.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-2.3
	 */
	private function membersFromProject(array $project): array {
		$members   = $this->listOf(project: $project, field: 'members');
		$members   = array_merge($members, $this->listOf(project: $project, field: 'managers'));
		$members[] = ($project['owner'] ?? '');

		return $this->normalise(members: $members);
	}//end membersFromProject()

	/**
	 * Every list a project hands down to its objects, keyed by the field the
	 * objects carry it in: `members` (users who write), `viewers` (users who
	 * read), `memberGroups` (the owning, manager and member groups, who write)
	 * and `viewerGroups` (groups who read).
	 *
	 * @param array<string,mixed> $project The project data.
	 *
	 * @return array<string,array<int,string>> Field to sorted, distinct ids.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-2.3
	 */
	public function childLists(array $project): array {
		$writerGroups = array_merge(
			$this->listOf(project: $project, field: 'ownerGroups'),
			$this->listOf(project: $project, field: 'managerGroups'),
			$this->listOf(project: $project, field: 'memberGroups')
		);

		return [
			'members'      => $this->membersFromProject(project: $project),
			'viewers'      => $this->normalise(members: $this->listOf(project: $project, field: 'viewers')),
			'memberGroups' => $this->normalise(members: $writerGroups),
			'viewerGroups' => $this->normalise(members: $this->listOf(project: $project, field: 'viewerGroups')),
		];
	}//end childLists()

	/**
	 * One list field of a project, or none when it is missing or not a list.
	 *
	 * @param array<string,mixed> $project The project data.
	 * @param string              $field   The list field.
	 *
	 * @return array<int|string,mixed>
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-2.3
	 */
	private function listOf(array $project, string $field): array {
		$values = ($project[$field] ?? []);
		if (is_array($values) === false) {
			return [];
		}

		return $values;
	}//end listOf()

	/**
	 * A stored `members` value as a sorted, distinct list, for comparison.
	 *
	 * @param mixed $members The stored value.
	 *
	 * @return array<int,string> The user ids.
	 *
	 * @spec openspec/specs/projects/spec.md
	 */
	public function normalise(mixed $members): array {
		if (is_array($members) === false) {
			return [];
		}

		$ids = [];
		foreach ($members as $member) {
			if (is_scalar($member) === true && (string)$member !== '') {
				$ids[(string)$member] = true;
			}
		}

		$ids = array_map('strval', array_keys($ids));
		sort($ids);

		return $ids;
	}//end normalise()

	/**
	 * The project an object of a scoped schema belongs to.
	 *
	 * A planned time entry may name only its task; its project is then the task's,
	 * and '' when the task it names does not resolve.
	 *
	 * @param string $schemaSlug The object's schema slug.
	 * @param array<string,mixed> $data The object data.
	 *
	 * @return string The project uuid, or '' when none resolves.
	 *
	 * @spec openspec/specs/projects/spec.md
	 */
	public function projectIdFor(string $schemaSlug, array $data): string {
		if ($schemaSlug === self::FORGE_LINK_SCHEMA) {
			// Always the task's project: a code link may not claim another one.
			return (string)($this->container->get('OCA\\Planninq\\Service\\ForgeLinkService')->linkedTask(data: $data)['project'] ?? '');
		}

		$projectId = $this->referenceId(value: ($data['project'] ?? null));
		if ($schemaSlug !== self::TIME_ENTRY_SCHEMA) {
			return $projectId;
		}

		// A time entry's project is its task's: a sent `project` may not book the time elsewhere.
		$taskId = $this->referenceId(value: ($data['task'] ?? null));
		if ($taskId === '') {
			return $projectId;
		}

		// A task that does not resolve gives no project, so the sent one is not taken on trust.
		$task = $this->findData(schema: 'task', id: $taskId);
		if ($task === null) {
			return '';
		}

		return $this->referenceId(value: ($task['project'] ?? null));
	}//end projectIdFor()

	/**
	 * The members list of a project, cached for the request.
	 *
	 * @param string $projectId The project uuid.
	 *
	 * @return array<int,string>|null The user ids, or null when the project does not resolve.
	 *
	 * @spec openspec/specs/projects/spec.md
	 */
	public function membersOfProject(string $projectId): ?array {
		if ($projectId === '') {
			return null;
		}

		if (array_key_exists($projectId, $this->membersCache) === false) {
			$project = $this->findData(schema: self::PROJECT_SCHEMA, id: $projectId);
			$members = null;
			if ($project !== null) {
				$members = $this->membersFromProject(project: $project);
			}

			$this->membersCache[$projectId] = $members;
		}

		return $this->membersCache[$projectId];
	}//end membersOfProject()

	/**
	 * The owner of a project, or null when the project does not resolve.
	 *
	 * @param string $projectId The project UUID.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-1.1
	 */
	public function ownerOfProject(string $projectId): ?string {
		if ($projectId === '') {
			return null;
		}

		$owner = ($this->findData(schema: self::PROJECT_SCHEMA, id: $projectId)['owner'] ?? null);
		if (is_string($owner) === false || $owner === '') {
			return null;
		}

		return $owner;
	}//end ownerOfProject()

	/**
	 * One planninq object's stored data, read as the system, or null when it does not resolve.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The UUID.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/changes/projects-grouping-hierarchy-fields/tasks.md#task-1.3
	 */
	public function objectData(string $schema, string $id): ?array {
		if ($id === '') {
			return null;
		}

		return $this->findData(schema: $schema, id: $id);
	}//end objectData()

	/**
	 * Every planninq object of one schema matching the filters, read with RBAC off.
	 *
	 * @param string              $schema  The schema slug.
	 * @param array<string,mixed> $filters OpenRegister search filters.
	 *
	 * @return array<int,array{id:string,data:array<string,mixed>}>
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-2.1
	 */
	public function rows(string $schema, array $filters): array {
		return $this->search(objectService: $this->objectService(), schema: $schema, filters: $filters);
	}//end rows()

	/**
	 * Write a project's members list to every object of that project that is out of step.
	 *
	 * Writes run as the system (`_rbac: false`, all organisations), silent (no
	 * audit row, event or notification per object) and without validation: the
	 * acting user changed the project, and only `members` changes on the object.
	 * One object that refuses the write is logged and does not stop the rest.
	 *
	 * The same writes keep `portfolioReaders` in step: pass that field and the
	 * managers of the project's portfolio.
	 *
	 * @param string            $projectId The project uuid.
	 * @param array<int,string> $members   The list, for `members` from membersFromProject().
	 * @param string            $field     `members`, or READERS_FIELD for the portfolio readers.
	 *
	 * @return int The number of objects written.
	 *
	 * @spec openspec/specs/projects/spec.md
	 */
	public function syncProjectMembers(string $projectId, array $members, string $field = 'members'): int {
		$members = $this->normalise(members: $members);
		if ($field === 'members') {
			$this->membersCache[$projectId] = $members;
		}

		return $this->syncField(projectId: $projectId, field: $field, values: $members);
	}//end syncProjectMembers()

	/**
	 * Write one access list to every object of a project that is out of step.
	 *
	 * @param string            $projectId The project uuid.
	 * @param string            $field     `members` or `portfolioReaders`.
	 * @param array<int,string> $values    The normalised list.
	 *
	 * @return int The number of objects written.
	 */
	private function syncField(string $projectId, string $field, array $values): int {
		if ($projectId === '') {
			return 0;
		}

		$objectService = $this->objectService();
		$sync    = ['project' => $projectId, 'field' => $field, 'values' => $values];
		$written = 0;
		foreach ($this->staleChildren(objectService: $objectService, sync: $sync) as $schema => $children) {
			$written += $this->writeFieldToAll(objectService: $objectService, write: ['schema' => $schema, 'children' => $children] + $sync);
		}

		return $written;
	}//end syncField()

	/**
	 * A project's objects whose access field is out of step, by schema.
	 *
	 * @param object              $objectService OpenRegister's ObjectService.
	 * @param array<string,mixed> $sync          The `project` uuid, the `field` and its normalised `values`.
	 *
	 * @return array<string,array<int,array{schema: string, id: string, data: array<string,mixed>}>>
	 */
	private function staleChildren(object $objectService, array $sync): array {
		$stale = [];
		foreach ($this->childrenOf(objectService: $objectService, projectId: $sync['project']) as $child) {
			if ($this->normalise(members: ($child['data'][$sync['field']] ?? null)) !== $sync['values']) {
				$stale[$child['schema']][] = $child;
			}
		}

		return $stale;
	}//end staleChildren()

	/**
	 * Write one access field onto the out-of-step objects of one schema.
	 *
	 * One bulk write merges the field into every object; the per-object save
	 * runs ten times longer, because OpenRegister fires its update events for
	 * each. Where the bulk write is not there or refuses an object, the objects
	 * are written one by one, so one refusal still does not stop the rest.
	 *
	 * @param object              $objectService OpenRegister's ObjectService.
	 * @param array<string,mixed> $write         The `schema` slug, its `children`, the `field` and its `values`.
	 *
	 * @return int The number of objects written.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-2.3
	 */
	private function writeFieldToAll(object $objectService, array $write): int {
		$merged = null;
		if (method_exists($objectService, 'saveObjects') === true) {
			$merged = $this->mergeField(objectService: $objectService, write: $write);
		}

		if ($merged !== null) {
			return $merged;
		}

		$written = 0;
		foreach ($write['children'] as $child) {
			$written += $this->writeField(objectService: $objectService, child: $child, field: $write['field'], values: $write['values']);
		}

		return $written;
	}//end writeFieldToAll()

	/**
	 * Merge one access field into the objects of one schema in a single bulk write.
	 *
	 * @param object              $objectService OpenRegister's ObjectService.
	 * @param array<string,mixed> $write         The `schema` slug, its `children`, the `field` and its `values`.
	 *
	 * @return int|null The objects written, or null when they have to be written one by one.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-2.3
	 */
	private function mergeField(object $objectService, array $write): ?int {
		$fields = array_fill_keys(array_column($write['children'], 'id'), [$write['field'] => $write['values']]);
		try {
			$merged = (new ObjectFieldMerge(objectService: $objectService))->merge(schema: $write['schema'], fields: $fields);
		} catch (\Throwable $e) {
			$this->logger->warning('Planninq: the bulk write of an access list failed', ['schema' => $write['schema'], 'exception' => $e->getMessage()]);
			return null;
		}

		if ($merged['refused'] > 0) {
			return null;
		}

		return $merged['written'];
	}//end mergeField()

	/**
	 * Bring every project's objects in step: the upgrade back-fill.
	 *
	 * An object whose project no longer exists is left as it is, so it stays
	 * visible to admins only.
	 *
	 * @return array{projects: int, written: int} Projects visited and objects written.
	 *
	 * @spec openspec/specs/projects/spec.md
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-2.3
	 */
	public function syncAll(): array {
		$objectService = $this->objectService();
		$projects = 0;
		$written = $this->backfillDependencyProjects(objectService: $objectService);
		foreach ($this->search(objectService: $objectService, schema: self::PROJECT_SCHEMA, filters: []) as $project) {
			$projects++;
			foreach ($this->childLists(project: $project['data']) as $field => $values) {
				$written += $this->syncProjectMembers(projectId: $project['id'], members: $values, field: $field);
			}

			$written += $this->syncProjectMembers(
				projectId: $project['id'],
				members: $this->normalise(members: ($project['data'][self::READERS_FIELD] ?? [])),
				field: self::READERS_FIELD
			);
		}

		return ['projects' => $projects, 'written' => $written];
	}//end syncAll()

	/**
	 * Give every dependency edge stored without a project the project of its blocking task.
	 *
	 * Edges are read by the people of their project; one without a project is
	 * visible to admins only. Both tasks of an edge are in the same project.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 *
	 * @return int The number of edges written.
	 *
	 * @spec openspec/specs/task-dependencies/spec.md
	 */
	private function backfillDependencyProjects(object $objectService): int {
		$written = 0;
		foreach ($this->search(objectService: $objectService, schema: self::DEPENDENCY_SCHEMA, filters: []) as $edge) {
			if ($this->referenceId(value: ($edge['data']['project'] ?? null)) !== '') {
				continue;
			}

			$task      = $this->findData(schema: 'task', id: $this->referenceId(value: ($edge['data']['blocker'] ?? null)));
			$projectId = $this->referenceId(value: ($task['project'] ?? null));
			if ($projectId !== '') {
				$written += $this->writeField(
					objectService: $objectService,
					child: ['schema' => self::DEPENDENCY_SCHEMA] + $edge,
					field: 'project',
					values: $projectId
				);
			}
		}

		return $written;
	}//end backfillDependencyProjects()

	/**
	 * Every object of a project across the scoped schemas, each once.
	 *
	 * Planned time entries are found by their own `project` and, for those that
	 * name only a task, by the project's task ids.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param string $projectId The project uuid.
	 *
	 * @return array<string, array{schema: string, id: string, data: array<string,mixed>}> Keyed `schema/id`.
	 */
	private function childrenOf(object $objectService, string $projectId): array {
		$children = [];
		$taskIds = [];
		foreach (self::SCOPED_SCHEMAS as $schema) {
			foreach ($this->search(objectService: $objectService, schema: $schema, filters: ['project' => $projectId]) as $row) {
				$children[$schema . '/' . $row['id']] = ['schema' => $schema] + $row;
				if ($schema === 'task') {
					$taskIds[] = $row['id'];
				}
			}
		}

		return array_merge($children, $this->taskTimeEntries(objectService: $objectService, taskIds: $taskIds));
	}//end childrenOf()

	/**
	 * The time entries that name one of these tasks, searched in chunks.
	 *
	 * @param object            $objectService OpenRegister's ObjectService.
	 * @param array<int,string> $taskIds       The project's task ids.
	 *
	 * @return array<string, array{schema: string, id: string, data: array<string,mixed>}> Keyed `schema/id`.
	 */
	private function taskTimeEntries(object $objectService, array $taskIds): array {
		$entries = [];
		foreach (array_chunk($taskIds, self::IN_CHUNK) as $chunk) {
			foreach ($this->search(objectService: $objectService, schema: self::TIME_ENTRY_SCHEMA, filters: ['task' => $chunk]) as $row) {
				$entries[self::TIME_ENTRY_SCHEMA . '/' . $row['id']] = ['schema' => self::TIME_ENTRY_SCHEMA] + $row;
			}
		}

		return $entries;
	}//end taskTimeEntries()

	/**
	 * Write one access field onto one object.
	 *
	 * @param object                                                       $objectService OpenRegister's ObjectService.
	 * @param array{schema: string, id: string, data: array<string,mixed>} $child         The object.
	 * @param string                                                       $field         An access list, or `project` on a dependency edge.
	 * @param array<int,string>|string                                     $values        The list, or the project uuid.
	 *
	 * @return int 1 when written, 0 when the write was refused.
	 */
	private function writeField(object $objectService, array $child, string $field, array|string $values): int {
		$data = $child['data'];
		$data[$field] = $values;

		try {
			self::saveSilently(objectService: $objectService, child: ['data' => $data] + $child);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Planninq: could not write an access list of a project object; people may not see it',
				['schema' => $child['schema'], 'object' => $child['id'], 'field' => $field, 'exception' => $e->getMessage()]
			);
			return 0;
		}

		return 1;
	}//end writeField()

	/**
	 * Save a child object's data in place, with no events and no validation.
	 *
	 * @param object              $objectService OpenRegister's object service.
	 * @param array<string,mixed> $child         The child: its `id` and `schema`, and in `data` the data to save.
	 *
	 * @return void
	 */
	private static function saveSilently(object $objectService, array $child): void {
		$objectService->saveObject(
			object: $child['data'],
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: $child['schema']),
				uuid: $child['id'],
				policy: new SavePolicy(silent: true, validation: false)
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveSilently()

	/**
	 * Search one planninq schema as the system.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param string $schema The schema slug.
	 * @param array<string,mixed> $filters Filters: a scalar is equality, a list is IN.
	 *
	 * @return array<int, array{id: string, data: array<string,mixed>}> The rows found.
	 *
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	private function search(object $objectService, string $schema, array $filters): array {
		return (new ObjectRows())->search(objectService: $objectService, register: self::REGISTER, schema: $schema, filters: $filters);
	}//end search()

	/**
	 * Read one planninq object as the system.
	 *
	 * The membership check must not depend on what the acting user may read,
	 * and an upgrade has no user at all.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id The uuid.
	 *
	 * @return array<string,mixed>|null The object data, or null when it does not resolve.
	 *
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	private function findData(string $schema, string $id): ?array {
		if ($this->isAvailable() === false) {
			return null;
		}

		$entity = (new SystemObjectReader(container: $this->container, logger: $this->logger))->find(schema: $schema, id: $id);
		if ($entity === null) {
			return null;
		}

		return (new ObjectRows())->data(row: $entity);
	}//end findData()

	/**
	 * OpenRegister's ObjectService.
	 *
	 * @return object The service.
	 *
	 * @throws RuntimeException When OpenRegister is not installed.
	 */
	private function objectService(): object {
		if ($this->isAvailable() === false) {
			throw new RuntimeException('OpenRegister is not installed.');
		}

		return $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
	}//end objectService()

	/**
	 * A reference value as a uuid string.
	 *
	 * A relation arrives as a uuid string, or resolved as an object carrying it.
	 *
	 * @param mixed $value The reference.
	 *
	 * @return string The uuid, or ''.
	 */
	private function referenceId(mixed $value): string {
		if (is_string($value) === true) {
			return trim($value);
		}

		if (is_array($value) === true) {
			$candidate = ($value['id'] ?? ($value['uuid'] ?? ($value['value'] ?? ($value['@self']['id'] ?? ''))));
			if (is_string($candidate) === true) {
				return trim($candidate);
			}
		}

		return '';
	}//end referenceId()
}//end class
