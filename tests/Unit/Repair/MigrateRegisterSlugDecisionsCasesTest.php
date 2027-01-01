<?php

/**
 * Unit tests for the register-slug migration decisions.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Repair
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Repair;

use OCA\Planninq\Repair\MigrateRegisterSlugDecisions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins which register slugs may be renamed, which are refused and how the IN clause is built.
 */
#[CoversClass(\OCA\Planninq\Repair\MigrateRegisterSlugDecisions::class)]
class MigrateRegisterSlugDecisionsCasesTest extends TestCase {

	/**
	 * A register that holds the old slug and not the new one is renamed.
	 *
	 * @return void
	 */
	public function testPlanRenamesWhenOnlyTheOldSlugExists(): void {
		$plan = (new MigrateRegisterSlugDecisions())->plan(map: ['old' => 'new'], existing: ['old', 'other']);

		$this->assertSame(['old' => 'new'], $plan['renames']);
		$this->assertSame([], $plan['refused']);
	}//end testPlanRenamesWhenOnlyTheOldSlugExists()

	/**
	 * An absent old slug is not a refusal, so a second run does nothing.
	 *
	 * @return void
	 */
	public function testPlanSkipsAnAbsentOldSlugWithoutRefusing(): void {
		$plan = (new MigrateRegisterSlugDecisions())->plan(map: ['old' => 'new'], existing: ['new']);

		$this->assertSame([], $plan['renames']);
		$this->assertSame([], $plan['refused']);
	}//end testPlanSkipsAnAbsentOldSlugWithoutRefusing()

	/**
	 * A target slug that already exists refuses the rename and names the slug.
	 *
	 * @return void
	 */
	public function testPlanRefusesWhenTheTargetSlugExists(): void {
		$plan = (new MigrateRegisterSlugDecisions())->plan(map: ['old' => 'new'], existing: ['old', 'new']);

		$this->assertSame([], $plan['renames']);
		$this->assertSame(['old' => "target slug 'new' already exists"], $plan['refused']);
	}//end testPlanRefusesWhenTheTargetSlugExists()

	/**
	 * Two entries aiming at one name: the first renames, the second is refused.
	 *
	 * @return void
	 */
	public function testPlanSeesEarlierRenamesWhenCheckingLaterOnes(): void {
		$plan = (new MigrateRegisterSlugDecisions())->plan(map: ['a' => 'same', 'b' => 'same'], existing: ['a', 'b']);

		$this->assertSame(['a' => 'same'], $plan['renames']);
		$this->assertSame(['b' => "target slug 'same' already exists"], $plan['refused']);
	}//end testPlanSeesEarlierRenamesWhenCheckingLaterOnes()

	/**
	 * A row without a slug yields an empty string instead of a type error.
	 *
	 * @return void
	 */
	public function testSlugsFromTurnsAMissingOrNullSlugIntoAnEmptyString(): void {
		$slugs = (new MigrateRegisterSlugDecisions())->slugsFrom(rows: [['slug' => 'planninq'], ['slug' => null], ['id' => 3]]);

		$this->assertSame(['planninq', '', ''], $slugs);
	}//end testSlugsFromTurnsAMissingOrNullSlugIntoAnEmptyString()

	/**
	 * Both sides of the map are read, without duplicates.
	 *
	 * @return void
	 */
	public function testSlugsToReadHoldsOldAndNewSlugsOnce(): void {
		$slugs = (new MigrateRegisterSlugDecisions())->slugsToRead(map: ['a' => 'b', 'b' => 'c']);

		$this->assertSame(['a', 'b', 'c'], $slugs);
	}//end testSlugsToReadHoldsOldAndNewSlugsOnce()

	/**
	 * The placeholder list matches the count and never goes negative.
	 *
	 * @return void
	 */
	public function testPlaceholdersMatchTheCount(): void {
		$decisions = new MigrateRegisterSlugDecisions();

		$this->assertSame('?,?,?', $decisions->placeholders(count: 3));
		$this->assertSame('?', $decisions->placeholders(count: 1));
		$this->assertSame('', $decisions->placeholders(count: 0));
		$this->assertSame('', $decisions->placeholders(count: -2));
	}//end testPlaceholdersMatchTheCount()
}//end class
