<?php

/**
 * Unit tests for SearchOutcome: the repaired state and the iteration count.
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

use OCA\Planninq\Timetabling\SearchOutcome;
use OCA\Planninq\Timetabling\SearchState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Planninq\Timetabling\SearchOutcome::class)]
#[UsesClass(\OCA\Planninq\Timetabling\SearchState::class)]
class SearchOutcomeTest extends TestCase {

	/**
	 * The outcome hands back the very state it was given, with the repaired keys and the count.
	 *
	 * @return void
	 */
	public function testTheOutcomeKeepsItsState(): void {
		$state   = new SearchState(lessons: []);
		$outcome = new SearchOutcome(state: $state, repaired: ['a', 'c'], iterations: 12);

		self::assertSame(expected: $state, actual: $outcome->state);
		self::assertSame(expected: ['a', 'c'], actual: $outcome->repaired);
		self::assertSame(expected: 12, actual: $outcome->iterations);
	}//end testTheOutcomeKeepsItsState()
}//end class
