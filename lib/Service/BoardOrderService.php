<?php

/**
 * Planninq BoardOrderService
 *
 * The board writes that touch several rows, done in one request: moving or
 * reordering cards, reordering the lanes, and removing a lane with its cards.
 * The browser sent one PATCH per row; a failure part-way left half the rows
 * renumbered or half the cards moved. Here every row is checked first (the
 * caller's rights, every task and lane in the project) and only then written.
 *
 * Cards are written with the caller's own rights, so the lane rules
 * (ColumnAutomationListener) and every task guard run on each card as before.
 * Lane order is written as the system once the project owner is confirmed.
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
 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\Planninq\Exception\ProjectActionException;
use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;

/**
 * Multi-row board writes.
 *
 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.2
 */
class BoardOrderService {

	/**
	 * The task fields a card move or reorder may write.
	 *
	 * @var array<int,string>
	 */
	private const CARD_FIELDS = ['column', 'columnOrder', 'status'];

	/**
	 * The gap between card positions, as the board uses.
	 *
	 * @var integer
	 */
	private const ORDER_STEP = 1000;

	/**
	 * Constructor.
	 *
	 * @param ProjectMembershipServiceInterface $membership Reads the project's tasks and lanes as the system.
	 * @param ProjectActionSupport              $support    Checks the caller and writes.
	 */
	public function __construct(
		private ProjectMembershipServiceInterface $membership,
		private ProjectActionSupport $support,
	) {
	}//end __construct()

	/**
	 * Move or reorder cards: each patch names a task and its new lane, position and status.
	 *
	 * @param string                         $projectId The project UUID.
	 * @param array<int,array<string,mixed>> $patches   Each `{id, column?, columnOrder?, status?}`.
	 *
	 * @return array<int,array<string,mixed>> The cards as stored, lane rules applied.
	 *
	 * @throws ProjectActionException When the caller does not work on the project or a patch leaves it.
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-3.2
	 */
	public function orderTasks(string $projectId, array $patches): array {
		$this->support->readable(schema: ProjectMembershipServiceInterface::PROJECT_SCHEMA, id: $projectId);
		$this->support->assertWrites(projectId: $projectId);

		$saved = [];
		foreach ($this->cardWrites(projectId: $projectId, patches: $patches) as $id => $data) {
			$saved[] = $this->support->saveTaskAsCaller(id: (string)$id, data: $data);
		}

		return $saved;
	}//end orderTasks()

	/**
	 * The full task data each patch writes, checked whole before anything is written.
	 *
	 * @param string                         $projectId The project UUID.
	 * @param array<int,array<string,mixed>> $patches   Each `{id, column?, columnOrder?, status?}`.
	 *
	 * @return array<string,array<string,mixed>> The task data to write, keyed by task id.
	 *
	 * @throws ProjectActionException When a patch names no task of the project or leaves it.
	 */
	private function cardWrites(string $projectId, array $patches): array {
		$tasks   = $this->byId(schema: 'task', projectId: $projectId);
		$columns = $this->byId(schema: 'column', projectId: $projectId);

		$writes = [];
		foreach ($patches as $patch) {
			$id = (string)($patch['id'] ?? '');
			if (isset($tasks[$id]) === false) {
				throw $this->invalidOrder();
			}

			$writes[$id] = array_merge($tasks[$id], $this->cardFields(patch: $patch, columns: $columns));
		}

		return $writes;
	}//end cardWrites()

	/**
	 * The card fields one patch writes: at least one, and a lane of the project when it names one.
	 *
	 * @param array<string,mixed>               $patch   The patch.
	 * @param array<string,array<string,mixed>> $columns The project's lanes, keyed by id.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws ProjectActionException When the patch writes nothing or names another lane.
	 */
	private function cardFields(array $patch, array $columns): array {
		$fields = array_intersect_key($patch, array_flip(self::CARD_FIELDS));
		$column = ($fields['column'] ?? null);
		if ($fields === [] || ($column !== null && isset($columns[(string)$column]) === false)) {
			throw $this->invalidOrder();
		}

		return $fields;
	}//end cardFields()

	/**
	 * The refusal of a card patch that is not a move within the project.
	 *
	 * @return ProjectActionException
	 */
	private function invalidOrder(): ProjectActionException {
		return new ProjectActionException(
			reason: 'planninq-invalid-order',
			status: 400,
			message: 'Each card must be a task of this project, moved within it.'
		);
	}//end invalidOrder()

	/**
	 * Put the project's lanes in the given order; lanes left out keep their place after them.
	 *
	 * @param string            $projectId The project UUID.
	 * @param array<int,string> $columnIds The lanes in their new order.
	 *
	 * @return array<int,array{id:string,order:int}>
	 *
	 * @throws ProjectActionException When the caller does not own the project or a lane is not in it.
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-4.1
	 */
	public function orderColumns(string $projectId, array $columnIds): array {
		$project = $this->support->readable(schema: ProjectMembershipServiceInterface::PROJECT_SCHEMA, id: $projectId);
		$this->assertManagesColumns(project: $project);
		$columns = $this->byId(schema: 'column', projectId: $projectId);
		if (array_diff($columnIds, array_keys($columns)) !== []) {
			throw new ProjectActionException(reason: 'planninq-invalid-order', status: 400, message: 'Each column must be a column of this project.');
		}

		$order = $this->orderedIds(columns: $columns, columnIds: $columnIds);
		$this->writeOrder(order: $order, columns: $columns);

		return array_map(static fn ($id, int $position): array => ['id' => (string)$id, 'order' => $position], $order, array_keys($order));
	}//end orderColumns()

	/**
	 * The requested lanes first, then the lanes left out in their current order.
	 *
	 * @param array<string,array<string,mixed>> $columns   The project's lanes by id.
	 * @param array<int,string>                 $columnIds The requested lanes.
	 *
	 * @return array<int,string|int>
	 */
	private function orderedIds(array $columns, array $columnIds): array {
		$rest = array_diff(array_keys($columns), $columnIds);
		usort($rest, static fn ($one, $two): int => (int)($columns[$one]['order'] ?? 0) <=> (int)($columns[$two]['order'] ?? 0));

		return array_values(array_merge($columnIds, $rest));
	}//end orderedIds()

	/**
	 * Save the lanes whose position changed, as the system.
	 *
	 * @param array<int,string|int>             $order   The lanes in their new order.
	 * @param array<string,array<string,mixed>> $columns The project's lanes by id.
	 *
	 * @return void
	 */
	private function writeOrder(array $order, array $columns): void {
		$this->support->asSystem(
			writes: function () use ($order, $columns): void {
				foreach ($order as $position => $id) {
					if ((int)($columns[$id]['order'] ?? -1) !== $position) {
						$this->support->save(schema: 'column', id: (string)$id, data: array_merge($columns[$id], ['order' => $position]));
					}
				}
			}
		);
	}//end writeOrder()

	/**
	 * Remove a lane: its cards go to the bottom of another lane (or the backlog), then the lane is deleted.
	 *
	 * @param string      $columnId The lane to remove.
	 * @param string|null $targetId The lane its cards move to, null for the backlog.
	 *
	 * @return int The number of cards moved.
	 *
	 * @throws ProjectActionException When the caller does not own the project or the target is not a lane of it.
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-4.2
	 */
	public function removeColumn(string $columnId, ?string $targetId): int {
		$column    = $this->support->readable(schema: 'column', id: $columnId);
		$projectId = $this->membership->projectIdFor(schemaSlug: 'column', data: $column);
		$this->assertManagesColumns(project: $this->support->readable(schema: ProjectMembershipServiceInterface::PROJECT_SCHEMA, id: $projectId));
		$columns = $this->byId(schema: 'column', projectId: $projectId);
		unset($columns[$columnId]);
		if ($this->isLastDoneLane(column: $column, others: $columns) === true) {
			$this->assertHoldsNoTasks(projectId: $projectId);
		}
		$target = $this->targetLane(columns: $columns, targetId: $targetId);
		$status = $this->statusOf(column: $target);

		$cards = $this->membership->rows(schema: 'task', filters: ['column' => $columnId]);
		$this->moveCards(cards: $cards, target: ['projectId' => $projectId, 'columnId' => $targetId, 'status' => $status]);
		$this->deleteColumn(columnId: $columnId);

		return count($cards);
	}//end removeColumn()

	/**
	 * Move cards to the bottom of the target lane, taking over the lane's status.
	 *
	 * @param array<int,array<string,mixed>>                                      $cards  The cards to move.
	 * @param array{projectId: string, columnId: string|null, status: string|null} $target The project, target lane (null: backlog), status.
	 *
	 * @return void
	 */
	private function moveCards(array $cards, array $target): void {
		$targetId = $target['columnId'];
		$status   = $target['status'];
		$next     = $this->bottomOf(projectId: $target['projectId'], columnId: $targetId);
		foreach ($cards as $card) {
			$next  += self::ORDER_STEP;
			$fields = ['column' => $targetId, 'columnOrder' => $next];
			if ($status !== null) {
				$fields['status'] = $status;
			}

			$this->support->saveTaskAsCaller(id: $card['id'], data: array_merge($card['data'], $fields));
		}
	}//end moveCards()

	/**
	 * Delete a lane object.
	 *
	 * @param string $columnId The lane to delete.
	 *
	 * @return void
	 */
	private function deleteColumn(string $columnId): void {
		$this->support->objectService()->deleteObject(
			new ObjectDeletion(uuid: $columnId, target: new ObjectFindTarget(register: ProjectMembershipService::REGISTER, schema: 'column'))
		);
	}//end deleteColumn()

	/**
	 * Whether a lane is the project's last done lane: it is a done lane and none of the other lanes is.
	 *
	 * @param array<string,mixed>               $column The lane to remove.
	 * @param array<string,array<string,mixed>> $others The project's other lanes, keyed by id.
	 *
	 * @return bool True when removing it leaves the board without a done lane.
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-4.2
	 */
	private function isLastDoneLane(array $column, array $others): bool {
		if (($column['type'] ?? null) !== 'done') {
			return false;
		}

		foreach ($others as $other) {
			if (($other['type'] ?? null) === 'done') {
				return false;
			}
		}

		return true;
	}//end isLastDoneLane()

	/**
	 * Refuse removing the last done lane of a project that has tasks.
	 *
	 * The delete itself is refused for it too (ColumnOwnerGuardListener); checking it here first keeps the
	 * cards where they are and answers 409 instead of a half-done removal.
	 *
	 * @param string $projectId The project.
	 *
	 * @return void
	 *
	 * @throws ProjectActionException When the project has tasks.
	 *
	 * @spec openspec/changes/boards-configurable-columns/tasks.md#task-4.2
	 */
	private function assertHoldsNoTasks(string $projectId): void {
		if ($this->membership->rows(schema: 'task', filters: ['project' => $projectId]) !== []) {
			throw new ProjectActionException(
				reason: 'planninq-column-last-done',
				status: 409,
				message: 'A board needs at least one done column.'
			);
		}
	}//end assertHoldsNoTasks()

	/**
	 * The lane a removed lane's cards move to, or null for the backlog.
	 *
	 * @param array<string,array<string,mixed>> $columns  The project's other lanes, keyed by id.
	 * @param string|null                       $targetId The chosen lane, null or empty for the backlog.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @throws ProjectActionException When the chosen lane is not another lane of the project.
	 */
	private function targetLane(array $columns, ?string $targetId): ?array {
		if (self::isBlank(id: $targetId) === true) {
			return null;
		}

		$target = ($columns[$targetId] ?? null);
		if ($target === null) {
			throw new ProjectActionException(reason: 'planninq-invalid-target', status: 400, message: 'Choose another column of this project.');
		}

		return $target;
	}//end targetLane()

	/**
	 * Whether no lane was chosen.
	 *
	 * @param string|null $id The chosen lane id.
	 *
	 * @return bool
	 */
	private static function isBlank(?string $id): bool {
		return $id === null || $id === '';
	}//end isBlank()

	/**
	 * The status a lane gives its cards: `open` for the backlog, the lane's own, `done` for a done lane, or none.
	 *
	 * @param array<string,mixed>|null $column The lane, null for the backlog.
	 *
	 * @return string|null
	 */
	private function statusOf(?array $column): ?string {
		if ($column === null) {
			return 'open';
		}

		return (self::ownStatus(column: $column) ?? $this->doneStatus(column: $column));
	}//end statusOf()

	/**
	 * The status the lane itself names, or null when it names none.
	 *
	 * @param array<string,mixed> $column The lane.
	 *
	 * @return string|null
	 */
	private static function ownStatus(array $column): ?string {
		$status = ($column['status'] ?? null);
		if (is_string($status) === true && $status !== '') {
			return $status;
		}

		return null;
	}//end ownStatus()

	/**
	 * `done` for a lane of the done type, else no status.
	 *
	 * @param array<string,mixed> $column The lane.
	 *
	 * @return string|null
	 */
	private function doneStatus(array $column): ?string {
		if (($column['type'] ?? null) === 'done') {
			return 'done';
		}

		return null;
	}//end doneStatus()

	/**
	 * The highest card position in a lane (or the backlog), 0 when it is empty.
	 *
	 * @param string      $projectId The project.
	 * @param string|null $columnId  The lane, null for the backlog.
	 *
	 * @return int
	 */
	private function bottomOf(string $projectId, ?string $columnId): int {
		$bottom = 0;
		foreach ($this->membership->rows(schema: 'task', filters: ['project' => $projectId]) as $task) {
			if (($task['data']['column'] ?? null) === $columnId) {
				$bottom = max($bottom, (int)($task['data']['columnOrder'] ?? 0));
			}
		}

		return $bottom;
	}//end bottomOf()

	/**
	 * Refuse unless the caller is the project owner or an admin, as for every lane change.
	 *
	 * @param array<string,mixed> $project The project.
	 *
	 * @return void
	 *
	 * @throws ProjectActionException When they are not.
	 */
	private function assertManagesColumns(array $project): void {
		$user = $this->support->caller();
		if ($this->support->isAdmin(user: $user) === false && ($project['owner'] ?? null) !== $user->getUID()) {
			throw new ProjectActionException(
				reason: 'planninq-not-column-owner',
				status: 403,
				message: 'Only the project owner can change the board columns.'
			);
		}
	}//end assertManagesColumns()

	/**
	 * A project's objects of one schema, keyed by id.
	 *
	 * @param string $schema    The schema slug.
	 * @param string $projectId The project.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function byId(string $schema, string $projectId): array {
		$rows = [];
		foreach ($this->membership->rows(schema: $schema, filters: ['project' => $projectId]) as $row) {
			$rows[(string)$row['id']] = $row['data'];
		}

		return $rows;
	}//end byId()
}//end class
