<?php

/**
 * MsProjectOutlineWalk: which kind of row an outline task becomes, and where it sits.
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

use OCA\Planninq\Service\MsProjectOutlineWalk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A level-one summary task is a phase, a task at level one or two is a task, and deeper ones are subtasks.
 */
#[CoversClass(MsProjectOutlineWalk::class)]
class MsProjectOutlineWalkTest extends TestCase {

	/**
	 * One outline task as the importer reads it.
	 *
	 * @param int    $level   The outline level.
	 * @param string $uid     The task's uid.
	 * @param string $name    The task's name.
	 * @param bool   $summary Whether it is a summary task.
	 *
	 * @return array{level: int, uid: string, name: string, summary: bool} The task.
	 */
	private function task(int $level, string $uid, string $name, bool $summary=false): array {
		return ['level' => $level, 'uid' => $uid, 'name' => $name, 'summary' => $summary];
	}//end task()

	/**
	 * A summary task at level one is a phase and has no parent.
	 *
	 * @return void
	 */
	public function testALevelOneSummaryIsAPhase(): void {
		$walk = new MsProjectOutlineWalk();

		$this->assertSame(
			['kind' => 'phases', 'phaseUid' => null, 'parentUid' => null, 'path' => null],
			$walk->place($this->task(1, 'p1', 'Build', true))
		);
	}//end testALevelOneSummaryIsAPhase()

	/**
	 * A task under a phase carries the phase's uid; a level-one task outside any phase carries none.
	 *
	 * @return void
	 */
	public function testTasksCarryTheirPhase(): void {
		$walk = new MsProjectOutlineWalk();
		$walk->place($this->task(1, 'p1', 'Build', true));

		$this->assertSame(
			['kind' => 'tasks', 'phaseUid' => 'p1', 'parentUid' => null, 'path' => null],
			$walk->place($this->task(2, 't1', 'Dig'))
		);
		$this->assertSame(
			['kind' => 'tasks', 'phaseUid' => null, 'parentUid' => null, 'path' => null],
			$walk->place($this->task(1, 't2', 'Loose task'))
		);
		$this->assertSame(
			['kind' => 'tasks', 'phaseUid' => null, 'parentUid' => null, 'path' => null],
			$walk->place($this->task(2, 't3', 'Still loose'))
		);
	}//end testTasksCarryTheirPhase()

	/**
	 * A task below level two is a subtask of the latest level-two task; its path starts at level two.
	 *
	 * @return void
	 */
	public function testDeeperTasksAreSubtasksOfTheLatestLevelTwoTask(): void {
		$walk = new MsProjectOutlineWalk();
		$walk->place($this->task(1, 'p1', 'Build', true));
		$walk->place($this->task(2, 't1', 'Dig', true));

		$this->assertSame(
			['kind' => 'subtasks', 'phaseUid' => 'p1', 'parentUid' => 't1', 'path' => null],
			$walk->place($this->task(3, 's1', 'Trench'))
		);
		$this->assertSame(
			['kind' => 'subtasks', 'phaseUid' => 'p1', 'parentUid' => 't1', 'path' => 'Dig > Trench > Edge'],
			$walk->place($this->task(4, 's2', 'Edge'))
		);
	}//end testDeeperTasksAreSubtasksOfTheLatestLevelTwoTask()

	/**
	 * Leaving a level drops the names below it from the path.
	 *
	 * @return void
	 */
	public function testThePathForgetsDeeperLevelsOnceTheOutlineClimbs(): void {
		$walk = new MsProjectOutlineWalk();
		$walk->place($this->task(1, 'p1', 'Build', true));
		$walk->place($this->task(2, 't1', 'Dig', true));
		$walk->place($this->task(3, 's1', 'Trench'));
		$walk->place($this->task(4, 's2', 'Edge'));
		$walk->place($this->task(2, 't2', 'Pour', true));
		$walk->place($this->task(3, 's3', 'Mix'));

		$this->assertSame(
			['kind' => 'subtasks', 'phaseUid' => 'p1', 'parentUid' => 't2', 'path' => 'Pour > Mix > Cure'],
			$walk->place($this->task(4, 's4', 'Cure'))
		);
	}//end testThePathForgetsDeeperLevelsOnceTheOutlineClimbs()
}//end class
