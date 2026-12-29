<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace Unit\Repair;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Planninq\Repair\MigrateRegisterSlugDecisions;
use PHPUnit\Framework\TestCase;

/**
 * The register slug migration plans its renames before it touches a row: it renames what exists and refuses what would collide.
 */
class MigrateRegisterSlugDecisionsTest extends TestCase {

	/**
	 * A slug that exists and whose target is free is renamed.
	 *
	 * @return void
	 */
	public function testAnExistingSlugWithAFreeTargetIsRenamed(): void {
		$plan = (new MigrateRegisterSlugDecisions())->plan(['old' => 'new'], ['old', 'other']);

		$this->assertSame(['old' => 'new'], $plan['renames']);
		$this->assertSame([], $plan['refused']);
	}//end testAnExistingSlugWithAFreeTargetIsRenamed()

	/**
	 * A slug that is not in the register is skipped, neither renamed nor refused.
	 *
	 * @return void
	 */
	public function testAMissingSlugIsSkipped(): void {
		$plan = (new MigrateRegisterSlugDecisions())->plan(['old' => 'new'], ['other']);

		$this->assertSame([], $plan['renames']);
		$this->assertSame([], $plan['refused']);
	}//end testAMissingSlugIsSkipped()

	/**
	 * A target that already exists is refused with the reason, and the slug is not renamed.
	 *
	 * @return void
	 */
	public function testATakenTargetIsRefusedWithItsReason(): void {
		$plan = (new MigrateRegisterSlugDecisions())->plan(['old' => 'new'], ['old', 'new']);

		$this->assertSame([], $plan['renames']);
		$this->assertSame(['old' => "target slug 'new' already exists"], $plan['refused']);
	}//end testATakenTargetIsRefusedWithItsReason()

	/**
	 * Two slugs mapped to the same target: the first takes it, the second is refused.
	 *
	 * @return void
	 */
	public function testTwoSlugsCannotTakeTheSameTarget(): void {
		$plan = (new MigrateRegisterSlugDecisions())->plan(['a' => 'shared', 'b' => 'shared'], ['a', 'b']);

		$this->assertSame(['a' => 'shared'], $plan['renames']);
		$this->assertSame(['b' => "target slug 'shared' already exists"], $plan['refused']);
	}//end testTwoSlugsCannotTakeTheSameTarget()

	/**
	 * The slugs are read from rows, and a row without a slug reads as an empty one.
	 *
	 * @return void
	 */
	public function testSlugsAreReadFromRows(): void {
		$slugs = (new MigrateRegisterSlugDecisions())->slugsFrom([['slug' => 'one'], ['id' => 3], ['slug' => 'two']]);

		$this->assertSame(['one', '', 'two'], $slugs);
	}//end testSlugsAreReadFromRows()

	/**
	 * Both the old and the new slugs are read, each once.
	 *
	 * @return void
	 */
	public function testBothSidesOfTheMapAreReadOnce(): void {
		$slugs = (new MigrateRegisterSlugDecisions())->slugsToRead(['a' => 'b', 'b' => 'c']);

		$this->assertSame(['a', 'b', 'c'], $slugs);
	}//end testBothSidesOfTheMapAreReadOnce()

	/**
	 * The query gets one placeholder per slug, and none for a count of zero or less.
	 *
	 * @return void
	 */
	public function testPlaceholdersMatchTheCount(): void {
		$decisions = new MigrateRegisterSlugDecisions();

		$this->assertSame('?,?,?', $decisions->placeholders(3));
		$this->assertSame('?', $decisions->placeholders(1));
		$this->assertSame('', $decisions->placeholders(0));
		$this->assertSame('', $decisions->placeholders(-2));
	}//end testPlaceholdersMatchTheCount()
}//end class
