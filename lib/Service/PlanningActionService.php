<?php

/**
 * Planninq PlanningActionService
 *
 * The planning actions that write several objects at once, done on the
 * server: move a phase (every phase renumbered in one go), write a run of
 * task dates (all or none, blocking links checked), and add an action task
 * from a log entry (created and linked together).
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
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Planninq\Exception\ProjectActionException;
use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;

/**
 * Server-side multi-object planning actions.
 *
 * @spec openspec/specs/projects/spec.md
 */
class PlanningActionService {

	/**
	 * Constructor.
	 *
	 * @param ProjectMembershipServiceInterface $membership Reads planninq objects as the system.
	 * @param ProjectActionSupport              $support    Checks the caller and writes as the system.
	 */
	public function __construct(
		private ProjectMembershipServiceInterface $membership,
		private ProjectActionSupport $support,
	) {
	}//end __construct()

	/**
	 * Move a phase one place up (-1) or down (+1); every phase gets a distinct order in one go.
	 *
	 * @param string $projectId The project UUID.
	 * @param string $phaseId   The phase to move.
	 * @param int    $step      -1 or +1.
	 *
	 * @return array<int,array{id:string,order:int}> The phases in their new order.
	 *
	 * @throws ProjectActionException When the caller does not work on the project or the phase is not in it.
	 *
	 * @spec openspec/changes/planning-phase-gate-document/tasks.md#task-2.1
	 */
	public function movePhase(string $projectId, string $phaseId, int $step): array {
		$this->support->readable(schema: ProjectMembershipServiceInterface::PROJECT_SCHEMA, id: $projectId);
		$this->support->assertWrites(projectId: $projectId);
		$phases = $this->orderedPhases(projectId: $projectId);

		$index = array_search($phaseId, array_column($phases, 'id'), true);
		if ($index === false || in_array($step, [-1, 1], true) === false) {
			throw new ProjectActionException(reason: 'planninq-invalid-choice', status: 400, message: 'Choose a phase of this project and a direction.');
		}

		if (isset($phases[$index + $step]) === true) {
			[$phases[$index], $phases[$index + $step]] = [$phases[$index + $step], $phases[$index]];
		}

		$this->writePhaseOrder(phases: $phases);

		return array_map(static fn (array $phase, int $order): array => ['id' => $phase['id'], 'order' => $order], $phases, array_keys($phases));
	}//end movePhase()

	/**
	 * The phases of a project in their order, ties broken by id.
	 *
	 * @param string $projectId The project UUID.
	 *
	 * @return array<int,array<string,mixed>> The phase rows, in order.
	 *
	 * @spec openspec/changes/planning-phase-gate-document/tasks.md#task-2.1
	 */
	private function orderedPhases(string $projectId): array {
		$phases = $this->membership->rows(schema: 'projectPhase', filters: ['project' => $projectId]);
		usort(
			$phases,
			static fn (array $one, array $two): int => [(int)($one['data']['order'] ?? 0), $one['id']] <=> [(int)($two['data']['order'] ?? 0), $two['id']]
		);

		return $phases;
	}//end orderedPhases()

	/**
	 * Write each phase's position as its order, as the system, skipping the phases already there.
	 *
	 * @param array<int,array<string,mixed>> $phases The phase rows in their new order.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/planning-phase-gate-document/tasks.md#task-2.1
	 */
	private function writePhaseOrder(array $phases): void {
		$this->support->asSystem(
			writes: function () use ($phases): void {
				foreach ($phases as $order => $phase) {
					if ((int)($phase['data']['order'] ?? -1) !== $order) {
						$this->support->save(schema: 'projectPhase', id: $phase['id'], data: array_merge($phase['data'], ['order' => $order]));
					}
				}
			}
		);
	}//end writePhaseOrder()

	/**
	 * Write the dates of a run of tasks: the task a person moved and the tasks it pushed.
	 *
	 * The run is checked whole first: every task must be in the project and
	 * every blocking link the run touches must hold afterwards (the blocked
	 * task starts after its blocker is due); otherwise nothing is written.
	 * The tasks are then written one by one in the run's order, and the
	 * first write that fails stops the run and is reported, the tasks
	 * before it staying moved.
	 *
	 * @param string                       $projectId The project UUID.
	 * @param array<int,array<string,mixed>> $moves   Each `{id, startDate, dueDate}`.
	 *
	 * @return array{written:int,failed:string|null} The tasks written, and the task the run stopped at.
	 *
	 * @throws ProjectActionException When the caller may not, or the run is invalid or breaks a link.
	 *
	 * @spec openspec/changes/archive/2026-09-30-planning-timeline-editing/tasks.md#task-3.3
	 * @spec openspec/changes/timeline-schedule-run-on-server/tasks.md#task-1.1
	 */
	public function schedule(string $projectId, array $moves): array {
		$this->support->readable(schema: ProjectMembershipServiceInterface::PROJECT_SCHEMA, id: $projectId);
		$this->support->assertWrites(projectId: $projectId);

		$tasks = [];
		foreach ($this->membership->rows(schema: 'task', filters: ['project' => $projectId]) as $row) {
			$tasks[$row['id']] = $row['data'];
		}

		$dates = $this->scheduleDates(moves: $moves, taskIds: array_keys($tasks));
		foreach ($dates as $id => $span) {
			$tasks[$id] = array_merge($tasks[$id], $span);
		}

		$this->assertLinksHold(tasks: $tasks, moved: array_keys($dates));

		return $this->support->asSystem(
			writes: fn (): array => $this->writeRun(ids: array_map('strval', array_keys($dates)), tasks: $tasks)
		);
	}//end schedule()

	/**
	 * Write the tasks of a checked run in order, stopping at the first write that fails.
	 *
	 * @param array<int,string>                 $ids   The tasks to write, in the run's order.
	 * @param array<string,array<string,mixed>> $tasks The project's tasks with the run applied.
	 *
	 * @return array{written:int,failed:string|null} The tasks written, and the task the run stopped at.
	 *
	 * @spec openspec/changes/timeline-schedule-run-on-server/tasks.md#task-1.1
	 */
	private function writeRun(array $ids, array $tasks): array {
		$written = 0;
		foreach ($ids as $id) {
			try {
				$this->support->save(schema: 'task', id: $id, data: $tasks[$id]);
			} catch (\Throwable) {
				return ['written' => $written, 'failed' => $id];
			}

			$written++;
		}

		return ['written' => $written, 'failed' => null];
	}//end writeRun()

	/**
	 * The new dates per task, checked: a task of the project, two dates, start not after due.
	 *
	 * @param array<int,array<string,mixed>> $moves   The moves.
	 * @param array<int,string|int>          $taskIds The project's task ids.
	 *
	 * @return array<string,array{startDate:string,dueDate:string}>
	 *
	 * @throws ProjectActionException When a move is not valid.
	 */
	private function scheduleDates(array $moves, array $taskIds): array {
		$dates = [];
		foreach ($moves as $move) {
			$id    = (string)($move['id'] ?? '');
			$start = (string)($move['startDate'] ?? '');
			$due   = (string)($move['dueDate'] ?? '');
			$valid = in_array($id, array_map('strval', $taskIds), true) === true
				&& preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) === 1
				&& preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) === 1
				&& $start <= $due;
			if ($valid === false) {
				throw new ProjectActionException(
					reason: 'planninq-invalid-schedule',
					status: 400,
					message: 'Each task needs a start and a due date in this project.'
				);
			}

			$dates[$id] = ['startDate' => $start, 'dueDate' => $due];
		}

		return $dates;
	}//end scheduleDates()

	/**
	 * Refuse a run after which a blocking link with a moved task on either end no longer holds.
	 *
	 * @param array<string,array<string,mixed>> $tasks The project's tasks with the run applied.
	 * @param array<int,string|int>             $moved The ids the run moves.
	 *
	 * @return void
	 *
	 * @throws ProjectActionException When a blocked task would start before its blocker is due.
	 */
	private function assertLinksHold(array $tasks, array $moved): void {
		foreach ($this->edgesAround(moved: $moved) as $edge) {
			if ($this->edgeBroken(edge: $edge, tasks: $tasks) === true) {
				throw new ProjectActionException(
					reason: 'planninq-schedule-conflict',
					status: 409,
					message: 'A task would start before a task that blocks it is done.'
				);
			}
		}
	}//end assertLinksHold()

	/**
	 * Whether a blocking edge has its blocked task starting on or before the day its blocker is due.
	 *
	 * @param array<string,mixed>               $edge  The dependency edge.
	 * @param array<string,array<string,mixed>> $tasks The project's tasks with the run applied.
	 *
	 * @return bool True when the link no longer holds
	 */
	private function edgeBroken(array $edge, array $tasks): bool {
		$blocker = (string)($edge['data']['blocker'] ?? '');
		$blocked = (string)($edge['data']['blocked'] ?? '');
		if (($edge['data']['type'] ?? 'blocks') !== 'blocks' || isset($tasks[$blocker], $tasks[$blocked]) === false) {
			return false;
		}

		$due   = substr((string)($tasks[$blocker]['dueDate'] ?? ''), 0, 10);
		$start = substr((string)($tasks[$blocked]['startDate'] ?? ''), 0, 10);
		return $due !== '' && $start !== '' && $start <= $due;
	}//end edgeBroken()

	/**
	 * The dependency edges with a moved task on either end, keyed by edge id.
	 *
	 * @param array<int,string|int> $moved The ids the run moves.
	 *
	 * @return array<string,array<string,mixed>> The edges
	 */
	private function edgesAround(array $moved): array {
		$ids   = array_map('strval', $moved);
		$edges = [];
		foreach (['blocker', 'blocked'] as $side) {
			foreach ($this->membership->rows(schema: 'dependency', filters: [$side => $ids]) as $edge) {
				$edges[(string)($edge['id'] ?? count($edges))] = $edge;
			}
		}

		return $edges;
	}//end edgesAround()

	/**
	 * Create an action task from a log entry and link it from the entry, as one action.
	 *
	 * The task is created with the caller's rights, so every task rule
	 * applies; the link is then written as the system. When the link cannot
	 * be written the task is removed again, so no unlinked action stays.
	 *
	 * @param string              $entryId The log entry UUID.
	 * @param array<string,mixed> $task    The task fields.
	 *
	 * @return array{task: array<string,mixed>, entry: array<string,mixed>}
	 *
	 * @throws ProjectActionException When the caller does not work on the entry's project.
	 *
	 * @spec openspec/changes/projects-overview-logs-risks/tasks.md#task-2.3
	 */
	public function addAction(string $entryId, array $task): array {
		$entry     = $this->support->readable(schema: 'projectLogEntry', id: $entryId);
		$projectId = $this->membership->projectIdFor(schemaSlug: 'projectLogEntry', data: $entry);
		$this->support->assertWrites(projectId: $projectId);

		unset($task['@self'], $task['id']);
		$saved  = $this->support->objectService()->saveObject(
			object: array_merge($task, ['project' => $projectId, 'issueType' => 'action']),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: ProjectMembershipService::REGISTER, schema: 'task'))
		);
		$taskId = (string)$saved->getUuid();
		$linked = $this->linkAction(entryId: $entryId, link: ['entry' => $entry, 'taskId' => $taskId]);

		return ['task' => ['id' => $taskId] + (array)$saved->getObject(), 'entry' => $linked];
	}//end addAction()

	/**
	 * Add the action to the log entry's list; the new task is deleted again when the entry cannot be saved.
	 *
	 * @param string              $entryId The log entry's uuid.
	 * @param array<string,mixed> $link    The log entry's data (`entry`) and the new task's uuid (`taskId`).
	 *
	 * @return array<string,mixed> The saved entry.
	 *
	 * @throws \Throwable When the entry cannot be saved.
	 */
	private function linkAction(string $entryId, array $link): array {
		$taskId = $link['taskId'];
		try {
			return (array)$this->support->asSystem(
				writes: fn (): array => $this->support->save(
					schema: 'projectLogEntry',
					id: $entryId,
					data: array_merge($link['entry'], ['actions' => array_values(array_merge((array)($link['entry']['actions'] ?? []), [$taskId]))])
				)
			);
		} catch (\Throwable $e) {
			$this->support->asSystem(writes: fn () => $this->support->deleteAsSystem(schema: 'task', id: $taskId));
			throw $e;
		}
	}//end linkAction()
}//end class
