<?php

/**
 * Planninq ProjectActionService
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The actions that write several objects at once, done on the server instead
 * of as a run of browser requests. The browser version stopped half-way on a
 * refused or failed write and left the data half-changed: a project without
 * its tasks but with its risks and finance lines (still readable by former
 * members), a release marked shipped with a back-dated client time, a parent
 * deleted with only some of its subtasks, a partial copy.
 *
 * Each action checks the caller's rights for the whole action first, then
 * writes as an OpenRegister system operation, so no per-object guard refuses
 * a write half-way. Writes run children first and the main object last, so a
 * failure leaves the main object in place and the action can simply be run
 * again.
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

use OCA\Planninq\Exception\ProjectActionException;
use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;

/**
 * Server-side multi-object actions on projects, releases and task trees.
 *
 * @spec openspec/specs/projects/spec.md
 */
class ProjectActionService {

	/**
	 * The schemas deleted with a project besides its tasks and columns, in order.
	 *
	 * @var array<int,string>
	 */
	private const PROJECT_CHILDREN = [
		'plannedTimeEntry',
		'forgeLink',
		'boardFilter',
		'projectLogEntry',
		'risk',
		'projectStatusReport',
		'financeLine',
		'projectRelease',
		'iteration',
		'wikiPage',
		'projectPhase',
	];

	/**
	 * Task statuses that count as finished when a release ships.
	 *
	 * @var array<int,string>
	 */
	private const FINISHED = ['done', 'cancelled'];

	/**
	 * The fields a copied task takes over from the original.
	 *
	 * @var array<int,string>
	 */
	private const COPIED_FIELDS = ['description', 'labels', 'column', 'columnOrder', 'priority', 'project'];

	/**
	 * Constructor.
	 *
	 * @param ProjectMembershipServiceInterface $membership  Reads planninq objects as the system.
	 * @param ProjectActionSupport              $support     Checks the caller and writes as the system.
	 * @param ITimeFactory                      $timeFactory The server clock.
	 * @param IL10N                             $l10n        Names a copy.
	 * @param ProjectDeletionScope              $deletions   Marks the project while its objects are deleted.
	 */
	public function __construct(
		private ProjectMembershipServiceInterface $membership,
		private ProjectActionSupport $support,
		private ITimeFactory $timeFactory,
		private IL10N $l10n,
		private ProjectDeletionScope $deletions = new ProjectDeletionScope(),
	) {
	}//end __construct()

	/**
	 * Delete a project and everything in it.
	 *
	 * Only the project's owner, a member of its owning group or an admin may.
	 *
	 * @param string $projectId The project UUID.
	 *
	 * @return int The number of objects deleted, the project included.
	 *
	 * @throws ProjectActionException When the project does not resolve or the caller may not delete it.
	 *
	 * @spec openspec/specs/projects/spec.md
	 */
	public function deleteProject(string $projectId): int {
		$this->assertMayDeleteProject(projectId: $projectId);

		$doomed = $this->projectObjects(projectId: $projectId);
		$this->deletions->run(
			projectId: $projectId,
			work: fn () => $this->support->asSystem(
				writes: function () use ($doomed): void {
					foreach ($doomed as [$schema, $id]) {
						$this->support->deleteAsSystem(schema: $schema, id: $id);
					}
				}
			)
		);

		return count($doomed);
	}//end deleteProject()

	/**
	 * Refuse unless the caller is an admin or the project's owner.
	 *
	 * @param string $projectId The project UUID.
	 *
	 * @return void
	 *
	 * @throws ProjectActionException When the caller may not delete the project.
	 */
	private function assertMayDeleteProject(string $projectId): void {
		$project = $this->support->readable(schema: ProjectMembershipServiceInterface::PROJECT_SCHEMA, id: $projectId);
		$user    = $this->support->caller();
		if ($this->support->isAdmin(user: $user) === false && $this->support->ownsProject(project: $project, user: $user) === false) {
			throw new ProjectActionException(
				reason: 'planninq-project-delete-not-allowed',
				status: 403,
				message: 'Only the project owner can delete this project.'
			);
		}
	}//end assertMayDeleteProject()

	/**
	 * Every object of a project, in delete order: its children, its tasks, its columns, then the project.
	 *
	 * @param string $projectId The project UUID.
	 *
	 * @return array<string|int,array{0:string,1:string}> Schema and UUID per object.
	 */
	private function projectObjects(string $projectId): array {
		$taskIds = $this->idsOf(schema: 'task', filters: ['project' => $projectId]);
		$doomed  = [];
		foreach (self::PROJECT_CHILDREN as $schema) {
			$doomed += $this->keyed(schema: $schema, ids: $this->idsOf(schema: $schema, filters: ['project' => $projectId]));
		}

		// Time entries that name only their task.
		foreach (array_chunk($taskIds, 500) as $chunk) {
			$doomed += $this->keyed(schema: 'plannedTimeEntry', ids: $this->idsOf(schema: 'plannedTimeEntry', filters: ['task' => $chunk]));
		}

		$doomed += $this->keyed(schema: 'task', ids: $taskIds);
		$doomed += $this->keyed(schema: 'column', ids: $this->idsOf(schema: 'column', filters: ['project' => $projectId]));
		$doomed[] = [ProjectMembershipServiceInterface::PROJECT_SCHEMA, $projectId];

		return $doomed;
	}//end projectObjects()

	/**
	 * The UUIDs of the objects of a schema that match the filters.
	 *
	 * @param string              $schema  The schema slug.
	 * @param array<string,mixed> $filters The filters.
	 *
	 * @return array<int,string>
	 */
	private function idsOf(string $schema, array $filters): array {
		return array_column($this->membership->rows(schema: $schema, filters: $filters), 'id');
	}//end idsOf()

	/**
	 * Schema and UUID pairs, keyed so an object listed twice is deleted once.
	 *
	 * @param string            $schema The schema slug.
	 * @param array<int,string> $ids    The UUIDs.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	private function keyed(string $schema, array $ids): array {
		$pairs = [];
		foreach ($ids as $id) {
			$pairs[$schema . '/' . $id] = [$schema, $id];
		}

		return $pairs;
	}//end keyed()

	/**
	 * Mark a release as released, at the server's time, after moving, clearing or keeping its unfinished tasks.
	 *
	 * @param string      $releaseId The release UUID.
	 * @param string      $choice    `move`, `clear` or `keep`.
	 * @param string|null $targetId  The release to move the tasks to, for `move`.
	 *
	 * @return array<string,mixed> The released release.
	 *
	 * @throws ProjectActionException When the caller may not, the choice is unknown or the target is not in the project.
	 *
	 * @spec openspec/changes/backlog-releases-roadmap/tasks.md#task-2.1
	 */
	public function shipRelease(string $releaseId, string $choice, ?string $targetId): array {
		$release   = $this->support->readable(schema: 'projectRelease', id: $releaseId);
		$projectId = $this->membership->projectIdFor(schemaSlug: 'projectRelease', data: $release);
		$this->support->assertWrites(projectId: $projectId);
		$value = $this->shipTarget(choice: $choice, ship: ['targetId' => $targetId, 'projectId' => $projectId, 'releaseId' => $releaseId]);

		$moves = [];
		if ($choice !== 'keep') {
			$moves = $this->unfinishedTasks(releaseId: $releaseId);
		}

		$released = $this->releasedCopy(release: $release);

		return $this->support->asSystem(
			writes: function () use ($moves, $value, $released, $releaseId): array {
				foreach ($moves as $task) {
					$this->support->save(schema: 'task', id: $task['id'], data: array_merge($task['data'], ['release' => $value]));
				}

				return $this->support->save(schema: 'projectRelease', id: $releaseId, data: $released);
			}
		);
	}//end shipRelease()

	/**
	 * The tasks of a release that are not finished.
	 *
	 * @param string $releaseId The release UUID.
	 *
	 * @return array<int,array{id:string,data:array<string,mixed>}>
	 */
	private function unfinishedTasks(string $releaseId): array {
		$tasks = $this->membership->rows(schema: 'task', filters: ['release' => $releaseId]);

		return array_values(
			array_filter(
				$tasks,
				static fn (array $task): bool => in_array(($task['data']['status'] ?? null), self::FINISHED, true) === false
			)
		);
	}//end unfinishedTasks()

	/**
	 * The release's data as saved when it ships: released, at the server's time.
	 *
	 * @param array<string,mixed> $release The release as read.
	 *
	 * @return array<string,mixed>
	 */
	private function releasedCopy(array $release): array {
		$released = array_merge($release, ['status' => 'released', 'releasedAt' => $this->timeFactory->getDateTime()->format(\DateTimeInterface::ATOM)]);
		unset($released['@self'], $released['id']);

		return $released;
	}//end releasedCopy()

	/**
	 * Delete a parent task, and its subtasks too or keep them as separate tasks.
	 *
	 * Nothing is deleted when a task that would go has logged time, or when
	 * the caller may not delete one of them (its reporter, the project owner
	 * or an admin may).
	 *
	 * @param string $taskId The parent task UUID.
	 * @param string $mode   `delete` or `detach`.
	 *
	 * @return int The number of tasks deleted.
	 *
	 * @throws ProjectActionException When refused.
	 *
	 * @spec openspec/changes/tasks-subtasks-checklist/tasks.md#task-5.2
	 */
	public function deleteTaskTree(string $taskId, string $mode): int {
		$this->assertTreeMode(mode: $mode);

		$task     = $this->support->readable(schema: 'task', id: $taskId);
		$children = $this->membership->rows(schema: 'task', filters: ['parent' => $taskId]);
		$parent   = [['id' => $taskId, 'data' => $task]];
		// Per mode: the tasks that go, and the subtasks that lose their parent.
		[$going, $detached] = ['delete' => [array_merge($children, $parent), []], 'detach' => [$parent, $children]][$mode];

		$owner = $this->membership->ownerOfProject(projectId: $this->membership->projectIdFor(schemaSlug: 'task', data: $task));
		$this->assertMayDeleteTasks(tasks: $going, owner: $owner);

		$this->support->asSystem(
			writes: function () use ($going, $detached): void {
				$this->removeTasks(going: $going, detached: $detached);
			}
		);

		return count($going);
	}//end deleteTaskTree()

	/**
	 * Refuse a subtask choice that is neither deleting nor keeping them.
	 *
	 * @param string $mode The caller's choice.
	 *
	 * @return void
	 *
	 * @throws ProjectActionException When the choice is unknown.
	 */
	private function assertTreeMode(string $mode): void {
		if (in_array($mode, ['delete', 'detach'], true) === false) {
			throw new ProjectActionException(reason: 'planninq-invalid-choice', status: 400, message: 'Choose to delete or to keep the subtasks.');
		}
	}//end assertTreeMode()

	/**
	 * Detach the subtasks that stay, then delete the tasks that go.
	 *
	 * @param array<int,array<string,mixed>> $going    The tasks to delete.
	 * @param array<int,array<string,mixed>> $detached The subtasks that lose their parent.
	 *
	 * @return void
	 */
	private function removeTasks(array $going, array $detached): void {
		foreach ($detached as $child) {
			$this->support->save(schema: 'task', id: $child['id'], data: array_merge($child['data'], ['parent' => null]));
		}

		foreach ($going as $one) {
			$this->support->deleteAsSystem(schema: 'task', id: $one['id']);
		}
	}//end removeTasks()

	/**
	 * Copy a task and its subtasks: no dates, people, time or done checklist items.
	 *
	 * @param string $taskId The task UUID.
	 *
	 * @return array<string,mixed> The copy.
	 *
	 * @throws ProjectActionException When the caller does not work on the task's project.
	 *
	 * @spec openspec/changes/tasks-subtasks-checklist/tasks.md#task-5.1
	 */
	public function duplicateTask(string $taskId): array {
		$task      = $this->support->readable(schema: 'task', id: $taskId);
		$projectId = $this->membership->projectIdFor(schemaSlug: 'task', data: $task);
		$this->support->assertWrites(projectId: $projectId);
		$children = $this->membership->rows(schema: 'task', filters: ['parent' => $taskId]);
		$title    = str_replace('{title}', (string)($task['title'] ?? ''), $this->l10n->t('Copy of {title}'));
		$reporter = $this->support->caller()->getUID();

		return $this->support->asSystem(
			writes: function () use ($task, $title, $children, $reporter): array {
				$copy   = $this->copyOf(task: $task, title: $title);
				$copy   = $this->support->save(schema: 'task', id: null, data: $copy + ['reporter' => $reporter]);
				$copyId = (string)$copy['id'];
				foreach ($children as $child) {
					$subtask = $this->copyOf(task: $child['data'], title: (string)($child['data']['title'] ?? ''));
					$this->support->save(schema: 'task', id: null, data: ['parent' => $copyId] + $subtask + ['reporter' => $reporter]);
				}

				return $copy;
			}
		);
	}//end duplicateTask()

	/**
	 * The data of a copied task.
	 *
	 * @param array<string,mixed> $task  The original.
	 * @param string              $title The copy's title.
	 *
	 * @return array<string,mixed>
	 */
	private function copyOf(array $task, string $title): array {
		$copy = ['title' => $title, 'status' => 'open', 'priority' => 'normal'];
		foreach (self::COPIED_FIELDS as $field) {
			if ($this->hasValue(task: $task, field: $field) === true) {
				$copy[$field] = $task[$field];
			}
		}

		if (is_array($task['checklist'] ?? null) === true && $task['checklist'] !== []) {
			$copy['checklist'] = array_map(static fn ($item): array => array_merge((array)$item, ['done' => false]), $task['checklist']);
		}

		return $copy;
	}//end copyOf()

	/**
	 * Whether a task field holds something worth copying.
	 *
	 * @param array<string,mixed> $task  The original.
	 * @param string              $field The field.
	 *
	 * @return bool
	 */
	private function hasValue(array $task, string $field): bool {
		return isset($task[$field]) === true && $task[$field] !== '' && $task[$field] !== [];
	}//end hasValue()

	/**
	 * The release value the shipped release's unfinished tasks get.
	 *
	 * @param string                                                     $choice `move`, `clear` or `keep`.
	 * @param array{targetId:?string,projectId:string,releaseId:string} $ship   The release to move to, the project and the release being shipped.
	 *
	 * @return string|null
	 *
	 * @throws ProjectActionException For an unknown choice or a target outside the project.
	 */
	private function shipTarget(string $choice, array $ship): ?string {
		if (in_array($choice, ['move', 'clear', 'keep'], true) === false) {
			throw new ProjectActionException(reason: 'planninq-invalid-choice', status: 400, message: 'Choose to move, clear or keep the unfinished tasks.');
		}

		if ($choice !== 'move') {
			return null;
		}

		if ($this->isOtherReleaseOfProject(ship: $ship) === false) {
			throw new ProjectActionException(reason: 'planninq-invalid-target', status: 400, message: 'Choose another release of this project.');
		}

		return $ship['targetId'];
	}//end shipTarget()

	/**
	 * Whether the move target is a release of the same project, other than the one being shipped.
	 *
	 * @param array{targetId:?string,projectId:string,releaseId:string} $ship The release to move to, the project and the release being shipped.
	 *
	 * @return bool
	 */
	private function isOtherReleaseOfProject(array $ship): bool {
		$target = $this->membership->objectData(schema: 'projectRelease', id: (string)$ship['targetId']);
		if ($target === null || $ship['targetId'] === $ship['releaseId']) {
			return false;
		}

		return $this->membership->projectIdFor(schemaSlug: 'projectRelease', data: $target) === $ship['projectId'];
	}//end isOtherReleaseOfProject()

	/**
	 * Refuse unless every task may be deleted by the caller and none has logged time.
	 *
	 * @param array<int,array{id:string,data:array<string,mixed>}> $tasks The tasks that would go.
	 * @param string|null                                          $owner The project owner.
	 *
	 * @return void
	 *
	 * @throws ProjectActionException When one may not go.
	 */
	private function assertMayDeleteTasks(array $tasks, ?string $owner): void {
		foreach ($tasks as $task) {
			$this->assertCallerMayDelete(task: $task, owner: $owner);
			$this->assertNoLoggedTime(taskId: $task['id']);
		}
	}//end assertMayDeleteTasks()

	/**
	 * Refuse unless the caller is an admin, the project owner or the task's reporter.
	 *
	 * @param array{id:string,data:array<string,mixed>} $task  The task that would go.
	 * @param string|null                               $owner The project owner.
	 *
	 * @return void
	 *
	 * @throws ProjectActionException When the caller may not delete it.
	 */
	private function assertCallerMayDelete(array $task, ?string $owner): void {
		$user = $this->support->caller();
		$uid  = $user->getUID();
		if ($this->support->isAdmin(user: $user) === false && $owner !== $uid && ($task['data']['reporter'] ?? null) !== $uid) {
			throw new ProjectActionException(
				reason: 'planninq-task-delete-not-allowed',
				status: 403,
				message: 'Only the reporter, the project owner or an admin can delete this task.'
			);
		}
	}//end assertCallerMayDelete()

	/**
	 * Refuse a task that has planned time logged against it.
	 *
	 * @param string $taskId The task UUID.
	 *
	 * @return void
	 *
	 * @throws ProjectActionException When time is logged.
	 */
	private function assertNoLoggedTime(string $taskId): void {
		if ($this->membership->rows(schema: 'plannedTimeEntry', filters: ['task' => $taskId]) !== []) {
			throw new ProjectActionException(reason: 'planninq-task-has-logged-time', status: 409, message: 'This task has logged time. Cancel it instead.');
		}
	}//end assertNoLoggedTime()

}//end class
