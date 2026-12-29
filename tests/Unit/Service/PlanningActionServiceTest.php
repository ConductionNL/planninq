<?php

/**
 * Direct tests for the phase-order and schedule actions of PlanningActionService.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

use OCA\Planninq\Exception\ProjectActionException;
use OCA\Planninq\Kernel\Contracts\ProjectMembershipServiceInterface;
use OCA\Planninq\Service\PlanningActionService;
use OCA\Planninq\Service\ProjectActionSupport;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Moving a phase swaps it with its neighbour and rewrites only the orders that changed; a schedule
 * writes valid dates, refuses a bad date or a broken blocking link, and reports a write that failed
 * part way. The membership rows and the action support are faked.
 *
 * @spec openspec/specs/projects/spec.md
 */
#[AllowMockObjectsWithoutExpectations]
final class PlanningActionServiceTest extends TestCase {
	/**
	 * The membership service.
	 *
	 * @var ProjectMembershipServiceInterface&Stub
	 */
	private ProjectMembershipServiceInterface&Stub $membership;

	/**
	 * The action support.
	 *
	 * @var ProjectActionSupport&MockObject
	 */
	private ProjectActionSupport&MockObject $support;

	/**
	 * Rows per schema the membership service answers.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * Every save, as [schema, id, data].
	 *
	 * @var list<array{0: string, 1: string|null, 2: array<string, mixed>}>
	 */
	private array $saved = [];

	/**
	 * Build the fakes; asSystem runs its writes at once and save records them.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->membership = $this->createStub(ProjectMembershipServiceInterface::class);
		$this->membership->method('rows')->willReturnCallback(fn (string $schema, array $filters): array => ($this->rows[$schema] ?? []));

		$this->support = $this->createMock(ProjectActionSupport::class);
		$this->support->method('readable')->willReturn(['id' => 'p1']);
		$this->support->method('asSystem')->willReturnCallback(static fn (callable $writes): mixed => $writes());
		$this->support->method('save')->willReturnCallback(
			function (string $schema, ?string $id, array $data): array {
				$this->saved[] = [$schema, $id, $data];
				return $data;
			}
		);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return PlanningActionService
	 */
	private function service(): PlanningActionService {
		return new PlanningActionService(membership: $this->membership, support: $this->support);
	}//end service()

	/**
	 * Three phases a, b, c with orders 0, 1, 2, stored out of order.
	 *
	 * @return void
	 */
	private function threePhases(): void {
		$this->rows['projectPhase'] = [
			['id' => 'c', 'data' => ['name' => 'C', 'order' => 2]],
			['id' => 'a', 'data' => ['name' => 'A', 'order' => 0]],
			['id' => 'b', 'data' => ['name' => 'B', 'order' => 1]],
		];
	}//end threePhases()

	/**
	 * The exception the call throws.
	 *
	 * @param callable $call The call.
	 *
	 * @return ProjectActionException
	 */
	private function refusal(callable $call): ProjectActionException {
		try {
			$call();
		} catch (ProjectActionException $e) {
			return $e;
		}

		$this->fail('no refusal was thrown');
	}//end refusal()

	/**
	 * Moving a phase down swaps it with the next one and saves only the two that changed.
	 *
	 * @return void
	 */
	public function testMovingAPhaseDownSwapsItWithTheNext(): void {
		$this->threePhases();
		$this->support->expects($this->once())->method('assertWrites')->with('p1');

		$order = $this->service()->movePhase(projectId: 'p1', phaseId: 'a', step: 1);

		$this->assertSame(expected: [['id' => 'b', 'order' => 0], ['id' => 'a', 'order' => 1], ['id' => 'c', 'order' => 2]], actual: $order);
		$this->assertSame(
			expected: [
				['projectPhase', 'b', ['name' => 'B', 'order' => 0]],
				['projectPhase', 'a', ['name' => 'A', 'order' => 1]],
			],
			actual: $this->saved
		);
	}//end testMovingAPhaseDownSwapsItWithTheNext()

	/**
	 * Moving the first phase up changes nothing.
	 *
	 * @return void
	 */
	public function testMovingTheFirstPhaseUpChangesNothing(): void {
		$this->threePhases();

		$order = $this->service()->movePhase(projectId: 'p1', phaseId: 'a', step: -1);

		$this->assertSame(expected: ['a', 'b', 'c'], actual: array_column($order, 'id'));
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testMovingTheFirstPhaseUpChangesNothing()

	/**
	 * An unknown phase or a step other than one up or down is refused with 400.
	 *
	 * @return void
	 */
	public function testAnUnknownPhaseOrAWideStepIsRefused(): void {
		$this->threePhases();

		foreach ([['zz', 1], ['a', 2], ['b', 0]] as [$phase, $step]) {
			$e = $this->refusal(fn () => $this->service()->movePhase(projectId: 'p1', phaseId: $phase, step: $step));
			$this->assertSame(expected: 'planninq-invalid-choice', actual: $e->getReason());
			$this->assertSame(expected: 400, actual: $e->getStatus());
		}

		$this->assertSame(expected: [], actual: $this->saved);
	}//end testAnUnknownPhaseOrAWideStepIsRefused()

	/**
	 * A caller who may not write the project gets the refusal and nothing is saved.
	 *
	 * @return void
	 */
	public function testAWriteRefusalStopsTheMove(): void {
		$this->threePhases();
		$this->support->method('assertWrites')->willThrowException(new ProjectActionException(reason: 'planninq-forbidden', status: 403, message: 'No.'));

		$e = $this->refusal(fn () => $this->service()->movePhase(projectId: 'p1', phaseId: 'a', step: 1));

		$this->assertSame(expected: 403, actual: $e->getStatus());
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testAWriteRefusalStopsTheMove()

	/**
	 * Valid moves are written with their new dates.
	 *
	 * @return void
	 */
	public function testAScheduleWritesTheNewDates(): void {
		$this->rows['task'] = [
			['id' => 't1', 'data' => ['title' => 'One']],
			['id' => 't2', 'data' => ['title' => 'Two']],
		];

		$result = $this->service()->schedule(
			projectId: 'p1',
			moves: [['id' => 't1', 'startDate' => '2027-01-04', 'dueDate' => '2027-01-08']]
		);

		$this->assertSame(expected: ['written' => 1, 'failed' => null], actual: $result);
		$this->assertSame(
			expected: [['task', 't1', ['title' => 'One', 'startDate' => '2027-01-04', 'dueDate' => '2027-01-08']]],
			actual: $this->saved
		);
	}//end testAScheduleWritesTheNewDates()

	/**
	 * A task outside the project, a malformed date or a due date before the start is refused with 400.
	 *
	 * @return void
	 */
	public function testABadMoveIsRefused(): void {
		$this->rows['task'] = [['id' => 't1', 'data' => []]];

		$moves = [
			['id' => 'other', 'startDate' => '2027-01-04', 'dueDate' => '2027-01-08'],
			['id' => 't1', 'startDate' => '4 Jan', 'dueDate' => '2027-01-08'],
			['id' => 't1', 'startDate' => '2027-01-09', 'dueDate' => '2027-01-08'],
		];
		foreach ($moves as $move) {
			$e = $this->refusal(fn () => $this->service()->schedule(projectId: 'p1', moves: [$move]));
			$this->assertSame(expected: 'planninq-invalid-schedule', actual: $e->getReason());
			$this->assertSame(expected: 400, actual: $e->getStatus());
		}

		$this->assertSame(expected: [], actual: $this->saved);
	}//end testABadMoveIsRefused()

	/**
	 * A blocked task may not start on or before its blocker's due date; other link types do not count.
	 *
	 * @return void
	 */
	public function testABlockedTaskMayNotStartBeforeItsBlockerIsDue(): void {
		$this->rows['task'] = [
			['id' => 'blocker', 'data' => ['dueDate' => '2027-01-08']],
			['id' => 'blocked', 'data' => []],
		];
		$this->rows['dependency'] = [['id' => 'd1', 'data' => ['blocker' => 'blocker', 'blocked' => 'blocked', 'type' => 'blocks']]];

		$e = $this->refusal(
			fn () => $this->service()->schedule(projectId: 'p1', moves: [['id' => 'blocked', 'startDate' => '2027-01-08', 'dueDate' => '2027-01-10']])
		);
		$this->assertSame(expected: 'planninq-schedule-conflict', actual: $e->getReason());
		$this->assertSame(expected: 409, actual: $e->getStatus());

		$result = $this->service()->schedule(projectId: 'p1', moves: [['id' => 'blocked', 'startDate' => '2027-01-09', 'dueDate' => '2027-01-10']]);
		$this->assertSame(expected: ['written' => 1, 'failed' => null], actual: $result);

		$this->rows['dependency'][0]['data']['type'] = 'relates';
		$result = $this->service()->schedule(projectId: 'p1', moves: [['id' => 'blocked', 'startDate' => '2027-01-01', 'dueDate' => '2027-01-02']]);
		$this->assertSame(expected: ['written' => 1, 'failed' => null], actual: $result);
	}//end testABlockedTaskMayNotStartBeforeItsBlockerIsDue()

	/**
	 * A save that fails part way reports how many were written and which one failed.
	 *
	 * @return void
	 */
	public function testAFailedSaveReportsWhereItStopped(): void {
		$this->rows['task'] = [['id' => 't1', 'data' => []], ['id' => 't2', 'data' => []], ['id' => 't3', 'data' => []]];
		$support = $this->createStub(ProjectActionSupport::class);
		$support->method('asSystem')->willReturnCallback(static fn (callable $writes): mixed => $writes());
		$support->method('save')->willReturnCallback(
			static function (string $schema, ?string $id, array $data): array {
				if ($id === 't2') {
					throw new RuntimeException('locked');
				}

				return $data;
			}
		);

		$result = (new PlanningActionService(membership: $this->membership, support: $support))->schedule(
			projectId: 'p1',
			moves: [
				['id' => 't1', 'startDate' => '2027-01-04', 'dueDate' => '2027-01-05'],
				['id' => 't2', 'startDate' => '2027-01-04', 'dueDate' => '2027-01-05'],
				['id' => 't3', 'startDate' => '2027-01-04', 'dueDate' => '2027-01-05'],
			]
		);

		$this->assertSame(expected: ['written' => 1, 'failed' => 't2'], actual: $result);
	}//end testAFailedSaveReportsWhereItStopped()
}//end class
