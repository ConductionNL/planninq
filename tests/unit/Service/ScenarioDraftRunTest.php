<?php

/**
 * Tests for ScenarioDraftRun: the per-draft working state starts empty.
 *
 * @category Tests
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

use DateTimeImmutable;
use OCA\Planninq\Service\ScenarioDraftRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Planninq\Service\ScenarioDraftRun::class)]
final class ScenarioDraftRunTest extends TestCase {

	public function testKeepsIdAndScenarioAndStartsEmpty(): void {
		$run = new ScenarioDraftRun('draft-1', ['name' => 'Week A']);

		$this->assertSame('draft-1', $run->id);
		$this->assertSame(['name' => 'Week A'], $run->scenario);
		$this->assertSame([], $run->lessons);
		$this->assertSame([], $run->times);
		$this->assertNull($run->monday);
	}//end testKeepsIdAndScenarioAndStartsEmpty()

	public function testWorkingStateIsMutableButIdentityIsNot(): void {
		$run         = new ScenarioDraftRun('draft-2', []);
		$run->lessons = ['l1'];
		$run->times   = ['08:30'];
		$run->monday  = new DateTimeImmutable('2026-12-21');

		$this->assertSame(['l1'], $run->lessons);
		$this->assertSame('2026-12-21', $run->monday->format('Y-m-d'));

		$this->expectException(\Error::class);
		$run->id = 'other';
	}//end testWorkingStateIsMutableButIdentityIsNot()
}//end class
