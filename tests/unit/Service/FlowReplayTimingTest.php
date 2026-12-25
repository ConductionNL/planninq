<?php

/**
 * Unit tests for when FlowReplay starts a task's cycle time.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Planninq\Service\FlowBoard;
use OCA\Planninq\Service\FlowReplay;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Cycle time of a task that never left the first column, and of a task with an audit row from before its creation.
 */
#[CoversClass(\OCA\Planninq\Service\FlowReplay::class)]
#[CoversClass(\OCA\Planninq\Service\FlowBoard::class)]
class FlowReplayTimingTest extends TestCase {

	/**
	 * A task that stays in the first column starts when it first becomes in_progress.
	 *
	 * @return void
	 */
	public function testCycleStartsAtInProgressWhenTheTaskStaysInTheFirstColumn(): void {
		$timing = $this->timing(
			history: [
				['created' => '2026-10-03T09:00:00Z', 'changed' => ['status' => ['old' => 'open', 'new' => 'in_progress']]],
				['created' => '2026-10-05T09:00:00Z', 'changed' => ['status' => ['old' => 'in_progress', 'new' => 'done']]],
			]
		);

		self::assertSame(expected: '2026-10-03T09:00:00+00:00', actual: $timing['startedAt']);
		self::assertSame(expected: 2.0, actual: $timing['cycleDays']);
	}//end testCycleStartsAtInProgressWhenTheTaskStaysInTheFirstColumn()

	/**
	 * An audit row dated before the task's creation counts from the creation.
	 *
	 * @return void
	 */
	public function testAnAuditRowBeforeCreationCountsFromTheCreation(): void {
		$timing = $this->timing(
			history: [
				['created' => '2026-09-28T09:00:00Z', 'changed' => ['status' => ['old' => 'open', 'new' => 'in_progress']]],
				['created' => '2026-10-05T09:00:00Z', 'changed' => ['status' => ['old' => 'in_progress', 'new' => 'done']]],
			]
		);

		self::assertSame(expected: '2026-10-01T09:00:00+00:00', actual: $timing['startedAt']);
		self::assertSame(expected: 4.0, actual: $timing['cycleDays']);
	}//end testAnAuditRowBeforeCreationCountsFromTheCreation()

	/**
	 * The summary's average and 85th percentile of whole-day timings, and 0 for no timings.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-adopt-cnapproot-manifest-shell/tasks.md#task-5.1
	 */
	public function testTheSummaryAveragesAndRanksWholeDayTimings(): void {
		$rows = [
			['leadDays' => 1, 'cycleDays' => 1, 'estimated' => true],
			['leadDays' => 2, 'cycleDays' => 2, 'estimated' => false],
			['leadDays' => 4, 'cycleDays' => 3, 'estimated' => false],
		];

		$summary = (new FlowReplay())->summarise(finished: $rows);
		self::assertSame(expected: ['average' => 2.33, 'p85' => 4.0], actual: $summary['lead']);
		self::assertSame(expected: ['average' => 2.0, 'p85' => 3.0], actual: $summary['cycle']);

		$empty = (new FlowReplay())->summarise(finished: []);
		self::assertSame(expected: ['average' => 0.0, 'p85' => 0.0], actual: $empty['lead']);
	}//end testTheSummaryAveragesAndRanksWholeDayTimings()

	/**
	 * The timing of the one task, created 1 October and done on 5 October in the first column.
	 *
	 * @param array<int,array<string,mixed>> $history The task's audit rows.
	 *
	 * @return array<string,mixed>
	 */
	private function timing(array $history, array $task = ['created' => '2026-10-01T09:00:00Z']): array {
		$board = new FlowBoard(
			columns: [['id' => 'todo', 'order' => 0], ['id' => 'doing', 'order' => 1]],
			tasks: [['id' => 't1', 'column' => 'todo', 'status' => 'done', 'completedAt' => '2026-10-05T09:00:00Z'] + $task],
			histories: ['t1' => $history]
		);
		$utc  = new DateTimeZone('UTC');
		$days = (new FlowReplay())->replay(
			board: $board,
			window: [
				'from' => new DateTimeImmutable('2026-10-05', $utc),
				'to'   => new DateTimeImmutable('2026-10-05', $utc),
				'now'  => new DateTimeImmutable('2026-10-06', $utc),
			]
		);

		return $days['2026-10-05']['finished'][0];
	}//end timing()

	/**
	 * A task without a readable creation time counts from its first audit row.
	 *
	 * @return void
	 */
	public function testATaskWithoutACreationTimeCountsFromItsFirstAuditRow(): void {
		$timing = $this->timing(
			history: [
				['created' => '2026-10-03T09:00:00Z', 'changed' => ['status' => ['old' => 'open', 'new' => 'in_progress']]],
				['created' => '2026-10-05T09:00:00Z', 'changed' => ['status' => ['old' => 'in_progress', 'new' => 'done']]],
			],
			task: ['created' => 'not a moment']
		);

		self::assertSame(expected: '2026-10-03T09:00:00+00:00', actual: $timing['startedAt']);
		self::assertSame(expected: 2.0, actual: $timing['leadDays']);
	}//end testATaskWithoutACreationTimeCountsFromItsFirstAuditRow()

	/**
	 * Only a readable moment has seconds.
	 *
	 * @return void
	 */
	public function testOnlyAReadableMomentHasSeconds(): void {
		$replay = new FlowReplay();

		self::assertSame(expected: 1791190800, actual: $replay->seconds(value: '2026-10-05T09:00:00Z'));
		self::assertNull(actual: $replay->seconds(value: 'the fifth of never'));
		self::assertNull(actual: $replay->seconds(value: ' '));
		self::assertNull(actual: $replay->seconds(value: 42));
	}//end testOnlyAReadableMomentHasSeconds()
}//end class
