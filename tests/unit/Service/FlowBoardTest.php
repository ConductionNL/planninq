<?php

/**
 * FlowBoard: the board keeps its columns and tasks and swaps only its histories.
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

use OCA\Planninq\Service\FlowBoard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Adding histories gives a new board and leaves the first one as it was.
 */
#[CoversClass(FlowBoard::class)]
class FlowBoardTest extends TestCase {

	/**
	 * A new board has no histories until it is given some.
	 *
	 * @return void
	 */
	public function testABoardStartsWithoutHistories(): void {
		$board = new FlowBoard(columns: [['id' => 'todo']], tasks: [['id' => 't1']]);

		$this->assertSame([['id' => 'todo']], $board->columns);
		$this->assertSame([['id' => 't1']], $board->tasks);
		$this->assertSame([], $board->histories);
	}//end testABoardStartsWithoutHistories()

	/**
	 * With histories the board is a new one with the same columns and tasks.
	 *
	 * @return void
	 */
	public function testWithHistoriesGivesANewBoardAndKeepsTheOldOne(): void {
		$board = new FlowBoard(columns: [['id' => 'todo']], tasks: [['id' => 't1']], histories: [['old' => 1]]);

		$next = $board->withHistories([['t1' => 'done']]);

		$this->assertNotSame($board, $next);
		$this->assertSame([['t1' => 'done']], $next->histories);
		$this->assertSame($board->columns, $next->columns);
		$this->assertSame($board->tasks, $next->tasks);
		$this->assertSame([['old' => 1]], $board->histories);
	}//end testWithHistoriesGivesANewBoardAndKeepsTheOldOne()
}//end class
