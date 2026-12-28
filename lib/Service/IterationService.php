<?php

/**
 * Planninq IterationService
 *
 * Closes an iteration: counts the tasks planned in it as they stand, appends a
 * versioned snapshot (done, total, who, when, at the server's time) and marks
 * it closed, in one system write. A chart of a closed iteration reads its last
 * snapshot, so a later edit to its tasks cannot rewrite what it showed.
 * Reopening is an ordinary edit; closing again appends the next version.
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
 * @spec openspec/changes/iterations/tasks.md#task-2.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Service;

use OCA\Planninq\Exception\ProjectActionException;
use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * The close action of an iteration.
 *
 * @spec openspec/changes/iterations/tasks.md#task-2.2
 */
class IterationService {

	/**
	 * The iteration schema slug.
	 *
	 * @var string
	 */
	public const SCHEMA = 'iteration';

	/**
	 * Task statuses that count as finished in a snapshot.
	 *
	 * @var array<int,string>
	 */
	private const FINISHED = ['done', 'cancelled'];

	/**
	 * Constructor.
	 *
	 * @param ProjectMembershipServiceInterface $membership  Reads planninq objects as the system.
	 * @param ProjectActionSupport              $support     Checks the caller and writes as the system.
	 * @param ITimeFactory                      $timeFactory The server clock.
	 */
	public function __construct(
		private ProjectMembershipServiceInterface $membership,
		private ProjectActionSupport $support,
		private ITimeFactory $timeFactory,
	) {
	}//end __construct()

	/**
	 * Close an iteration with a snapshot of its tasks. A person who works on the project only.
	 *
	 * @param string $iterationId The iteration UUID.
	 *
	 * @return array<string,mixed> The closed iteration.
	 *
	 * @throws ProjectActionException When the caller may not, or the iteration is already closed.
	 *
	 * @spec openspec/changes/iterations/tasks.md#task-2.2
	 */
	public function close(string $iterationId): array {
		$iteration = $this->support->readable(schema: self::SCHEMA, id: $iterationId);
		$projectId = $this->membership->projectIdFor(schemaSlug: self::SCHEMA, data: $iteration);
		$this->support->assertWrites(projectId: $projectId);
		if (($iteration['status'] ?? null) === 'closed') {
			throw new ProjectActionException(reason: 'planninq-iteration-closed', status: 409, message: 'This iteration is already closed.');
		}

		$tasks  = $this->membership->rows(schema: 'task', filters: [self::SCHEMA => $iterationId]);
		$closed = $this->closedCopy(iteration: $iteration, tasks: $tasks, closedBy: $this->support->caller()->getUID());

		return $this->support->asSystem(
			writes: fn (): array => $this->support->save(schema: self::SCHEMA, id: $iterationId, data: $closed)
		);
	}//end close()

	/**
	 * The iteration's data as saved when it closes: closed, with one more snapshot.
	 *
	 * @param array<string,mixed>                                  $iteration The iteration as read.
	 * @param array<int,array{id:string,data:array<string,mixed>}> $tasks     Its tasks as they stand.
	 * @param string                                               $closedBy  Who closes it.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/iterations/tasks.md#task-2.2
	 */
	public function closedCopy(array $iteration, array $tasks, string $closedBy): array {
		$snapshots = array_values(array_filter((array)($iteration['snapshots'] ?? []), 'is_array'));
		$done      = count(
			array_filter(
				$tasks,
				static fn (array $task): bool => in_array(($task['data']['status'] ?? null), self::FINISHED, true) === true
			)
		);

		$snapshots[] = [
			'version'  => (count($snapshots) + 1),
			'closedAt' => $this->timeFactory->getDateTime()->format(\DateTimeInterface::ATOM),
			'closedBy' => $closedBy,
			'done'     => $done,
			'total'    => count($tasks),
		];

		$closed = array_merge($iteration, ['status' => 'closed', 'snapshots' => $snapshots]);
		unset($closed['@self'], $closed['id']);

		return $closed;
	}//end closedCopy()
}//end class
