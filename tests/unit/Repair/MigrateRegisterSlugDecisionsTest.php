<?php

/**
 * Tests for MigrateRegisterSlugDecisions.
 *
 * A slug rename is planned only for a slug that exists, and is refused when the
 * target slug is already taken.
 *
 * @category Test
 * @package  OCA\Planninq\Tests\Unit\Repair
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
 *
 * @spec openspec/specs/register-schemas/spec.md
 */

declare(strict_types=1);

namespace OCA\Planninq\Tests\Unit\Repair;

use OCA\Planninq\Repair\MigrateRegisterSlugDecisions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/register-schemas/spec.md
 */
#[CoversClass(\OCA\Planninq\Repair\MigrateRegisterSlugDecisions::class)]
class MigrateRegisterSlugDecisionsTest extends TestCase {

	public function testAnExistingSlugIsRenamedToItsFreeTarget(): void {
		$plan = (new MigrateRegisterSlugDecisions())->plan(['old' => 'new'], ['old', 'other']);

		$this->assertSame(['old' => 'new'], $plan['renames']);
		$this->assertSame([], $plan['refused']);
	}

	public function testASlugThatDoesNotExistIsLeftOut(): void {
		$plan = (new MigrateRegisterSlugDecisions())->plan(['old' => 'new'], ['other']);

		$this->assertSame([], $plan['renames']);
		$this->assertSame([], $plan['refused']);
	}

	public function testATargetThatAlreadyExistsRefusesTheRenameAndSaysWhy(): void {
		$plan = (new MigrateRegisterSlugDecisions())->plan(['old' => 'new'], ['old', 'new']);

		$this->assertSame([], $plan['renames']);
		$this->assertSame(['old' => "target slug 'new' already exists"], $plan['refused']);
	}

	public function testTwoSlugsCannotBeRenamedToTheSameTarget(): void {
		$plan = (new MigrateRegisterSlugDecisions())->plan(['a' => 'x', 'b' => 'x'], ['a', 'b']);

		$this->assertSame(['a' => 'x'], $plan['renames']);
		$this->assertSame(['b' => "target slug 'x' already exists"], $plan['refused']);
	}

	public function testSlugsAreReadFromRowsAndAMissingSlugIsEmpty(): void {
		$slugs = (new MigrateRegisterSlugDecisions())->slugsFrom([['slug' => 'a'], ['title' => 'no slug'], ['slug' => 'c']]);

		$this->assertSame(['a', '', 'c'], $slugs);
	}

	public function testBothSidesOfTheMapAreReadOnce(): void {
		$slugs = (new MigrateRegisterSlugDecisions())->slugsToRead(['a' => 'b', 'b' => 'c']);

		$this->assertSame(['a', 'b', 'c'], $slugs);
	}

	public function testThePlaceholdersMatchTheCount(): void {
		$decisions = new MigrateRegisterSlugDecisions();

		$this->assertSame('?,?,?', $decisions->placeholders(3));
		$this->assertSame('?', $decisions->placeholders(1));
		$this->assertSame('', $decisions->placeholders(0));
		$this->assertSame('', $decisions->placeholders(-2));
	}
}
