<?php

/**
 * The cycle check, the derived blocked flag and the import outcome of task dependencies.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/task-dependencies/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\Planninq\Service\DependencyGraph;
use PHPUnit\Framework\TestCase;

/**
 * DependencyGraph over plain edge lists.
 */
class DependencyGraphTest extends TestCase {

	/**
	 * The graph under test.
	 *
	 * @var DependencyGraph
	 */
	private DependencyGraph $graph;

	/**
	 * Build the graph.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->graph = new DependencyGraph();
	}//end setUp()

	/**
	 * The import outcome of one edge against the existing edges.
	 *
	 * @param array<int, array<string, string>> $edges   The existing edges.
	 * @param string                            $blocker The new edge's blocker.
	 * @param string                            $blocked The new edge's blocked task.
	 * @param string                            $type    The new edge's type.
	 *
	 * @return string The outcome.
	 */
	private function outcome(array $edges, string $blocker, string $blocked, string $type): string {
		return $this->graph->importOutcome(edges: $edges, edge: ['blocker' => $blocker, 'blocked' => $blocked, 'type' => $type]);
	}//end outcome()

	/**
	 * A task that blocks itself is a cycle of one step.
	 *
	 * @return void
	 */
	public function testSelfDependencyIsACycle(): void {
		$this->assertSame(expected: ['a', 'a'], actual: $this->graph->cyclePath(edges: [], blocker: 'a', blocked: 'a'));
		$this->assertTrue(condition: $this->graph->wouldFormCycle(edges: [], blocker: 'a', blocked: 'a'));
	}//end testSelfDependencyIsACycle()

	/**
	 * A new edge that closes a chain returns the whole loop, starting and ending at the blocker.
	 *
	 * @return void
	 */
	public function testClosingAChainReturnsTheLoop(): void {
		$edges = [
			['blocker' => 'a', 'blocked' => 'b'],
			['blocker' => 'b', 'blocked' => 'c', 'type' => 'blocks'],
		];

		// Adding c blocks a: a -> b -> c already exists, so c -> a closes the loop.
		$this->assertSame(expected: ['c', 'a', 'b', 'c'], actual: $this->graph->cyclePath(edges: $edges, blocker: 'c', blocked: 'a'));
		$this->assertTrue(condition: $this->graph->wouldFormCycle(edges: $edges, blocker: 'c', blocked: 'a'));
	}//end testClosingAChainReturnsTheLoop()

	/**
	 * An edge that does not close a loop has no cycle path.
	 *
	 * @return void
	 */
	public function testAnEdgeWithoutALoopHasNoPath(): void {
		$edges = [
			['blocker' => 'a', 'blocked' => 'b'],
			['blocker' => 'b', 'blocked' => 'c'],
		];

		$this->assertNull(actual: $this->graph->cyclePath(edges: $edges, blocker: 'a', blocked: 'c'));
		$this->assertFalse(condition: $this->graph->wouldFormCycle(edges: $edges, blocker: 'd', blocked: 'a'));
	}//end testAnEdgeWithoutALoopHasNoPath()

	/**
	 * Only `blocks` edges (or edges without a type) count; a `relates` edge and an edge missing an end are ignored.
	 *
	 * @return void
	 */
	public function testOnlyBlockingEdgesWithBothEndsCount(): void {
		$edges = [
			['blocker' => 'a', 'blocked' => 'b', 'type' => 'relates'],
			['blocker' => 'b', 'blocked' => ''],
			['blocked' => 'a'],
		];

		$this->assertNull(actual: $this->graph->cyclePath(edges: $edges, blocker: 'b', blocked: 'a'));
	}//end testOnlyBlockingEdgesWithBothEndsCount()

	/**
	 * A task is blocked while one of its blockers is open; done, cancelled and unknown blockers do not block.
	 *
	 * @return void
	 */
	public function testDerivedBlockedTaskIds(): void {
		$edges = [
			['blocker' => 'open', 'blocked' => 'z'],
			['blocker' => 'open', 'blocked' => 'y'],
			['blocker' => 'done', 'blocked' => 'x'],
			['blocker' => 'cancelled', 'blocked' => 'w'],
			['blocker' => 'gone', 'blocked' => 'v'],
			['blocker' => 'open', 'blocked' => 'u', 'type' => 'relates'],
		];
		$status = ['open' => 'in_progress', 'done' => 'done', 'cancelled' => 'cancelled'];

		$this->assertSame(expected: ['y', 'z'], actual: $this->graph->deriveBlockedTaskIds(edges: $edges, statusById: $status));
	}//end testDerivedBlockedTaskIds()

	/**
	 * An imported edge is existing, refused (empty blocker, self, or a loop) or created.
	 *
	 * @return void
	 */
	public function testImportOutcome(): void {
		$edges = [['blocker' => 'a', 'blocked' => 'b']];

		$this->assertSame(expected: 'existing', actual: $this->outcome(edges: $edges, blocker: 'a', blocked: 'b', type: 'blocks'));
		$this->assertSame(expected: 'refused', actual: $this->outcome(edges: $edges, blocker: '', blocked: 'c', type: 'blocks'));
		$this->assertSame(expected: 'refused', actual: $this->outcome(edges: $edges, blocker: 'c', blocked: 'c', type: 'blocks'));
		$this->assertSame(expected: 'refused', actual: $this->outcome(edges: $edges, blocker: 'b', blocked: 'a', type: 'blocks'));
		$this->assertSame(expected: 'created', actual: $this->outcome(edges: $edges, blocker: 'b', blocked: 'a', type: 'relates'));
		$this->assertSame(expected: 'created', actual: $this->outcome(edges: $edges, blocker: 'b', blocked: 'c', type: 'blocks'));
	}//end testImportOutcome()
}//end class
