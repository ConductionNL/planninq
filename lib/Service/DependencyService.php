<?php

/**
 * Planninq Dependency Service
 *
 * Server-side management of directed task-to-task dependency edges
 * (blocker → blocked) with the one invariant OpenRegister cannot enforce:
 * the dependency graph of a project stays acyclic (a DAG).
 *
 * Reads (lists, board badge derivation) go straight to the OpenRegister API
 * per ADR-022. Only create/delete route through this service, because edge
 * creation needs graph validation (self/duplicate/cross-project/cycle) that
 * is genuine domain logic, not an ObjectService pass-through.
 *
 * @category Service
 * @package  OCA\Planninq\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/task-dependencies/specs/task-dependencies/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Planninq\Exception\DependencyValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Domain service for task dependency edges.
 *
 * The graph algorithm (cycle detection, blocked-state derivation) is kept pure
 * and side-effect free so it can be unit tested without OpenRegister, and now
 * lives in its own class: {@see DependencyGraph::wouldFormCycle()} and
 * {@see DependencyGraph::deriveBlockedTaskIds()} operate purely on edge/task
 * arrays. The OpenRegister read plane likewise lives in
 * {@see DependencyRepository}. The public {@see create()} / {@see delete()}
 * methods wrap both with the ObjectService writes and the membership (IDOR)
 * guard, which is all this class still owns.
 *
 * @spec openspec/changes/task-dependencies/specs/task-dependencies/spec.md
 */
class DependencyService {

	/**
	 * OpenRegister register slug owning the Planninq schemas.
	 *
	 * Moved from `planix` to `planninq` together with the MigrateRegisterSlug
	 * repair step, which renames the register ROW. This literal only resolves
	 * because that step runs first: OpenRegister looks a register up by slug and
	 * by nothing else, so a renamed slug here without the row rename would find
	 * no register at all.
	 *
	 * @var string
	 */
	private const REGISTER = 'planninq';

	/**
	 * OpenRegister schema slug for dependency edges.
	 *
	 * @var string
	 */
	private const SCHEMA = 'dependency';

	/**
	 * The link types the dependency schema allows; only `blocks` blocks.
	 *
	 * @var array<int,string>
	 */
	public const LINK_TYPES = ['blocks', 'relates', 'duplicates', 'clones', 'splits', 'causes'];

	/**
	 * Constructor for the DependencyService.
	 *
	 * @param DependencyRepository $repository The OpenRegister read plane for edges/tasks/projects.
	 * @param DependencyGraph $graph The pure cycle-detection algorithms.
	 * @param IUserSession $userSession The current user session (membership guard).
	 * @param LoggerInterface $logger The logger.
	 * @param IGroupManager|null $groupManager The caller's groups, for a project shared with a group.
	 *
	 * @return void
	 */
	public function __construct(
		private DependencyRepository $repository,
		private DependencyGraph $graph,
		private IUserSession $userSession,
		private LoggerInterface $logger,
		private ?IGroupManager $groupManager=null,
	) {

	}//end __construct()

	/**
	 * Create a directed dependency edge (blocker → blocked).
	 *
	 * Validation chain (order matters — cheapest/safest first):
	 *   1. distinct UUIDs (no self-edge);
	 *   2. both tasks exist and share a project;
	 *   3. the caller is a member of that project (IDOR guard);
	 *   4. the edge is not already present (no duplicate);
	 *   5. adding it would not close a cycle (DFS over the project's edges).
	 * Only after all five pass is the edge saved through ObjectService.
	 *
	 * A link that is not `blocks` (relates, duplicates and the other types the
	 * schema names) does not block and so is not checked for a cycle.
	 *
	 * @param string $blocker UUID of the blocking task.
	 * @param string $blocked UUID of the blocked task.
	 * @param string $type    The link type, `blocks` by default.
	 *
	 * @return array<string,mixed> The serialised stored edge.
	 *
	 * @throws DependencyValidationException On any validation failure (carries an HTTP-mappable code).
	 *
	 * @spec openspec/changes/task-dependencies/specs/task-dependencies/spec.md
	 * @spec openspec/changes/planning-dependencies-on-task-page/tasks.md#task-3.1
	 */
	public function create(string $blocker, string $blocked, string $type='blocks'): array {
		$this->assertKnownType(type: $type);

		// 1. No self-edge.
		$this->assertDistinctTasks(blocker: $blocker, blocked: $blocked);

		$objectService = $this->repository->objectService();

		// 2. Both tasks exist and share a project; 3. the caller is a member of it (IDOR guard).
		$projectId = $this->memberProjectId(objectService: $objectService, tasks: ['blocker' => $blocker, 'blocked' => $blocked]);

		// 4. + 5. No duplicate edge; no cycle. Loads the project edges once.
		$edges = $this->repository->fetchProjectEdges(objectService: $objectService, projectId: $projectId);
		$this->assertNotDuplicate(edges: $edges, blocker: $blocker, blocked: $blocked);
		if ($type === 'blocks') {
			$this->assertNoCycle(objectService: $objectService, edges: $edges, blocker: $blocker, blocked: $blocked);
		}

		return $this->persist(
			objectService: $objectService,
			edge: ['blocker' => $blocker, 'blocked' => $blocked, 'type' => $type, 'project' => $projectId]
		);
	}//end create()

	/**
	 * The project both tasks share, once the caller is known to be a member of it.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string,string> $tasks         UUIDs of the blocking (`blocker`) and the blocked (`blocked`) task.
	 *
	 * @return string
	 *
	 * @throws DependencyValidationException When a task is missing, they differ in project or the caller is no member.
	 */
	private function memberProjectId(object $objectService, array $tasks): string {
		$projectId = $this->resolveSharedProjectId(objectService: $objectService, blocker: $tasks['blocker'], blocked: $tasks['blocked']);
		$this->assertProjectMember(objectService: $objectService, projectId: $projectId);

		return $projectId;
	}//end memberProjectId()

	/**
	 * Refuse a link type the schema does not name.
	 *
	 * @param string $type The link type.
	 *
	 * @return void
	 *
	 * @throws DependencyValidationException When the type is unknown.
	 */
	private function assertKnownType(string $type): void {
		if (in_array($type, self::LINK_TYPES, true) === false) {
			throw new DependencyValidationException(
				message: 'Unknown link type.',
				code: DependencyValidationException::CODE_VALIDATION
			);
		}
	}//end assertKnownType()

	/**
	 * Store one checked edge and log it.
	 *
	 * @param object               $objectService OpenRegister's object service.
	 * @param array<string,string> $edge          The blocker, blocked, type and project.
	 *
	 * @return array<string,mixed> The serialised stored edge.
	 */
	private function persist(object $objectService, array $edge): array {
		$saved = $objectService->saveObject(
			object: $edge,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA)),
			_rbac: false
		);

		$this->logger->info(
			'Planninq: dependency created',
			['blocker' => $edge['blocker'], 'blocked' => $edge['blocked'], 'project' => $edge['project']]
		);

		return $saved->jsonSerialize();
	}//end persist()

	/**
	 * Create the links of an imported plan in one project, with the same checks as create().
	 *
	 * The project's edges are read once and every accepted link joins them, so
	 * a plan's links are checked against each other too. A self link or one
	 * that would close a cycle of blocking links is refused and counted; an
	 * edge that already exists is counted as existing and not written again,
	 * which makes a rerun of the same import safe. The caller has already
	 * checked that the acting user may restructure this project (its owner or
	 * an admin), and every task id is one it created or matched in that
	 * project, so the membership step of create() is not repeated here.
	 *
	 * @param string                                                   $projectId The project UUID.
	 * @param list<array{blocker:string,blocked:string,type:string}> $links     The links.
	 *
	 * @return array{created:int,existing:int,refused:int}
	 *
	 * @spec openspec/changes/integration-msproject-import/tasks.md#task-2.1
	 */
	public function createImported(string $projectId, array $links): array {
		$objectService = $this->repository->objectService();
		$edges         = $this->repository->fetchProjectEdges(objectService: $objectService, projectId: $projectId);
		$result        = ['created' => 0, 'existing' => 0, 'refused' => 0];

		foreach ($links as $link) {
			$edge    = ['blocker' => $link['blocker'], 'blocked' => $link['blocked'], 'type' => $link['type']];
			$outcome = $this->importOutcome(edges: $edges, edge: $edge);
			if ($outcome === 'created') {
				$this->saveImported(objectService: $objectService, edge: $edge, projectId: $projectId);
				$edges[] = $edge;
			}

			$result[$outcome]++;
		}

		return $this->logImported(projectId: $projectId, result: $result);
	}//end createImported()

	/**
	 * Log what an import did and hand the counts back.
	 *
	 * @param string                                       $projectId The project UUID.
	 * @param array{created:int,existing:int,refused:int} $result    The counts.
	 *
	 * @return array{created:int,existing:int,refused:int}
	 */
	private function logImported(string $projectId, array $result): array {
		$this->logger->info('Planninq: imported dependency links', ['project' => $projectId] + $result);

		return $result;
	}//end logImported()

	/**
	 * What an imported link comes to: `existing` when the project has it, `refused` when it may not exist, else `created`.
	 *
	 * @param array<int,array<string,mixed>>        $edges The project's edges so far.
	 * @param array{blocker:string,blocked:string,type:string} $edge  The link.
	 *
	 * @return string
	 */
	private function importOutcome(array $edges, array $edge): string {
		if ($this->hasEdge(edges: $edges, blocker: $edge['blocker'], blocked: $edge['blocked']) === true) {
			return 'existing';
		}

		if ($this->refusesImported(edges: $edges, edge: $edge) === true) {
			return 'refused';
		}

		return 'created';
	}//end importOutcome()

	/**
	 * Save one imported link as a dependency of the project.
	 *
	 * @param object                                           $objectService OpenRegister's object service.
	 * @param array{blocker:string,blocked:string,type:string} $edge          The link.
	 * @param string                                           $projectId     The project UUID.
	 *
	 * @return void
	 */
	private function saveImported(object $objectService, array $edge, string $projectId): void {
		$objectService->saveObject(
			object: $edge + ['project' => $projectId],
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA)),
			_rbac: false
		);
	}//end saveImported()

	/**
	 * Whether an imported link is refused: no blocker, a task blocking itself, or a blocking link that closes a cycle.
	 *
	 * @param array<int,array<string,mixed>>                $edges The project's edges so far.
	 * @param array{blocker:string,blocked:string,type:string} $edge  The imported link.
	 *
	 * @return bool
	 */
	private function refusesImported(array $edges, array $edge): bool {
		if ($edge['blocker'] === '' || $edge['blocker'] === $edge['blocked']) {
			return true;
		}

		return $edge['type'] === 'blocks' && $this->graph->cyclePath(edges: $edges, blocker: $edge['blocker'], blocked: $edge['blocked']) !== null;
	}//end refusesImported()

	/**
	 * Whether the edge list already holds blocker → blocked.
	 *
	 * @param array<int,array<string,mixed>> $edges   The edges.
	 * @param string                         $blocker The blocking task.
	 * @param string                         $blocked The blocked task.
	 *
	 * @return bool
	 */
	private function hasEdge(array $edges, string $blocker, string $blocked): bool {
		foreach ($edges as $edge) {
			if ((string)($edge['blocker'] ?? '') === $blocker && (string)($edge['blocked'] ?? '') === $blocked) {
				return true;
			}
		}

		return false;
	}//end hasEdge()

	/**
	 * Assert the two task ids are both present and distinct (no self-edge).
	 *
	 * @param string $blocker UUID of the blocking task.
	 * @param string $blocked UUID of the blocked task.
	 *
	 * @return void
	 *
	 * @throws DependencyValidationException When empty or equal.
	 */
	private function assertDistinctTasks(string $blocker, string $blocked): void {
		if ($blocker === '' || $blocked === '') {
			throw new DependencyValidationException(
				message: 'Both blocker and blocked task are required.',
				code: DependencyValidationException::CODE_VALIDATION
			);
		}

		if ($blocker === $blocked) {
			throw new DependencyValidationException(
				message: 'A task cannot depend on itself.',
				code: DependencyValidationException::CODE_VALIDATION
			);
		}

	}//end assertDistinctTasks()

	/**
	 * Verify both tasks exist and belong to the same project; return that project id.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param string $blocker UUID of the blocking task.
	 * @param string $blocked UUID of the blocked task.
	 *
	 * @return string The shared project UUID.
	 *
	 * @throws DependencyValidationException When a task is missing or the projects differ.
	 */
	private function resolveSharedProjectId(object $objectService, string $blocker, string $blocked): string {
		$blockerTask = $this->repository->fetchTask(objectService: $objectService, taskId: $blocker);
		$blockedTask = $this->repository->fetchTask(objectService: $objectService, taskId: $blocked);

		if ($blockerTask === null || $blockedTask === null) {
			throw new DependencyValidationException(
				message: 'One or both tasks could not be found.',
				code: DependencyValidationException::CODE_NOT_FOUND
			);
		}

		$projectId = (string)($blockerTask['project'] ?? '');
		if ($projectId === '' || $projectId !== (string)($blockedTask['project'] ?? '')) {
			throw new DependencyValidationException(
				message: 'Dependencies can only link tasks within the same project.',
				code: DependencyValidationException::CODE_VALIDATION
			);
		}

		return $projectId;
	}//end resolveSharedProjectId()

	/**
	 * Assert the proposed edge does not already exist.
	 *
	 * @param array<int,array<string,mixed>> $edges The project's existing edges.
	 * @param string $blocker UUID of the blocking task.
	 * @param string $blocked UUID of the blocked task.
	 *
	 * @return void
	 *
	 * @throws DependencyValidationException On a duplicate.
	 *
	 * @spec openspec/changes/planning-dependencies-on-task-page/tasks.md#task-3.1
	 */
	private function assertNotDuplicate(array $edges, string $blocker, string $blocked): void {
		foreach ($edges as $edge) {
			if ((string)($edge['blocker'] ?? '') === $blocker
				&& (string)($edge['blocked'] ?? '') === $blocked
			) {
				throw new DependencyValidationException(
					message: 'This dependency already exists.',
					code: DependencyValidationException::CODE_VALIDATION
				);
			}
		}

	}//end assertNotDuplicate()

	/**
	 * Assert a blocking edge would not close a cycle.
	 *
	 * @param object $objectService The OR ObjectService (for path rendering).
	 * @param array<int,array<string,mixed>> $edges The project's existing edges.
	 * @param string $blocker UUID of the blocking task.
	 * @param string $blocked UUID of the blocked task.
	 *
	 * @return void
	 *
	 * @throws DependencyValidationException On a cycle (message names the path).
	 *
	 * @spec openspec/changes/planning-dependencies-on-task-page/tasks.md#task-3.1
	 */
	private function assertNoCycle(object $objectService, array $edges, string $blocker, string $blocked): void {
		$path = $this->graph->cyclePath(edges: $edges, blocker: $blocker, blocked: $blocked);
		if ($path !== null) {
			$rendered = $this->renderPath(objectService: $objectService, path: $path);
			throw new DependencyValidationException(
				message: 'This dependency would create a cycle: ' . $rendered,
				code: DependencyValidationException::CODE_VALIDATION
			);
		}

	}//end assertNoCycle()

	/**
	 * Delete a dependency edge after a project-membership guard.
	 *
	 * Fails closed: without a session nothing is read, and an edge with no
	 * project the caller can read is deleted by an admin only. The guard is the
	 * check, so the delete itself runs with RBAC off, as the create does.
	 *
	 * @param string $id UUID of the dependency edge to delete.
	 *
	 * @return void
	 *
	 * @throws DependencyValidationException When there is no session, the edge is not found, or the caller may not delete it.
	 *
	 * @spec openspec/changes/task-dependencies/specs/task-dependencies/spec.md
	 */
	public function delete(string $id): void {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new DependencyValidationException(
				message: 'Authentication required.',
				code: DependencyValidationException::CODE_UNAUTHENTICATED
			);
		}

		$objectService = $this->scopedObjectService();
		$entity        = $this->findEdge(objectService: $objectService, id: $id);
		$uuid   = (string)$entity->getUuid();

		$projectId = $this->edgeProject(objectService: $objectService, edge: $entity->getObject());
		if ($projectId === '') {
			$this->assertAdmin(uid: $user->getUID());
		}

		if ($projectId !== '') {
			$this->assertProjectMember(objectService: $objectService, projectId: $projectId);
		}

		// Deleted by the uuid of the edge the guard checked, never by the identifier the caller sent.
		$this->deleteEdge(objectService: $objectService, uuid: $uuid);

		$this->logger->info('Planninq: dependency deleted', ['id' => $uuid]);

	}//end delete()

	/**
	 * The dependency edge an identifier names, with a uuid and both ends.
	 *
	 * Scoped to the dependency table: an unscoped find answers the first table holding the id, _id, slug or uri.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param string $id            The identifier the caller sent.
	 *
	 * @return object
	 *
	 * @throws DependencyValidationException When no such edge exists.
	 */
	private function findEdge(object $objectService, string $id): object {
		try {
			$entity = $objectService->find(id: $id, options: new ObjectFindOptions(register: self::REGISTER, schema: self::SCHEMA));
		} catch (DoesNotExistException) {
			// OpenRegister throws for an identifier no table holds; that is the same not-found as a null answer.
			$entity = null;
		}

		if ($entity === null || (string)($entity->getUuid() ?? '') === '' || $this->isEdge(data: (array)$entity->getObject()) === false) {
			throw new DependencyValidationException(
				message: 'Dependency not found.',
				code: DependencyValidationException::CODE_NOT_FOUND
			);
		}

		return $entity;
	}//end findEdge()

	/**
	 * Whether stored data is a dependency edge: the dependency schema requires both ends.
	 *
	 * @param array<string,mixed> $data The stored object.
	 *
	 * @return bool
	 */
	private function isEdge(array $data): bool {
		return array_key_exists('blocker', $data) === true && array_key_exists('blocked', $data) === true;
	}//end isEdge()

	/**
	 * Refuse a caller who is not an admin; without a group manager nobody is.
	 *
	 * @param string $uid The acting user.
	 *
	 * @return void
	 *
	 * @throws DependencyValidationException When the caller is not an admin.
	 */
	private function assertAdmin(string $uid): void {
		if ($this->groupManager?->isAdmin($uid) !== true) {
			throw new DependencyValidationException(
				message: 'Only an admin may delete a dependency whose tasks belong to no project.',
				code: DependencyValidationException::CODE_FORBIDDEN
			);
		}
	}//end assertAdmin()

	/**
	 * The project an edge belongs to: its blocker task's project, else its blocked task's, else its own stored one.
	 *
	 * The fallbacks keep the cleanup of an edge whose tasks are gone
	 * member-gated. The stored project counts only when the caller can read it.
	 * An empty string means no project is found.
	 *
	 * @param object              $objectService The OR ObjectService.
	 * @param array<string,mixed> $edge          The stored edge.
	 *
	 * @return string
	 */
	private function edgeProject(object $objectService, array $edge): string {
		foreach (['blocker', 'blocked'] as $end) {
			$task      = $this->repository->fetchTask(objectService: $objectService, taskId: (string)($edge[$end] ?? ''));
			$projectId = (string)($task['project'] ?? '');
			if ($projectId !== '') {
				return $projectId;
			}
		}

		return $this->storedProject(objectService: $objectService, projectId: (string)($edge['project'] ?? ''));
	}//end edgeProject()

	/**
	 * The edge's stored project when the caller can read it, else an empty string.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param string $projectId     The project the edge stores.
	 *
	 * @return string
	 */
	private function storedProject(object $objectService, string $projectId): string {
		if ($projectId === '') {
			return '';
		}

		$objectService->setRegister(self::REGISTER);
		$objectService->setSchema('project');
		if ($objectService->find(id: $projectId, options: new ObjectFindOptions(register: self::REGISTER, schema: 'project')) === null) {
			return '';
		}

		return $projectId;
	}//end storedProject()

	/**
	 * Cascade-remove every edge in which a task participates (as blocker or blocked).
	 *
	 * Called from the task delete flow and the move-to-another-project flow so
	 * the same-project invariant holds by construction. Uses a server-trusted
	 * delete (the caller has already been authorised to mutate the task).
	 *
	 * @param string $taskId UUID of the task being deleted or moved.
	 *
	 * @return int Number of edges removed.
	 *
	 * @spec openspec/changes/task-dependencies/specs/task-dependencies/spec.md
	 */
	public function removeEdgesForTask(string $taskId): int {
		if ($taskId === '') {
			return 0;
		}

		$objectService = $this->scopedObjectService();
		$edgeIds       = $this->edgeIdsOfTask(taskId: $taskId, objectService: $objectService);
		foreach ($edgeIds as $edgeId) {
			$this->deleteEdge(objectService: $objectService, uuid: $edgeId);
		}

		$removed = count($edgeIds);

		if ($removed > 0) {
			$this->logger->info('Planninq: dependency edges cascaded', ['task' => $taskId, 'removed' => $removed]);
		}

		return $removed;
	}//end removeEdgesForTask()

	/**
	 * The ids of every edge in which a task is the blocker or the blocked task.
	 *
	 * @param string $taskId        UUID of the task.
	 * @param object $objectService The OR ObjectService, scoped to the dependency schema.
	 *
	 * @return string[] The edge ids, edges without an id left out.
	 */
	private function edgeIdsOfTask(string $taskId, object $objectService): array {
		$edgeIds = [];
		foreach ($this->repository->fetchAllEdges(objectService: $objectService) as $edge) {
			$edgeId = (string)($edge['id'] ?? '');
			$touches = (string)($edge['blocker'] ?? '') === $taskId || (string)($edge['blocked'] ?? '') === $taskId;
			if ($edgeId !== '' && $touches === true) {
				$edgeIds[] = $edgeId;
			}
		}

		return $edgeIds;
	}//end edgeIdsOfTask()

	/**
	 * The OR ObjectService, scoped to the dependency register and schema.
	 *
	 * @return object The scoped ObjectService.
	 */
	private function scopedObjectService(): object {
		$objectService = $this->repository->objectService();
		$objectService->setRegister(self::REGISTER);
		$objectService->setSchema(self::SCHEMA);

		return $objectService;
	}//end scopedObjectService()

	/**
	 * Delete one dependency edge, server-trusted (the caller has already been authorised).
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param string $uuid          UUID of the edge.
	 *
	 * @return void
	 */
	private function deleteEdge(object $objectService, string $uuid): void {
		$objectService->deleteObject(
			new ObjectDeletion(uuid: $uuid, target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA)),
			_rbac: false
		);
	}//end deleteEdge()

	/**
	 * Assert the current user may change the given project's work (owner,
	 * manager or member, in person or through a group); throw otherwise.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param string $projectId UUID of the project.
	 *
	 * @return void
	 *
	 * @throws DependencyValidationException When unauthenticated or not a member.
	 *
	 * @spec openspec/changes/archive/2026-11-24-projects-members-and-roles/tasks.md#task-5.4
	 */
	private function assertProjectMember(object $objectService, string $projectId): void {
		$user = $this->userSession->getUser();
		if ($user === null) {
			$this->refuse(message: 'Authentication required.', code: DependencyValidationException::CODE_UNAUTHENTICATED);
		}

		$project  = $this->findProject(objectService: $objectService, projectId: $projectId);
		$groupIds = $this->userGroupIds(user: $user);

		if ((new ProjectRoles())->mayWrite(project: $project, uid: $user->getUID(), groupIds: $groupIds) === false) {
			$this->refuse(message: 'You are not a member of this project.', code: DependencyValidationException::CODE_FORBIDDEN);
		}

	}//end assertProjectMember()

	/**
	 * Throw a dependency validation refusal.
	 *
	 * @param string $message Refusal text.
	 * @param int    $code    Exception code.
	 *
	 * @return never
	 *
	 * @throws DependencyValidationException Always.
	 */
	private function refuse(string $message, int $code): never {
		throw new DependencyValidationException(message: $message, code: $code);

	}//end refuse()

	/**
	 * Load a project object or refuse with not-found.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param string $projectId     UUID of the project.
	 *
	 * @return array<string,mixed> The project data.
	 *
	 * @throws DependencyValidationException When the project does not exist.
	 */
	private function findProject(object $objectService, string $projectId): array {
		$objectService->setRegister(self::REGISTER);
		$objectService->setSchema('project');
		$entity = $objectService->find(id: $projectId, options: new ObjectFindOptions(register: self::REGISTER, schema: 'project'));
		if ($entity === null) {
			$this->refuse(message: 'Project not found.', code: DependencyValidationException::CODE_NOT_FOUND);
		}

		return $entity->getObject();

	}//end findProject()

	/**
	 * Group ids of a user, empty when no group manager is available.
	 *
	 * @param object $user The Nextcloud user.
	 *
	 * @return array<int,string> Group ids.
	 */
	private function userGroupIds(object $user): array {
		if ($this->groupManager === null) {
			return [];
		}

		return $this->groupManager->getUserGroupIds($user);

	}//end userGroupIds()

	/**
	 * Render a cycle path of task UUIDs as a human-readable title chain.
	 *
	 * Falls back to the UUID when a task title cannot be resolved.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param array<int,string> $path Ordered task UUIDs.
	 *
	 * @return string e.g. "Fix login → Deploy → QA → Fix login".
	 */
	private function renderPath(object $objectService, array $path): string {
		$titles = [];
		foreach ($path as $uuid) {
			$task = $this->repository->fetchTask(objectService: $objectService, taskId: $uuid);
			$title = $uuid;
			if ($task !== null && ($task['title'] ?? '') !== '') {
				$title = (string)$task['title'];
			}

			$titles[] = $title;
		}

		return implode(' → ', $titles);
	}//end renderPath()
}//end class
