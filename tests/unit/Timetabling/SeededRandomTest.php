<?php

/**
 * Unit tests for SeededRandom: the same seed gives the same numbers, and the numbers stay in range.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Timetabling
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of a deterministic helper, no requirement of its own.
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Timetabling;

use OCA\Planninq\Timetabling\SeededRandom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Planninq\Timetabling\SeededRandom::class)]
class SeededRandomTest extends TestCase {

	/**
	 * Two generators with the same seed make the same choices.
	 *
	 * @return void
	 */
	public function testSameSeedGivesSameSequence(): void {
		$first  = new SeededRandom(seed: 42);
		$second = new SeededRandom(seed: 42);
		$a      = [];
		$b      = [];
		for ($i = 0; $i < 20; $i++) {
			$a[] = $first->below(max: 1000);
			$b[] = $second->below(max: 1000);
		}

		$this->assertSame(expected: $a, actual: $b);
	}//end testSameSeedGivesSameSequence()

	/**
	 * Different seeds make different sequences.
	 *
	 * @return void
	 */
	public function testDifferentSeedsDiffer(): void {
		$first  = new SeededRandom(seed: 1);
		$second = new SeededRandom(seed: 2);
		$a      = [];
		$b      = [];
		for ($i = 0; $i < 10; $i++) {
			$a[] = $first->below(max: 1000000);
			$b[] = $second->below(max: 1000000);
		}

		$this->assertNotSame(expected: $a, actual: $b);
	}//end testDifferentSeedsDiffer()

	/**
	 * The Park and Miller generator from seed 1 starts the state at 2, so it gives 96542, then 365211588.
	 *
	 * @return void
	 */
	public function testKnownParkMillerValues(): void {
		$random = new SeededRandom(seed: 1);
		$this->assertSame(expected: 96542, actual: $random->below(max: PHP_INT_MAX));
		$this->assertSame(expected: 365211588, actual: $random->below(max: PHP_INT_MAX));
	}//end testKnownParkMillerValues()

	/**
	 * A negative seed is the same as its absolute value.
	 *
	 * @return void
	 */
	public function testNegativeSeedMatchesPositive(): void {
		$this->assertSame(
			expected: (new SeededRandom(seed: 7))->below(max: 1000),
			actual: (new SeededRandom(seed: -7))->below(max: 1000)
		);
	}//end testNegativeSeedMatchesPositive()

	/**
	 * below() stays under the maximum, and a maximum of 1 or less always gives 0.
	 *
	 * @return void
	 */
	public function testBelowStaysInRange(): void {
		$random = new SeededRandom(seed: 99);
		for ($i = 0; $i < 200; $i++) {
			$value = $random->below(max: 5);
			$this->assertGreaterThanOrEqual(minimum: 0, actual: $value);
			$this->assertLessThan(maximum: 5, actual: $value);
		}

		$this->assertSame(expected: 0, actual: $random->below(max: 1));
		$this->assertSame(expected: 0, actual: $random->below(max: 0));
		$this->assertSame(expected: 0, actual: $random->below(max: -3));
	}//end testBelowStaysInRange()

	/**
	 * fraction() is from 0 up to below 1 and is not constant.
	 *
	 * @return void
	 */
	public function testFractionIsBelowOne(): void {
		$random = new SeededRandom(seed: 5);
		$seen   = [];
		for ($i = 0; $i < 100; $i++) {
			$value = $random->fraction();
			$this->assertGreaterThanOrEqual(minimum: 0.0, actual: $value);
			$this->assertLessThan(maximum: 1.0, actual: $value);
			$seen[(string) $value] = true;
		}

		$this->assertGreaterThan(minimum: 90, actual: count(value: $seen));
	}//end testFractionIsBelowOne()
}//end class
