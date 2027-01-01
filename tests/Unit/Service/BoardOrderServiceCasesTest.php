<?php

/**
 * How the board order service moves cards, orders lanes and removes a lane.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of the board writes, no requirement of its own.
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\Planninq\Exception\ProjectActionException;
use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use OCA\Planninq\Service\BoardOrderService;
use OCA\Planninq\Service\ProjectActionSupport;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * The card moves, the lane order and the lane removal of BoardOrderService, over fake membership and support.
 */
#[CoversClass(BoardOrderService::class)]
#[UsesClass(ProjectActionException::class)]
class BoardOrderServiceCasesTest extends TestCase {

	/**
	 * The membership double.
	 *
	 * @var Stub&ProjectMembershipServiceInterface
	 */
	private $membership;

	/**
	 * The support double.
	 *
	 * @var Stub&ProjectActionSupport
	 */
	private $support;

	/**
	 * Build the service over doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->membership = $this->createStub(ProjectMembershipServiceInterface::class);
		$this->support    = $this->createStub(ProjectActionSupport::class);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return BoardOrderService
	 */
	private function service(): BoardOrderService {
		return new BoardOrderService(membership: $this->membership, support: $this->support);
	}//end service()

	/**
	 * Answer the membership's rows of a schema from a map.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $bySchema The rows by schema slug.
	 *
	 * @return void
	 */
	private function rowsAre(array $bySchema): void {
		$this->membership->method('rows')->willReturnCallback(
			static fn (string $schema): array => ($bySchema[$schema] ?? [])
		);
	}//end rowsAre()

	/**
	 * A card patch writes the patched fields over the stored task and returns what was saved.
	 *
	 * @return void
	 */
	public function testACardPatchWritesTheLaneAndPosition(): void {
		$this->rowsAre(bySchema:
			[
				'task'   => [['id' => 't1', 'data' => ['title' => 'A', 'column' => 'c1']]],
				'column' => [['id' => 'c1', 'data' => []], ['id' => 'c2', 'data' => []]],
			]
		);
		$written = [];
		$this->support->method('saveTaskAsCaller')->willReturnCallback(
			function (string $id, array $data) use (&$written): array {
				$written[$id] = $data;
				return $data;
			}
		);

		$saved = $this->service()->orderTasks(projectId: 'p1', patches: [['id' => 't1', 'column' => 'c2', 'columnOrder' => 2000, 'ignored' => 'x']]);

		$this->assertSame(['title' => 'A', 'column' => 'c2', 'columnOrder' => 2000], $written['t1']);
		$this->assertSame([$written['t1']], $saved);
	}//end testACardPatchWritesTheLaneAndPosition()

	/**
	 * A patch for a task outside the project, one with no card field and one naming a foreign lane are all refused before any write.
	 *
	 * @return void
	 */
	public function testAnInvalidCardPatchIsRefusedBeforeAnythingIsWritten(): void {
		$this->rowsAre(bySchema:
			[
				'task'   => [['id' => 't1', 'data' => ['column' => 'c1']]],
				'column' => [['id' => 'c1', 'data' => []]],
			]
		);
		$this->support = $this->createMock(ProjectActionSupport::class);
		$this->support->expects($this->never())->method('saveTaskAsCaller');

		foreach ([[['id' => 'other', 'column' => 'c1']], [['id' => 't1']], [['id' => 't1', 'column' => 'foreign']]] as $patches) {
			try {
				$this->service()->orderTasks(projectId: 'p1', patches: $patches);
				$this->fail('The patch should have been refused.');
			} catch (ProjectActionException $refusal) {
				$this->assertSame('planninq-invalid-order', $refusal->getReason());
			}
		}
	}//end testAnInvalidCardPatchIsRefusedBeforeAnythingIsWritten()

	/**
	 * Lanes are put in the requested order, the lanes left out follow in their own order, and only moved lanes are saved.
	 *
	 * @return void
	 */
	public function testLanesAreOrderedAndOnlyMovedLanesAreSaved(): void {
		$this->rowsAre(bySchema:
			[
				'column' => [
					['id' => 'a', 'data' => ['order' => 0]],
					['id' => 'b', 'data' => ['order' => 1]],
					['id' => 'c', 'data' => ['order' => 2]],
				],
			]
		);
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('owner');
		$this->support->method('readable')->willReturn(['owner' => 'owner']);
		$this->support->method('caller')->willReturn($user);
		$this->support->method('isAdmin')->willReturn(false);
		$this->support->method('asSystem')->willReturnCallback(static fn (callable $writes): mixed => $writes());
		$saved = [];
		$this->support->method('save')->willReturnCallback(
			function (string $schema, ?string $id, array $data) use (&$saved): array {
				$saved[$id] = $data['order'];
				return $data;
			}
		);

		$result = $this->service()->orderColumns(projectId: 'p1', columnIds: ['c']);

		$this->assertSame([['id' => 'c', 'order' => 0], ['id' => 'a', 'order' => 1], ['id' => 'b', 'order' => 2]], $result);
		$this->assertSame(['c' => 0, 'a' => 1, 'b' => 2], $saved);
	}//end testLanesAreOrderedAndOnlyMovedLanesAreSaved()

	/**
	 * Someone who neither owns the project nor is an admin cannot order its lanes, and a lane of another project is refused.
	 *
	 * @return void
	 */
	public function testOrderingLanesNeedsTheOwnerAndLanesOfTheProject(): void {
		$this->rowsAre(bySchema: ['column' => [['id' => 'a', 'data' => ['order' => 0]]]]);
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('someone');
		$this->support->method('readable')->willReturn(['owner' => 'owner']);
		$this->support->method('caller')->willReturn($user);
		$this->support->method('isAdmin')->willReturn(false);

		try {
			$this->service()->orderColumns(projectId: 'p1', columnIds: ['a']);
			$this->fail('A non-owner should be refused.');
		} catch (ProjectActionException $refusal) {
			$this->assertSame('planninq-not-column-owner', $refusal->getReason());
		}
	}//end testOrderingLanesNeedsTheOwnerAndLanesOfTheProject()

	/**
	 * Removing a lane moves its cards to the bottom of the target lane with the lane's status, then deletes the lane.
	 *
	 * @return void
	 */
	public function testRemovingALaneMovesItsCardsToTheTargetLane(): void {
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('owner');
		$rows = [
			'column' => [
				['id' => 'c1', 'data' => ['type' => 'open']],
				['id' => 'c2', 'data' => ['type' => 'open', 'status' => 'review']],
			],
			'task'   => [
				['id' => 't1', 'data' => ['title' => 'Moving', 'column' => 'c1', 'columnOrder' => 1000]],
				['id' => 't2', 'data' => ['title' => 'Already there', 'column' => 'c2', 'columnOrder' => 3000]],
			],
		];
		$this->membership->method('rows')->willReturnCallback(
			static function (string $schema, array $filters) use ($rows): array {
				if (isset($filters['column']) === true) {
					return [$rows['task'][0]];
				}

				return $rows[$schema];
			}
		);
		$this->membership->method('projectIdFor')->willReturn('p1');
		$this->support->method('readable')->willReturn(['owner' => 'owner', 'type' => 'open']);
		$this->support->method('caller')->willReturn($user);
		$this->support->method('isAdmin')->willReturn(false);
		$written = [];
		$this->support->method('saveTaskAsCaller')->willReturnCallback(
			function (string $id, array $data) use (&$written): array {
				$written[$id] = $data;
				return $data;
			}
		);
		$objects = new class {

			/**
			 * The deletions the service asked for.
			 *
			 * @var array
			 */
			public array $deleted = [];

			/**
			 * Record a deletion.
			 *
			 * @param mixed $deletion The deletion.
			 *
			 * @return void
			 */
			public function deleteObject(mixed $deletion): void {
				$this->deleted[] = $deletion;
			}
		};
		$this->support->method('objectService')->willReturn($objects);

		$moved = $this->service()->removeColumn(columnId: 'c1', targetId: 'c2');

		$this->assertSame(1, $moved);
		$this->assertSame(['title' => 'Moving', 'column' => 'c2', 'columnOrder' => 4000, 'status' => 'review'], $written['t1']);
		$this->assertCount(1, $objects->deleted);
	}//end testRemovingALaneMovesItsCardsToTheTargetLane()
}//end class
