<?php

/**
 * What an imported task link comes to, and the cycle path a new link would close.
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

use OCA\Planninq\Service\DependencyGraph;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An imported link is `existing` when the project has it, `refused` when it may not exist, else `created`.
 */
#[CoversClass(\OCA\Planninq\Service\DependencyGraph::class)]
class DependencyGraphImportOutcomeTest extends TestCase {

	/**
	 * A chain a to b to c.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function chain(): array {
		return [
			['blocker' => 'a', 'blocked' => 'b'],
			['blocker' => 'b', 'blocked' => 'c', 'type' => 'blocks'],
		];
	}//end chain()

	/**
	 * A link the project already has is existing, whatever its type.
	 *
	 * @return void
	 */
	public function testALinkTheProjectAlreadyHasIsExisting(): void {
		$outcome = (new DependencyGraph())->importOutcome(
			edges: $this->chain(),
			edge: ['blocker' => 'a', 'blocked' => 'b', 'type' => 'related']
		);

		self::assertSame(expected: 'existing', actual: $outcome);
	}//end testALinkTheProjectAlreadyHasIsExisting()

	/**
	 * A link without a blocker, or from a task to itself, is refused.
	 *
	 * @return void
	 */
	public function testALinkWithoutABlockerOrToItselfIsRefused(): void {
		$graph = new DependencyGraph();

		self::assertSame(
			expected: 'refused',
			actual: $graph->importOutcome(edges: [], edge: ['blocker' => '', 'blocked' => 'x', 'type' => 'blocks'])
		);
		self::assertSame(
			expected: 'refused',
			actual: $graph->importOutcome(edges: [], edge: ['blocker' => 'x', 'blocked' => 'x', 'type' => 'related'])
		);
	}//end testALinkWithoutABlockerOrToItselfIsRefused()

	/**
	 * A blocking link that closes a cycle is refused; a related one is drawn and created.
	 *
	 * @return void
	 */
	public function testABlockingLinkThatClosesACycleIsRefusedButARelatedOneIsCreated(): void {
		$graph = new DependencyGraph();

		self::assertSame(
			expected: 'refused',
			actual: $graph->importOutcome(edges: $this->chain(), edge: ['blocker' => 'c', 'blocked' => 'a', 'type' => 'blocks'])
		);
		self::assertSame(
			expected: 'created',
			actual: $graph->importOutcome(edges: $this->chain(), edge: ['blocker' => 'c', 'blocked' => 'a', 'type' => 'related'])
		);
		self::assertSame(
			expected: 'created',
			actual: $graph->importOutcome(edges: $this->chain(), edge: ['blocker' => 'a', 'blocked' => 'd', 'type' => 'blocks'])
		);
	}//end testABlockingLinkThatClosesACycleIsRefusedButARelatedOneIsCreated()

	/**
	 * The path reads as it would once the edge is added, and a self-edge is a one-hop cycle.
	 *
	 * @return void
	 */
	public function testTheCyclePathNamesEveryHop(): void {
		$graph = new DependencyGraph();

		self::assertSame(expected: ['c', 'a', 'b', 'c'], actual: $graph->cyclePath(edges: $this->chain(), blocker: 'c', blocked: 'a'));
		self::assertSame(expected: ['a', 'a'], actual: $graph->cyclePath(edges: [], blocker: 'a', blocked: 'a'));
		self::assertNull(actual: $graph->cyclePath(edges: $this->chain(), blocker: 'a', blocked: 'c'));
		self::assertTrue(condition: $graph->wouldFormCycle(edges: $this->chain(), blocker: 'c', blocked: 'b'));
	}//end testTheCyclePathNamesEveryHop()
}//end class
