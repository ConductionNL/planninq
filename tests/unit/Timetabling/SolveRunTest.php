<?php

/**
 * Unit tests for SolveRun: the inputs one solve shares.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Timetabling
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Timetabling;

use OCA\Planninq\Timetabling\SeededRandom;
use OCA\Planninq\Timetabling\SolveRun;
use OCA\Planninq\Timetabling\SolverInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Planninq\Timetabling\SolveRun::class)]
#[UsesClass(\OCA\Planninq\Timetabling\SeededRandom::class)]
#[UsesClass(\OCA\Planninq\Timetabling\SolverInput::class)]
class SolveRunTest extends TestCase {

	/**
	 * The run keeps the input, the built options, the random source and the deadline it was given.
	 *
	 * @return void
	 */
	public function testTheRunKeepsWhatItWasGiven(): void {
		$input  = new SolverInput(periods: ['mon-1'], rooms: [], lessons: [], wishes: [], source: 'test');
		$random = new SeededRandom(seed: 7);
		$run    = new SolveRun(input: $input, built: ['a' => []], random: $random, deadline: 12.5);

		self::assertSame(expected: $input, actual: $run->input);
		self::assertSame(expected: ['a' => []], actual: $run->built);
		self::assertSame(expected: $random, actual: $run->random);
		self::assertSame(expected: 12.5, actual: $run->deadline);
	}//end testTheRunKeepsWhatItWasGiven()

	/**
	 * Two runs with the same seed draw the same sequence, so a solve can be repeated exactly.
	 *
	 * @return void
	 */
	public function testTheSameSeedGivesTheSameDraws(): void {
		$input = new SolverInput(periods: [], rooms: [], lessons: [], wishes: [], source: 'test');
		$one   = new SolveRun(input: $input, built: [], random: new SeededRandom(seed: 99), deadline: 1.0);
		$two   = new SolveRun(input: $input, built: [], random: new SeededRandom(seed: 99), deadline: 1.0);

		$drawsOne = [$one->random->fraction(), $one->random->fraction(), $one->random->fraction()];
		$drawsTwo = [$two->random->fraction(), $two->random->fraction(), $two->random->fraction()];

		self::assertSame(expected: $drawsOne, actual: $drawsTwo);
		self::assertNotSame(expected: $drawsOne[0], actual: $drawsOne[1]);
	}//end testTheSameSeedGivesTheSameDraws()
}//end class
